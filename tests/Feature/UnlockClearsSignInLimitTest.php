<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\PhoneNumber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Feature\Concerns\MakesPortalAccounts;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * Finding 1 of the QA report of 4 December 2026: after the Admin pressed Unlock the person still
 * got "Too many failed sign-in attempts" for the lockout minutes, because the per-login limit was
 * kept. Unlock (and a password the Admin sets) now clears it for the e-mail and the phone login.
 * All names and numbers are invented.
 */
class UnlockClearsSignInLimitTest extends TestCase
{
    use MakesPortalAccounts, RefreshDatabase, SeedsCoreData;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->admin = $this->makeAccount('admin', 'admin@test.local');
    }

    private function failFiveTimes(string $login): void
    {
        for ($i = 1; $i <= 5; $i++) {
            $this->post('/login', ['email' => $login, 'password' => "wrong-{$i}"]);
        }
        $this->post('/login', ['email' => $login, 'password' => 'wrong-6'])->assertSessionHasErrors('email');
    }

    private function unlock(User $user): void
    {
        $this->actingAs($this->admin)->post("/admin/users/{$user->id}/unlock")->assertSessionHas('status');
        auth()->logout();
        $this->flushSession();
    }

    public function test_after_unlock_the_right_password_signs_in_straight_away_by_email(): void
    {
        $teacher = $this->makeStaff('teacher', 'Teacher', 'invented.teacher@test.local')->user;
        $this->failFiveTimes('invented.teacher@test.local');
        $this->assertNotNull($teacher->fresh()->locked_until);

        // Before the fix: still "Too many failed sign-in attempts for this e-mail or phone number."
        $this->unlock($teacher);

        $this->post('/login', ['email' => 'Invented.Teacher@test.local', 'password' => 'password'])->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($teacher);
    }

    public function test_after_unlock_a_phone_login_signs_in_straight_away_in_any_format(): void
    {
        $guardian = User::create(['name' => 'Daw Invented Phone', 'email' => null, 'password' => Hash::make('Secret-pass1'), 'status' => 'Active']);
        $guardian->forceFill(['login_phone' => PhoneNumber::normalize('09 400 111 222'), 'password_set_at' => now()])->save();
        $guardian->assignRole('guardian');

        $this->failFiveTimes('09 400 111 222');
        $this->unlock($guardian);

        $this->post('/login', ['email' => '+959400111222', 'password' => 'Secret-pass1'])->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($guardian);
    }

    public function test_without_an_unlock_the_limit_still_holds(): void
    {
        $teacher = $this->makeStaff('teacher', 'Teacher', 'invented.teacher@test.local')->user;
        $this->failFiveTimes('invented.teacher@test.local');
        $teacher->forceFill(['locked_until' => null, 'failed_login_attempts' => 0])->save(); // the lock itself ran out

        $this->post('/login', ['email' => 'invented.teacher@test.local', 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_a_password_set_by_the_admin_also_clears_the_limit(): void
    {
        $teacher = $this->makeStaff('teacher', 'Teacher', 'invented.teacher@test.local')->user;
        $this->failFiveTimes('invented.teacher@test.local');
        $teacher->forceFill(['locked_until' => null, 'failed_login_attempts' => 0])->save();

        $this->actingAs($this->admin)->post("/admin/users/{$teacher->id}/set-password", [
            'password' => 'Invented-pass9', 'password_confirmation' => 'Invented-pass9',
        ])->assertSessionHasNoErrors();
        auth()->logout();
        $this->flushSession();

        $this->post('/login', ['email' => 'invented.teacher@test.local', 'password' => 'Invented-pass9'])->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($teacher);
    }
}
