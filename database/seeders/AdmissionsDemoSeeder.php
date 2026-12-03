<?php

namespace Database\Seeders;

use App\Models\AcademicYear;
use App\Models\AdmissionPeriod;
use App\Models\GradeLevel;
use App\Models\User;
use App\Services\Admissions\AdmissionPeriodService;
use App\Services\Admissions\ApplicationSubmissionService;
use Illuminate\Database\Seeder;

/**
 * Online registration demo (R1): an open period for the active school year and three applications
 * with invented names, two of them a possible duplicate (same child's name and date of birth).
 * Skipped when any period already exists.
 */
class AdmissionsDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (AdmissionPeriod::exists()) {
            return;
        }

        $registrar = User::where('email', 'registrar@yasis.edu')->firstOrFail();
        $year = AcademicYear::where('is_active', true)->firstOrFail();
        $period = app(AdmissionPeriodService::class)->create([
            'academic_year_id' => $year->id,
            'opens_at' => now()->subDays(7)->startOfDay()->toDateTimeString(),
            'closes_at' => now()->addDays(60)->setTime(17, 0)->toDateTimeString(),
            'note' => 'Registration day is announced by phone after the office review. Bring the originals of every document you attach.',
            'grade_level_ids' => GradeLevel::active()->pluck('id')->all(),
            'agreement_texts' => null,
        ], $registrar);

        $grade = fn (string $code) => GradeLevel::where('code', $code)->value('id');
        $base = fn (array $over) => array_replace_recursive([
            'nationality' => 'Myanmar', 'gender' => 'Female', 'applicant_type' => 'new', 'last_school' => 'Demo Basic Education School No. 3',
            'checklist' => ['2.1', '2.2', '2.4', '2.5', '2.7', '2.8'], 'main_contact' => 'mother',
            'student_signature_name' => '', 'parent_signature_name' => '',
        ], $over);

        $submit = function (array $data) use ($period) {
            $data['student_signature_name'] = $data['student_signature_name'] ?: $data['student_name'];
            $data['parent_signature_name'] = $data['parent_signature_name'] ?: $data['contacts'][$data['main_contact']]['name'];
            app(ApplicationSubmissionService::class)->submit($period->fresh(['academicYear', 'gradeLevels']), $data, [], null);
        };

        $submit($base([
            'grade_level_id' => $grade('5'), 'student_name' => 'Naw Demo Htoo', 'student_name_my' => 'နော်ဒီမိုထူး', 'date_of_birth' => '2016-04-12',
            'contacts' => [
                'father' => ['name' => 'Saw Demo Htoo', 'relationship' => 'Father', 'occupation' => 'Teacher', 'address' => 'No. 1, Demo Street, Bahan', 'same_address_as_father' => false, 'phone' => '09 400 000 101', 'viber' => null, 'email' => null],
                'mother' => ['name' => 'Naw Demo Paw', 'relationship' => 'Mother', 'occupation' => 'Nurse', 'address' => 'No. 1, Demo Street, Bahan', 'same_address_as_father' => true, 'phone' => '09 400 000 102', 'viber' => null, 'email' => 'demo.paw@example.com'],
            ],
        ]));
        $submit($base([
            'grade_level_id' => $grade('KG1'), 'student_name' => 'Maung Demo Kyaw', 'student_name_my' => 'မောင်ဒီမိုကျော်', 'date_of_birth' => '2022-01-20', 'gender' => 'Male',
            'last_school' => 'None (first school)', 'checklist' => ['2.3', '2.4', '2.5', '2.7', '2.8'], 'main_contact' => 'father',
            'contacts' => [
                'father' => ['name' => 'U Demo Kyaw', 'relationship' => 'Father', 'occupation' => 'Engineer', 'address' => 'No. 7, Sample Road, Yankin', 'same_address_as_father' => false, 'phone' => '09 400 000 201', 'viber' => '09 400 000 202', 'email' => null],
            ],
        ]));
        // The same child sent twice: the Registrar sees "Possible duplicate".
        $submit($base([
            'grade_level_id' => $grade('5'), 'student_name' => 'Naw  Demo Htoo', 'student_name_my' => 'နော်ဒီမိုထူး', 'date_of_birth' => '2016-04-12',
            'contacts' => [
                'mother' => ['name' => 'Naw Demo Paw', 'relationship' => 'Mother', 'occupation' => 'Nurse', 'address' => 'No. 1, Demo Street, Bahan', 'same_address_as_father' => false, 'phone' => '09 400 000 102', 'viber' => null, 'email' => null],
            ],
        ]));
    }
}
