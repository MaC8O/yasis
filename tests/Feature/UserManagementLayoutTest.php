<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * User Management PR B: the actions in their own row with Add user the one filled button; the role
 * and "Show" apply when changed, Search and Clear are secondary; the information panel is white with
 * a role badge and outline actions, shows only actions that can be used, and never cuts an e-mail.
 */
class UserManagementLayoutTest extends TestCase
{
    use RefreshDatabase, SeedsCoreData;

    private const LONG = 'invented.guardian.with.a.very.long.address@example-family-mail.com';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->admin = $this->makeStaff('admin', 'Admin', 'admin@test.local')->user;
    }

    private function guardian(array $attributes = []): User
    {
        $user = User::create($attributes + ['name' => 'Daw Invented Longaddress', 'email' => self::LONG, 'password' => Hash::make('x'), 'status' => 'Active']);
        $user->assignRole('guardian');

        return $user;
    }

    /** The panel's part of the page, from its section to the tabs. */
    private function panelTop(string $html): string
    {
        preg_match('/<section aria-label="User information".*?role="tablist"/s', $html, $m);

        return $m[0] ?? '';
    }

    public function test_the_actions_row_and_the_filters(): void
    {
        $html = $this->actingAs($this->admin)->get('/admin/users')->assertOk()->getContent();
        preg_match('/data-user-actions>(.*?)<\/div>/s', $html, $row);
        // Three actions, each on one line; only Add user is filled.
        $this->assertSame(3, preg_match_all('/<a href=/', $row[1]));
        $this->assertSame(3, substr_count($row[1], 'whitespace-nowrap'));
        $this->assertSame(1, preg_match_all('/(?<![\w:\/-])bg-brand(?![\w\/-])/', $row[1]));
        $this->assertMatchesRegularExpression('/bg-brand[^"]*" data-add-user>.*?Add user/s', $row[1]);
        $this->assertStringContainsString('Bulk import', $row[1]);
        $this->assertStringContainsString('Student &amp; parent sign-ins', $row[1]);
        // The filters: role and Show apply on change; Search is an outline button; no Clear without a filter.
        $this->assertMatchesRegularExpression('/name="role" onchange="this.form.submit\(\)"/', $html);
        $this->assertMatchesRegularExpression('/<button type="submit" class="[^"]*border-neutral-300 bg-white[^"]*" data-search-button>Search<\/button>/', $html);
        $this->assertStringNotContainsString('>Filter<', $html);
        $this->assertStringNotContainsString('data-clear-filters', $html);
        $this->actingAs($this->admin)->get('/admin/users?role=admin')->assertSee('data-clear-filters', false);
        $this->actingAs($this->admin)->get('/admin/users?search=adm')->assertSee('data-clear-filters', false)->assertSee('Admin Test User');
    }

    public function test_the_panel_is_light_shows_the_whole_e_mail_and_only_usable_actions(): void
    {
        $guardian = $this->guardian();
        $html = $this->actingAs($this->admin)->get("/admin/users?selected={$guardian->id}&search=invented")->assertOk()->getContent();
        $top = $this->panelTop($html);
        $this->assertNotSame('', $top);
        // No heavy blocks; a gold-tint role badge.
        $this->assertDoesNotMatchRegularExpression('/class="[^"]*(?<![\w:\/-])(bg-gold|bg-brand|bg-tint-yellow)(?![\w\/-])[^"]*"/', $top);
        $this->assertMatchesRegularExpression('/bg-gold\/15[^"]*" data-role-badge>.*?Guardian/s', $top);
        // The whole e-mail, wrapped, never truncated; in the list too.
        $this->assertMatchesRegularExpression('/\[overflow-wrap:anywhere\]" data-panel-login>'.preg_quote(self::LONG, '/').'</', $top);
        $this->assertMatchesRegularExpression('/max-w-\[16rem\] \[overflow-wrap:anywhere\]">'.preg_quote(self::LONG, '/').'</', $html);
        // No phone: no Call, no greyed-out buttons. An e-mail: Email.
        $this->assertStringNotContainsString('tel:', $top);
        $this->assertDoesNotMatchRegularExpression('/>\s*Call\s*</', $top);
        $this->assertStringNotContainsString('cursor-not-allowed', $top);
        $this->assertStringContainsString('mailto:'.self::LONG, $top);
        // Edit first; Deactivate the only red action.
        preg_match('/data-panel-actions>(.*?)data-status-line/s', $top, $actions);
        $this->assertMatchesRegularExpression('/^\s*<a href="[^"]*\/edit" class="[^"]*border-brand text-brand/', $actions[1]);
        $this->assertSame(1, substr_count($actions[1], 'text-danger'));
        $this->assertMatchesRegularExpression('/text-danger[^"]*" data-deactivate>/', $actions[1]);

        // A phone: Call. Phone sign-in only: no Email.
        $phoneOnly = $this->guardian(['name' => 'U Invented Phone', 'email' => null, 'phone' => '09-400111222', 'login_phone' => '09400111222']);
        $top = $this->panelTop($this->actingAs($this->admin)->get("/admin/users?selected={$phoneOnly->id}")->getContent());
        $this->assertStringContainsString('tel:09-400111222', $top);
        $this->assertStringNotContainsString('mailto:', $top);
        $this->assertStringNotContainsString('cursor-not-allowed', $top);

        // Your own account: no Deactivate.
        $top = $this->panelTop($this->actingAs($this->admin)->get("/admin/users?selected={$this->admin->id}")->getContent());
        $this->assertStringNotContainsString('data-deactivate', $top);
    }

    public function test_the_status_line_colours_only_what_needs_attention(): void
    {
        $pending = $this->guardian(['status' => 'Pending']);
        $top = $this->panelTop($this->actingAs($this->admin)->get("/admin/users/{$pending->id}/panel")->assertOk()->getContent().'role="tablist"');
        $this->assertMatchesRegularExpression('/bg-neutral-50 text-neutral-600[^"]*" data-status-line>.*?Never signed in.*?text-warning">Waiting for them to set a password/s', $top);
        $this->assertStringContainsString('Resend invite', $top);
    }
}
