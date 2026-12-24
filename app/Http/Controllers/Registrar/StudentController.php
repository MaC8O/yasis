<?php

namespace App\Http\Controllers\Registrar;

use App\Exceptions\ActionRefused;
use App\Http\Controllers\Controller;
use App\Http\Requests\Registrar\StoreStudentLoginRequest;
use App\Http\Requests\Registrar\TransferStudentRequest;
use App\Models\AcademicYear;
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
use App\Services\FamilyAttendanceService;
use App\Services\GuardianLoginService;
use App\Services\ResetCodeService;
use App\Services\StudentParents;
use App\Services\StudentPhotos\PhotoRule;
use App\Services\StudentPhotos\StudentPhotoService;
use App\Services\UserAccountService;
use App\Services\UserProvisioningService;
use App\Support\PerPage;
use App\Support\StudentForm;
use App\Support\StudentId;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StudentController extends Controller
{
    public function __construct(private UserProvisioningService $provisioning) {}

    public function index(Request $request, AuditService $audit)
    {
        $activeYear = AcademicYear::where('is_active', true)->first();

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
            'students' => $query->orderBy('name')->paginate(PerPage::resolve($request))->withQueryString(),
            'departments' => Department::academic()->orderBy('name')->get(),
            'sections' => Section::whereHas('academicYear', fn ($q) => $q->where('is_active', true))->orderByRaw('LENGTH(name), name')->get(),
            'filters' => $request->only(['search', 'department', 'section']),
            // QA finding 6: a class in another year (a planned one, most often) is shown with its year.
            'activeYearId' => $activeYear?->id,
            'plannedYearIds' => AcademicYear::planned()->pluck('id')->all(),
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
            'attendanceFigures' => app(FamilyAttendanceService::class)->forStudent($student),
            'attendanceTotal' => $attendance->sum(),
        ];
    }

    public function create()
    {
        return view('registrar.students.create', [
            'departments' => Department::academic()->orderBy('name')->get(),
            // Natural order so grades read 1,2,…,12 (not the alphabetical 1,10,11,12,2,…) and every grade up to 12 is visible.
            'sections' => Section::active()->with('department')->whereHas('academicYear', fn ($q) => $q->where('is_active', true))->orderByRaw('LENGTH(name), name')->get(),
            'guardians' => Guardian::with('user')->get(),
        ]);
    }

    /**
     * Register Student: what the school's student list holds (#91), with the import's checks, and
     * refusing what the import would only warn about. Parents are records without a sign-in, as
     * the import makes them; one of them can be given a sign-in (a reset code, as on the
     * guardian's page). The student, the parents, the links, the class and the sign-in are saved
     * together, or nothing is.
     */
    public function store(Request $request, AuditService $audit, StudentPhotoService $photos,
        StudentParents $parents, GuardianLoginService $logins)
    {
        $data = $request->validate([
            'student_id_number' => ['required', 'string', 'max:30', StudentId::rule()],
            'photo' => ['nullable', 'file', PhotoRule::make()],
            'department_id' => ['required', 'exists:departments,id'],
            'section_id' => ['nullable', 'exists:sections,id'],
            'guardian_mode' => ['required', 'in:parents,existing,none'],
            'guardian_id' => ['nullable', 'required_if:guardian_mode,existing', 'exists:guardians,id'],
        ] + StudentForm::studentRules()
            // The parents' part only counts when the parents are being entered (the page doesn't send it otherwise).
            + ($request->input('guardian_mode') === 'parents' ? StudentForm::parentRules() + StudentForm::signInRules() : []),
            StudentForm::messages(), StudentForm::attributes());

        // Usability review REG-1: the class must be one of the active year's, of the chosen department.
        if (! empty($data['section_id'])) {
            $section = Section::with(['academicYear', 'department'])->find($data['section_id']);
            if (! $section->academicYear?->is_active || $section->isArchived()) {
                throw ValidationException::withMessages(['section_id' => "{$section->name} is not an open class of the active school year."]);
            }
            if ($section->department_id && (int) $section->department_id !== (int) $data['department_id']) {
                $chosen = Department::find($data['department_id'])?->name;
                throw ValidationException::withMessages(['section_id' => "{$section->name} is a {$section->department?->name} class; the student is in {$chosen}. Choose a {$chosen} class or Assign later."]);
            }
        }

        $withParents = $data['guardian_mode'] === 'parents';
        if ($withParents && ($errors = StudentForm::crossChecks($data, true))) {
            throw ValidationException::withMessages($errors);
        }
        $signInFor = $withParents && filled($data['login_for'] ?? null) ? $data['login_for'] : null;

        // Student, parents, links, class, sign-in and the audit entry commit together.
        [$student, $code, $signInGuardian] = DB::transaction(function () use ($data, $request, $audit, $parents, $logins, $withParents, $signInFor) {
            $fields = array_intersect_key($data, StudentForm::studentRules());
            $student = Student::create(array_filter($fields, fn ($v) => $v !== null && $v !== '') + [
                'student_id_number' => $data['student_id_number'],
                'department_id' => $data['department_id'],
                'enrollment_status' => 'Enrolled',
            ]);

            $created = [];
            if ($data['guardian_mode'] === 'existing') {
                $student->guardians()->attach(Guardian::findOrFail($data['guardian_id'])->id, ['is_primary' => true]);
            } elseif ($withParents) {
                $created = $parents->create($student, $data);
            }

            if (! empty($data['section_id'])) {
                Enrollment::create([
                    'student_id' => $student->id,
                    'section_id' => $data['section_id'],
                    'status' => 'Active',
                ]);
            }

            $audit->log($request->user(), 'Registered student', 'Student', $student->id, array_filter([
                'parents' => count($created) ?: null, 'sign_in_for' => $signInFor,
            ]) ?: null);

            $code = null;
            $guardian = $signInFor ? $created[$signInFor] : null;
            if ($guardian) {
                $code = $logins->enable($request->user(), $guardian, $data['login_phone'] ?? null, $data['login_email'] ?? null);
            }

            return [$student, $code, $guardian];
        });
        // C9: the photo (checked by PhotoRule above) on the private disk, after the student exists.
        if ($request->hasFile('photo')) {
            $photos->store($request->user(), $student, $request->file('photo')->get(), 'register');
        }

        if ($code !== null) {
            // The parent's reset code, shown once, as "Give a login" on the guardian's page does.
            $account = $signInGuardian->fresh('user')->user;
            session()->flash('status', "{$student->name} registered ({$student->student_id_number}).");

            return response()
                ->view('accounts.reset-code', [
                    'account' => $account,
                    'code' => $code,
                    'signIn' => app(ResetCodeService::class)->signInFor($account),
                    'layoutRole' => 'registrar',
                    'backUrl' => route('registrar.students.show', $student),
                    'checkUrl' => route('registrar.accounts.reset-code.check', $account),
                ])
                ->header('Cache-Control', 'no-store, private, max-age=0')
                ->header('Pragma', 'no-cache');
        }

        return redirect()->route('registrar.students.index')->with('status', "{$student->name} registered ({$student->student_id_number}).")
            ->with('warning', StudentId::formatWarning($student->student_id_number));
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
    public function storeLogin(StoreStudentLoginRequest $request, string $student, UserAccountService $accounts)
    {
        $student = Student::findBasic($student);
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

    public function edit(Student $student, StudentParents $parents)
    {
        $linked = $parents->linked($student);

        return view('registrar.students.edit', [
            'student' => $student,
            'departments' => Department::academic()->orderBy('name')->get(),
            'linked' => $linked,
            'otherGuardians' => $parents->others($student, $linked),
            'parentValues' => $parents->formValues($student, $linked),
        ]);
    }

    /**
     * Edit Student: the same fields and checks as Register Student. With the parents' part of the
     * form (parents_form), the father and mother records are changed too, or a missing one added.
     */
    public function update(Request $request, Student $student, AuditService $audit, StudentPhotoService $photos,
        StudentParents $parents)
    {
        $withParents = $request->boolean('parents_form');
        $onRecord = $withParents ? array_keys(array_filter($parents->linked($student))) : [];
        $rules = StudentForm::studentRules();
        // Older pages and scripts that don't send the admission date keep the saved one.
        array_unshift($rules['admission_date'], 'sometimes');
        $data = $request->validate([
            'photo' => ['nullable', 'file', PhotoRule::make()],
            'department_id' => ['required', 'exists:departments,id'],
            'name_my' => ['nullable', 'string', 'max:255'],
            'clear_nrc' => ['nullable', 'boolean'],
        ] + $rules + ($withParents ? StudentForm::parentRules($onRecord) : []), StudentForm::messages(), StudentForm::attributes());
        if ($withParents && ($errors = StudentForm::crossChecks($data, false))) {
            throw ValidationException::withMessages($errors);
        }
        $parentData = $withParents ? array_intersect_key($data, array_flip(['father', 'mother', 'address', 'contact_email', 'other_phones', 'contact_checked'])) + ['father' => [], 'mother' => []] : null;
        $data = array_intersect_key($data, ['department_id' => 1, 'name_my' => 1, 'clear_nrc' => 1, 'photo' => 1] + StudentForm::studentRules());

        // The NRC is never shown in full: an empty box keeps it, the tick removes it.
        if ($request->boolean('clear_nrc')) {
            $data['nrc_number'] = null;
        } elseif (blank($data['nrc_number'] ?? null)) {
            unset($data['nrc_number']);
        }
        unset($data['clear_nrc']);

        unset($data['photo']);

        DB::transaction(function () use ($student, $data, $parentData, $parents, $request, $audit) {
            $student->update($data);
            $audit->log($request->user(), 'Edited student profile', 'Student', $student->id);
            if ($parentData !== null) {
                $parents->update($student, $parentData, $request->user());
            }
        });
        if ($request->hasFile('photo')) {
            $photos->store($request->user(), $student, $request->file('photo')->get(), 'profile');
        }

        return redirect()->route('registrar.students.show', $student)->with('status', 'Student profile updated.');
    }

    public function transfer(TransferStudentRequest $request, Student $student, AuditService $audit, StudentExitRequestService $exits)
    {
        $exitRequestId = $request->validated('exit_request_id');

        DB::transaction(function () use ($request, $student, $audit, $exits, $exitRequestId) {
            $student = $this->stillEnrolled($student);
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
        }, AuditService::ATTEMPTS);

        return redirect()->route('registrar.students.show', $student)
            ->with('status', "{$student->name} marked Transferred. A Transfer/Leaving Certificate draft was created."
                .($exitRequestId ? ' The pending exit request was marked processed.' : ''));
    }

    public function graduate(Request $request, Student $student, AuditService $audit)
    {
        // All or nothing: never a graduated student without the two drafts, or drafts without the status.
        DB::transaction(function () use ($request, $student, $audit) {
            $student = $this->stillEnrolled($student);
            $student->update(['enrollment_status' => 'Graduated']);

            foreach (['Completion Certificate', 'Transcript'] as $type) {
                DocumentRequest::create([
                    'student_id' => $student->id,
                    'type' => $type,
                    'status' => 'Draft',
                    'prepared_by' => $request->user()->id,
                ]);
            }

            $audit->log($request->user(), 'Processed graduation/exit', 'Student', $student->id);
        }, AuditService::ATTEMPTS);

        return redirect()->route('registrar.students.show', $student)
            ->with('status', "{$student->name} marked Graduated. Completion Certificate and final transcript drafts were created.");
    }

    /** The student, locked: transfer and graduation can't overlap or run twice. The first one wins. */
    private function stillEnrolled(Student $student): Student
    {
        $student = Student::lockForUpdate()->findOrFail($student->id);
        if ($student->enrollment_status !== 'Enrolled') {
            throw new ActionRefused("{$student->name} is already marked {$student->enrollment_status}. Nothing was changed.");
        }

        return $student;
    }
}
