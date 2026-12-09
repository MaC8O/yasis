<?php

namespace App\Http\Controllers\Registrar;

use App\Http\Controllers\Controller;
use App\Imports\StudentsImport;
use App\Models\Department;
use App\Models\Enrollment;
use App\Models\Guardian;
use App\Models\Section;
use App\Models\Student;
use App\Models\User;
use App\Services\AuditService;
use App\Services\UserProvisioningService;
use App\Support\Admissions\ApplicationForm;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Maatwebsite\Excel\Facades\Excel;

class StudentImportController extends Controller
{
    /** The template's columns. Only student_id_number, name and department are required. */
    public const COLUMNS = [
        'student_id_number', 'name', 'department', 'section', 'date_of_birth', 'gender', 'religious_background', 'admission_date',
        'guardian_name', 'guardian_email', 'guardian_relationship', 'guardian_phone',
        // Online registration R2: the application form's fields.
        'name_my', 'nationality', 'ethnicity', 'last_school', 'blood_type', 'denomination', 'baptism_date', 'nrc_number',
        'guardian_occupation', 'guardian_viber', 'guardian_address',
    ];

    public function __construct(private UserProvisioningService $provisioning) {}

    public function index()
    {
        return view('registrar.students.import');
    }

    public function template(): Response
    {
        $csv = implode(',', self::COLUMNS)."\n"
            .'YAS-2026-0101,Aye Chan,High School,Grade 9-A,2011-05-02,Female,Buddhist,2026-06-01,Daw Aye Aye,daw.ayeaye@example.com,Mother,+95 900-222-333,'
            .",Myanmar,,Example Primary School,,,,,Teacher,09 900 222 333,\"12 Example Road, Yangon\"\n";

        return response($csv, 200, [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="student_import_template.csv"',
        ]);
    }

    public function store(Request $request, AuditService $audit)
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls,csv,txt', 'max:10240'],
        ]);

        $import = new StudentsImport;
        Excel::import($import, $request->file('file'));
        $rows = $import->rows;

        $created = [];
        $skipped = [];
        $errors = [];
        $warnings = []; // saved rows with something to check (C5: an ID in another form)

        foreach ($rows as $i => $row) {
            $rowNum = $i + 2;

            $studentIdNumber = trim((string) ($row['student_id_number'] ?? ''));
            $name = trim((string) ($row['name'] ?? ''));
            $departmentName = trim((string) ($row['department'] ?? ''));

            if ($studentIdNumber === '' || $name === '' || $departmentName === '') {
                $errors[] = "Row {$rowNum}: missing required field (student_id_number, name, department).";

                continue;
            }

            // C5: an ID already issued (to a current, former or erased student) is never given again.
            if (\App\Support\StudentId::isIssued($studentIdNumber)) {
                $skipped[] = "Row {$rowNum}: {$studentIdNumber} was already issued — skipped.";

                continue;
            }
            if ($reason = \App\Support\StudentId::refusal($studentIdNumber)) {
                $errors[] = "Row {$rowNum}: {$reason}";

                continue;
            }

            $department = Department::whereRaw('LOWER(name) = ?', [strtolower($departmentName)])->first();
            if (! $department) {
                $errors[] = "Row {$rowNum}: department \"{$departmentName}\" not recognized.";

                continue;
            }

            $admissionDateRaw = trim((string) ($row['admission_date'] ?? ''));
            try {
                $admissionDate = $admissionDateRaw !== '' ? \Carbon\Carbon::parse($admissionDateRaw) : now();
            } catch (\Throwable $e) {
                $errors[] = "Row {$rowNum}: invalid admission_date \"{$admissionDateRaw}\".";

                continue;
            }

            $cell = fn (string $key) => trim((string) ($row[$key] ?? '')) ?: null;

            $bloodType = $cell('blood_type');
            if ($bloodType !== null && ! in_array($bloodType, ApplicationForm::BLOOD_TYPES, true)) {
                $errors[] = "Row {$rowNum}: blood_type \"{$bloodType}\" not recognized (A, B, AB, O) — left empty.";
                $bloodType = null;
            }
            $baptismDate = $cell('baptism_date');
            if ($baptismDate !== null) {
                try {
                    $baptismDate = \Carbon\Carbon::parse($baptismDate)->toDateString();
                } catch (\Throwable $e) {
                    $errors[] = "Row {$rowNum}: invalid baptism_date \"{$baptismDate}\" — left empty.";
                    $baptismDate = null;
                }
            }

            $student = Student::create([
                'student_id_number' => $studentIdNumber,
                'name' => $name,
                'name_my' => $cell('name_my'),
                'date_of_birth' => trim((string) ($row['date_of_birth'] ?? '')) ?: null,
                'gender' => trim((string) ($row['gender'] ?? '')) ?: null,
                'nationality' => $cell('nationality'),
                'ethnicity' => $cell('ethnicity'),
                'last_school' => $cell('last_school'),
                'blood_type' => $bloodType,
                'religious_background' => trim((string) ($row['religious_background'] ?? '')) ?: null,
                'denomination' => $cell('denomination'),
                'baptism_date' => $baptismDate,
                'nrc_number' => $cell('nrc_number'),
                'admission_date' => $admissionDate,
                'department_id' => $department->id,
                'enrollment_status' => 'Enrolled',
            ]);

            if ($warning = \App\Support\StudentId::formatWarning($studentIdNumber)) {
                $warnings[] = "Row {$rowNum}: {$warning}";
            }

            $sectionName = trim((string) ($row['section'] ?? ''));
            if ($sectionName !== '') {
                $section = Section::where('name', $sectionName)
                    ->where('department_id', $department->id)
                    ->whereHas('academicYear', fn ($q) => $q->where('is_active', true))
                    ->first();

                if ($section) {
                    Enrollment::create(['student_id' => $student->id, 'section_id' => $section->id, 'status' => 'Active']);
                } else {
                    $errors[] = "Row {$rowNum}: section \"{$sectionName}\" not found in {$department->name} — student created without enrollment.";
                }
            }

            $guardianEmail = trim((string) ($row['guardian_email'] ?? ''));
            if ($guardianEmail !== '') {
                $guardianUser = User::where('email', $guardianEmail)->first();

                if ($guardianUser) {
                    $guardian = Guardian::where('user_id', $guardianUser->id)->first();
                } else {
                    // Bulk import: create the account without an invite e-mail (the Registrar
                    // re-sends invites from the guardian list); audit is the batch line below.
                    $guardianUser = $this->provisioning->provisionAccount(
                        [
                            'name' => trim((string) ($row['guardian_name'] ?? '')) ?: $guardianEmail,
                            'email' => $guardianEmail,
                        ],
                        'guardian',
                        $request->user(),
                        invite: false,
                        auditAction: null,
                    );
                    $guardian = Guardian::create([
                        'user_id' => $guardianUser->id,
                        'name' => $guardianUser->name,
                        'relationship' => trim((string) ($row['guardian_relationship'] ?? '')) ?: null,
                        'phone' => trim((string) ($row['guardian_phone'] ?? '')) ?: null,
                        'occupation' => $cell('guardian_occupation'),
                        'viber' => $cell('guardian_viber'),
                        'address' => $cell('guardian_address'),
                    ]);
                }

                if ($guardian) {
                    $student->guardians()->syncWithoutDetaching([$guardian->id => ['is_primary' => true]]);
                }
            } elseif ($cell('guardian_name')) {
                // No e-mail: the guardian is added without a login (sign-in by phone comes in R3).
                $guardian = Guardian::create([
                    'name' => $cell('guardian_name'),
                    'relationship' => $cell('guardian_relationship'),
                    'phone' => $cell('guardian_phone'),
                    'occupation' => $cell('guardian_occupation'),
                    'viber' => $cell('guardian_viber'),
                    'address' => $cell('guardian_address'),
                ]);
                $student->guardians()->attach($guardian->id, ['is_primary' => true]);
            }

            $created[] = "Row {$rowNum}: {$studentIdNumber} — {$name}";
        }

        $audit->log($request->user(), 'Bulk-imported students ('.count($created).' created)', 'Student');

        return redirect()->route('registrar.students.import')
            ->with('status', count($created).' student(s) imported, '.count($skipped).' skipped, '.count($errors).' error(s)'.($warnings ? ', '.count($warnings).' to check.' : '.'))
            ->with('importResults', ['created' => $created, 'skipped' => $skipped, 'errors' => $errors, 'warnings' => $warnings]);
    }
}
