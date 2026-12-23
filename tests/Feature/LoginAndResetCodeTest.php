<?php

namespace Tests\Feature;

use App\Http\Controllers\HelpController;
use App\Mail\MailTestMail;
use App\Models\AuditLog;
use App\Models\Guardian;
use App\Models\PasswordResetCode;
use App\Models\User;
use App\Services\NotificationService;
use App\Services\ResetCodeService;
use App\Support\LoginLookup;
use App\Support\MailSetup;
use App\Support\PhoneNumber;
use App\Support\SchoolProfile;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Feature\Concerns\MakesPortalAccounts;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * Online registration R3 (spec section 5): sign-in by e-mail or phone, one-time reset codes,
 * giving a guardian a login without e-mail, no links while mail isn't set up, erasing a guardian
 * without a login, and the Admin's mail test. All names and numbers are invented.
 */
class LoginAndResetCodeTest extends TestCase
{
    use MakesPortalAccounts;
    use RefreshDatabase;
    use SeedsCoreData;

    private User $registrar;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        config(['mail.default' => 'log']);
        $this->registrar = $this->makeStaff('registrar', 'Registrar', 'registrar@test.local')->user;
        $this->admin = $this->makeAccount('admin', 'admin@test.local');
    }

    private function phoneGuardian(string $phone = '09 400 111 222', ?string $email = null): Guardian
    {
        $user = User::create(['name' => 'Daw Invented Phone', 'email' => $email, 'password' => Hash::make('Secret-pass1'), 'status' => 'Active']);
        $user->forceFill(['login_phone' => PhoneNumber::normalize($phone), 'password_set_at' => now()])->save();
        $user->assignRole('guardian');

        return Guardian::create(['user_id' => $user->id, 'relationship' => 'Mother', 'phone' => $phone]);
    }

    private static function prefix(User $actor): string
    {
        return $actor->hasRole('admin') ? 'admin/users' : 'registrar/accounts';
    }

    /** POST the issue form, by default with every item of the account's identity checklist ticked. */
    private function postCode(User $actor, User $account, ?array $checks = null)
    {
        return $this->actingAs($actor)->post('/'.self::prefix($actor)."/{$account->id}/reset-code", [
            'checks' => $checks ?? array_keys(ResetCodeService::checksFor($account)),
        ]);
    }

    private function issueCode(User $actor, User $account): string
    {
        $prefix = self::prefix($actor);
        // Post-redirect-get (QA finding 7): the POST issues and redirects; the page shows the code once.
        $issued = $this->postCode($actor, $account)->assertRedirect("/{$prefix}/{$account->id}/reset-code");
        $response = $this->get($issued->headers->get('Location'))->assertOk();
        $response->assertHeader('Cache-Control', 'max-age=0, no-store, private');
        $this->assertSame(1, preg_match('/data-reset-code[^>]*>([A-Z0-9]{4}-[A-Z0-9]{4})</', $response->getContent(), $m));
        auth()->logout();

        return $m[1];
    }

    private function redeem(string $login, string $code, string $password = 'New-pass123')
    {
        return $this->post('/reset-code', ['login' => $login, 'code' => $code, 'password' => $password, 'password_confirmation' => $password]);
    }

    // ── Phone numbers ───────────────────────────────────────────────────────────────────────

    public function test_phone_numbers_are_normalised_with_the_95_prefix_and_spacing(): void
    {
        foreach (['09 400 111 222', '+95 9 400 111 222', '959400111222', '09-400-111-222', '(09) 400111222'] as $form) {
            $this->assertSame('09400111222', PhoneNumber::normalize($form), $form);
        }
        $this->assertTrue(PhoneNumber::isValidLogin('+95 9 400 111 222'));
        $this->assertFalse(PhoneNumber::isValidLogin('12345'));
        $this->assertNull(PhoneNumber::normalize(''));
    }

    // ── Sign-in ─────────────────────────────────────────────────────────────────────────────

    public function test_a_guardian_signs_in_with_the_phone_number_in_either_form(): void
    {
        $guardian = $this->phoneGuardian();

        $this->post('/login', ['email' => '+95 9 400 111 222', 'password' => 'Secret-pass1'])->assertRedirect();
        $this->assertAuthenticatedAs($guardian->user);
        auth()->logout();

        $this->post('/login', ['email' => '09400111222', 'password' => 'Secret-pass1'])->assertRedirect();
        $this->assertAuthenticatedAs($guardian->user);
    }

    public function test_staff_sign_in_by_email_only_even_with_a_phone_on_the_account(): void
    {
        $this->registrar->forceFill(['login_phone' => '09400999888', 'password' => Hash::make('Secret-pass1')])->save();

        $this->post('/login', ['email' => '09 400 999 888', 'password' => 'Secret-pass1'])
            ->assertSessionHasErrors(['email' => 'These credentials do not match our records.']);
        $this->assertGuest();

        $this->post('/login', ['email' => 'REGISTRAR@test.local', 'password' => 'Secret-pass1'])->assertRedirect();
        $this->assertAuthenticatedAs($this->registrar);
    }

    public function test_failed_sign_ins_are_limited_per_identifier_even_without_an_account(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => '09 400 555 000', 'password' => 'wrong'])
                ->assertSessionHasErrors(['email' => 'These credentials do not match our records.']);
        }
        $this->post('/login', ['email' => '+95 9 400 555 000', 'password' => 'wrong'])->assertSessionHasErrors('email');
        $this->assertStringContainsString('Too many failed sign-in attempts for this e-mail, phone number or student ID', session('errors')->first('email'));
    }

    public function test_a_guardian_locked_out_by_phone_is_locked_for_the_email_too(): void
    {
        $guardian = $this->phoneGuardian(email: 'invented.mother@example.com');
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => '09 400 111 222', 'password' => 'wrong']);
        }
        $this->assertTrue($guardian->user->fresh()->isLocked());

        $this->post('/login', ['email' => 'invented.mother@example.com', 'password' => 'Secret-pass1'])->assertSessionHasErrors('email');
        $this->assertStringContainsString('temporarily locked', session('errors')->first('email'));
        $this->assertGuest();
    }

    // ── Reset codes ─────────────────────────────────────────────────────────────────────────

    public function test_the_registrar_issues_a_code_shown_once_and_the_guardian_sets_a_password_with_it(): void
    {
        $guardian = $this->phoneGuardian();
        $code = $this->issueCode($this->registrar, $guardian->user);

        $row = PasswordResetCode::sole();
        $this->assertNotSame($code, $row->code_hash);
        $this->assertTrue(Hash::check(str_replace('-', '', $code), $row->code_hash));
        $this->assertTrue($row->expires_at->between(now()->addHours(23), now()->addHours(25)));
        $this->assertSame(1, AuditLog::where('action', 'Issued reset code')->where('entity_id', $guardian->user_id)->count());
        $this->assertStringNotContainsString($code, AuditLog::pluck('details')->toJson());

        // Lower case, without the dash, with the +95 form: all accepted.
        $this->redeem('+95 9 400 111 222', strtolower(str_replace('-', '', $code)))
            ->assertRedirect('/login')->assertSessionHas('status');
        $this->assertTrue(Hash::check('New-pass123', $guardian->user->fresh()->password));
        $this->assertNotNull($row->fresh()->used_at);
        $this->assertSame(1, AuditLog::where('action', 'Reset password with a code')->count());

        // One use only.
        $this->redeem('09400111222', $code, 'Other-pass123')->assertSessionHasErrors(['code' => ResetCodeService::WRONG]);
        $this->post('/login', ['email' => '09400111222', 'password' => 'New-pass123'])->assertRedirect();
        $this->assertAuthenticatedAs($guardian->user);
    }

    public function test_a_code_works_with_the_email_too_and_activates_a_pending_account(): void
    {
        $guardian = $this->makeGuardian('invented.pending@example.com', 'Pending');
        $guardian->user->forceFill(['must_reset_password' => true])->save();
        $code = $this->issueCode($this->admin, $guardian->user);

        $this->redeem('Invented.Pending@example.com', $code)->assertRedirect('/login');
        $user = $guardian->user->fresh();
        $this->assertSame('Active', $user->status);
        $this->assertFalse((bool) $user->must_reset_password);
    }

    public function test_five_wrong_codes_cancel_it(): void
    {
        $guardian = $this->phoneGuardian();
        $code = $this->issueCode($this->registrar, $guardian->user);

        for ($i = 0; $i < 5; $i++) {
            $this->redeem('09400111222', 'AAAA-AAAA')->assertSessionHasErrors(['code' => ResetCodeService::WRONG]);
        }
        $row = PasswordResetCode::sole();
        $this->assertSame(5, (int) $row->failed_attempts);
        $this->assertNotNull($row->cancelled_at);
        $this->assertSame(1, AuditLog::where('action', 'Reset code cancelled after 5 wrong tries')->count());

        // Even once the wait is over, the right code no longer works.
        RateLimiter::clear('reset-code-ip:127.0.0.1');
        RateLimiter::clear(LoginLookup::throttleKey('reset-code-id', '09400111222'));
        $this->redeem('09400111222', $code)->assertSessionHasErrors(['code' => ResetCodeService::WRONG]);
        $this->assertTrue(Hash::check('Secret-pass1', $guardian->user->fresh()->password));
    }

    public function test_a_wrong_number_gets_the_same_answer_as_a_wrong_code(): void
    {
        $guardian = $this->phoneGuardian();
        $code = $this->issueCode($this->registrar, $guardian->user);

        $this->redeem('09 400 777 777', $code)->assertSessionHasErrors(['code' => ResetCodeService::WRONG]);
        $this->assertSame(0, (int) PasswordResetCode::sole()->failed_attempts);
    }

    public function test_a_new_code_cancels_the_previous_one(): void
    {
        $guardian = $this->phoneGuardian();
        $first = $this->issueCode($this->registrar, $guardian->user);
        $second = $this->issueCode($this->registrar, $guardian->user);

        $this->assertSame(1, PasswordResetCode::live()->count());
        $this->redeem('09400111222', $first)->assertSessionHasErrors('code');
        $this->redeem('09400111222', $second)->assertRedirect('/login');
    }

    public function test_an_expired_code_does_not_work(): void
    {
        $guardian = $this->phoneGuardian();
        $code = $this->issueCode($this->registrar, $guardian->user);
        $this->travel(25)->hours();

        $this->redeem('09400111222', $code)->assertSessionHasErrors(['code' => ResetCodeService::WRONG]);
    }

    public function test_reloading_the_code_page_issues_nothing_and_says_the_code_was_shown(): void
    {
        // QA finding 7: reloading the old POST response issued a new code and cancelled the one read out.
        $guardian = $this->phoneGuardian();
        foreach (['registrar' => $this->registrar, 'admin' => $this->admin] as $actor) {
            PasswordResetCode::query()->delete();
            AuditLog::query()->delete();
            $prefix = $actor->hasRole('admin') ? 'admin/users' : 'registrar/accounts';
            $code = $this->issueCode($actor, $guardian->user);

            // A reload of the code page (GET): no code on it, nothing issued, the code still works.
            $reload = $this->actingAs($actor)->get("/{$prefix}/{$guardian->user_id}/reset-code")->assertOk()
                ->assertSee('This code was already shown. Issue a new one if needed.')
                ->assertDontSee($code)
                ->assertSee('Issue a new code');
            $reload->assertHeader('Cache-Control', 'max-age=0, no-store, private');
            $this->assertSame(1, PasswordResetCode::count());
            $this->assertNull(PasswordResetCode::sole()->cancelled_at);
            $this->assertSame(1, AuditLog::where('action', 'Issued reset code')->count());
            auth()->logout();
        }

        $this->redeem('09400111222', $code)->assertRedirect('/login')->assertSessionHas('status');
    }

    public function test_the_code_is_never_in_plain_text_in_the_sessions_table_and_is_gone_once_shown(): void
    {
        config(['session.driver' => 'database']);
        $guardian = $this->phoneGuardian();
        $key = 'reset_code_issued.'.$guardian->user_id;
        $payloads = fn () => DB::table('sessions')->pluck('payload')->map(fn ($p) => base64_decode($p))->implode("\n");

        $issued = $this->postCode($this->registrar, $guardian->user);
        $this->assertTrue(session()->has($key));
        $this->assertNotEmpty($payloads());
        $code = $this->get($issued->headers->get('Location'))->assertOk()->assertSee('data-reset-code', false);
        preg_match('/data-reset-code[^>]*>([A-Z0-9]{4}-[A-Z0-9]{4})</', $code->getContent(), $m);
        $this->assertNotEmpty($m[1] ?? null);

        // Shown: out of the session at once, and it was never written in plain text.
        $this->assertFalse(session()->has($key));
        $this->assertStringNotContainsString($m[1], $payloads());
        $this->assertStringNotContainsString(str_replace('-', '', $m[1]), $payloads());
    }

    public function test_a_code_page_never_opened_leaves_no_code_in_the_session(): void
    {
        $guardian = $this->phoneGuardian();
        $key = 'reset_code_issued.'.$guardian->user_id;

        $this->postCode($this->registrar, $guardian->user)->assertRedirect();
        $this->assertTrue(session()->has($key));

        // The redirect is not followed (another page opens instead): the flash value is dropped.
        $this->get('/registrar/dashboard')->assertOk();
        $this->assertFalse(session()->has($key));
        $this->get("/registrar/accounts/{$guardian->user_id}/reset-code")->assertSee('This code was already shown.');
    }

    public function test_the_registrar_is_refused_a_code_for_a_staff_account(): void
    {
        $teacher = $this->makeAccount('teacher', 'teacher@test.local');
        $teacherAndParent = $this->makeAccount(['teacher', 'guardian'], 'teacher.parent@test.local');

        foreach ([$teacher, $teacherAndParent, $this->admin] as $staff) {
            $this->actingAs($this->registrar)->get("/registrar/accounts/{$staff->id}/reset-code/check")->assertForbidden();
            $this->postCode($this->registrar, $staff, array_keys(ResetCodeService::CHECKS['staff']))->assertForbidden();
            $this->actingAs($this->registrar)->get("/registrar/accounts/{$staff->id}/reset-code")->assertForbidden();
        }
        $this->assertSame(0, PasswordResetCode::count());
    }

    public function test_the_admin_issues_a_code_for_a_staff_account_after_the_staff_checklist(): void
    {
        $teacher = $this->makeAccount('teacher', 'invented.teacher@example.com');

        $this->actingAs($this->admin)->get("/admin/users/{$teacher->id}/reset-code/check")->assertOk()
            ->assertSee('I know this person, or I called them back on the phone on file.')
            ->assertSee('The email they gave matches this account.')
            ->assertSee('invented.teacher@example.com');
        $code = $this->issueCode($this->admin, $teacher);

        $entry = AuditLog::where('action', 'Issued reset code')->sole();
        $this->assertSame($this->admin->id, $entry->user_id);
        $this->assertSame('staff', $entry->details['account_kind']);
        $this->assertSame(['known_or_called_back', 'email'], $entry->details['identity_checks']);

        $this->redeem('Invented.Teacher@example.com', $code)->assertRedirect('/login');
        $this->post('/login', ['email' => 'invented.teacher@example.com', 'password' => 'New-pass123'])->assertRedirect();
        $this->assertAuthenticatedAs($teacher);
    }

    public function test_the_admin_is_refused_a_code_for_their_own_account(): void
    {
        $this->actingAs($this->admin)->get("/admin/users/{$this->admin->id}/panel")->assertOk()->assertDontSee('data-issue-code', false);
        $this->actingAs($this->admin)->get("/admin/users/{$this->admin->id}/reset-code/check")
            ->assertRedirect()->assertSessionHas('warning', fn ($w) => str_contains($w, 'your own account'));
        $this->postCode($this->admin, $this->admin, array_keys(ResetCodeService::CHECKS['staff']))
            ->assertRedirect()->assertSessionHas('warning', fn ($w) => str_contains($w, 'your own account'));
        $this->assertSame(0, PasswordResetCode::count());

        // Another Admin can.
        $other = $this->makeAccount('admin', 'other.admin@test.local');
        $this->issueCode($other, $this->admin);
        $this->assertSame(1, PasswordResetCode::count());
    }

    public function test_a_code_is_refused_unless_every_check_is_ticked_on_the_server(): void
    {
        $guardian = $this->phoneGuardian();
        $user = $guardian->user;

        foreach ([[], ['child_name'], ['child_name', 'child_id_and_birth'], ['child_name', 'phone', 'something_else']] as $checks) {
            $this->actingAs($this->registrar)->get("/registrar/accounts/{$user->id}/reset-code/check")->assertOk();
            $this->postCode($this->registrar, $user, $checks)
                ->assertRedirect("/registrar/accounts/{$user->id}/reset-code/check")
                ->assertSessionHasErrors('checks');
        }
        // Without the field at all, and with another kind's checklist.
        $this->actingAs($this->registrar)->post("/registrar/accounts/{$user->id}/reset-code")->assertSessionHasErrors('checks');
        $this->postCode($this->registrar, $user, array_keys(ResetCodeService::CHECKS['student']))->assertSessionHasErrors('checks');
        $this->assertSame(0, PasswordResetCode::count());
        $this->assertSame(0, AuditLog::where('action', 'like', 'Issued reset code%')->count());

        $this->postCode($this->registrar, $user)->assertRedirect("/registrar/accounts/{$user->id}/reset-code");
        $this->assertSame(1, PasswordResetCode::count());
        $this->assertSame(['child_name', 'child_id_and_birth', 'phone'], AuditLog::where('action', 'Issued reset code')->sole()->details['identity_checks']);
    }

    public function test_the_checklist_shows_what_is_on_file_for_a_guardian(): void
    {
        $guardian = $this->phoneGuardian();
        $child = $this->makeStudent();
        $child->update(['student_id_number' => 'A777', 'name' => 'Maung Invented Child', 'date_of_birth' => '2012-05-01']);
        $guardian->students()->attach($child->id, ['is_primary' => true]);

        $page = $this->actingAs($this->registrar)->get("/registrar/accounts/{$guardian->user_id}/reset-code/check")->assertOk()
            ->assertSee('Maung Invented Child · student ID A777 · born 1 May 2012')
            ->assertSee('09400111222');
        $this->assertSame(3, substr_count($page->getContent(), 'name="checks[]"'));
        $this->assertSame(3, substr_count($page->getContent(), ' required class'));
    }

    public function test_a_student_with_only_a_student_id_gets_a_code_and_sets_a_password(): void
    {
        $user = User::create(['name' => 'Ma Invented Student', 'email' => null, 'password' => Hash::make('Secret-pass1'), 'status' => 'Active']);
        $user->forceFill(['password_set_at' => now()])->save();
        $user->assignRole('student');
        $student = $this->makeStudent($user);
        $student->update(['student_id_number' => 'A050']);

        $this->actingAs($this->registrar)->get("/registrar/accounts/{$user->id}/reset-code/check")->assertOk()
            ->assertSee('The student gave their student ID and date of birth, and both match.')
            ->assertSee('student ID A050');
        $prefix = self::prefix($this->registrar);
        $issued = $this->postCode($this->registrar, $user)->assertRedirect("/{$prefix}/{$user->id}/reset-code");
        $shown = $this->get($issued->headers->get('Location'))->assertOk()->assertSee('their student ID');
        preg_match('/data-reset-code[^>]*>([A-Z0-9]{4}-[A-Z0-9]{4})</', $shown->getContent(), $m);
        auth()->logout();

        $this->redeem('a050', $m[1])->assertRedirect('/login');
        $this->post('/login', ['email' => 'A050', 'password' => 'New-pass123'])->assertRedirect();
        $this->assertAuthenticatedAs($user);
    }

    public function test_a_student_account_can_be_given_a_code(): void
    {
        $student = $this->makeAccount('student', 'invented.student@example.com');
        $code = $this->issueCode($this->registrar, $student);

        $this->redeem('invented.student@example.com', $code)->assertRedirect('/login');
    }

    public function test_a_record_without_a_sign_in_role_gets_no_code(): void
    {
        $record = User::create(['name' => 'Invented Hr Record', 'email' => 'hr.record@test.local', 'password' => Hash::make('x'), 'status' => 'Active']);
        $this->actingAs($this->admin)->get("/admin/users/{$record->id}/reset-code/check")->assertForbidden();
        $this->postCode($this->admin, $record, array_keys(ResetCodeService::CHECKS['staff']))->assertForbidden();
        $this->assertSame(0, PasswordResetCode::count());
    }

    public function test_an_inactive_account_gets_no_code(): void
    {
        $guardian = $this->makeGuardian('invented.inactive@example.com', 'Inactive');

        $this->postCode($this->registrar, $guardian->user)->assertRedirect()->assertSessionHas('warning');
        $this->actingAs($this->registrar)->get("/registrar/accounts/{$guardian->user_id}/reset-code/check")
            ->assertRedirect()->assertSessionHas('warning');
        $this->assertSame(0, PasswordResetCode::count());
    }

    // ── Giving a guardian a login ───────────────────────────────────────────────────────────

    public function test_the_registrar_gives_a_guardian_without_a_login_a_phone_login_and_a_code(): void
    {
        $guardian = Guardian::create(['name' => 'U Invented Father', 'relationship' => 'Father', 'phone' => '09 400 222 333']);

        $response = $this->actingAs($this->registrar)
            ->post("/registrar/guardians/{$guardian->id}/login", ['login_phone' => '+95 9 400 222 333'])
            ->assertOk()->assertSee('U Invented Father');
        $this->assertSame(1, preg_match('/data-reset-code[^>]*>([A-Z0-9]{4}-[A-Z0-9]{4})</', $response->getContent(), $m));

        $user = $guardian->fresh()->user;
        $this->assertNull($user->email);
        $this->assertSame('09400222333', $user->login_phone);
        $this->assertSame('Pending', $user->status);
        $this->assertTrue($user->hasRole('guardian'));
        $this->assertSame(1, AuditLog::where('action', 'Enabled guardian login')->where('entity_id', $guardian->id)->count());
        // No checklist here; its own audit entry, so it isn't counted as a reset.
        $this->assertSame(1, AuditLog::where('action', 'Issued reset code at phone-login setup')->where('entity_id', $user->id)->where('user_id', $this->registrar->id)->count());
        $this->assertSame(0, AuditLog::where('action', 'Issued reset code')->count());

        auth()->logout();
        $this->redeem('09 400 222 333', $m[1])->assertRedirect('/login');
        $this->post('/login', ['email' => '09400222333', 'password' => 'New-pass123'])->assertRedirect();
        $this->assertAuthenticatedAs($user);
    }

    public function test_a_number_already_used_as_a_login_is_refused_and_names_the_holder(): void
    {
        $holder = $this->phoneGuardian('09 400 111 222');
        $other = Guardian::create(['name' => 'U Invented Uncle', 'relationship' => 'Uncle', 'phone' => '09 400 111 222']);

        $this->actingAs($this->registrar)->from("/registrar/guardians/{$other->id}")
            ->post("/registrar/guardians/{$other->id}/login", ['login_phone' => '09400111222'])
            ->assertRedirect("/registrar/guardians/{$other->id}")
            ->assertSessionHasErrors('login_phone');
        $this->assertStringContainsString('Daw Invented Phone', session('errors')->first('login_phone'));
        $this->assertSame(route('registrar.guardians.show', $holder), session('phone_holder.url'));
        $this->assertNull($other->fresh()->user_id);

        $this->get("/registrar/guardians/{$other->id}")->assertSee('open their page', false);
    }

    public function test_a_phone_login_can_be_changed_but_not_removed_without_an_email(): void
    {
        $guardian = $this->phoneGuardian();

        $this->actingAs($this->registrar)->put("/registrar/guardians/{$guardian->id}/login-phone", ['login_phone' => '09 400 333 444'])
            ->assertSessionHas('status');
        $this->assertSame('09400333444', $guardian->user->fresh()->login_phone);

        $this->put("/registrar/guardians/{$guardian->id}/login-phone", ['login_phone' => ''])->assertSessionHas('warning');
        $this->assertSame('09400333444', $guardian->user->fresh()->login_phone);

        $guardian->user->forceFill(['email' => 'invented.phone@example.com'])->save();
        $this->put("/registrar/guardians/{$guardian->id}/login-phone", ['login_phone' => ''])->assertSessionHas('status');
        $this->assertNull($guardian->user->fresh()->login_phone);
    }

    public function test_a_guardian_with_a_phone_login_can_be_edited_without_an_email(): void
    {
        $guardian = $this->phoneGuardian();

        $this->actingAs($this->registrar)->put("/registrar/guardians/{$guardian->id}", [
            'name' => 'Daw Invented Renamed', 'email' => '', 'relationship' => 'Mother', 'phone' => '09 400 111 222',
        ])->assertSessionHasNoErrors();
        $this->assertSame('Daw Invented Renamed', $guardian->user->fresh()->name);
        $this->assertNull($guardian->user->fresh()->email);
    }

    // ── No links while mail isn't set up ────────────────────────────────────────────────────

    public function test_without_real_mail_no_invite_or_reset_link_is_created_or_logged(): void
    {
        $this->assertFalse(MailSetup::configured());
        $logged = [];
        Event::listen(MessageLogged::class, function (MessageLogged $e) use (&$logged) {
            $logged[] = $e->message.' '.json_encode($e->context);
        });

        $this->actingAs($this->registrar)->post('/registrar/guardians', [
            'name' => 'Daw Invented Newmother', 'email' => 'invented.newmother@example.com', 'relationship' => 'Mother', 'phone' => '09 400 444 555',
        ])->assertSessionHas('status');
        $created = User::where('email', 'invented.newmother@example.com')->sole();

        $this->actingAs($this->admin)->post("/admin/users/{$created->id}/reset-password")->assertSessionHas('warning');
        auth()->logout();
        $this->post('/forgot-password', ['email' => 'invented.newmother@example.com'])->assertRedirect('/forgot-password');

        $this->assertSame(0, DB::table('password_reset_tokens')->count());
        $all = implode("\n", $logged);
        $this->assertStringNotContainsString('reset-password', $all);
        $this->assertStringNotContainsString('invented.newmother', $all);
    }

    public function test_forgot_password_says_the_same_for_an_unknown_address(): void
    {
        $this->makeGuardian('invented.known@example.com');
        $known = $this->post('/forgot-password', ['email' => 'invented.known@example.com']);
        $unknown = $this->post('/forgot-password', ['email' => 'nobody@example.com']);
        $known->assertRedirect('/forgot-password')->assertSessionHasNoErrors()->assertSessionMissing('warning')->assertSessionMissing('status');
        $unknown->assertRedirect('/forgot-password')->assertSessionHasNoErrors()->assertSessionMissing('warning')->assertSessionMissing('status');
    }

    public function test_without_mail_forgot_password_says_to_contact_the_office_and_shows_the_code_form(): void
    {
        $this->assertFalse(MailSetup::configured());
        $page = $this->get('/forgot-password')->assertOk()
            ->assertSee('Contact the school office for a reset code.')
            ->assertSee('data-reset-code-form', false)
            ->assertSee('Student ID, phone number or staff email')
            ->assertDontSee('data-email-form', false)
            ->assertDontSee('Send reset link');
        // Nothing about e-mail apart from the sign-in label "staff email".
        $text = str_ireplace('staff email', '', strip_tags($page->getContent()));
        $this->assertDoesNotMatchRegularExpression('/e-?mail/i', $text);

        $page = $this->get('/forgot-password?lang=my');
        $page = $this->get('/forgot-password')->assertOk()
            ->assertSee('ပြန်လည်သတ်မှတ်ရန် ကုဒ်အတွက် ကျောင်းရုံးသို့ ဆက်သွယ်ပါ။')
            ->assertSee('data-reset-code-form', false)
            ->assertSee('<html lang="my">', false);
        $text = str_replace(['ဝန်ထမ်း အီးမေးလ်', 'Help (user manual, in English)'], '', strip_tags($page->getContent()));
        $this->assertStringNotContainsString('အီးမေးလ်', $text);
        $this->assertDoesNotMatchRegularExpression('/e-?mail/i', $text);
    }

    public function test_a_code_entered_on_forgot_password_sets_the_password_and_errors_come_back_there(): void
    {
        $guardian = $this->phoneGuardian();
        $code = $this->issueCode($this->registrar, $guardian->user);

        $this->from('/forgot-password')->redeem('09400111222', 'WRON-GCOD')
            ->assertRedirect('/forgot-password')->assertSessionHasErrors(['code' => ResetCodeService::WRONG]);
        $this->get('/forgot-password')->assertSee(ResetCodeService::WRONG, false);
        $this->from('/forgot-password')->redeem('09400111222', $code)->assertRedirect('/login');
        $this->assertTrue(Hash::check('New-pass123', $guardian->user->fresh()->password));
    }

    public function test_with_real_mail_forgot_password_shows_the_email_form_and_the_office(): void
    {
        $this->useRealMail();
        $this->get('/forgot-password')->assertOk()
            ->assertSee('data-email-form', false)
            ->assertSee("No email, or can't reach it? Contact the school office for a reset code.")
            ->assertSee('I have a reset code');
    }

    public function test_without_mail_the_login_page_has_one_link_to_the_reset_code_page(): void
    {
        $this->assertFalse(MailSetup::configured());
        $html = $this->get('/login')->assertOk()
            ->assertSee('Forgot password? Ask the office for a reset code')
            ->assertDontSee('Forgot your password?')
            ->assertDontSee('I have a reset code')
            ->getContent();
        $this->assertSame(1, substr_count($html, 'data-reset-code-link'));
        $this->assertMatchesRegularExpression('#<a href="'.preg_quote(route('password.code'), '#').'"[^>]*data-reset-code-link>#', $html);
        $this->assertStringNotContainsString('href="'.route('password.request').'"', $html);

        $this->get('/login?lang=my');
        $this->get('/login')->assertOk()
            ->assertSee('စကားဝှက် မေ့နေပါသလား။ ပြန်လည်သတ်မှတ်ရန် ကုဒ်ကို ကျောင်းရုံးတွင် တောင်းပါ')
            ->assertDontSee('ပြန်လည်သတ်မှတ်ရန် ကုဒ် ရှိပါသည်');
    }

    public function test_with_real_mail_the_login_page_keeps_both_links(): void
    {
        $this->useRealMail();
        $html = $this->get('/login')->assertOk()
            ->assertSee('Forgot your password?')
            ->assertSee('I have a reset code')
            ->assertDontSee('Ask the office for a reset code')
            ->getContent();
        $this->assertStringContainsString('href="'.route('password.request').'"', $html);
        $this->assertMatchesRegularExpression('#<a href="'.preg_quote(route('password.code'), '#').'"[^>]*data-reset-code-link>#', $html);
    }

    public function test_forgot_password_opened_directly_has_the_same_footer_as_the_reset_code_page(): void
    {
        $this->assertFalse(MailSetup::configured());
        $year = now()->year;
        $help = HelpController::urlFor('sign-in');
        foreach (['/forgot-password', '/reset-code'] as $path) {
            $html = $this->get($path)->assertOk()
                ->assertSee('data-reset-code-form', false)
                ->assertSee('© '.$year.' '.SchoolProfile::current()->nameEn(), false)
                ->getContent();
            $this->assertMatchesRegularExpression('#<a href="'.preg_quote($help, '#').'"[^>]*data-help-link>#', $html, $path);
        }
        // The office note and "when you have the code" are one block.
        $this->get('/forgot-password')->assertSee('data-contact-office', false)
            ->assertSeeInOrder(['Contact the school office for a reset code.', 'When you have the code, enter it below']);
    }

    public function test_with_real_mail_forgot_password_still_sends_the_link(): void
    {
        $this->useRealMail();
        Notification::fake();
        $guardian = $this->makeGuardian('invented.mailed@example.com');

        $this->post('/forgot-password', ['email' => 'invented.mailed@example.com'])->assertSessionHas('status');
        Notification::assertSentTo($guardian->user, ResetPassword::class);
    }

    public function test_mail_counts_as_set_up_only_with_a_complete_smtp_configuration(): void
    {
        $this->assertFalse(MailSetup::configured());
        config(['mail.default' => 'smtp']);
        $this->assertFalse(MailSetup::configured());
        $this->useRealMail();
        $this->assertTrue(MailSetup::configured());
        config(['mail.from.address' => 'hello@example.com']);
        $this->assertFalse(MailSetup::configured());
    }

    public function test_an_email_notice_to_an_account_without_email_is_skipped(): void
    {
        Mail::fake();
        app(NotificationService::class)->sendEmail(null, new MailTestMail('Invented Sender'));
        app(NotificationService::class)->sendEmail('', new MailTestMail('Invented Sender'));
        Mail::assertNothingSent();
    }

    // ── Erasure of a guardian without a login ───────────────────────────────────────────────

    public function test_the_admin_erases_a_guardian_without_a_login_by_record_number(): void
    {
        $guardian = Guardian::create(['name' => 'U Invented Erasable', 'relationship' => 'Father', 'phone' => '09 400 666 777']);

        $this->actingAs($this->admin)->post('/admin/retention-actions', ['current_password' => 'password', 
            'subject_type' => 'guardian', 'identifier' => 'G-'.$guardian->id, 'reason' => 'Invented erasure request',
        ])->assertSessionHas('status');

        $fresh = $guardian->fresh();
        $this->assertNotSame('U Invented Erasable', $fresh->name);
        $this->assertNull($fresh->phone);
    }

    public function test_erasing_by_phone_clears_the_phone_login_and_cancels_codes(): void
    {
        $guardian = $this->phoneGuardian('09 400 888 999');
        $this->issueCode($this->registrar, $guardian->user);

        $this->actingAs($this->admin)->post('/admin/retention-actions', ['current_password' => 'password', 
            'subject_type' => 'guardian', 'identifier' => '+95 9 400 888 999', 'reason' => 'Invented erasure request',
        ])->assertSessionHas('status');

        $user = $guardian->user->fresh();
        $this->assertNull($user->login_phone);
        $this->assertSame('Inactive', $user->status);
        $this->assertSame(0, PasswordResetCode::live()->count());
    }

    public function test_two_guardians_with_the_same_phone_are_listed_instead_of_erased(): void
    {
        $a = Guardian::create(['name' => 'U Invented One', 'relationship' => 'Father', 'phone' => '09 400 121 212']);
        $b = Guardian::create(['name' => 'U Invented Two', 'relationship' => 'Uncle', 'phone' => '+95 9 400 121 212']);

        $this->actingAs($this->admin)->post('/admin/retention-actions', ['current_password' => 'password', 
            'subject_type' => 'guardian', 'identifier' => '09400121212', 'reason' => 'Invented erasure request',
        ])->assertSessionHasErrors('identifier');
        $this->assertStringContainsString("G-{$a->id}", session('errors')->first('identifier'));
        $this->assertStringContainsString("G-{$b->id}", session('errors')->first('identifier'));
        $this->assertSame('U Invented One', $a->fresh()->name);
    }

    // ── Migration and mail test ─────────────────────────────────────────────────────────────

    public function test_the_login_phone_migration_refuses_to_roll_back_with_accounts_without_email(): void
    {
        $this->phoneGuardian();
        $migration = require database_path('migrations/2027_02_20_090000_add_login_phone_to_users.php');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('have no e-mail');
        $migration->down();
    }

    public function test_the_mail_test_page_sends_nothing_while_mail_is_not_set_up(): void
    {
        Mail::fake();
        $this->actingAs($this->admin)->get('/admin/mail-test')->assertOk()
            ->assertSee('data-mail-state="not-configured"', false)
            ->assertDontSee('not-a-real-password');

        $this->post('/admin/mail-test', ['to' => 'invented.admin@example.com'])->assertSessionHas('warning');
        Mail::assertNothingSent();
    }

    public function test_the_mail_test_page_sends_one_test_when_mail_is_set_up(): void
    {
        $this->useRealMail();
        Mail::fake();
        $this->actingAs($this->admin)->get('/admin/mail-test')->assertOk()
            ->assertSee('data-mail-state="configured"', false)
            ->assertSee('smtp.example.test')
            ->assertDontSee('not-a-real-password');

        $this->post('/admin/mail-test', ['to' => 'invented.admin@example.com'])->assertSessionHas('status');
        Mail::assertSent(MailTestMail::class, fn ($m) => $m->hasTo('invented.admin@example.com'));
        $details = AuditLog::where('action', 'Sent mail test')->sole()->details;
        $this->assertStringNotContainsString('invented.admin@', json_encode($details));

        $this->actingAs($this->registrar)->get('/admin/mail-test')->assertForbidden();
    }

    // ── Usability review MY-1: the sign-in page in English and Myanmar ─────────────────────

    public function test_the_sign_in_page_and_its_errors_are_in_myanmar_and_the_portals_stay_english(): void
    {
        // English by default, as before.
        $this->get('/login')->assertOk()->assertSee('Sign in to your account')->assertSee('<html lang="en">', false)->assertSee('data-language-switch', false);

        // ?lang=my is remembered; the page and the system name are in Myanmar.
        $this->get('/login?lang=my')->assertRedirect('/login');
        $this->get('/login')->assertOk()->assertSee('<html lang="my">', false)
            ->assertSee('သင့်အကောင့်သို့ ဝင်ပါ')->assertSee('ပေါင်းစပ် ကျောင်းစီမံခန့်ခွဲမှုစနစ်')
            ->assertSee('စကားဝှက် မေ့နေပါသလား။ ပြန်လည်သတ်မှတ်ရန် ကုဒ်ကို ကျောင်းရုံးတွင် တောင်းပါ')->assertDontSee('Sign in to your account');

        // Error messages too: empty fields, wrong password, a disabled account.
        $this->from('/login')->post('/login', ['email' => '', 'password' => ''])
            ->assertSessionHasErrors(['email' => 'အီးမေးလ်လိပ်စာ၊ ဖုန်းနံပါတ် သို့မဟုတ် ကျောင်းသား ID ကို ထည့်ပါ။', 'password' => 'စကားဝှက် ကို ဖြည့်ရန် လိုအပ်ပါသည်။']);
        $this->from('/login')->post('/login', ['email' => 'admin@test.local', 'password' => 'wrong-one'])
            ->assertSessionHasErrors(['email' => 'ဤအချက်အလက်များသည် ကျောင်း၏ မှတ်တမ်းနှင့် မကိုက်ညီပါ။']);
        $this->makeAccount('teacher', 'off@test.local', 'Inactive', true);
        $this->from('/login')->post('/login', ['email' => 'off@test.local', 'password' => 'password'])
            ->assertSessionHasErrors(['email' => 'ဤအကောင့်ကို အသုံးပြု၍ မရသေးပါ။ Admin ရုံးကို ဆက်သွယ်ပါ။']);

        // Signing in with Myanmar chosen: the staff pages stay in English.
        $this->post('/login', ['email' => 'admin@test.local', 'password' => 'password'])->assertRedirect();
        $page = $this->get('/admin/dashboard')->assertOk();
        $page->assertSee('<html lang="en"', false);
        $this->assertStringNotContainsString('သင့်အကောင့်', $page->getContent());
    }

    public function test_english_sign_in_errors_are_unchanged(): void
    {
        $this->from('/login')->post('/login', ['email' => '', 'password' => 'x'])
            ->assertSessionHasErrors(['email' => 'Enter your e-mail address, phone number or student ID.']);
        $this->from('/login')->post('/login', ['email' => 'admin@test.local', 'password' => 'wrong-one'])
            ->assertSessionHasErrors(['email' => 'These credentials do not match our records.']);
    }

    public function test_the_public_forms_have_myanmar_messages_for_every_rule_they_use(): void
    {
        // MY-3: a rule without a Myanmar line falls back to English mid-page.
        $rules = ['accepted', 'after', 'array', 'before', 'before_or_equal', 'boolean', 'confirmed', 'date', 'email', 'in', 'integer',
            'max.string', 'max.file', 'min.string', 'regex', 'required', 'required_if', 'string', 'file', 'mimes', 'uploaded', 'digits', 'numeric',
            'password.letters', 'password.mixed', 'password.numbers'];
        foreach ($rules as $rule) {
            $this->assertTrue(trans()->hasForLocale("validation.{$rule}", 'my'), "No Myanmar message for {$rule}");
        }
        foreach (['sent', 'user', 'token', 'throttled', 'reset'] as $key) {
            $this->assertTrue(trans()->hasForLocale("passwords.{$key}", 'my'), "No Myanmar password message {$key}");
        }

        // Forgot password, in Myanmar with mail set up: the field name is in Myanmar too (MY-2: the system name).
        $this->useRealMail();
        $this->get('/forgot-password?lang=my');
        $this->get('/forgot-password')->assertSee('ပေါင်းစပ် ကျောင်းစီမံခန့်ခွဲမှုစနစ်');
        $this->from('/forgot-password')->post('/forgot-password', ['email' => ''])
            ->assertSessionHasErrors(['email' => 'အီးမေးလ် ကို ဖြည့်ရန် လိုအပ်ပါသည်။']);
        $this->from('/forgot-password')->post('/forgot-password', ['email' => 'not-an-address'])
            ->assertSessionHasErrors(['email' => 'အီးမေးလ် သည် မှန်ကန်သော အီးမေးလ်လိပ်စာ ဖြစ်ရပါမည်။']);
    }
}
