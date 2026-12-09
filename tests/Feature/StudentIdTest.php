<?php

namespace Tests\Feature;

use App\Exceptions\ActionRefused;
use App\Models\AuditLog;
use App\Models\IssuedStudentId;
use App\Models\Student;
use App\Models\User;
use App\Services\RetentionService;
use App\Support\LoginLookup;
use App\Support\PhoneNumber;
use App\Support\StudentId;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Feature\Concerns\MakesPortalAccounts;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * C5 (school decisions of 9 December 2026): a student ID is issued once and never reused, compared
 * trimmed and in capitals; a form other than a letter and 3 digits is warned about, not refused;
 * students sign in with their ID and a temporary password from the Registrar, changed at first
 * sign-in, with the same lockout and limits as everyone. Invented names and numbers only.
 */
class StudentIdTest extends TestCase
{
    use MakesPortalAccounts, RefreshDatabase, SeedsCoreData;

    private User $registrar;

    private User $admin;

    private int $departmentId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->registrar = $this->makeStaff('registrar', 'Registrar', 'registrar@test.local')->user;
        $this->admin = $this->makeAccount('admin', 'admin@test.local');
        $this->departmentId = $this->seedDepartment('Invented School')->id;
    }

    private function student(string $id, string $name = 'Invented Pupil'): Student
    {
        return Student::create(['student_id_number' => $id, 'name' => $name, 'admission_date' => now()->subYear(),
            'department_id' => $this->departmentId, 'enrollment_status' => 'Enrolled']);
    }

    private function register(string $id, string $name = 'Form Pupil')
    {
        return $this->actingAs($this->registrar)->post('/registrar/students', ['student_id_number' => $id, 'name' => $name,
            'admission_date' => now()->toDateString(), 'department_id' => $this->departmentId, 'guardian_mode' => 'none']);
    }

    /** A student with an Active sign-in and a known password (as after their first sign-in). */
    private function studentWithSignIn(string $id, string $password = 'Own-pass-123'): array
    {
        $student = $this->student($id);
        $user = User::create(['name' => $student->name, 'email' => null, 'password' => Hash::make($password), 'status' => 'Active']);
        $user->forceFill(['password_set_at' => now()])->save();
        $user->assignRole('student');
        $student->update(['user_id' => $user->id]);

        return [$student, $user];
    }

    // --- The registry -------------------------------------------------------------------------

    public function test_an_id_is_stored_trimmed_in_capitals_and_reserved(): void
    {
        // Stored as written (the form drops surrounding spaces); reserved under its key in capitals.
        $this->register('  a050 ')->assertSessionHasNoErrors()->assertSessionHas('status', 'Form Pupil registered (a050).')->assertSessionMissing('warning');
        $student = Student::where('name', 'Form Pupil')->sole();
        $this->assertSame('a050', $student->student_id_number);
        $this->assertSame(['A050', 'a050', $student->id], [IssuedStudentId::sole()->key, IssuedStudentId::sole()->student_id_number, IssuedStudentId::sole()->student_id]);

        $this->register('A050 ', 'Second Pupil')->assertSessionHasErrors(['student_id_number' => 'Student ID A050 was already issued. An ID is never given again, even after the student leaves or the record is erased.']);
        $this->assertFalse(Student::where('name', 'Second Pupil')->exists());
    }

    public function test_another_form_is_saved_with_a_warning_not_refused(): void
    {
        $this->register('yas-2027-0001')->assertSessionHasNoErrors()
            ->assertSessionHas('warning', "Student ID yas-2027-0001 isn't in the school's usual form, a letter and 3 digits (like A050). It was saved as typed; check it is right.");
        $this->assertSame('yas-2027-0001', Student::where('name', 'Form Pupil')->value('student_id_number'));
        $this->assertNull(StudentId::formatWarning('b123'));
        $this->assertNotNull(StudentId::formatWarning('AB12'));
    }

    public function test_an_erased_students_id_stays_reserved_and_no_longer_signs_in(): void
    {
        [$student, $user] = $this->studentWithSignIn('A051');
        app(RetentionService::class)->eraseStudent($student, 'Invented request', $this->admin);

        $this->assertSame('ERASED-'.$student->id, $student->fresh()->student_id_number);
        $this->assertSame(['A051', $student->id], [IssuedStudentId::where('key', 'A051')->value('key'), IssuedStudentId::where('key', 'A051')->value('student_id')]);
        $this->assertFalse(IssuedStudentId::where('key', 'like', 'ERASED-%')->exists());
        $this->register('a051')->assertSessionHasErrors('student_id_number');
        $this->assertNull(LoginLookup::find('A051'));
        $this->register('erased-77')->assertSessionHasErrors(['student_id_number' => 'IDs starting with ERASED- are kept for erased records. Choose another ID.']);
    }

    public function test_changing_an_id_keeps_the_old_one_reserved_and_registry_rows_are_never_deleted(): void
    {
        $student = $this->student('A052');
        $student->update(['student_id_number' => ' a053']);
        $this->assertSame('a053', $student->fresh()->student_id_number);
        $this->assertSame(['A052', 'A053'], IssuedStudentId::orderBy('key')->pluck('key')->all());
        $this->expectException(ActionRefused::class);
        $this->student('a052');
    }

    public function test_a_registry_row_cannot_be_deleted(): void
    {
        $this->student('A054');
        $this->expectException(\LogicException::class);
        IssuedStudentId::sole()->delete();
    }

    public function test_the_principal_and_the_import_use_the_same_registry(): void
    {
        $principal = $this->makeStaff('principal', 'Principal', 'principal@test.local')->user;
        $this->student('A055');
        $payload = ['name' => 'Assisted Pupil', 'department_id' => $this->departmentId, 'admission_date' => now()->toDateString()];
        $this->actingAs($principal)->post('/principal/registration', $payload + ['student_id_number' => 'a055'])->assertSessionHasErrors('student_id_number');
        $this->actingAs($principal)->post('/principal/registration', $payload + ['student_id_number' => 'p-17'])->assertSessionHas('warning');
        $this->assertSame('p-17', Student::where('name', 'Assisted Pupil')->value('student_id_number'));

        $columns = \App\Http\Controllers\Registrar\StudentImportController::COLUMNS;
        $row = fn (string ...$cells) => implode(',', array_pad($cells, count($columns), ''))."\n";
        $csv = implode(',', $columns)."\n".$row('a055', 'Imported Again', 'Invented School').$row('b056', 'Imported New', 'Invented School')
            .$row('2027-9', 'Imported Odd', 'Invented School');
        $this->actingAs($this->registrar)->post('/registrar/students/import', ['file' => UploadedFile::fake()->createWithContent('students.csv', $csv)])->assertRedirect();
        $results = session('importResults');
        $this->assertFalse(Student::where('name', 'Imported Again')->exists());
        $this->assertSame('b056', Student::where('name', 'Imported New')->value('student_id_number'));
        $this->assertSame('2027-9', Student::where('name', 'Imported Odd')->value('student_id_number'));
        $this->assertEqualsCanonicalizing(['A055', 'B056', 'P-17', '2027-9'], IssuedStudentId::pluck('key')->all());
        $this->assertStringContainsString('a055 was already issued', implode(' ', $results['skipped']));
        $this->assertStringContainsString("Student ID 2027-9 isn't in the school's usual form", implode(' ', $results['warnings']));
        $this->assertSame([], $results['errors']);
        $this->actingAs($this->registrar)->get('/registrar/students/import')->assertSee('data-import-warnings', false);
    }

    public function test_the_migration_registers_existing_students_and_stops_on_a_clash(): void
    {
        $migration = require database_path('migrations/2027_03_20_090000_create_issued_student_ids.php');
        // Students written straight to the table, as before the registry existed.
        $insert = fn (string $id, string $name) => DB::table('students')->insertGetId(['student_id_number' => $id, 'name' => $name, 'admission_date' => now()->toDateString(),
            'department_id' => $this->departmentId, 'enrollment_status' => 'Enrolled', 'created_at' => now(), 'updated_at' => now()]);
        $first = $insert('x101', 'Old One');
        $insert('ERASED-999', 'Erased Record 999');

        $rows = $migration->existing();
        $this->assertSame([['key' => 'X101', 'student_id_number' => 'x101', 'student_id' => $first]], $rows->all());
        $migration->backfill($rows);
        $this->assertSame($first, IssuedStudentId::where('key', 'X101')->value('student_id'));

        // Two students with the same ID once spaces are trimmed (MySQL's own unique index already
        // ignores capitals and trailing spaces, not a leading space): up() stops before creating anything.
        $insert(' y102', 'Clash One');
        $insert('Y102', 'Clash Two');
        try {
            $migration->up();
            $this->fail('The migration should have stopped.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Stopped: 1 student ID(s) are held by more than one student', $e->getMessage());
            $this->assertStringContainsString('Y102', $e->getMessage());
        }
    }

    // --- Signing in with the ID -----------------------------------------------------------------

    public function test_the_registrar_gives_a_sign_in_and_the_student_signs_in_with_the_id(): void
    {
        $student = $this->student('A060', 'Ma Invented Student');
        $this->actingAs($this->registrar)->get("/registrar/students/{$student->id}")->assertOk()->assertSee('data-student-login-form', false)->assertSee('A060');

        $html = $this->actingAs($this->registrar)->post("/registrar/students/{$student->id}/login", ['email' => ''])
            ->assertOk()->assertSee('student ID A060')->getContent();
        preg_match('/id="temporary-password"[^>]*>([^<]+)</', $html, $m);
        $temporary = trim($m[1]);
        $user = $student->fresh()->user;
        $this->assertSame(['Active', true, null], [$user->status, $user->must_reset_password, $user->email]);
        $this->assertSame(['Created student portal login', 'Activated user'], AuditLog::where('entity_id', $user->id)->where('entity_type', 'User')->orderBy('id')->pluck('action')->all());
        $this->assertStringNotContainsString($temporary, json_encode(AuditLog::all()->toArray()));

        auth()->logout();
        $this->flushSession();
        // Any spaces and capitals; the first sign-in goes to "choose your password".
        $this->post('/login', ['email' => ' a060 ', 'password' => $temporary])->assertRedirect(route('password.set'));
        $this->assertAuthenticatedAs($user);
        $this->get('/student/dashboard')->assertRedirect(route('password.set'));
    }

    public function test_the_id_is_looked_up_before_the_phone_and_finds_only_a_student_account(): void
    {
        // An ID that is also someone's phone login: the ID wins.
        [, $student] = $this->studentWithSignIn('09400111222');
        $guardian = User::create(['name' => 'Daw Invented Phone', 'email' => null, 'password' => Hash::make('Guardian-pass1'), 'status' => 'Active']);
        $guardian->forceFill(['login_phone' => PhoneNumber::normalize('09 400 111 222'), 'password_set_at' => now()])->save();
        $guardian->assignRole('guardian');
        $this->assertTrue(LoginLookup::find('09400111222')->is($student));
        // "A050" is not read as the phone digits 050.
        $this->assertNull(LoginLookup::find('A050'));

        // A staff member who is also linked to a student record is never found by the ID.
        $teacher = $this->makeStaff('teacher', 'Teacher', 'teacher@test.local')->user;
        $this->student('A061')->update(['user_id' => $teacher->id]);
        $this->assertNull(LoginLookup::find('A061'));

        // "A050" and "B050" don't share a sign-in limit.
        $this->assertNotSame(LoginLookup::throttleKey('login-id', 'A050'), LoginLookup::throttleKey('login-id', 'B050'));
        $this->assertSame(LoginLookup::throttleKey('login-id', ' a050'), LoginLookup::throttleKey('login-id', 'A050'));
    }

    public function test_lockout_and_limits_apply_and_an_unlock_clears_the_id_limit(): void
    {
        [, $user] = $this->studentWithSignIn('A062');
        for ($i = 1; $i <= 5; $i++) {
            $this->post('/login', ['email' => 'A062', 'password' => "wrong-{$i}"]);
        }
        $this->assertTrue($user->fresh()->isLocked());
        $this->post('/login', ['email' => 'a062', 'password' => 'Own-pass-123'])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertTrue(RateLimiter::tooManyAttempts(LoginLookup::throttleKey('login-id', 'A062'), 5));

        $this->actingAs($this->admin)->post("/admin/users/{$user->id}/unlock")->assertSessionHas('status');
        auth()->logout();
        $this->flushSession();
        $this->assertFalse(RateLimiter::tooManyAttempts(LoginLookup::throttleKey('login-id', 'A062'), 5));
        $this->post('/login', ['email' => 'A062', 'password' => 'Own-pass-123'])->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($user);
    }

    public function test_an_inactive_student_cannot_sign_in_with_the_id(): void
    {
        [, $user] = $this->studentWithSignIn('A063');
        $user->forceFill(['status' => 'Inactive'])->save();
        $this->post('/login', ['email' => 'A063', 'password' => 'Own-pass-123'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }
}
