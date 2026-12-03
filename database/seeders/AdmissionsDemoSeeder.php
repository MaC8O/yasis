<?php

namespace Database\Seeders;

use App\Models\AcademicYear;
use App\Models\AdmissionApplication;
use App\Models\AdmissionPeriod;
use App\Models\Department;
use App\Models\GradeLevel;
use App\Models\Student;
use App\Models\User;
use App\Services\Admissions\AdmissionPeriodService;
use App\Services\Admissions\AdmissionReviewService;
use App\Services\Admissions\ApplicationSubmissionService;
use Illuminate\Database\Seeder;

/**
 * Online registration demo: an open period for the active school year (its Myanmar wording from
 * the form's defaults, sdp_doc/YASIS_Agreement_Texts_MY.md) and applications with invented names:
 *
 * - R1: three Submitted, two of them a possible duplicate (same child's name and date of birth);
 * - R2: one Under review with some boxes signed, one Withheld, one Granted whose mother's phone
 *   matches the demo guardian (link existing), and one Granted returning student matching a
 *   seeded Transferred record by name and date of birth (re-enrol).
 *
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

            return app(ApplicationSubmissionService::class)->submit($period->fresh(['academicYear', 'gradeLevels']), $data, [], null);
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

        $this->reviewStages($submit, $base, $grade, $registrar);
    }

    private function reviewStages(callable $submit, callable $base, callable $grade, User $registrar): void
    {
        $review = app(AdmissionReviewService::class);
        $treasurer = User::where('email', 'treasurer@yasis.edu')->firstOrFail();
        $principal = User::where('email', 'principal@yasis.edu')->firstOrFail();
        $granted = function (AdmissionApplication $a) use ($review, $registrar, $principal) {
            $review->startReview($a, $registrar);
            $review->signOff($a, 'registrar', $registrar, null, null);
            $review->decide($a->fresh(), AdmissionApplication::GRANTED, null, $principal);
        };

        // Under review: the Treasurer and the Chaplain (entered by the Registrar) have signed.
        $a = $submit($base([
            'grade_level_id' => $grade('7'), 'student_name' => 'Ma Demo Su', 'student_name_my' => 'မဒီမိုစု', 'date_of_birth' => '2013-09-05',
            'contacts' => ['mother' => ['name' => 'Daw Demo Nwe', 'relationship' => 'Mother', 'occupation' => 'Shopkeeper', 'address' => 'No. 3, Demo Lane, Kamayut', 'same_address_as_father' => false, 'phone' => '09 400 000 301', 'viber' => null, 'email' => null]],
        ]));
        $review->startReview($a, $registrar);
        $review->signOff($a, 'treasurer', $treasurer, null, 'No balance owed.');
        $review->signOff($a, 'chaplain', $registrar, 'Pastor Demo Thein', null);

        // Withheld, with the Principal's reason.
        $a = $submit($base([
            'grade_level_id' => $grade('10'), 'student_name' => 'Saw Demo Lwin', 'student_name_my' => 'စောဒီမိုလွင်', 'date_of_birth' => '2010-02-17', 'gender' => 'Male', 'main_contact' => 'father',
            'contacts' => ['father' => ['name' => 'Saw Demo Aung', 'relationship' => 'Father', 'occupation' => 'Driver', 'address' => 'No. 9, Demo Road, Insein', 'same_address_as_father' => false, 'phone' => '09 400 000 401', 'viber' => null, 'email' => null]],
        ]));
        $review->startReview($a, $registrar);
        $review->signOff($a, 'registrar', $registrar, null, null);
        $review->decide($a->fresh(), AdmissionApplication::WITHHELD, 'Waiting for the Grade 9 report card.', $principal);

        // Granted: the mother's phone matches the demo guardian (Daw Hla Myint), so the Registrar can link her.
        $granted($submit($base([
            'grade_level_id' => $grade('3'), 'student_name' => 'Maung Demo Zaw', 'student_name_my' => 'မောင်ဒီမိုဇော်', 'date_of_birth' => '2018-06-30', 'gender' => 'Male',
            'contacts' => ['mother' => ['name' => 'Daw Hla Myint', 'relationship' => 'Mother', 'occupation' => 'Accountant', 'address' => 'No. 5, Demo Street, Sanchaung', 'same_address_as_father' => false, 'phone' => '+95 900 111 222', 'viber' => null, 'email' => null]],
        ])));

        // Granted: a former student coming back. Her old record (Transferred) has the same name and date of birth.
        $old = Student::firstOrCreate(['student_id_number' => 'YAS-2019-0042'], [
            'name' => 'Ma Demo Thida', 'date_of_birth' => '2012-08-03', 'gender' => 'Female', 'admission_date' => '2019-06-03',
            'department_id' => Department::where('name', 'Middle School')->value('id'), 'enrollment_status' => 'Transferred',
        ]);
        $granted($submit($base([
            'grade_level_id' => $grade('8'), 'student_name' => 'Ma Demo Thida', 'student_name_my' => 'မဒီမိုသီတာ', 'date_of_birth' => $old->date_of_birth->toDateString(),
            'applicant_type' => 'returning', 'last_school' => 'Demo High School, Mandalay', 'last_attended_yas' => '2023-2024', 'main_contact' => 'father',
            'contacts' => ['father' => ['name' => 'U Demo Thein', 'relationship' => 'Father', 'occupation' => 'Pharmacist', 'address' => 'No. 11, Demo Road, Hlaing', 'same_address_as_father' => false, 'phone' => '09 400 000 501', 'viber' => null, 'email' => 'demo.thein@example.com']],
        ])));
    }
}
