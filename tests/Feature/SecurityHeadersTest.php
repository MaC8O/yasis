<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Concerns\MakesPortalAccounts;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    use MakesPortalAccounts, RefreshDatabase, SeedsCoreData;

    /** The headers every response carries, however early it was answered. */
    private function assertSecurityHeaders(TestResponse $response): void
    {
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=()');
        $this->assertStringContainsString("frame-ancestors 'self'", (string) $response->headers->get('Content-Security-Policy'));
        $response->assertHeaderMissing('X-Powered-By');
    }

    public function test_security_headers_are_attached_to_web_responses(): void
    {
        // A failed login returns a plain redirect (no @vite view render), which still
        // passes through SecurityHeaders (first in the global middleware).
        $response = $this->from('/login')->post('/login', [
            'email' => 'nobody@test.local',
            'password' => 'wrong-password',
        ]);

        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=()');

        $csp = $response->headers->get('Content-Security-Policy');
        $this->assertNotNull($csp, 'CSP header should be present when the Vite dev server is not hot.');
        $this->assertStringContainsString("default-src 'self'", $csp);
        $this->assertStringContainsString("frame-ancestors 'self'", $csp);
        $this->assertStringContainsString("object-src 'none'", $csp);
    }

    public function test_hsts_is_not_sent_over_plain_http(): void
    {
        $response = $this->from('/login')->post('/login', [
            'email' => 'nobody@test.local',
            'password' => 'wrong-password',
        ]);

        $response->assertHeaderMissing('Strict-Transport-Security');
    }

    public function test_apply_with_online_registration_off_carries_the_headers(): void
    {
        // Registration is off by default: the "not available" page is answered by
        // RequireOnlineRegistration, before the route's other middleware (ZAP baseline, 10 December).
        $this->assertSecurityHeaders($this->get('/apply')->assertOk()->assertSee(__('apply.unavailable.title')));
        $this->assertSecurityHeaders($this->get('/apply/submitted')->assertNotFound());
        $this->assertSecurityHeaders($this->post('/apply/status', ['reference' => 'X'])->assertNotFound());
    }

    public function test_error_pages_carry_the_headers(): void
    {
        $this->assertSecurityHeaders($this->get('/no-such-page')->assertNotFound());
        $this->assertSecurityHeaders($this->put('/login')->assertStatus(405));

        $this->seedRoles();
        $teacher = $this->makeAccount('teacher', 'headers.teacher@test.local');
        $this->assertSecurityHeaders($this->actingAs($teacher)->get('/admin/dashboard')->assertForbidden());
    }

    public function test_early_redirects_carry_the_headers(): void
    {
        // Signed out: the sign-in check sends you to /login.
        $this->assertSecurityHeaders($this->get('/teacher/dashboard')->assertRedirect('/login'));

        // An account deactivated after sign-in is signed out by EnsureAccountIsActive.
        $this->seedRoles();
        $inactive = $this->makeAccount('teacher', 'headers.inactive@test.local', 'Inactive');
        $this->assertSecurityHeaders($this->actingAs($inactive)->get('/teacher/dashboard')->assertRedirect());
    }

    public function test_the_maintenance_page_carries_the_headers(): void
    {
        $this->app->maintenanceMode()->activate([]);
        try {
            $this->assertSecurityHeaders($this->get('/login')->assertStatus(503));
        } finally {
            $this->app->maintenanceMode()->deactivate();
        }
    }

    /** The photo previews need blob: images; every directive, img-src included, is exactly as listed. */
    public function test_only_images_may_come_from_blob_and_every_other_directive_is_unchanged(): void
    {
        $this->assertSame([
            "default-src 'self'",
            "script-src 'self' 'unsafe-inline' 'unsafe-eval'",
            "style-src 'self' 'unsafe-inline'",
            "img-src 'self' data: blob:",
            "font-src 'self'",
            "connect-src 'self'",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'self'",
        ], explode('; ', (string) $this->get('/login')->headers->get('Content-Security-Policy')));
    }
}
