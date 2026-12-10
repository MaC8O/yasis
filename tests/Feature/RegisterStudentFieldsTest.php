<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Guardian;
use App\Models\Student;
use App\Models\User;
use App\Services\StudentList\StudentListImport;
use App\Support\StudentForm;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\MakesPortalAccounts;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * Register Student and Edit Student ask for what the school's student list import (#91) holds,
 * with the import's checks, refusing what the import only warns about. Parents are saved as the
 * import saves them, as records without a sign-in unless one is asked for. Invented names and
 * numbers only.
 */
class RegisterStudentFieldsTest extends TestCase
{
    use MakesPortalAccounts, RefreshDatabase, SeedsCoreData;

    private User $registrar;

    private int $departmentId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->registrar = $this->makeStaff('registrar', 'Registrar', 'registrar@test.local')->user;
        $this->departmentId = $this->seedDepartment('Invented School')->id;
    }

    private function form(array $overrides = []): array
    {
        return array_replace_recursive([
            'student_id_number' => 'A101', 'name' => 'Invented Pupil', 'admission_number' => '2026/17',
            'admission_date' => '2026-06-04', 'date_of_birth' => '2015-03-02', 'gender' => 'Female',
            'nationality' => 'Myanmar', 'ethnicity' => 'Karen', 'last_school' => 'Invented Primary', 'blood_type' => 'O',
            'religious_background' => 'Christian', 'denomination' => 'Seventh-day Adventist', 'church' => 'YCC',
            'baptism_date' => '2024-05-01', 'department_id' => $this->departmentId, 'guardian_mode' => 'parents',
            'father' => ['name' => 'U Invented Father', 'occupation' => 'Engineer', 'phone' => '09 400 111 222', 'viber' => '1'],
            'mother' => ['name' => 'Daw Invented Mother', 'occupation' => 'Teacher', 'phone' => '+95 9 400 333 444', 'viber' => '0'],
            'address' => '1 Invented Road, Yangon', 'contact_email' => 'Family@Example.test',
            'other_phones' => [['number' => '09 400 555 666', 'viber' => '1'], ['number' => '09400777888', 'viber' => '0']],
        ], $overrides);
    }

    private function register(array $data)
    {
        return $this->actingAs($this->registrar)->post('/registrar/students', $data);
    }

    public function test_both_forms_ask_for_every_field_the_import_fills(): void
    {
        $this->assertSame([], array_diff(array_keys(StudentListImport::FIELDS), array_keys(StudentForm::studentRules())),
            'Every student field the import fills is on Register Student and Edit Student.');

        $create = $this->actingAs($this->registrar)->get('/registrar/students/create')->assertOk();
        $student = Student::create(['student_id_number' => 'A100', 'name' => 'Old Pupil', 'admission_date' => '2025-06-01',
            'department_id' => $this->departmentId, 'enrollment_status' => 'Enrolled']);
        $edit = $this->get("/registrar/students/{$student->id}/edit")->assertOk();
        $names = array_merge(array_keys(StudentListImport::FIELDS), ['father[name]', 'father[occupation]', 'father[phone]', 'father[viber]',
            'mother[name]', 'mother[occupation]', 'mother[phone]', 'mother[viber]', 'address', 'contact_email']);
        foreach ($names as $name) {
            $create->assertSee('name="'.$name.'"', false);
            $edit->assertSee('name="'.$name.'"', false);
        }
        $create->assertSee('data-other-phones', false)->assertSee('data-sign-in', false);
        $edit->assertSee('data-other-phones', false)->assertDontSee('data-sign-in', false);
    }

    public function test_the_parents_are_saved_as_the_import_saves_them_without_a_sign_in(): void
    {
        $this->register($this->form())->assertRedirect('/registrar/students')->assertSessionHasNoErrors();

        $student = Student::where('student_id_number', 'A101')->firstOrFail();
        $this->assertSame('2026/17', $student->admission_number);
        $this->assertSame('YCC', $student->church);
        $this->assertSame('Female', $student->gender);
        $this->assertSame('O', $student->blood_type);

        $father = $student->guardians()->where('relationship', 'Father')->firstOrFail();
        $mother = $student->guardians()->where('relationship', 'Mother')->firstOrFail();
        $this->assertTrue((bool) $father->pivot->is_primary);
        $this->assertFalse((bool) $mother->pivot->is_primary);
        $this->assertSame(['U Invented Father', 'Engineer', '09400111222', '09400111222'], [$father->name, $father->occupation, $father->phone, $father->viber]);
        $this->assertSame(['Daw Invented Mother', 'Teacher', '09400333444', null], [$mother->name, $mother->occupation, $mother->phone, $mother->viber]);
        // The contact e-mail and the other numbers on the primary contact, the address on both.
        $this->assertSame('family@example.test', $father->contact_email);
        $this->assertSame('09400555666 (V), 09400777888', $father->other_phones);
        $this->assertNull($mother->contact_email);
        $this->assertNull($mother->other_phones);
        $this->assertSame('1 Invented Road, Yangon', $mother->address);
        // Records only, and entered by hand, so nothing to check.
        $this->assertNull($father->user_id);
        $this->assertNull($mother->user_id);
        $this->assertFalse($father->contact_to_check || $mother->contact_to_check);

        $log = AuditLog::where('action', 'Registered student')->where('entity_id', $student->id)->firstOrFail();
        $this->assertSame(2, $log->details['parents']);
    }

    public function test_a_phone_that_is_not_a_phone_is_refused_and_nothing_is_saved(): void
    {
        $this->register($this->form(['father' => ['phone' => '09-12']]))->assertSessionHasErrors('father.phone');
        $this->register($this->form(['mother' => ['phone' => 'call the office']]))->assertSessionHasErrors('mother.phone');
        $this->register(['other_phones' => [['number' => '09400555666'], ['number' => '12345']]] + $this->form())->assertSessionHasErrors('other_phones.1.number');

        $this->assertSame(0, Student::count());
        $this->assertSame(0, Guardian::count());
    }

    public function test_what_the_import_only_warns_about_is_refused_on_the_form(): void
    {
        $this->register($this->form(['gender' => 'M']))->assertSessionHasErrors('gender');
        $this->register($this->form(['blood_type' => 'AB+']))->assertSessionHasErrors('blood_type');
        $this->register($this->form(['contact_email' => 'not-an-address']))->assertSessionHasErrors('contact_email');
        $this->register($this->form(['date_of_birth' => '1850-01-01']))->assertSessionHasErrors('date_of_birth');
        $this->register($this->form(['admission_date' => now()->addYears(3)->toDateString()]))->assertSessionHasErrors('admission_date');
        $this->register($this->form(['admission_number' => str_repeat('9', 21)]))->assertSessionHasErrors('admission_number');
        // Contact details with no parent to go on (the import drops them with a warning).
        $this->register($this->form(['father' => ['name' => '', 'occupation' => '', 'phone' => ''], 'mother' => ['name' => '', 'occupation' => '', 'phone' => '']]))
            ->assertSessionHasErrors('father.name');
        // An occupation without a name.
        $this->register($this->form(['mother' => ['name' => '']]))->assertSessionHasErrors('mother.name');

        $this->assertSame(0, Student::count());
    }

    public function test_one_parent_can_be_given_a_sign_in_with_a_reset_code(): void
    {
        $this->register($this->form(['login_for' => 'mother', 'login_phone' => '09 400 999 000']))
            ->assertOk()->assertSee('Invented Mother')->assertHeader('Cache-Control', 'max-age=0, no-store, private');

        $student = Student::where('student_id_number', 'A101')->firstOrFail();
        $mother = $student->guardians()->where('relationship', 'Mother')->firstOrFail();
        $father = $student->guardians()->where('relationship', 'Father')->firstOrFail();
        $this->assertNotNull($mother->user_id);
        $this->assertSame('09400999000', $mother->user->login_phone);
        $this->assertTrue($mother->user->hasRole('guardian'));
        $this->assertNull($father->user_id);
        $this->assertTrue(AuditLog::where('action', 'Enabled guardian login')->where('entity_id', $mother->id)->exists());
    }

    public function test_a_sign_in_needs_its_parent_and_a_way_to_sign_in_and_a_refused_sign_in_saves_nothing(): void
    {
        $this->register($this->form(['login_for' => 'father']))->assertSessionHasErrors('login_phone');
        $this->register($this->form(['login_for' => 'mother', 'login_phone' => '09400999000', 'mother' => ['name' => '', 'occupation' => '', 'phone' => '']]))
            ->assertSessionHasErrors('login_for');

        // An e-mail already used by another account is refused inside the save: nothing stays.
        $this->makeAccount('teacher', 'taken@test.local');
        $this->register($this->form(['login_for' => 'father', 'login_email' => 'taken@test.local']))->assertSessionHasErrors('login_email');
        $this->assertSame(0, Student::count());
        $this->assertSame(0, Guardian::count());
    }

    public function test_link_later_and_an_existing_guardian_still_work(): void
    {
        $this->register($this->form(['guardian_mode' => 'none', 'father' => ['phone' => 'ignored when not sent']]))->assertSessionHasNoErrors();
        $this->assertSame(0, Guardian::count());

        $sibling = Guardian::create(['name' => 'U Shared Parent', 'relationship' => 'Father']);
        $this->register($this->form(['student_id_number' => 'A102', 'guardian_mode' => 'existing', 'guardian_id' => $sibling->id]))->assertSessionHasNoErrors();
        $this->assertTrue(Student::where('student_id_number', 'A102')->firstOrFail()->guardians->contains($sibling));
        $this->assertSame(1, Guardian::count());
    }

    public function test_edit_student_changes_the_parents_and_adds_a_missing_one(): void
    {
        $this->register($this->form(['mother' => ['name' => '', 'occupation' => '', 'phone' => '']]))->assertSessionHasNoErrors();
        $student = Student::where('student_id_number', 'A101')->firstOrFail();
        $father = $student->guardians()->where('relationship', 'Father')->firstOrFail();

        $edit = $this->form(['admission_number' => '2026/18', 'church' => 'Invented Church', 'father' => ['occupation' => 'Doctor', 'viber' => '0'],
            'mother' => ['name' => 'Daw New Mother', 'occupation' => 'Nurse', 'phone' => '09400121212', 'viber' => '1'],
            'parents_form' => '1']);
        $edit['other_phones'] = [['number' => '09400131313', 'viber' => '1']];
        unset($edit['student_id_number'], $edit['guardian_mode']);
        $this->put("/registrar/students/{$student->id}", $edit)->assertRedirect()->assertSessionHasNoErrors();

        $student->refresh();
        $this->assertSame(['2026/18', 'Invented Church'], [$student->admission_number, $student->church]);
        $father->refresh();
        $this->assertSame(['Doctor', null, '09400131313 (V)'], [$father->occupation, $father->viber, $father->other_phones]);
        $mother = $student->guardians()->where('relationship', 'Mother')->firstOrFail();
        $this->assertSame(['Daw New Mother', '09400121212', '09400121212'], [$mother->name, $mother->phone, $mother->viber]);
        $this->assertFalse((bool) $mother->pivot->is_primary);
        $this->assertTrue(AuditLog::where('action', 'Updated guardian contact')->where('entity_id', $father->id)->exists());
        $this->assertTrue(AuditLog::where('action', 'Added parent')->where('entity_id', $mother->id)->exists());

        // A parent on record can't be emptied here; an invalid phone is refused here too.
        $this->put("/registrar/students/{$student->id}", ['father' => ['name' => '']] + $edit)->assertSessionHasErrors('father.name');
        $this->put("/registrar/students/{$student->id}", ['other_phones' => [['number' => '0940']]] + $edit)->assertSessionHasErrors('other_phones.0.number');
        $this->assertSame('U Invented Father', $father->fresh()->name);
    }

    public function test_edit_shows_a_parent_shared_with_a_sibling_and_a_number_kept_as_written_must_be_corrected(): void
    {
        $this->register($this->form())->assertSessionHasNoErrors();
        $student = Student::where('student_id_number', 'A101')->firstOrFail();
        $father = $student->guardians()->where('relationship', 'Father')->firstOrFail();
        $sibling = Student::create(['student_id_number' => 'A103', 'name' => 'Invented Sibling', 'admission_date' => '2025-06-01',
            'department_id' => $this->departmentId, 'enrollment_status' => 'Enrolled']);
        $sibling->guardians()->attach($father->id, ['is_primary' => true]);
        // As the import keeps a number it can't read, flagged "check which parent".
        $father->update(['other_phones' => '09400555666 (V), 123 45', 'contact_to_check' => true]);

        $page = $this->get("/registrar/students/{$student->id}/edit")->assertOk();
        $page->assertSee('data-shared-parent', false)->assertSee('Invented Sibling')->assertSee('data-contact-check', false);
        $page->assertSee('123 45');

        $edit = $this->form(['parents_form' => '1']);
        $edit['other_phones'] = [['number' => '09400555666', 'viber' => '1'], ['number' => '123 45', 'viber' => '0']];
        unset($edit['student_id_number'], $edit['guardian_mode']);
        $this->put("/registrar/students/{$student->id}", $edit)->assertSessionHasErrors('other_phones.1.number');

        unset($edit['other_phones'][1]);
        $this->put("/registrar/students/{$student->id}", $edit + ['contact_checked' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(['09400555666 (V)', false], [$father->fresh()->other_phones, $father->fresh()->contact_to_check]);
    }

    public function test_only_the_registrar_registers_or_edits(): void
    {
        $teacher = $this->makeStaff('teacher', 'Teacher', 'teacher@test.local')->user;
        $this->actingAs($teacher)->post('/registrar/students', $this->form())->assertForbidden();
        $this->assertSame(0, Student::count());
    }
}
