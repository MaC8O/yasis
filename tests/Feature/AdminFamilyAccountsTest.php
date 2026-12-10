<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Guardian;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\Feature\Concerns\MakesPortalAccounts;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * Admin user management: staff accounts as before; a student or guardian account always belongs to
 * a record and is given with the Registrar's own actions; the import takes staff rows only; role
 * changes never move an account into or out of the family roles; accounts without a record are
 * listed to link or deactivate, never changed automatically. Names are invented.
 */
class AdminFamilyAccountsTest extends TestCase
{
    use MakesPortalAccounts;
    use RefreshDatabase;
    use SeedsCoreData;

    private User $admin;

    private int $departmentId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->departmentId = $this->seedDepartment()->id;
        $this->admin = $this->makeAccount('admin', 'admin@test.local');
    }

    private function student(string $id = 'A050', string $name = 'Ma Invented Pupil'): Student
    {
        return Student::create(['student_id_number' => $id, 'name' => $name, 'date_of_birth' => '2012-01-01', 'gender' => 'Female',
            'department_id' => $this->departmentId, 'enrollment_status' => 'Enrolled', 'admission_date' => '2024-06-01']);
    }

    public function test_the_admin_cannot_create_an_unlinked_student_or_guardian_account(): void
    {
        $before = User::count();
        foreach (['student', 'guardian'] as $role) {
            $this->actingAs($this->admin)->from('/admin/users/create')->post('/admin/users', [
                'name' => 'Invented Family Account', 'email' => "{$role}.typed@example.com", 'role' => $role,
                'password' => 'Str0ng!Passw0rd#2026', 'password_confirmation' => 'Str0ng!Passw0rd#2026',
            ])->assertSessionHasErrors('role');
        }
        $this->assertSame($before, User::count());

        // The form offers staff roles only, and points to the record-based page.
        $this->get('/admin/users/create')->assertOk()
            ->assertDontSee('value="student"', false)->assertDontSee('value="guardian"', false)
            ->assertSee(route('admin.users.family'), false);

        // Staff accounts are made as before.
        $this->post('/admin/users', [
            'name' => 'Daw Invented Teacher', 'email' => 'invented.teacher@test.local', 'role' => 'teacher',
            'staff_id_number' => 'T-901', 'joined_date' => '2026-06-01',
            'password' => 'Str0ng!Passw0rd#2026', 'password_confirmation' => 'Str0ng!Passw0rd#2026',
        ])->assertSessionHasNoErrors();
        $this->assertTrue(User::where('email', 'invented.teacher@test.local')->sole()->hasRole('teacher'));
    }

    public function test_the_admin_import_refuses_student_and_guardian_rows(): void
    {
        $csv = "name,email,role,staff_id_number,department,joined_date\n"
            ."Daw Invented Staff,invented.staff@test.local,teacher,T-902,,2026-06-01\n"
            ."Ma Invented Pupil,invented.pupil@example.com,student,,,\n"
            ."U Invented Parent,invented.parent@example.com,guardian,,,\n";
        $this->actingAs($this->admin)->post('/admin/users/import', ['file' => UploadedFile::fake()->createWithContent('users.csv', $csv)])
            ->assertRedirect('/admin/users/import');

        $results = session('importResults');
        $this->assertCount(1, $results['created']);
        $this->assertCount(2, array_filter($results['errors'], fn ($e) => str_contains($e, "student and guardian accounts aren't created here")));
        $this->assertFalse(User::whereIn('email', ['invented.pupil@example.com', 'invented.parent@example.com'])->exists());
        $this->assertTrue(User::where('email', 'invented.staff@test.local')->exists());
    }

    public function test_an_existing_student_gets_a_sign_in_through_the_admin_page(): void
    {
        $student = $this->student();
        $this->actingAs($this->admin)->get('/admin/users/family?q=A050')->assertOk()
            ->assertSee('Ma Invented Pupil')->assertSee(route('admin.users.family.student', $student), false);

        $response = $this->post("/admin/users/family/students/{$student->id}", ['email' => ''])->assertOk()
            ->assertHeader('Cache-Control', 'max-age=0, no-store, private');
        $account = $student->fresh()->user;
        $this->assertNotNull($account);
        $this->assertTrue($account->hasRole('student'));
        $this->assertSame('Active', $account->status);
        $response->assertSee('A050');
        $this->assertSame(1, AuditLog::where('action', 'Created student portal login')->where('user_id', $this->admin->id)->count());

        // A second sign-in for the same record is refused.
        $this->from('/admin/users/family')->post("/admin/users/family/students/{$student->id}")->assertSessionHas('warning');
        $this->assertSame(1, User::role('student')->count());
    }

    public function test_an_existing_guardian_gets_a_phone_login_through_the_admin_page(): void
    {
        $guardian = Guardian::create(['name' => 'Daw Invented Parent', 'phone' => '09 400 555 111']);
        $this->actingAs($this->admin)->post("/admin/users/family/guardians/{$guardian->id}", ['login_phone' => '09 400 555 111'])
            ->assertOk()->assertSee('Reset code for Daw Invented Parent')->assertSee('id="code-label"', false)
            ->assertHeader('Cache-Control', 'max-age=0, no-store, private');
        $this->assertSame('09400555111', $guardian->fresh()->user->login_phone);
        $this->assertTrue($guardian->fresh()->user->hasRole('guardian'));
    }

    public function test_no_record_means_ask_the_registrar(): void
    {
        $this->actingAs($this->admin)->get('/admin/users/family?q=Nobody+Invented')->assertOk()
            ->assertSee('Ask the Registrar to register the student first');
        $this->get('/registrar/students/create')->assertForbidden();
    }

    public function test_a_role_never_changes_into_or_out_of_student_or_guardian(): void
    {
        $teacher = $this->makeStaff('teacher', 'Teacher', 'teacher@test.local')->user;
        $this->actingAs($this->admin)->from("/admin/users/{$teacher->id}/edit")
            ->put("/admin/users/{$teacher->id}", ['name' => $teacher->name, 'email' => $teacher->email, 'role' => 'student'])
            ->assertSessionHas('warning');
        $this->assertTrue($teacher->fresh()->hasRole('teacher'));

        $parent = $this->makeGuardian('invented.parent@example.com');
        $this->from("/admin/users/{$parent->user_id}/edit")
            ->put("/admin/users/{$parent->user_id}", ['name' => $parent->user->name, 'email' => $parent->user->email, 'role' => 'teacher'])
            ->assertSessionHas('warning');
        $this->assertTrue($parent->user->fresh()->hasRole('guardian'));

        // Staff move between staff roles as before.
        $this->put("/admin/users/{$teacher->id}", ['name' => $teacher->name, 'email' => $teacher->email, 'role' => 'registrar'])->assertSessionHasNoErrors();
        $this->assertTrue($teacher->fresh()->hasRole('registrar'));
    }

    public function test_unlinked_accounts_are_listed_and_linked_only_when_the_admin_does_it(): void
    {
        $loneStudent = $this->makeAccount('student', 'lone.student@example.com');
        $loneParent = $this->makeAccount('guardian', 'lone.parent@example.com');
        $linked = $this->makeGuardian('linked.parent@example.com');

        $this->actingAs($this->admin)->get('/admin/users')->assertOk()->assertSee('data-unlinked-notice', false)
            ->assertSee('2 student or guardian account(s) have no record behind them');
        $this->get('/admin/users/family')->assertOk()
            ->assertSee("data-unlinked-account=\"{$loneStudent->id}\"", false)
            ->assertSee("data-unlinked-account=\"{$loneParent->id}\"", false)
            ->assertDontSee("data-unlinked-account=\"{$linked->user_id}\"", false);
        // Nothing changed by looking.
        $this->assertSame('Active', $loneStudent->fresh()->status);

        $student = $this->student();
        $this->post("/admin/users/{$loneStudent->id}/link-record", ['record' => 'a050'])->assertSessionHasNoErrors();
        $this->assertSame($loneStudent->id, $student->fresh()->user_id);

        $record = Guardian::create(['name' => 'U Invented Lone']);
        $this->from('/admin/users/family')->post("/admin/users/{$loneParent->id}/link-record", ['record' => 'G-999'])->assertSessionHasErrors('record');
        $this->post("/admin/users/{$loneParent->id}/link-record", ['record' => "G-{$record->id}"])->assertSessionHasNoErrors();
        $this->assertSame($loneParent->id, $record->fresh()->user_id);
        $this->assertSame(2, AuditLog::where('action', 'like', 'Linked account to % record')->count());

        $this->get('/admin/users')->assertDontSee('data-unlinked-notice', false);
    }

    public function test_only_the_admin_uses_the_page(): void
    {
        $student = $this->student();
        $registrar = $this->makeAccount('registrar', 'registrar@test.local');
        $this->actingAs($registrar)->get('/admin/users/family')->assertForbidden();
        $this->actingAs($registrar)->post("/admin/users/family/students/{$student->id}")->assertForbidden();
        $this->assertNull($student->fresh()->user_id);
    }
}
