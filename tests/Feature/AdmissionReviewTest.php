<?php

namespace Tests\Feature;

use App\Exceptions\ActionRefused;
use App\Models\AdmissionApplication;
use App\Models\AdmissionApplicationDocument;
use App\Models\AdmissionPeriod;
use App\Models\AuditLog;
use App\Models\GradeLevel;
use App\Models\Guardian;
use App\Models\Student;
use App\Models\User;
use App\Services\Admissions\AdmissionPeriodService;
use App\Services\Admissions\ApplicationConversionService;
use App\Services\Admissions\ApplicationSubmissionService;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\BuildsResults;
use Tests\Feature\Concerns\MakesPortalAccounts;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * Online registration, R2: the office review (Start review, the Part V boxes, the Principal's
 * decision) and turning a granted application into a student. Invented names and data only.
 */
class AdmissionReviewTest extends TestCase
{
    use BuildsResults, MakesPortalAccounts, RefreshDatabase, SeedsCoreData;

    private User $registrar;

    private User $principal;

    private User $vp;

    private User $treasurer;

    private AdmissionPeriod $period;

    protected function setUp(): void
    {
        parent::setUp();
        \App\Models\SystemSetting::set(\App\Support\OnlineRegistration::SETTING, '1'); // PR C2: online registration is off by default
        Storage::fake(AdmissionApplicationDocument::DISK);
        Notification::fake();
        $this->seedRoles();
        $this->seedYearWithTerms();
        $this->registrar = $this->makeStaff('registrar', 'Registrar', 'registrar@test.local')->user;
        $this->principal = $this->makeStaff('principal', 'Principal', 'principal@test.local')->user;
        $this->vp = $this->makeStaff('vp_academic', 'VP_Academic', 'vp@test.local')->user;
        $this->treasurer = $this->makeStaff('treasurer', 'Treasurer', 'treasurer@test.local')->user;
        $this->period = app(AdmissionPeriodService::class)->create([
            'academic_year_id' => $this->year->id,
            'opens_at' => now()->subDay()->toDateTimeString(),
            'closes_at' => now()->addDays(30)->toDateTimeString(),
            'note' => null,
            'grade_level_ids' => GradeLevel::whereIn('code', ['3', '5'])->pluck('id')->all(),
            'agreement_texts' => null,
        ], $this->registrar);
    }

    private function apply(array $over = []): AdmissionApplication
    {
        $data = array_replace([
            'grade_level_id' => GradeLevel::where('code', '5')->value('id'),
            'student_name' => 'Invented Pupil', 'student_name_my' => 'စမ်းသပ်', 'date_of_birth' => '2016-05-01',
            'nationality' => 'Myanmar', 'ethnicity' => 'Sampletribe', 'gender' => 'Female', 'applicant_type' => 'new',
            'last_school' => 'Sample Primary School', 'last_attended_yas' => null, 'blood_type' => 'O', 'religion' => 'Samplefaith',
            'denomination' => 'Sampledenomination', 'baptism_date' => '2024-01-06', 'nrc_number' => '12/SAMPLE(N)123456',
            'checklist' => ['2.1', '2.8'], 'main_contact' => 'mother',
            'student_signature_name' => 'Invented Pupil', 'parent_signature_name' => 'Invented Mother',
            'contacts' => [
                'father' => ['name' => 'Invented Father', 'relationship' => 'Father', 'occupation' => 'Farmer', 'address' => 'No. 9, Sample Lane', 'same_address_as_father' => false, 'phone' => '09 400 111 222', 'viber' => null, 'email' => null],
                'mother' => ['name' => 'Invented Mother', 'relationship' => 'Mother', 'occupation' => 'Trader', 'address' => 'No. 9, Sample Lane', 'same_address_as_father' => true, 'phone' => '09 400 111 333', 'viber' => '09 400 111 334', 'email' => 'invented.mother@example.com'],
            ],
        ], $over);

        return app(ApplicationSubmissionService::class)->submit($this->period->fresh(['academicYear', 'gradeLevels']), $data, [], null);
    }

    private function url(AdmissionApplication $a, string $suffix = ''): string
    {
        return "/admissions/applications/{$a->id}{$suffix}";
    }

    /** Started, signed by the Registrar and granted by the Principal. */
    private function granted(AdmissionApplication $a): AdmissionApplication
    {
        $this->actingAs($this->registrar)->post($this->url($a, '/review'));
        $this->actingAs($this->registrar)->post($this->url($a, '/signoffs'), ['box' => 'registrar']);
        $this->actingAs($this->principal)->post($this->url($a, '/decision'), ['decision' => 'Granted']);

        return $a->fresh();
    }

    public function test_conversion_never_reissues_an_id_and_warns_about_an_unusual_form(): void
    {
        // C5: an ID kept after erasure is refused, whatever the spaces and capitals.
        $old = Student::create(['student_id_number' => 'C120', 'name' => 'Former Pupil', 'admission_date' => now()->subYears(3),
            'department_id' => $this->resultsDepartment->id, 'enrollment_status' => 'Enrolled']);
        app(\App\Services\RetentionService::class)->eraseStudent($old, 'Invented request', $this->registrar);
        $a = $this->granted($this->apply());

        $this->actingAs($this->registrar)->post($this->url($a, '/convert'), $this->convertPayload(['student_id_number' => ' c120 ']))
            ->assertSessionHas('warning', 'Student ID c120 was already issued. An ID is never given again, even after the student leaves or the record is erased.');
        $this->assertNull($a->fresh()->converted_student_id);

        // Another form than a letter and 3 digits is saved as written, with a note.
        $this->actingAs($this->registrar)->post($this->url($a, '/convert'), $this->convertPayload(['student_id_number' => 'yas-2027-0903']))->assertSessionHas('status');
        $this->assertStringContainsString("Student ID yas-2027-0903 isn't in the school's usual form", session('status'));
        $this->assertSame('yas-2027-0903', Student::find($a->fresh()->converted_student_id)->student_id_number);
        $this->assertSame($a->fresh()->converted_student_id, Student::where('student_id_number', 'YAS-2027-0903')->value('id'));
    }

    private function convertPayload(array $over = []): array
    {
        return array_replace_recursive([
            'mode' => 'new', 'student_id_number' => 'YAS-2027-0901', 'department_id' => $this->resultsDepartment->id,
            'section_id' => null, 'admission_date' => now()->toDateString(),
            'guardians' => ['father' => ['action' => 'new'], 'mother' => ['action' => 'new']],
        ], $over);
    }

    public function test_review_starts_only_with_the_button_and_viewing_changes_nothing(): void
    {
        $a = $this->apply();

        $this->actingAs($this->registrar)->get($this->url($a))->assertOk()->assertSee('data-start-review', false);
        $this->assertSame(AdmissionApplication::SUBMITTED, $a->fresh()->status);

        $this->actingAs($this->principal)->post($this->url($a, '/review'))->assertForbidden();
        $this->actingAs($this->registrar)->post($this->url($a, '/signoffs'), ['box' => 'registrar'])->assertSessionHas('warning');
        $this->assertSame(0, $a->signoffs()->count());

        $this->actingAs($this->registrar)->post($this->url($a, '/review'))->assertSessionHas('status');
        $this->assertSame(AdmissionApplication::UNDER_REVIEW, $a->fresh()->status);
        $this->assertDatabaseHas('admission_application_events', ['admission_application_id' => $a->id, 'from_status' => 'Submitted', 'to_status' => 'Under review', 'actor_role' => 'registrar']);
        $this->assertTrue(AuditLog::where('action', 'Started application review')->where('entity_id', $a->id)->exists());

        // The applicant's status page shows the new status.
        $this->post('/apply/status', ['reference' => $a->reference, 'date_of_birth' => '2016-05-01'])->assertSee('Under review');
    }

    public function test_each_box_is_signed_by_its_own_office_once(): void
    {
        $a = $this->apply();
        $this->actingAs($this->registrar)->post($this->url($a, '/review'));

        $this->actingAs($this->treasurer)->post($this->url($a, '/signoffs'), ['box' => 'treasurer', 'note' => 'No balance owed.'])->assertSessionHas('status');
        $this->actingAs($this->vp)->post($this->url($a, '/signoffs'), ['box' => 'vp_academic'])->assertSessionHas('status');
        $this->actingAs($this->vp)->post($this->url($a, '/signoffs'), ['box' => 'registrar'])->assertSessionHas('warning');
        $this->actingAs($this->treasurer)->post($this->url($a, '/signoffs'), ['box' => 'treasurer'])->assertSessionHas('warning', 'The Treasurer box is already signed.');

        // Chaplain & Disciplinary and Transportation: the Registrar on their behalf, with the paper signer's name (M7).
        $this->actingAs($this->registrar)->post($this->url($a, '/signoffs'), ['box' => 'chaplain'])->assertSessionHas('warning');
        $this->actingAs($this->registrar)->post($this->url($a, '/signoffs'), ['box' => 'chaplain', 'signed_for_name' => 'Pastor Sample'])->assertSessionHas('status');
        $this->actingAs($this->registrar)->post($this->url($a, '/signoffs'), ['box' => 'transportation', 'signed_for_name' => 'Driver Sample']);
        $this->actingAs($this->treasurer)->post($this->url($a, '/signoffs'), ['box' => 'chaplain', 'signed_for_name' => 'X'])->assertSessionHas('warning');

        $boxes = $a->signoffs()->get()->keyBy('box');
        $this->assertSame(['treasurer', 'vp_academic', 'chaplain', 'transportation'], $boxes->keys()->all());
        $this->assertSame('Pastor Sample', $boxes['chaplain']->signed_for_name);
        $this->assertSame($this->registrar->id, $boxes['chaplain']->signed_by);
        $this->assertNull($boxes['treasurer']->signed_for_name);
        $this->assertSame('No balance owed.', $boxes['treasurer']->note);
        $this->assertTrue(AuditLog::where('action', 'Signed application box on behalf')->where('entity_id', $a->id)->exists());

        $this->actingAs($this->registrar)->get($this->url($a))->assertSee('Pastor Sample')->assertSee('entered by');
    }

    public function test_the_principal_decides_after_the_registrar_and_gives_a_reason_to_withhold_or_deny(): void
    {
        $a = $this->apply();
        $this->actingAs($this->registrar)->post($this->url($a, '/review'));

        $this->actingAs($this->principal)->post($this->url($a, '/decision'), ['decision' => 'Granted'])
            ->assertSessionHas('warning', 'The Registrar signs the application before the Principal decides.');
        $this->actingAs($this->registrar)->post($this->url($a, '/decision'), ['decision' => 'Granted'])->assertForbidden();

        $this->actingAs($this->registrar)->post($this->url($a, '/signoffs'), ['box' => 'registrar']);
        $this->actingAs($this->principal)->post($this->url($a, '/decision'), ['decision' => 'Withheld'])->assertSessionHas('warning', 'Give a short reason for Withheld.');
        $this->actingAs($this->principal)->post($this->url($a, '/decision'), ['decision' => 'Denied', 'note' => ' '])->assertSessionHas('warning', 'Give a short reason for Denied.');

        $this->actingAs($this->principal)->post($this->url($a, '/decision'), ['decision' => 'Withheld', 'note' => 'Waiting for the report card.'])
            ->assertSessionHas('warning', fn ($w) => str_contains($w, 'Treasurer') && str_contains($w, 'Transportation'));
        $this->assertSame(AdmissionApplication::WITHHELD, $a->fresh()->status);
        $this->assertDatabaseHas('admission_application_events', ['admission_application_id' => $a->id, 'to_status' => 'Withheld', 'note' => 'Waiting for the report card.', 'actor_role' => 'principal']);

        // Withheld goes back to review; Granted is final.
        $this->actingAs($this->vp)->post($this->url($a, '/return'))->assertForbidden();
        $this->actingAs($this->registrar)->post($this->url($a, '/return'), ['note' => 'Report card arrived.'])->assertSessionHas('status');
        $this->assertSame(AdmissionApplication::UNDER_REVIEW, $a->fresh()->status);
        $this->actingAs($this->principal)->post($this->url($a, '/decision'), ['decision' => 'Granted'])->assertSessionHas('status');
        $this->assertSame(AdmissionApplication::GRANTED, $a->fresh()->status);
        $this->actingAs($this->principal)->post($this->url($a, '/decision'), ['decision' => 'Denied', 'note' => 'x'])->assertSessionHas('warning');
        $this->actingAs($this->registrar)->post($this->url($a, '/return'))->assertSessionHas('warning');
        $this->assertSame(AdmissionApplication::GRANTED, $a->fresh()->status);
    }

    public function test_the_treasurer_reads_applications_without_private_fields_documents_or_csv(): void
    {
        $a = $this->apply();
        $path = $a->id.'/church.pdf';
        Storage::disk(AdmissionApplicationDocument::DISK)->put($path, "%PDF-1.4\n");
        $church = AdmissionApplicationDocument::create(['admission_application_id' => $a->id, 'item_code' => '2.6', 'stored_path' => $path,
            'original_name' => 'church.pdf', 'mime' => 'application/pdf', 'size' => 9, 'uploaded_at' => now()]);

        $this->actingAs($this->treasurer)->get('/admissions/applications')->assertOk()->assertSee($a->reference)->assertDontSee('data-export', false);
        $this->actingAs($this->treasurer)->get($this->url($a))->assertOk()
            ->assertDontSee('Samplefaith')->assertDontSee('Sampletribe')->assertDontSee('SAMPLE(N)')->assertSee('data-sensitive-hidden', false)
            ->assertDontSee('data-start-review', false);
        $this->actingAs($this->treasurer)->get($this->url($a, "/documents/{$church->id}"))->assertForbidden();
        $this->actingAs($this->treasurer)->get("/admissions/applications/export/{$this->period->id}")->assertForbidden();
        $this->actingAs($this->treasurer)->post($this->url($a, '/review'))->assertForbidden();
        $this->actingAs($this->treasurer)->get($this->url($a, '/convert'))->assertForbidden();
        $this->assertSame(AdmissionApplication::SUBMITTED, $a->fresh()->status);
    }

    public function test_a_granted_application_becomes_a_student_with_new_guardians(): void
    {
        $this->useRealMail();
        // The father's e-mail already belongs to another account (a shared family address): no login for him.
        $this->makeAccount('guardian', 'shared.family@example.com');
        $a = $this->granted($this->apply(['contacts' => [
            'father' => ['name' => 'Invented Father', 'relationship' => 'Father', 'occupation' => 'Farmer', 'address' => 'No. 9, Sample Lane', 'same_address_as_father' => false, 'phone' => '09 400 111 222', 'viber' => null, 'email' => 'shared.family@example.com'],
            'mother' => ['name' => 'Invented Mother', 'relationship' => 'Mother', 'occupation' => 'Trader', 'address' => 'No. 9, Sample Lane', 'same_address_as_father' => true, 'phone' => '09 400 111 333', 'viber' => '09 400 111 334', 'email' => 'invented.mother@example.com'],
            'other' => ['name' => 'Invented Aunt', 'relationship' => 'Aunt', 'occupation' => null, 'address' => null, 'same_address_as_father' => false, 'phone' => '09 400 111 444', 'viber' => null, 'email' => null],
        ]]));
        $section = $this->levelSection('Grade 5 A', '5');

        $this->actingAs($this->registrar)->get($this->url($a, '/convert'))->assertOk()->assertSee('data-convert-form', false)->assertDontSee('data-returning-match', false);
        $this->actingAs($this->registrar)->post($this->url($a, '/convert'), $this->convertPayload(['section_id' => $section->id, 'guardians' => ['other' => ['action' => 'new']]]))
            ->assertRedirect()->assertSessionHas('status');

        $student = Student::where('student_id_number', 'YAS-2027-0901')->firstOrFail();
        $this->assertSame('Invented Pupil', $student->name);
        $this->assertSame('စမ်းသပ်', $student->name_my);
        $this->assertSame('Samplefaith', $student->religious_background);
        $this->assertSame('O', $student->blood_type);
        $this->assertSame('12/SAMPLE(N)123456', $student->nrc_number);
        $this->assertNotSame('12/SAMPLE(N)123456', DB::table('students')->where('id', $student->id)->value('nrc_number'));
        $this->assertSame('Enrolled', $student->enrollment_status);
        $this->assertDatabaseHas('enrollments', ['student_id' => $student->id, 'section_id' => $section->id, 'status' => 'Active']);

        $guardians = $student->guardians()->with('user')->get()->keyBy('name');
        $this->assertCount(3, $guardians);
        $mother = $guardians['Invented Mother'];
        $this->assertSame('Pending', $mother->user->status);
        $this->assertTrue($mother->user->hasRole('guardian'));
        $this->assertSame('Mother', $mother->relationship);
        $this->assertSame('09 400 111 334', $mother->viber);
        $this->assertTrue((bool) $mother->pivot->is_primary);
        Notification::assertSentTo($mother->user, ResetPassword::class);
        $this->assertNull($guardians['Invented Father']->user_id);
        $this->assertSame('Farmer', $guardians['Invented Father']->occupation);
        $this->assertNull($guardians['Invented Aunt']->user_id);
        $this->assertSame('Aunt', $guardians['Invented Aunt']->relationship);
        $this->assertFalse((bool) $guardians['Invented Father']->pivot->is_primary);

        $a->refresh();
        $this->assertSame($student->id, $a->converted_student_id);
        $this->assertNotNull($a->converted_at);
        $this->assertTrue(AuditLog::where('action', 'Created student from application')->where('entity_id', $student->id)->exists());

        // Read-only from now on; a second conversion is refused.
        $this->actingAs($this->registrar)->get($this->url($a))->assertSee('data-converted', false)->assertDontSee('data-convert-link', false);
        $this->actingAs($this->registrar)->post($this->url($a, '/convert'), $this->convertPayload(['student_id_number' => 'YAS-2027-0902', 'guardians' => ['other' => ['action' => 'new']]]))->assertSessionHas('warning');
        $this->assertSame(1, Student::where('name', 'Invented Pupil')->count());

        // A guardian without a login shows on the Registrar's pages and can be edited.
        $father = $guardians['Invented Father'];
        $this->actingAs($this->registrar)->get('/registrar/guardians')->assertOk()->assertSee('Invented Father')->assertSee('No login yet');
        $this->actingAs($this->registrar)->get("/registrar/guardians/{$father->id}")->assertOk()->assertSee('No login yet')->assertDontSee('name="email"', false);
        $this->actingAs($this->registrar)->put("/registrar/guardians/{$father->id}", ['name' => 'Invented Father', 'phone' => '09 400 111 999', 'viber' => '09 1', 'occupation' => 'Builder', 'address' => 'No. 10'])
            ->assertSessionHas('status');
        $this->assertSame('Builder', $father->fresh()->occupation);
        $this->actingAs($this->registrar)->get("/registrar/students/{$student->id}")->assertOk()->assertSee('Invented Father')->assertSee('•••');
    }

    public function test_an_existing_guardian_is_found_by_phone_or_email_and_shared_numbers_never_block(): void
    {
        $sibling = $this->makeStudent();
        $known = Guardian::create(['user_id' => $this->makeAccount('guardian', 'known.mother@example.com')->id, 'name' => 'Known Mother', 'relationship' => 'Mother', 'phone' => '+95 9 400 111 333']);
        $known->students()->attach($sibling->id, ['is_primary' => true]);
        // Someone else with the same phone (a shared family number).
        Guardian::create(['name' => 'Known Grandmother', 'relationship' => 'Grandmother', 'phone' => '0940 0111 333']);

        $a = $this->granted($this->apply());
        $this->actingAs($this->registrar)->get($this->url($a, '/convert'))->assertOk()->assertSee('Link Known.mother Person')->assertSee('Link Known Grandmother');

        $this->actingAs($this->registrar)->post($this->url($a, '/convert'), $this->convertPayload([
            'guardians' => ['mother' => ['action' => 'link', 'guardian_id' => $known->id]],
        ]))->assertRedirect()->assertSessionHas('status');

        $student = Student::where('student_id_number', 'YAS-2027-0901')->firstOrFail();
        $this->assertTrue($student->guardians()->whereKey($known->id)->wherePivot('is_primary', true)->exists());
        $this->assertSame(2, Guardian::where('name', 'like', 'Known%')->count());
        $this->assertSame(1, Guardian::where('name', 'Invented Father')->count());
        $this->assertSame(0, Guardian::where('name', 'Invented Mother')->count());
        $this->assertSame(2, $known->students()->count());

        // Linking a guardian that isn't one of the matches is refused.
        $b = $this->granted($this->apply(['student_name' => 'Second Pupil', 'date_of_birth' => '2017-01-01']));
        $stranger = Guardian::create(['name' => 'Unrelated Person', 'phone' => '09 999 999 999']);
        $this->actingAs($this->registrar)->post($this->url($b, '/convert'), $this->convertPayload([
            'student_id_number' => 'YAS-2027-0902', 'guardians' => ['mother' => ['action' => 'link', 'guardian_id' => $stranger->id]],
        ]))->assertSessionHas('warning');
        $this->assertFalse(Student::where('student_id_number', 'YAS-2027-0902')->exists());
    }

    public function test_a_returning_student_is_re_enrolled_on_the_same_record(): void
    {
        $old = Student::create(['student_id_number' => 'YAS-2019-0042', 'name' => 'Invented  pupil', 'date_of_birth' => '2016-05-01', 'gender' => 'Female',
            'nationality' => 'Thai', 'admission_date' => '2019-06-03', 'department_id' => $this->seedDepartment('Old Department')->id, 'enrollment_status' => 'Transferred']);
        Student::create(['student_id_number' => 'YAS-2019-0043', 'name' => 'Invented Pupil', 'date_of_birth' => '2016-05-02',
            'admission_date' => '2019-06-03', 'department_id' => $this->resultsDepartment->id, 'enrollment_status' => 'Graduated']);
        $a = $this->granted($this->apply(['applicant_type' => 'returning', 'last_attended_yas' => '2023-2024']));

        $this->actingAs($this->registrar)->get($this->url($a, '/convert'))->assertOk()->assertSee('data-returning-match', false)
            ->assertSee('Re-enrol Invented  pupil (YAS-2019-0042)')->assertDontSee('YAS-2019-0043');

        $this->actingAs($this->registrar)->post($this->url($a, '/convert'), $this->convertPayload(['mode' => 'reenrol', 'student_id' => $old->id, 'student_id_number' => null]))
            ->assertRedirect("/registrar/students/{$old->id}");

        $old->refresh();
        $this->assertSame('Enrolled', $old->enrollment_status);
        $this->assertSame('YAS-2019-0042', $old->student_id_number);
        $this->assertSame($this->resultsDepartment->id, $old->department_id);
        $this->assertSame('Thai', $old->nationality, 'Fields the record already has are kept.');
        $this->assertSame('စမ်းသပ်', $old->name_my, 'Empty fields are filled from the application.');
        $this->assertSame(2, Student::where('name', 'like', 'Invented%')->count(), 'No new record was created.');
        $this->assertSame($old->id, $a->fresh()->converted_student_id);
        $this->assertTrue(AuditLog::where('action', 'Re-enrolled student from application')->where('entity_id', $old->id)->exists());
    }

    public function test_a_returning_student_never_gets_a_second_class_in_the_same_year(): void
    {
        $old = Student::create(['student_id_number' => 'YAS-2019-0042', 'name' => 'Invented Pupil', 'date_of_birth' => '2016-05-01',
            'admission_date' => '2019-06-03', 'department_id' => $this->resultsDepartment->id, 'enrollment_status' => 'Transferred']);
        $a = $this->granted($this->apply(['applicant_type' => 'returning', 'last_attended_yas' => '2023-2024']));
        $class = fn (string $name) => \App\Models\Section::create(['academic_year_id' => $a->period->academic_year_id, 'department_id' => $this->resultsDepartment->id,
            'grade_level_id' => $a->grade_level_id, 'name' => $name, 'capacity' => 30]);
        [$held, $other] = [$class('Invented Held'), $class('Invented Other')];
        // A transfer leaves the class place as it was.
        \App\Models\Enrollment::create(['student_id' => $old->id, 'section_id' => $held->id, 'status' => 'Active']);
        $convert = fn ($section) => $this->actingAs($this->registrar)->post($this->url($a, '/convert'),
            $this->convertPayload(['mode' => 'reenrol', 'student_id' => $old->id, 'student_id_number' => null, 'section_id' => $section->id]));

        $convert($other)->assertSessionHas('warning', fn ($w) => str_contains($w, 'still has a place in Invented Held'));
        $this->assertSame(['Transferred', null], [$old->fresh()->enrollment_status, $a->fresh()->converted_at]);
        $convert($held)->assertRedirect("/registrar/students/{$old->id}");
        $this->assertSame($held->id, \App\Models\Enrollment::where('student_id', $old->id)->where('status', 'Active')->sole()->section_id);
    }

    public function test_a_student_graduated_by_a_promotion_batch_isnt_re_enrolled_in_the_same_year(): void
    {
        $old = Student::create(['student_id_number' => 'YAS-2019-0042', 'name' => 'Invented Pupil', 'date_of_birth' => '2016-05-01',
            'admission_date' => '2019-06-03', 'department_id' => $this->resultsDepartment->id, 'enrollment_status' => 'Graduated']);
        $a = $this->granted($this->apply(['applicant_type' => 'returning', 'last_attended_yas' => '2023-2024']));
        $class = \App\Models\Section::create(['academic_year_id' => $a->period->academic_year_id, 'department_id' => $this->resultsDepartment->id,
            'grade_level_id' => $a->grade_level_id, 'name' => 'Invented Class', 'capacity' => 30]);
        $place = \App\Models\Enrollment::create(['student_id' => $old->id, 'section_id' => $class->id, 'status' => 'Completed']); // what an approved batch leaves

        $this->actingAs($this->registrar)->post($this->url($a, '/convert'), $this->convertPayload(['mode' => 'reenrol', 'student_id' => $old->id, 'student_id_number' => null, 'section_id' => $class->id]))
            ->assertSessionHas('warning', fn ($w) => str_contains($w, 'graduated from Invented Class in') && str_contains($w, "can't be enrolled again in that school year"));
        $this->assertSame(['Graduated', 'Completed', null], [$old->fresh()->enrollment_status, $place->fresh()->status, $a->fresh()->converted_at]);
    }

    public function test_an_application_never_gives_a_second_active_place(): void
    {
        // Marked as left before last school days were recorded: this year's place is still active. The application is for next year.
        $old = Student::create(['student_id_number' => 'YAS-2019-0042', 'name' => 'Invented Pupil', 'date_of_birth' => '2016-05-01',
            'admission_date' => '2019-06-03', 'department_id' => $this->resultsDepartment->id, 'enrollment_status' => 'Transferred']);
        $a = $this->granted($this->apply(['applicant_type' => 'returning', 'last_attended_yas' => '2023-2024']));
        $class = fn (int $year, string $name) => \App\Models\Section::create(['academic_year_id' => $year, 'department_id' => $this->resultsDepartment->id,
            'grade_level_id' => $a->grade_level_id, 'name' => $name, 'capacity' => 30]);
        $active = \App\Models\AcademicYear::where('is_active', true)->sole();
        $later = \App\Models\AcademicYear::create(['year_label' => '2099-2100', 'is_active' => false, 'starts_on' => '2099-06-01', 'ends_on' => '2100-03-31']);
        $a->period->update(['academic_year_id' => $later->id]);
        $place = \App\Models\Enrollment::create(['student_id' => $old->id, 'section_id' => $class($active->id, 'This Class')->id, 'status' => 'Active']);
        $target = $class($later->id, 'Next Class');
        $convert = fn (?int $section) => $this->actingAs($this->registrar)->post($this->url($a, '/convert'),
            $this->convertPayload(['mode' => 'reenrol', 'student_id' => $old->id, 'student_id_number' => null, 'section_id' => $section]));

        foreach ([$target->id, null] as $section) { // with a class, and without one
            $convert($section)->assertSessionHas('warning', fn ($w) => str_contains($w, "still has a place in This Class ({$active->year_label}). Record the last school day on the student's page first."));
            $this->assertSame(['Transferred', [$place->id], null], [$old->fresh()->enrollment_status, $old->enrollments()->pluck('id')->all(), $a->fresh()->converted_at]);
        }

        // What the message says to do works.
        $this->actingAs($this->registrar)->post("/registrar/students/{$old->id}/last-day", ['last_day' => today()->toDateString()])->assertSessionHasNoErrors()->assertSessionHas('status');
        $convert($target->id)->assertSessionHasNoErrors()->assertSessionMissing('warning');
        $this->assertSame('Enrolled', $old->fresh()->enrollment_status);
        $this->assertSame(['Left', 'Active'], $old->enrollments()->orderBy('id')->pluck('status')->all());
    }

    public function test_the_class_chosen_must_be_in_use_and_have_a_seat(): void
    {
        $a = $this->granted($this->apply());
        $class = fn (string $name, array $more = []) => \App\Models\Section::create($more + ['academic_year_id' => $a->period->academic_year_id, 'department_id' => $this->resultsDepartment->id,
            'grade_level_id' => $a->grade_level_id, 'name' => $name, 'capacity' => 1]);
        [$full, $archived, $free] = [$class('Full Class'), $class('Old Class', ['archived_at' => now()]), $class('Free Class')];
        $sitting = Student::create(['student_id_number' => 'YAS-2020-0001', 'name' => 'Sitting Pupil', 'admission_date' => '2020-06-01', 'department_id' => $this->resultsDepartment->id, 'enrollment_status' => 'Enrolled']);
        \App\Models\Enrollment::create(['student_id' => $sitting->id, 'section_id' => $full->id, 'status' => 'Active']);
        $before = [Student::count(), \App\Models\Guardian::count(), User::count(), \App\Models\Enrollment::count()];
        $this->actingAs($this->registrar)->get($this->url($a, '/convert'))->assertOk()->assertSee('Full Class (full, 1 of 1 seats taken)')->assertSee('Free Class (0 of 1 seats taken)')->assertDontSee('Old Class');

        $this->actingAs($this->registrar)->post($this->url($a, '/convert'), $this->convertPayload(['section_id' => $full->id]))
            ->assertSessionHas('warning', 'Full Class has no open seat (1 of 1 taken). Choose another class or none, or raise its seats on Classes first. Nothing was saved.');
        $this->actingAs($this->registrar)->post($this->url($a, '/convert'), $this->convertPayload(['section_id' => $archived->id]))
            ->assertSessionHas('warning', 'Old Class is archived. Choose another class, or none. Nothing was saved.');
        $this->assertSame($before, [Student::count(), \App\Models\Guardian::count(), User::count(), \App\Models\Enrollment::count()]);
        $this->assertNull($a->fresh()->converted_at);

        $this->actingAs($this->registrar)->post($this->url($a, '/convert'), $this->convertPayload(['section_id' => $free->id]))->assertSessionHas('status');
        $this->assertSame($free->id, \App\Models\Enrollment::where('student_id', $a->fresh()->converted_student_id)->sole()->section_id);
    }

    /** A returning student who still holds the place takes no new seat, also in a full class. */
    public function test_a_returning_student_keeps_their_own_seat_in_a_full_class(): void
    {
        $old = Student::create(['student_id_number' => 'YAS-2019-0042', 'name' => 'Invented Pupil', 'date_of_birth' => '2016-05-01',
            'admission_date' => '2019-06-03', 'department_id' => $this->resultsDepartment->id, 'enrollment_status' => 'Transferred']);
        $a = $this->granted($this->apply(['applicant_type' => 'returning', 'last_attended_yas' => '2023-2024']));
        $class = \App\Models\Section::create(['academic_year_id' => $a->period->academic_year_id, 'department_id' => $this->resultsDepartment->id, 'grade_level_id' => $a->grade_level_id, 'name' => 'Own Class', 'capacity' => 1]);
        \App\Models\Enrollment::create(['student_id' => $old->id, 'section_id' => $class->id, 'status' => 'Active']);
        $this->actingAs($this->registrar)->post($this->url($a, '/convert'), $this->convertPayload(['mode' => 'reenrol', 'student_id' => $old->id, 'student_id_number' => null, 'section_id' => $class->id]))
            ->assertRedirect("/registrar/students/{$old->id}");
        $this->assertSame(1, \App\Models\Enrollment::where('student_id', $old->id)->where('status', 'Active')->count());
    }

    /** Both clicks pass the page before either is saved. Without a class, only the application's lock stops the second. */
    public function test_a_double_click_adds_the_student_and_the_parents_once(): void
    {
        $old = Student::create(['student_id_number' => 'YAS-2019-0042', 'name' => 'Invented Pupil', 'date_of_birth' => '2016-05-01',
            'admission_date' => '2019-06-03', 'department_id' => $this->resultsDepartment->id, 'enrollment_status' => 'Transferred']);
        foreach (['reenrol', 'new'] as $mode) {
            $a = $this->granted($this->apply($mode === 'new' ? ['student_name' => 'Second Pupil'] : ['applicant_type' => 'returning', 'last_attended_yas' => '2023-2024']));
            $payload = $this->convertPayload($mode === 'new' ? ['student_id_number' => 'YAS-2027-0911'] : ['mode' => 'reenrol', 'student_id' => $old->id, 'student_id_number' => null]);
            [$guardians, $audits] = [\App\Models\Guardian::count(), AuditLog::where('action', 'like', '%student from application')->count()];
            $queries = [];
            $once = true;
            AdmissionApplication::retrieved(function (AdmissionApplication $loaded) use (&$once, $a, $payload, $mode) {
                if ($once && $loaded->id === $a->id) {
                    $once = false;
                    // The other click, which may even carry another new ID.
                    app(ApplicationConversionService::class)->convert(AdmissionApplication::find($a->id), ['student_id_number' => $mode === 'new' ? 'YAS-2027-0912' : null] + $payload, $this->registrar);
                }
            });
            \Illuminate\Support\Facades\DB::listen(function ($q) use (&$queries) {
                $queries[] = $q->sql;
            });
            $this->actingAs($this->registrar)->post($this->url($a, '/convert'), $payload)->assertSessionHas('warning', 'This application is already a student record.');
            $this->assertFalse($once);
            $this->assertSame([2, 1], [\App\Models\Guardian::count() - $guardians, AuditLog::where('action', 'like', '%student from application')->count() - $audits], $mode);
            $student = Student::find($a->fresh()->converted_student_id);
            $this->assertSame(2, $student->guardians()->count());
            $this->assertSame(1, $student->guardians()->wherePivot('is_primary', true)->count());
            $this->assertNotEmpty(array_filter($queries, fn ($sql) => str_contains($sql, 'from `admission_applications`') && str_ends_with($sql, 'for update')));
        }
        $this->assertSame(0, Student::where('student_id_number', 'YAS-2027-0911')->count());
    }

    public function test_a_finished_class_isnt_opened_again_from_an_application(): void
    {
        // Promoted, then marked as left: the class of this year is finished, the planned place given up.
        $old = Student::create(['student_id_number' => 'YAS-2019-0042', 'name' => 'Invented Pupil', 'date_of_birth' => '2016-05-01',
            'admission_date' => '2019-06-03', 'department_id' => $this->resultsDepartment->id, 'enrollment_status' => 'Transferred']);
        $a = $this->granted($this->apply(['applicant_type' => 'returning', 'last_attended_yas' => '2023-2024']));
        $class = \App\Models\Section::create(['academic_year_id' => $a->period->academic_year_id, 'department_id' => $this->resultsDepartment->id,
            'grade_level_id' => $a->grade_level_id, 'name' => 'Invented Class', 'capacity' => 30]);
        $place = \App\Models\Enrollment::create(['student_id' => $old->id, 'section_id' => $class->id, 'status' => 'Completed']);

        $this->actingAs($this->registrar)->post($this->url($a, '/convert'), $this->convertPayload(['mode' => 'reenrol', 'student_id' => $old->id, 'student_id_number' => null, 'section_id' => $class->id]))
            ->assertSessionHas('warning', fn ($w) => str_contains($w, 'the student finished Invented Class in') && str_contains($w, "a finished class isn't opened again"));
        $this->assertSame(['Transferred', 'Completed', null], [$old->fresh()->enrollment_status, $place->fresh()->status, $a->fresh()->converted_at]);
    }

    public function test_agreement_wording_shows_only_bold_and_everything_else_as_plain_text(): void
    {
        $texts = $this->period->agreement_texts;
        $texts['student'][0]['en'] = 'I agree. **Read this.** <script>alert(1)</script> <b>not bold</b>';
        $texts['parent']['my'] = '<img src=x onerror=alert(1)> **မြန်မာ**';
        $this->period->update(['agreement_texts' => $texts]);

        $page = $this->get('/apply')->assertOk();
        $page->assertSee('<strong>Read this.</strong>', false)->assertSee('<strong>မြန်မာ</strong>', false);
        $page->assertDontSee('<script>alert(1)</script>', false)->assertDontSee('<b>not bold</b>', false)->assertDontSee('<img src=x', false);
        $page->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)->assertSee('&lt;b&gt;not bold&lt;/b&gt;', false)->assertSee('&lt;img src=x onerror=alert(1)&gt;', false);

        // The form's default wording carries the school's Myanmar text, with Part IV's bold sentences.
        $default = \App\Support\Admissions\ApplicationForm::defaultAgreementTexts();
        $this->assertCount(10, array_filter(array_column($default['student'], 'my')));
        $this->assertStringContainsString('**ထို့ကြောင့်', $default['parent']['my']);
        $this->assertStringContainsString('**Therefore, I understand', $default['parent']['en']);
    }

    public function test_student_edit_and_import_take_the_new_fields(): void
    {
        $student = $this->makeStudent();
        $student->update(['nrc_number' => '9/SAMPLE(N)000111']);
        $base = ['name' => $student->name, 'department_id' => $student->department_id, 'name_my' => 'အမည်', 'nationality' => 'Myanmar',
            'last_school' => 'Sample School', 'ethnicity' => 'Sampletribe', 'blood_type' => 'AB', 'religious_background' => 'Samplefaith',
            'denomination' => 'Sampledenomination', 'baptism_date' => '2020-02-02', 'nrc_number' => ''];

        $this->actingAs($this->registrar)->get("/registrar/students/{$student->id}/edit")->assertOk()->assertSee('Saved: ', false)->assertDontSee('9/SAMPLE(N)000111');
        $this->actingAs($this->registrar)->put("/registrar/students/{$student->id}", $base)->assertRedirect();
        $student->refresh();
        $this->assertSame('AB', $student->blood_type);
        $this->assertSame('9/SAMPLE(N)000111', $student->nrc_number, 'An empty NRC box keeps the saved number.');
        $this->actingAs($this->registrar)->put("/registrar/students/{$student->id}", $base + ['clear_nrc' => '1']);
        $this->assertNull($student->fresh()->nrc_number);
        $this->actingAs($this->registrar)->put("/registrar/students/{$student->id}", ['blood_type' => 'Z'] + $base)->assertSessionHasErrors('blood_type');

        $csv = implode(',', \App\Http\Controllers\Registrar\StudentImportController::COLUMNS)."\n"
            .'YAS-2027-0950,Imported Pupil,'.$this->resultsDepartment->name.',,2015-01-01,Male,,2027-06-01,Imported Father,,Father,09 400 222 111,'
            ."ပုံစံ,Myanmar,Sampletribe,Sample School,B,,2023-03-03,,Mechanic,09 400 222 112,\"No. 2, Sample Road\"\n";
        $file = \Illuminate\Http\UploadedFile::fake()->createWithContent('students.csv', $csv);
        $this->actingAs($this->registrar)->post('/registrar/students/import', ['file' => $file])->assertRedirect();

        $imported = Student::where('student_id_number', 'YAS-2027-0950')->firstOrFail();
        $this->assertSame('ပုံစံ', $imported->name_my);
        $this->assertSame('B', $imported->blood_type);
        $this->assertSame('2023-03-03', $imported->baptism_date->toDateString());
        $guardian = $imported->guardians()->first();
        $this->assertSame('Imported Father', $guardian->name);
        $this->assertNull($guardian->user_id);
        $this->assertSame('Mechanic', $guardian->occupation);
        $this->assertSame('No. 2, Sample Road', $guardian->address);
    }

    public function test_rolling_back_the_guardian_migration_is_refused_while_a_guardian_has_no_login(): void
    {
        Guardian::create(['name' => 'No Login Yet', 'phone' => '09 400 000 000']);
        $migration = require database_path('migrations/2027_02_10_090100_add_registration_fields_to_students_and_guardians.php');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage("1 guardian(s) have no login yet, so user_id can't be made required again.");
        $migration->down();
    }

    public function test_the_service_refuses_a_conversion_that_is_not_granted(): void
    {
        $a = $this->apply();
        $this->expectException(ActionRefused::class);
        app(\App\Services\Admissions\ApplicationConversionService::class)->convert($a, $this->convertPayload(), $this->registrar);
    }
}
