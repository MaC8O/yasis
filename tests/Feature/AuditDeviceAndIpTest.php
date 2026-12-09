<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Services\AuditIntegrityService;
use App\Support\DeviceDescription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Feature\Concerns\MakesPortalAccounts;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * Audit IP and device: no proxy is trusted, so a made-up X-Forwarded-For never chooses the
 * recorded IP or the sign-in limit's address; each entry carries a short browser and device
 * description; a failed sign-in on an existing account is audited without anything typed.
 */
class AuditDeviceAndIpTest extends TestCase
{
    use MakesPortalAccounts;
    use RefreshDatabase;
    use SeedsCoreData;

    private const ANDROID_CHROME = 'Mozilla/5.0 (Linux; Android 14; SM-A546E) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Mobile Safari/537.36';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
    }

    public function test_a_fake_x_forwarded_for_does_not_change_the_recorded_ip(): void
    {
        $user = $this->makeAccount('teacher', 'teacher@test.local');
        $request = $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.10'])
            ->withHeaders(['X-Forwarded-For' => '203.0.113.77', 'X-Real-IP' => '203.0.113.78', 'User-Agent' => self::ANDROID_CHROME]);

        $request->post('/login', ['email' => 'teacher@test.local', 'password' => 'wrong-password'])->assertSessionHasErrors('email');
        $failed = AuditLog::where('action', 'Failed sign-in')->sole();
        $this->assertSame('198.51.100.10', $failed->ip_address);

        // The sign-in limit counts the real address, not the header's.
        $this->assertSame(1, RateLimiter::attempts('login-ip:198.51.100.10'));
        $this->assertSame(0, RateLimiter::attempts('login-ip:203.0.113.77'));

        $request->post('/login', ['email' => 'teacher@test.local', 'password' => 'password']);
        $this->assertAuthenticatedAs($user);
        $this->assertSame('198.51.100.10', AuditLog::where('action', 'Logged in')->sole()->ip_address);
    }

    public function test_browser_and_device_are_saved_with_an_audit_entry_and_shown(): void
    {
        $this->makeAccount('teacher', 'teacher@test.local');
        $this->withHeader('User-Agent', self::ANDROID_CHROME)
            ->post('/login', ['email' => 'teacher@test.local', 'password' => 'password']);
        $entry = AuditLog::where('action', 'Logged in')->sole();
        $this->assertSame('Chrome on Android', $entry->device);
        $this->assertSame(self::ANDROID_CHROME, $entry->user_agent);

        $admin = $this->makeAccount('admin', 'admin@test.local');
        $this->actingAs($admin)->get('/admin/audit-logs')->assertOk()->assertSee('Chrome on Android');
        $this->get('/admin/audit-logs?search=Android')->assertOk()->assertSee('Chrome on Android');

        // The device stays outside the hash: the chain verifies, and still verifies after a backfill.
        $this->assertTrue(app(AuditIntegrityService::class)->verify()['ok'] ?? false);
        DB::table('audit_logs')->update(['device' => 'Changed later']);
        $this->assertTrue(app(AuditIntegrityService::class)->verify()['ok'] ?? false);
    }

    public function test_a_failed_sign_in_is_audited_for_existing_accounts_only_and_stores_nothing_typed(): void
    {
        $user = $this->makeAccount('teacher', 'teacher@test.local');
        $this->withHeader('User-Agent', self::ANDROID_CHROME)
            ->post('/login', ['email' => 'teacher@test.local', 'password' => 'Typed-Secret-123'])->assertSessionHasErrors('email');

        $entry = AuditLog::where('action', 'Failed sign-in')->sole();
        $this->assertSame($user->id, $entry->user_id);
        $this->assertSame('Chrome on Android', $entry->device);
        $this->assertSame('Authentication', $entry->category);
        $stored = json_encode($entry->getAttributes());
        $this->assertStringNotContainsString('Typed-Secret-123', $stored);
        $this->assertStringNotContainsString('teacher@test.local', $stored);

        // An unknown sign-in name is counted only.
        $this->post('/login', ['email' => 'nobody@test.local', 'password' => 'Typed-Secret-456'])->assertSessionHasErrors('email');
        $this->assertSame(1, AuditLog::where('action', 'Failed sign-in')->count());
        $this->assertStringNotContainsString('nobody@test.local', json_encode(AuditLog::all()->map->getAttributes()));
    }

    public function test_the_device_description(): void
    {
        $cases = [
            self::ANDROID_CHROME => 'Chrome on Android',
            'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 Safari/604.1' => 'Safari on iPhone',
            'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36 Edg/131.0.0.0' => 'Edge on Windows',
            'Mozilla/5.0 (Macintosh; Intel Mac OS X 14.5; rv:132.0) Gecko/20100101 Firefox/132.0' => 'Firefox on Mac',
            'Mozilla/5.0 (Linux; Android 13; SAMSUNG SM-A135F) AppleWebKit/537.36 (KHTML, like Gecko) SamsungBrowser/26.0 Chrome/122.0.0.0 Mobile Safari/537.36' => 'Samsung Internet on Android',
            'curl/8.9.1' => 'curl',
            '' => null,
        ];
        foreach ($cases as $agent => $expected) {
            $this->assertSame($expected, DeviceDescription::from($agent), $agent);
        }
        $this->assertLessThanOrEqual(DeviceDescription::MAX, mb_strlen(DeviceDescription::from(str_repeat('x', 900))));
    }
}
