<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\PasswordResetCode;
use App\Models\User;
use App\Services\ResetCodeService;
use App\Services\UserAccountService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Tests\Feature\Concerns\MakesPortalAccounts;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * Admin review, December 2026: a new password can't be the one the account has now (a temporary one
 * included): at first sign-in, by reset link, by reset code, and when the Admin sets it.
 */
class PasswordReuseTest extends TestCase
{
    use MakesPortalAccounts, RefreshDatabase, SeedsCoreData;

    private const NOW = 'Present-pass-1';

    private const SAME = 'This is the password the account has now. Choose a different one.';

    private User $admin;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->admin = $this->makeStaff('admin', 'Admin', 'admin@test.local')->user;
        $this->user = $this->makeStaff('teacher', 'Teacher', 'teacher@test.local')->user;
        $this->user->forceFill(['password' => self::NOW])->save();
    }

    private function both(string $password): array
    {
        return ['password' => $password, 'password_confirmation' => $password];
    }

    public function test_at_first_sign_in_the_temporary_password_is_refused(): void
    {
        $pending = $this->makeStaff('registrar', 'Registrar', 'pending@test.local')->user;
        $pending->forceFill(['status' => 'Pending', 'password_set_at' => null])->save();
        $temporary = app(UserAccountService::class)->activate($this->admin, $pending);

        $this->actingAs($pending->fresh())->post(route('password.set.update'), $this->both($temporary))->assertSessionHasErrors(['password' => self::SAME]);
        $this->assertTrue($pending->fresh()->must_reset_password);
        $this->post(route('password.set.update'), $this->both('Another-pass-2'))->assertSessionHasNoErrors();
        $this->assertFalse($pending->fresh()->must_reset_password);
    }

    public function test_by_reset_link_it_is_refused_and_the_link_still_works(): void
    {
        $token = Password::createToken($this->user);
        $data = ['token' => $token, 'email' => 'teacher@test.local'];
        $this->from('/reset-password/x')->post(route('password.update'), $data + $this->both(self::NOW))->assertSessionHasErrors(['password' => self::SAME]);
        // Without a working link nobody learns whether a guess was right.
        $this->post(route('password.update'), ['token' => 'made-up'] + $data + $this->both(self::NOW))->assertSessionHasErrors('email')->assertSessionDoesntHaveErrors('password');

        $this->post(route('password.update'), $data + $this->both('Another-pass-2'))->assertRedirect(route('login'));
        $this->assertTrue(Hash::check('Another-pass-2', $this->user->fresh()->password));
    }

    public function test_by_reset_code_it_is_refused_and_the_code_still_works(): void
    {
        $code = app(ResetCodeService::class)->issue($this->admin, $this->user, array_keys(ResetCodeService::checksFor($this->user)));
        $data = ['login' => 'teacher@test.local', 'code' => $code];
        $this->from(route('password.code'))->post(route('password.code.redeem'), ['code' => 'AAAA-AAAA'] + $data + $this->both(self::NOW))
            ->assertSessionHasErrors('code')->assertSessionDoesntHaveErrors('password');

        $this->post(route('password.code.redeem'), $data + $this->both(self::NOW))->assertSessionHasErrors(['password' => self::SAME]);
        $row = PasswordResetCode::where('user_id', $this->user->id)->sole();
        $this->assertNull($row->used_at);
        $this->assertSame(1, $row->failed_attempts); // the wrong code above, not the refused password
        // The code still works, so it isn't kept in the session.
        $this->assertStringNotContainsString($code, json_encode(session()->all()));

        $this->post(route('password.code.redeem'), $data + $this->both('Another-pass-2'))->assertRedirect(route('login'));
        $this->assertTrue(Hash::check('Another-pass-2', $this->user->fresh()->password));
    }

    public function test_when_the_admin_sets_it_the_refusal_is_audited_without_the_password(): void
    {
        $url = route('admin.users.set-password', $this->user);
        $this->actingAs($this->admin)->post($url, $this->both(self::NOW))->assertSessionHasErrors(['password' => self::SAME]);
        $log = AuditLog::where('action', 'Refused a new password for user: the same as their current one')->sole();
        $this->assertSame([$this->admin->id, 'User', $this->user->id], [$log->user_id, $log->entity_type, $log->entity_id]);
        $this->assertStringNotContainsString(self::NOW, $log->toJson());

        // Not told (so nothing to record) when the password already breaks a rule.
        $this->user->forceFill(['password' => 'short'])->save();
        $this->post($url, $this->both('short'))->assertSessionHasErrors('password');
        $this->assertNotContains(self::SAME, session('errors')->get('password'));

        $this->post($url, $this->both('Another-pass-2'))->assertSessionHasNoErrors();
        $this->assertSame(1, AuditLog::where('action', 'like', 'Refused a new password%')->count());
    }

    public function test_the_rule_is_listed_where_a_password_is_replaced(): void
    {
        $rule = 'different from the current or temporary password';
        $this->get(route('password.code'))->assertSee($rule);
        $this->actingAs($this->admin)->get(route('admin.users.edit', $this->user))->assertSee($rule);
        $this->get(route('admin.users.create'))->assertDontSee($rule);
    }
}
