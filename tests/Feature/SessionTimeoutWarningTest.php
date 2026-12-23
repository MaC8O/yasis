<?php

namespace Tests\Feature;

use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\MakesPortalAccounts;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * Admin review, December 2026: a warning before the idle sign-out, in every portal. The server
 * keeps the limit: only real activity extends it, and an old "Remember me" cookie signs nobody in.
 */
class SessionTimeoutWarningTest extends TestCase
{
    use MakesPortalAccounts, RefreshDatabase, SeedsCoreData;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeSecond(); // the seconds left are compared exactly, so a tick mid-test must not count
        $this->seedRoles();
        SystemSetting::set('session_timeout_minutes', '10');
        $this->user = $this->makeStaff('admin', 'Admin', 'admin@test.local')->user;
    }

    public function test_every_portal_and_the_first_password_page_carry_the_warning(): void
    {
        foreach (['admin', 'principal', 'vp_academic', 'registrar', 'teacher', 'treasurer', 'hr_office', 'guardian', 'student'] as $role) {
            $account = $this->makeAccount($role, "warn.{$role}@test.local");
            $this->actingAs($account)->get(route('notifications.index'))->assertOk()
                ->assertSee('data-session-timer data-seconds="600"', false)->assertSee('Stay signed in');
        }
        $this->user->forceFill(['must_reset_password' => true])->save();
        $this->actingAs($this->user)->get(route('password.set'))->assertOk()->assertSee('data-session-timer', false);
        $this->getJson(route('session.status'))->assertOk();
        Auth::logout();
        $this->get('/login')->assertDontSee('data-session-timer', false);
    }

    public function test_asking_how_long_is_left_never_extends_the_session(): void
    {
        $this->actingAs($this->user)->get(route('notifications.index'))->assertOk();
        $this->travel(6)->minutes();
        $this->getJson(route('session.status'))->assertOk()->assertJson(['seconds_left' => 240]);
        $this->travel(5)->minutes();
        $this->getJson(route('session.status'))->assertUnauthorized();
        $this->assertGuest();
    }

    public function test_staying_signed_in_starts_the_limit_again(): void
    {
        $this->actingAs($this->user)->get(route('notifications.index'))->assertOk();
        $this->travel(9)->minutes();
        $this->postJson(route('session.keep-alive'))->assertOk()->assertJson(['seconds_left' => 600]);
        $this->travel(9)->minutes();
        $this->get(route('notifications.index'))->assertOk();
    }

    public function test_the_server_refuses_to_revive_a_session_past_the_limit(): void
    {
        $this->actingAs($this->user)->get(route('notifications.index'))->assertOk();
        $this->travel(10)->minutes();
        $this->postJson(route('session.keep-alive'))->assertUnauthorized();
        $this->assertGuest();
        $this->get('/login?timed_out=1')->assertOk()->assertSee('no activity for a while');
    }

    public function test_an_open_application_form_does_not_keep_a_staff_session_alive(): void
    {
        SystemSetting::set('online_registration_enabled', '1');
        $this->actingAs($this->user)->get(route('notifications.index'))->assertOk();
        $this->travel(6)->minutes();
        $this->getJson(route('apply.keep-alive'));
        $this->getJson(route('session.status'))->assertJson(['seconds_left' => 240]);
    }

    public function test_a_limit_above_the_servers_session_lifetime_really_applies(): void
    {
        SystemSetting::set('session_timeout_minutes', '60');
        $this->useStoredSessions(30);
        $cookie = $this->signInForCookie();

        foreach ([45, 59] as $minutes) {
            $this->travel($minutes)->minutes();
            $this->startNewRequest(30);
            // Any other visitor's request may clear old sessions: it must not take this one.
            config(['session.lottery' => [1, 1]]);
            $this->withCookie(config('session.cookie'), '')->get('/login')->assertOk();
            $this->startNewRequest(30);
            $this->withCookie(config('session.cookie'), $cookie)->get(route('notifications.index'))->assertOk();
        }
        $this->travel(60)->minutes();
        $this->startNewRequest(30);
        $this->withCookie(config('session.cookie'), $cookie)->get(route('notifications.index'))->assertRedirect(route('login'));
        $this->assertDatabaseMissing('sessions', ['id' => $cookie]);
    }

    public function test_a_limit_below_the_servers_session_lifetime_still_signs_out(): void
    {
        $this->useStoredSessions(30);
        $cookie = $this->signInForCookie();
        $this->travel(11)->minutes();
        $this->startNewRequest(30);
        $out = $this->withCookie(config('session.cookie'), $cookie)->get(route('notifications.index'))->assertRedirect(route('login'));
        $this->startNewRequest(30);
        $this->withCookie(config('session.cookie'), $out->getCookie(config('session.cookie'))->getValue())->get('/login')
            ->assertOk()->assertSee('You were signed out after 10 minutes of inactivity. Please sign in again.');
    }

    public function test_the_idle_time_starts_at_sign_in_and_a_visitor_keeps_the_servers_cookie_lifetime(): void
    {
        SystemSetting::set('session_timeout_minutes', '60');
        $this->useStoredSessions(30);
        $visitor = $this->get('/login')->assertOk()->getCookie(config('session.cookie'));
        $this->assertSame(now()->addMinutes(30)->timestamp, $visitor->getExpiresTime());

        $this->startNewRequest(30);
        $id = $this->post('/login', ['email' => 'admin@test.local', 'password' => 'password'])->assertRedirect('/admin/dashboard')
            ->getCookie(config('session.cookie'))->getValue();
        // No page was opened after signing in.
        $this->travel(61)->minutes();
        $this->startNewRequest(30);
        $this->withCookie(config('session.cookie'), $id)->get(route('notifications.index'))->assertRedirect(route('login'));
    }

    /** Sessions kept in the database, as on the server (the other tests keep them in memory). */
    private function useStoredSessions(int $serverLifetime): void
    {
        config(['session.driver' => 'database']);
        $this->startNewRequest($serverLifetime);
    }

    /** What a new PHP request starts with: the .env lifetime, no open session store, nobody signed in yet. */
    private function startNewRequest(int $serverLifetime): void
    {
        config(['session.lifetime' => $serverLifetime, 'session.lottery' => [0, 100]]);
        $this->app['session']->forgetDrivers();
        $this->app->forgetInstance('session.store');
        $this->app->forgetInstance('redirect'); // it keeps the session store it was made with
        $this->app['auth']->forgetGuards();
    }

    private function signInForCookie(): string
    {
        $response = $this->post('/login', ['email' => 'admin@test.local', 'password' => 'password'])->assertRedirect('/admin/dashboard');
        $id = $response->getCookie(config('session.cookie'))->getValue();
        $this->assertDatabaseHas('sessions', ['id' => $id]);
        // The dashboard the sign-in leads to: the first activity.
        $this->startNewRequest(30);
        $this->withCookie(config('session.cookie'), $id)->get(route('notifications.index'))->assertOk();

        return $id;
    }

    public function test_a_visitor_gets_no_answer(): void
    {
        $this->getJson(route('session.status'))->assertUnauthorized();
        $this->postJson(route('session.keep-alive'))->assertUnauthorized();
    }

    public function test_an_old_remember_cookie_signs_nobody_in(): void
    {
        // The cookie as Laravel made it before: account id, its remember token and its password hash.
        $this->user->forceFill(['remember_token' => $token = Str::random(60)])->save();
        $guard = Auth::guard('web');
        $cookie = [$guard->getRecallerName() => $this->user->id.'|'.$token.'|'.$guard->hashPasswordForCookie($this->user->getAuthPassword())];
        $dashboard = route('admin.dashboard');

        // The same cookie does sign in with Laravel's own provider, so the cookie itself is a good one.
        $guard->setProvider(new \Illuminate\Auth\EloquentUserProvider(app('hash'), User::class));
        $this->withCookies($cookie)->get($dashboard)->assertOk();

        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->withCookies($cookie)->get($dashboard)->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_signing_in_offers_and_sets_no_remember_cookie(): void
    {
        $this->get('/login')->assertOk()->assertDontSee('name="remember"', false)->assertDontSee('Remember me');
        $response = $this->post('/login', ['email' => 'admin@test.local', 'password' => 'password', 'remember' => '1'])->assertRedirect('/admin/dashboard');
        $response->assertCookieMissing(Auth::guard('web')->getRecallerName());
    }
}
