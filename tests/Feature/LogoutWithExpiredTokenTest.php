<?php

namespace Tests\Feature;

use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * Logging out always works: a stale CSRF token on the logout form signs the user out and opens
 * the sign-in page instead of "Page expired" (419). Every other form still gets the 419.
 */
class LogoutWithExpiredTokenTest extends TestCase
{
    use RefreshDatabase, SeedsCoreData;

    protected function setUp(): void
    {
        parent::setUp();

        // Laravel skips the CSRF check in tests; this checks tokens as in a real request.
        $this->app->bind(ValidateCsrfToken::class, fn ($app) => new class($app, $app['encrypter']) extends ValidateCsrfToken
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });

        $this->seedRoles();
        $this->seedAcademicCalendar();
    }

    public function test_logout_with_a_stale_token_signs_out_and_opens_the_sign_in_page(): void
    {
        $admin = $this->makeStaff('admin', 'Admin')->user;

        $this->actingAs($admin)->withSession(['_token' => 'current-token'])
            ->post('/logout', ['_token' => 'token-from-an-old-page'])
            ->assertRedirect('/login');

        $this->assertGuest();
        $this->assertDatabaseHas('audit_logs', ['user_id' => $admin->id, 'action' => 'Logged out']);
        $this->get('/login')->assertOk()->assertSee('name="password"', false);
    }

    public function test_logout_after_the_session_already_ended_opens_the_sign_in_page(): void
    {
        // The session expired, so the browser's old token matches nothing and nobody is signed in.
        $this->withSession(['_token' => 'new-session-token'])
            ->post('/logout', ['_token' => 'token-from-the-expired-session'])
            ->assertRedirect('/login');

        $this->assertGuest();
    }

    public function test_logout_with_a_valid_token_still_works(): void
    {
        $admin = $this->makeStaff('admin', 'Admin')->user;

        $this->actingAs($admin)->withSession(['_token' => 'current-token'])
            ->post('/logout', ['_token' => 'current-token'])
            ->assertRedirect('/login');

        $this->assertGuest();
    }

    public function test_other_forms_still_refuse_a_stale_token(): void
    {
        $admin = $this->makeStaff('admin', 'Admin')->user;

        $this->actingAs($admin)->withSession(['_token' => 'current-token'])
            ->post('/notifications/read', ['_token' => 'token-from-an-old-page'])
            ->assertStatus(419);

        $this->assertAuthenticatedAs($admin);
    }
}
