<?php

namespace App\Http\Controllers\Registrar;

use App\Http\Controllers\Controller;
use App\Http\Requests\Registrar\StoreStudentLoginRequest;
use App\Http\Requests\Registrar\TransferStudentRequest;
use App\Models\AttendanceRecord;
use App\Models\Department;
use App\Models\DocumentRequest;
use App\Models\Enrollment;
use App\Models\Guardian;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentExitRequest;
use App\Services\AuditService;
use App\Services\Behavior\StudentExitRequestService;
use App\Services\UserProvisioningService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StudentController extends Controller
{
    public function __construct(private UserProvisioningService $provisioning) {}

    public function index(Request $request, AuditService $audit)
    {
        $activeYear = \App\Models\AcademicYear::where('is_active', true)->first();

        $query = Student::query()->with(['department', 'guardians.user', 'enrollments.section.academicYear']);

        if ($search = $request->string('search')->trim()->value()) {
            // Search matches name, student ID, or the class the student is enrolled in.
            $query->where(fn ($q) => $q->where('name', 'like', "%{$search}%")
                ->orWhere('student_id_number', 'like', "%{$search}%")
                ->orWhereHas('enrollments.section', fn ($s) => $s->where('name', 'like', "%{$search}%")));
        }

        if ($departmentId = $request->string('department')->value()) {
            $query->where('department_id', $departmentId);
        }

        // Filter by a specific class/section (active-year enrollment).
        if ($sectionId = $request->string('section')->value()) {
            $query->whereHas('enrollments', fn ($q) => $q->where('section_id', $sectionId)->where('status', 'Active'));
        }

        // Master-detail: the panel opens only for an explicitly chosen ?selected=<id> — unlike
        // User Management it does not auto-select the first row, because every panel view is
        // logged as access to that student's record (§3.8) and must reflect a deliberate choice.
        $selected = $request->integer('selected') ? Student::find($request->integer('selected')) : null;
        if ($selected) {
            $audit->log($request->user(), 'Viewed student summary', 'Student', $selected->id);
        }

        return view('registrar.students.index', [
            'panel' => $selected ? $this->panelData($selected) : null,
            'students' => $query->orderBy('name')->paginate(\App\Support\PerPage::resolve($request))->withQueryString(),
            'departments' => Department::academic()->orderBy('name')->get(),
            'sections' => Section::whereHas('academicYear', fn ($q) => $q->where('is_active', true))->orderByRaw('LENGTH(name), name')->get(),
            'filters' => $request->only(['search', 'department', 'section']),
            // QA finding 6: a class in another year (a planned one, most often) is shown with its year.
            'activeYearId' => $activeYear?->id,
            'plannedYearIds' => \App\Models\AcademicYear::planned()->pluck('id')->all(),
            'stats' => [
                'active' => Student::currentlyEnrolled()->count(),
                'newThisYear' => Student::where('enrollment_status', 'Enrolled')->whereYear('admission_date', now()->year)->count(),
                'missingGuardian' => Student::doesntHave('guardians')->count(),
                'transferred' => Student::where('enrollment_status', 'Transferred')->count(),
            ],
        ]);
    }

    /** The student detail panel alone — fetched by the index page when a row is selected. */
    public function panel(Request $request, Student $student, AuditService $audit)
    {
        $audit->log($request->user(), 'Viewed student summary', 'Student', $student->id);

        return view('registrar.students.panel', $this->panelData($student));
    }

    private function panelData(Student $student): array
    {
        $student->load([
            'department',
            'guardians.user',
            'enrollments' => fn ($q) => $q->with('section.academicYear')->latest('id'),
            'documentRequests' => fn ($q) => $q->latest('id'),
        ]);

        // Attendance for the active academic year, keyed by status (Present/Tardy/Excused/Absent).
        $attendance = AttendanceRecord::where('student_id', $student->id)
            ->whereHas('term.academicYear', fn ($q) => $q->where('is_active', true))
            ->selectRaw('status, count(*) as total')->groupBy('status')
            ->pluck('total', 'status');

        return [
            'student' => $student,
            'currentEnrollment' => $student->enrollments->firstWhere('status', 'Active'),
            'attendance' => $attendance,
            // The rate and days absent with the school's rules, as on the report card and the family pages.
            'attendanceFigures' => app(\App\Services\FamilyAttendanceService::class)->forStudent($student),
            'attendanceTotal' => $attendance->sum(),
        ];
    }

    public function create()
    {
        return view('registrar.students.create', [
            'departments' => Department::academic()->orderBy('name')->get(),
            // Natural order so grades read 1,2,…,12 (not the alphabetical 1,10,11,12,2,…) and every grade up to 12 is visible.
            'sections' => Section::with('department')->whereHas('academicYear', fn ($q) => $q->where('is_active', true))->orderByRaw('LENGTH(name), name')->get(),
            'guardians' => Guardian::with('user')->get(),
        ]);
    }

    public function store(Request $request, AuditService $audit, \App\Services\AvatarService $avatars)
    {
        $data = $request->validate([
            'student_id_number' => ['required', 'string', 'max:30', \App\Support\StudentId::rule()],
            'name' => ['required', 'string', 'max:255'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
            'date_of_birth' => ['nullable', 'date'],
            'gender' => ['nullable', 'string', 'max:20'],
            'admission_date' => ['required', 'date'],
            'department_id' => ['required', 'exists:departments,id'],
            'section_id' => ['nullable', 'exists:sections,id'],
            'guardian_mode' => ['required', 'in:existing,new,none'],
            'guardian_id' => ['nullable', 'required_if:guardian_mode,existing', 'exists:guardians,id'],
            'guardian_name' => ['nullable', 'required_if:guardian_mode,new', 'string', 'max:255'],
            'guardian_email' => ['nullable', 'required_if:guardian_mode,new', 'email', 'unique:users,email'],
            'guardian_relationship' => ['nullable', 'string', 'max:50'],
            'guardian_phone' => ['nullable', 'string', 'max:30'],
        ]);

        $photoPath = $request->hasFile('photo') ? $avatars->storeSquare($request->file('photo'), 512, 'student-photos') : null;

        // Student, any new guardian account, links and the audit entry commit together.
        $student = DB::transaction(function () use ($data, $request, $audit, $photoPath) {
            $student = Student::create([
                'student_id_number' => $data['student_id_number'],
                'name' => $data['name'],
                'photo_path' => $photoPath,
                'date_of_birth' => $data['date_of_birth'] ?? null,
                'gender' => $data['gender'] ?? null,
                'admission_date' => $data['admission_date'],
                'department_id' => $data['department_id'],
                'enrollment_status' => 'Enrolled',
            ]);

            if ($data['guardian_mode'] === 'existing') {
                $guardian = Guardian::findOrFail($data['guardian_id']);
            } elseif ($data['guardian_mode'] === 'new') {
                // Same provisioning path as the dedicated guardian screen: a Pending account
                // with a portal setup invite (audit is covered by the student's own log line).
                $guardianUser = $this->provisioning->provisionAccount(
                    ['name' => $data['guardian_name'], 'email' => $data['guardian_email']],
                    'guardian',
                    $request->user(),
                    auditAction: null,
                );
                $guardian = Guardian::create([
                    'user_id' => $guardianUser->id,
                    'relationship' => $data['guardian_relationship'] ?? null,
                    'phone' => $data['guardian_phone'] ?? null,
                ]);
            } else {
                $guardian = null;
            }

            if ($guardian) {
                $student->guardians()->attach($guardian->id, ['is_primary' => true]);
            }

            if (! empty($data['section_id'])) {
                Enrollment::create([
                    'student_id' => $student->id,
                    'section_id' => $data['section_id'],
                    'status' => 'Active',
                ]);
            }

            $audit->log($request->user(), 'Registered student', 'Student', $student->id);

            return $student;
        });

        $note = ($data['guardian_mode'] ?? null) === 'new'
            ? (\App\Support\MailSetup::configured() ? " The guardian's portal invite was e-mailed." : ' '.\App\Support\MailSetup::notSetUpMessage()." Use “Issue reset code” on the guardian's page.")
            : '';

        return redirect()->route('registrar.students.index')->with('status', "{$student->name} registered ({$student->student_id_number}).".$note)
            ->with('warning', \App\Support\StudentId::formatWarning($student->student_id_number));
    }

    public function show(Request $request, Student $student, AuditService $audit)
    {
        // §3.8 access logging: record who opened an individual student's record (PII).
        $audit->log($request->user(), 'Viewed student record', 'Student', $student->id);

        return view('registrar.students.show', [
            'student' => $student->load(['user', 'department', 'guardians.user', 'enrollments.section', 'documentRequests']),
            'pendingExitRequests' => $student->exitRequests()->pending()->latest('id')->get(),
        ]);
    }

    /**
     * Give a student their sign-in (C5): the account is created and activated at once with a
     * temporary password, shown on this response only (as Activate does: not flashed, no-store).
     * The student signs in with their student ID and must choose a password the first time.
     */
    public function storeLogin(StoreStudentLoginRequest $request, Student $student, \App\Services\UserAccountService $accounts)
    {
        [$user, $temporary] = DB::transaction(function () use ($request, $student, $accounts) {
            $user = $this->provisioning->provisionStudentLogin($student, $request->validated('email'), $request->user());

            return [$user, $accounts->activate($request->user(), $user)];
        });

        return response()
            ->view('accounts.activated', [
                'account' => $user->fresh(),
                'temporaryPassword' => $temporary,
                'layoutRole' => 'registrar',
                'backUrl' => route('registrar.students.show', $student),
            ])
            ->header('Cache-Control', 'no-store, private, max-age=0')
            ->header('Pragma', 'no-cache');
    }

    public function edit(Student $student)
    {
        return view('registrar.students.edit', [
            'student' => $student,
            'departments' => Department::academic()->orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, Student $student, AuditService $audit, \App\Services\AvatarService $avatars)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
            'date_of_birth' => ['nullable', 'date'],
            'gender' => ['nullable', 'string', 'max:20'],
            'department_id' => ['required', 'exists:departments,id'],
            'name_my' => ['nullable', 'string', 'max:255'],
            'nationality' => ['nullable', 'string', 'max:60'],
            'last_school' => ['nullable', 'string', 'max:255'],
            'ethnicity' => ['nullable', 'string', 'max:60'],
            'blood_type' => ['nullable', \Illuminate\Validation\Rule::in(\App\Support\Admissions\ApplicationForm::BLOOD_TYPES)],
            'religious_background' => ['nullable', 'string', 'max:60'],
            'denomination' => ['nullable', 'string', 'max:60'],
            'baptism_date' => ['nullable', 'date', 'before_or_equal:today'],
            'nrc_number' => ['nullable', 'string', 'max:40'],
            'clear_nrc' => ['nullable', 'boolean'],
        ]);

        // The NRC is never shown in full: an empty box keeps it, the tick removes it.
        if ($request->boolean('clear_nrc')) {
            $data['nrc_number'] = null;
        } elseif (blank($data['nrc_number'] ?? null)) {
            unset($data['nrc_number']);
        }
        unset($data['clear_nrc']);

        if ($request->hasFile('photo')) {
            $old = $student->photo_path;
            $data['photo_path'] = $avatars->storeSquare($request->file('photo'), 512, 'student-photos');
            if ($old) {
                \Illuminate\Support\Facades\Storage::disk('public')->delete($old);
            }
        }
        unset($data['photo']);

        $student->update($data);
        $audit->log($request->user(), 'Edited student profile', 'Student', $student->id);

        return redirect()->route('registrar.students.show', $student)->with('status', 'Student profile updated.');
    }

    public function transfer(TransferStudentRequest $request, Student $student, AuditService $audit, StudentExitRequestService $exits)
    {
        $exitRequestId = $request->validated('exit_request_id');

        DB::transaction(function () use ($request, $student, $audit, $exits, $exitRequestId) {
            $student->update(['enrollment_status' => 'Transferred']);

            DocumentRequest::create([
                'student_id' => $student->id,
                'type' => 'Transfer/Leaving Certificate',
                'status' => 'Draft',
                'prepared_by' => $request->user()->id,
            ]);

            $audit->log($request->user(), 'Transferred/dropped student', 'Student', $student->id,
                $exitRequestId ? ['exit_request_id' => (int) $exitRequestId] : null);

            // Linked only when the Registrar confirmed this exit is that pending request.
            if ($exitRequestId) {
                $exits->markProcessed($request->user(), StudentExitRequest::findOrFail($exitRequestId), $student->id);
            }
        });

        return redirect()->route('registrar.students.show', $student)
            ->with('status', "{$student->name} marked Transferred. A Transfer/Leaving Certificate draft was created."
                .($exitRequestId ? ' The pending exit request was marked processed.' : ''));
    }

    public function graduate(Request $request, Student $student, AuditService $audit)
    {
        $student->update(['enrollment_status' => 'Graduated']);

        DocumentRequest::create([
            'student_id' => $student->id,
            'type' => 'Completion Certificate',
            'status' => 'Draft',
            'prepared_by' => $request->user()->id,
        ]);
        DocumentRequest::create([
            'student_id' => $student->id,
            'type' => 'Transcript',
            'status' => 'Draft',
            'prepared_by' => $request->user()->id,
        ]);

        $audit->log($request->user(), 'Processed graduation/exit', 'Student', $student->id);

        return redirect()->route('registrar.students.show', $student)
            ->with('status', "{$student->name} marked Graduated. Completion Certificate and final transcript drafts were created.");
    }
}
