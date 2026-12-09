<?php

namespace Tests\Feature;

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

    private function issueCode(User $actor, User $account): string
    {
        $prefix = $actor->hasRole('admin') ? 'admin/users' : 'registrar/accounts';
        // Post-redirect-get (QA finding 7): the POST issues and redirects; the page shows the code once.
        $issued = $this->actingAs($actor)->post("/{$prefix}/{$account->id}/reset-code")->assertRedirect("/{$prefix}/{$account->id}/reset-code");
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

        $issued = $this->actingAs($this->registrar)->post("/registrar/accounts/{$guardian->user_id}/reset-code");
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

        $this->actingAs($this->registrar)->post("/registrar/accounts/{$guardian->user_id}/reset-code")->assertRedirect();
        $this->assertTrue(session()->has($key));

        // The redirect is not followed (another page opens instead): the flash value is dropped.
        $this->get('/registrar/dashboard')->assertOk();
        $this->assertFalse(session()->has($key));
        $this->get("/registrar/accounts/{$guardian->user_id}/reset-code")->assertSee('This code was already shown.');
    }

    public function test_the_code_page_refuses_staff_accounts(): void
    {
        $teacher = $this->makeAccount('teacher', 'teacher@test.local');
        $this->actingAs($this->admin)->get("/admin/users/{$teacher->id}/reset-code")->assertForbidden();
        $this->actingAs($this->registrar)->get("/registrar/accounts/{$teacher->id}/reset-code")->assertForbidden();
    }

    public function test_no_code_for_staff_accounts_and_none_by_the_registrar_outside_family_accounts(): void
    {
        $teacher = $this->makeAccount('teacher', 'teacher@test.local');

        $this->actingAs($this->admin)->post("/admin/users/{$teacher->id}/reset-code")->assertForbidden();
        $this->actingAs($this->registrar)->post("/registrar/accounts/{$teacher->id}/reset-code")->assertForbidden();
        $this->actingAs($this->admin)->post("/admin/users/{$this->registrar->id}/reset-code")->assertForbidden();
        $this->assertSame(0, PasswordResetCode::count());

        // And a staff account can't use one either: no lookup by phone, same wrong-code answer.
        auth()->logout();
        $this->redeem('teacher@test.local', 'ABCD-EFGH')->assertSessionHasErrors(['code' => ResetCodeService::WRONG]);
    }

    public function test_a_student_account_can_be_given_a_code(): void
    {
        $student = $this->makeAccount('student', 'invented.student@example.com');
        $code = $this->issueCode($this->registrar, $student);

        $this->redeem('invented.student@example.com', $code)->assertRedirect('/login');
    }

    public function test_an_inactive_account_gets_no_code(): void
    {
        $guardian = $this->makeGuardian('invented.inactive@example.com', 'Inactive');

        $this->actingAs($this->registrar)->post("/registrar/accounts/{$guardian->user_id}/reset-code")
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
        $this->post('/forgot-password', ['email' => 'invented.newmother@example.com'])
            ->assertSessionHas('warning', fn ($w) => str_contains($w, "Email isn't set up yet"));

        $this->assertSame(0, DB::table('password_reset_tokens')->count());
        $all = implode("\n", $logged);
        $this->assertStringNotContainsString('reset-password', $all);
        $this->assertStringNotContainsString('invented.newmother', $all);
    }

    public function test_forgot_password_says_the_same_for_an_unknown_address(): void
    {
        $this->get('/forgot-password')->assertSee("Email isn't set up yet", false)->assertSee('I have a reset code');
        $this->post('/forgot-password', ['email' => 'nobody@example.com'])
            ->assertSessionHas('warning', fn ($w) => str_contains($w, "Email isn't set up yet"));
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

        $this->actingAs($this->admin)->post('/admin/retention-actions', [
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

        $this->actingAs($this->admin)->post('/admin/retention-actions', [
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

        $this->actingAs($this->admin)->post('/admin/retention-actions', [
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
}
