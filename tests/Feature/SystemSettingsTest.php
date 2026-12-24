<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\SystemSettingsController;
use App\Models\AuditLog;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\AuditService;
use App\Services\SchoolLogo;
use App\Support\DeployRecord;
use App\Support\SchoolProfile;
use App\Support\SecurityPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * System Settings: the school profile and logo (with the icons made from it), the security limits,
 * e-mail, system information and backups. Admin only; every change audited.
 */
class SystemSettingsTest extends TestCase
{
    use RefreshDatabase, SeedsCoreData;

    private string $brandingDir;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        // Never the real uploaded logo: a folder of this test's own.
        $this->brandingDir = sys_get_temp_dir().'/isms-branding-test-'.getmypid();
        File::deleteDirectory($this->brandingDir);
        config(['app.branding_dir' => $this->brandingDir]);
        $this->seedRoles();
        $this->admin = $this->makeStaff('admin', 'Admin')->user;
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->brandingDir);
        File::deleteDirectory($this->brandingDir.'.new');
        parent::tearDown();
    }

    private function png(int $width = 300, int $height = 200, string $name = 'logo.png'): UploadedFile
    {
        $image = imagecreatetruecolor($width, $height);
        imagefilledrectangle($image, 0, 0, $width, $height, imagecolorallocate($image, 20, 90, 60));
        $path = tempnam(sys_get_temp_dir(), 'logo');
        imagepng($image, $path);

        return new UploadedFile($path, $name, 'image/png', null, true);
    }

    public function test_the_page_has_the_five_sections_and_none_of_the_settings_that_did_nothing(): void
    {
        $page = $this->actingAs($this->admin)->get(route('admin.settings.index'))->assertOk();
        foreach (['School profile', 'Security', 'Email', 'System information', 'Backups', 'School name (Myanmar)', 'Setting up mail', 'Check now'] as $text) {
            $page->assertSee($text);
        }
        foreach (['SMTP host', 'Maintenance mode', 'Date format', 'Week starts on', 'Absence alerts to guardians', 'Short name / acronym', 'Established year'] as $gone) {
            $page->assertDontSee($gone);
        }
    }

    public function test_a_profile_change_is_audited_field_by_field_and_used_everywhere(): void
    {
        $this->actingAs($this->admin)->post(route('admin.settings.update'), [
            'institution_name' => 'Yangon Adventist Seminary International School',
            'institution_name_my' => 'ရန်ကုန် အက်ဒ်ဗင်တစ် စီမီနာရီ',
            'institution_address' => '34, Natmauk Lane (1) Bahan, Yangon 11201',
            'institution_phone' => '09 787 6666 19',
            'institution_email' => 'info@yasis.education',
        ])->assertSessionHasNoErrors();

        $entry = AuditLog::where('action', 'Updated system settings')->sole();
        $this->assertSame(['from' => 'Yangon Adventist Seminary', 'to' => 'Yangon Adventist Seminary International School'], $entry->details['changes']['institution_name']);
        $this->assertSame(['institution_name', 'institution_name_my'], array_keys($entry->details['changes']), 'only the fields that changed');

        SchoolProfile::refresh();
        auth()->logout();
        $this->get('/login')->assertSee('Yangon Adventist Seminary International School')->assertSee('ရန်ကုန် အက်ဒ်ဗင်တစ် စီမီနာရီ');
        $pdf = view('principal.board-reports.enrollment-pdf', ['enrollment' => collect(), 'total' => 0])->render();
        $this->assertStringContainsString('Yangon Adventist Seminary International School', $pdf);
        $this->assertStringNotContainsString('ရန်ကုန်', $pdf, 'no Myanmar name on PDFs');
    }

    public function test_security_values_are_held_to_their_limits_and_audited(): void
    {
        $this->actingAs($this->admin)->post(route('admin.settings.update'), ['lockout_threshold' => '2'])->assertSessionHasErrors('lockout_threshold');
        $this->post(route('admin.settings.update'), ['lockout_minutes' => '61'])->assertSessionHasErrors('lockout_minutes');
        foreach (['4', '121', '', 'thirty'] as $bad) {
            $this->post(route('admin.settings.update'), ['session_timeout_minutes' => $bad])->assertSessionHasErrors('session_timeout_minutes');
        }
        $this->assertNull(SystemSetting::get('session_timeout_minutes'));
        $this->post(route('admin.settings.update'), ['password_min_length' => '7'])->assertSessionHasErrors('password_min_length');
        $this->assertNull(SystemSetting::get('lockout_threshold'));

        $this->post(route('admin.settings.update'), ['lockout_threshold' => '4', 'password_require_mixed' => '0'])->assertSessionHasNoErrors();
        $this->assertSame(4, SecurityPolicy::lockoutThreshold());
        $this->assertFalse(SecurityPolicy::passwordRequiresMixed());
        $this->assertSame(['lockout_threshold' => ['from' => '5', 'to' => '4'], 'password_require_mixed' => ['from' => '1', 'to' => '0']],
            AuditLog::where('action', 'Updated system settings')->sole()->details['changes']);
    }

    public function test_the_idle_limit_can_be_raised_again_after_it_was_lowered(): void
    {
        SystemSetting::set('session_timeout_minutes', '5');
        // The Admin's own pages run with the current limit, which must not become the highest one allowed.
        $this->actingAs($this->admin)->get(route('admin.settings.index'))->assertOk()
            ->assertSee('name="session_timeout_minutes" value="5" min="5" max="120"', false);

        foreach ([['5', '30'], ['30', '120']] as [$from, $to]) {
            $this->post(route('admin.settings.update'), ['session_timeout_minutes' => $to])->assertSessionHasNoErrors()->assertSessionHas('status', 'Setting saved.');
            $this->assertSame((int) $to, SecurityPolicy::sessionTimeoutMinutes());
            $this->assertSame(['session_timeout_minutes' => ['from' => $from, 'to' => $to]],
                AuditLog::where('action', 'Updated system settings')->latest('id')->first()->details['changes']);
        }
    }

    public function test_the_idle_limit_is_30_minutes_by_default_and_a_stored_value_is_held_to_the_range(): void
    {
        $this->assertSame(30, SecurityPolicy::sessionTimeoutMinutes());
        foreach (['1' => 5, '500' => 120] as $stored => $used) {
            SystemSetting::set('session_timeout_minutes', (string) $stored);
            $this->assertSame($used, SecurityPolicy::sessionTimeoutMinutes());
        }
    }

    public function test_every_setting_can_go_down_and_up_again_and_each_change_is_audited(): void
    {
        $this->actingAs($this->admin);
        $fields = array_merge(...array_values(app(SystemSettingsController::class)->fields()));
        foreach ($fields as $key => $field) {
            // A new kind of field (a password, say) must be thought about before its values go in the audit log.
            $this->assertContains($field['type'], ['text', 'email', 'number', 'bool'], $key);
            [$low, $high] = match ($field['type']) {
                'number' => [(string) $field['min'], (string) $field['max']],
                'bool' => ['0', '1'],
                'email' => ['one@test.local', 'two@test.local'],
                default => ['One', 'Two'],
            };
            foreach ([$low, $high, $low] as $i => $value) {
                $this->get(route('admin.settings.index'))->assertOk();
                $before = SystemSetting::get($key);
                if ($before === null && $value === ($field['default'] ?? null)) {
                    $value = (string) ((int) $value + 1); // saving the default itself changes nothing
                }
                $this->post(route('admin.settings.update'), [$key => $value])->assertSessionHasNoErrors();
                $this->assertSame($value, SystemSetting::get($key), $key);
                if ($i > 0) {
                    $this->assertSame([$key => ['from' => $before, 'to' => $value]],
                        AuditLog::where('action', 'Updated system settings')->latest('id')->first()->details['changes'], $key);
                }
            }
        }
    }

    public function test_a_setting_is_not_changed_when_its_audit_entry_cannot_be_written(): void
    {
        SystemSetting::set('session_timeout_minutes', '5');
        $this->mock(AuditService::class)->shouldReceive('log')->once()->andThrow(new \RuntimeException('no audit'));
        $this->actingAs($this->admin)->post(route('admin.settings.update'), ['session_timeout_minutes' => '60'])->assertServerError();
        $this->assertSame('5', SystemSetting::get('session_timeout_minutes'));
    }

    public function test_a_non_admin_is_refused(): void
    {
        $principal = $this->makeStaff('principal', 'Principal', 'principal@test.local')->user;
        $this->actingAs($principal)->get(route('admin.settings.index'))->assertForbidden();
        $this->post(route('admin.settings.update'), ['institution_name' => 'X'])->assertForbidden();
        $this->post(route('admin.settings.logo'), ['logo' => $this->png()])->assertForbidden();
        $this->delete(route('admin.settings.logo.remove'))->assertForbidden();
        $this->post(route('admin.settings.verify-chain'))->assertForbidden();
        $this->assertNull(SystemSetting::get('institution_name'));
        $this->assertFalse(SchoolLogo::hasUpload());
    }

    public function test_an_upload_that_is_not_a_png_or_jpg_is_refused(): void
    {
        $this->actingAs($this->admin);
        $text = UploadedFile::fake()->createWithContent('logo.png', 'not an image at all');
        $this->post(route('admin.settings.logo'), ['logo' => $text])->assertSessionHasErrors(['logo' => 'The logo must be a PNG or JPG image.']);

        $gif = tempnam(sys_get_temp_dir(), 'gif');
        imagegif(imagecreatetruecolor(64, 64), $gif);
        $this->post(route('admin.settings.logo'), ['logo' => new UploadedFile($gif, 'logo.png', 'image/png', null, true)])
            ->assertSessionHasErrors(['logo' => 'The logo must be a PNG or JPG image.']);

        $this->post(route('admin.settings.logo'), ['logo' => $this->png(4001, 20)])->assertSessionHasErrors(['logo' => 'The logo may be at most 4,000 pixels wide and high.']);
        $this->post(route('admin.settings.logo'), ['logo' => UploadedFile::fake()->create('logo.png', 5000, 'image/png')])->assertSessionHasErrors('logo');

        $this->assertFalse(SchoolLogo::hasUpload());
        $this->assertSame(0, AuditLog::where('action', 'Uploaded school logo')->count());
    }

    public function test_without_an_upload_the_default_icon_is_served(): void
    {
        $logo = $this->get(SchoolLogo::url('logo.png'))->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->assertSame(file_get_contents(resource_path('branding/logo.png')), $logo->streamedContent());

        $ico = $this->get('/favicon.ico')->assertOk()->assertHeader('Content-Type', 'image/x-icon');
        $this->assertSame(file_get_contents(resource_path('branding/favicon.ico')), $ico->streamedContent());
        $this->get('/login')->assertSee(SchoolLogo::url('icon-32.png'), false)->assertSee(SchoolLogo::url('logo.png'), false);
        $this->get('/branding/secret.png')->assertNotFound();
    }

    public function test_every_page_icon_is_a_branding_png_so_no_page_needs_favicon_ico(): void
    {
        foreach (['/login' => null, '/dashboard' => $this->admin] as $path => $user) {
            $html = ($user ? $this->actingAs($user) : $this)->get($path === '/dashboard' ? route('admin.dashboard') : $path)->assertOk()->getContent();
            $this->assertStringNotContainsString('favicon.ico', $html, $path);
            $this->assertStringContainsString('<link rel="shortcut icon" href="'.e(SchoolLogo::url('icon-32.png')).'" type="image/png">', $html, $path);
        }
        // The old address still answers, for a browser that asks for it anyway.
        $this->get('/favicon.ico')->assertOk();
    }

    public function test_an_upload_is_resized_its_icons_are_served_and_it_is_audited(): void
    {
        $this->actingAs($this->admin)->post(route('admin.settings.logo'), ['logo' => $this->png(1200, 800)])->assertSessionHasNoErrors();

        $this->assertTrue(SchoolLogo::hasUpload());
        if (PHP_OS_FAMILY !== 'Windows') { // Windows has no Unix modes
            $this->assertSame('700', substr(sprintf('%o', fileperms($this->brandingDir)), -3), 'private, like the other upload folders');
        }
        [$w, $h] = getimagesize($this->brandingDir.'/logo.png');
        $this->assertSame([512, 341], [$w, $h], 'fitted within 512 px, proportions kept');
        foreach (['icon-16.png' => 16, 'icon-32.png' => 32, 'apple-touch-icon.png' => 180, 'icon-192.png' => 192, 'icon-512.png' => 512] as $file => $size) {
            $this->assertSame([$size, $size], array_slice(getimagesize($this->brandingDir.'/'.$file), 0, 2), $file);
        }

        // Served with a new version, cached for long with it.
        $this->assertNotSame('default', SchoolLogo::version());
        $this->get(SchoolLogo::url('icon-32.png'))->assertOk()->assertHeader('Cache-Control', 'immutable, max-age=31536000, public');
        $ico = $this->get('/favicon.ico')->assertOk()->streamedContent();
        $this->assertSame([0, 1, 2], array_values(unpack('v3', substr($ico, 0, 6))), 'an .ico with two images');
        $this->assertSame(file_get_contents($this->brandingDir.'/favicon.ico'), $ico);

        // In the PDFs, embedded.
        $pdf = view('principal.board-reports.enrollment-pdf', ['enrollment' => collect(), 'total' => 0])->render();
        $this->assertStringContainsString('data:image/png;base64,'.base64_encode(file_get_contents($this->brandingDir.'/logo.png')), $pdf);

        $entry = AuditLog::where('action', 'Uploaded school logo')->sole();
        $this->assertSame(['type' => 'image/png', 'bytes' => $entry->details['uploaded']['bytes'], 'width' => 1200, 'height' => 800], $entry->details['uploaded']);
        $this->assertNull($entry->details['logo_sha256']['from']);

        // Removed: the default again, audited.
        $this->delete(route('admin.settings.logo.remove'))->assertSessionHas('status');
        $this->assertFalse(SchoolLogo::hasUpload());
        $this->assertSame(file_get_contents(resource_path('branding/logo.png')), $this->get(SchoolLogo::url('logo.png'))->streamedContent());
        $this->assertSame(1, AuditLog::where('action', 'Removed school logo')->count());
    }

    public function test_the_error_pages_show_the_logo(): void
    {
        $this->get('/no-such-page')->assertNotFound()->assertSee(SchoolLogo::url('logo.png'), false);
    }

    public function test_system_information_and_backups_are_shown(): void
    {
        $backups = sys_get_temp_dir().'/isms-backups-test-'.getmypid();
        File::ensureDirectoryExists($backups);
        file_put_contents($backups.'/isms_before-deploy_20261210-074037.sql.gz', str_repeat('x', 2048));
        config(['app.backup_dir' => $backups]);
        $deploy = file_exists(DeployRecord::path()) ? file_get_contents(DeployRecord::path()) : null;
        try {
            $this->artisan('deploy:record')->assertSuccessful();
            $this->actingAs($this->admin)->get(route('admin.settings.index'))->assertOk()
                ->assertSee('isms_before-deploy_20261210-074037.sql.gz')
                ->assertSee(PHP_VERSION)
                ->assertDontSee('Not recorded (php artisan deploy:record');
            $this->post(route('admin.settings.verify-chain'))->assertSessionHas('chain', fn ($r) => $r['ok'] === true);
        } finally {
            File::deleteDirectory($backups);
            $deploy === null ? @unlink(DeployRecord::path()) : file_put_contents(DeployRecord::path(), $deploy);
        }
    }
}
