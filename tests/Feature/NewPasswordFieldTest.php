<?php

namespace Tests\Feature;

use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * Admin review, December 2026: every page where a password is chosen hides it (with Show), lists
 * the rules before typing, and shows every rule it breaks beside the field.
 */
class NewPasswordFieldTest extends TestCase
{
    use RefreshDatabase, SeedsCoreData;

    private User $admin;

    private User $teacher;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->admin = $this->makeStaff('admin', 'Admin', 'admin@test.local')->user;
        $this->teacher = $this->makeStaff('teacher', 'Teacher', 'teacher@test.local')->user;
    }

    /** @return array<string, array{0: ?User, 1: string, 2: string, 3: array}> page => who, its address, where it posts, the other fields */
    private function pages(): array
    {
        $this->teacher->forceFill(['must_reset_password' => true])->save();

        return [
            'first sign-in' => [$this->teacher, route('password.set'), route('password.set.update'), []],
            'edit user' => [$this->admin, route('admin.users.edit', $this->teacher), route('admin.users.set-password', $this->teacher), []],
            'add user' => [$this->admin, route('admin.users.create'), route('admin.users.store'), ['name' => 'New', 'email' => 'new@test.local', 'role' => 'teacher', 'staff_id_number' => 'N-1', 'joined_date' => '2026-06-01', 'activation' => 'password']],
            'reset link' => [null, route('password.reset', ['token' => 'x', 'email' => 'teacher@test.local']), route('password.update'), ['token' => 'x', 'email' => 'teacher@test.local']],
            'reset code' => [null, route('password.code'), route('password.code.redeem'), ['login' => 'teacher@test.local', 'code' => 'ABCD-EFGH']],
        ];
    }

    public function test_every_page_hides_the_password_and_lists_the_rules_first(): void
    {
        SystemSetting::set('password_min_length', '10');
        foreach ($this->pages() as $name => [$who, $page]) {
            $who ? $this->actingAs($who) : auth()->logout();
            $html = $this->get($page)->assertOk()->getContent();
            $this->assertSame(1, substr_count($html, 'data-new-password'), $name);
            $this->assertSame(1, substr_count($html, 'data-show-password'), $name);
            $this->assertMatchesRegularExpression('/type="password"[^>]*name="password"/', $html, $name);
            $this->assertMatchesRegularExpression('/type="password"[^>]*name="password_confirmation"/', $html, $name);
            $this->assertDoesNotMatchRegularExpression('/ type="text"[^>]*name="password/', $html, $name);
            foreach (['at least 10 characters', 'upper and lower case letters', 'at least one number'] as $rule) {
                $this->assertStringContainsString("<li>{$rule}</li>", $html, $name);
            }
        }
    }

    public function test_every_page_shows_all_broken_rules_beside_the_field(): void
    {
        foreach ($this->pages() as $name => [$who, $page, $action, $fields]) {
            $who ? $this->actingAs($who) : auth()->logout();
            $this->from($page)->post($action, $fields + ['password' => 'abc', 'password_confirmation' => 'abd'])->assertSessionHasErrors('password');
            $this->assertCount(4, session('errors')->get('password'), $name); // different, too short, no upper case, no number
            $html = $this->get($page)->assertOk()->getContent();
            $beside = substr($html, strpos($html, '-errors"><') ?: strpos($html, '-errors">'), 2000);
            $this->assertSame(4, substr_count(substr($beside, 0, strpos($beside, 'data-password-rules')), 'data-field-error'), $name);
            $this->assertStringNotContainsString('value="abc"', $html, $name);
        }
    }

    public function test_the_list_follows_the_settings(): void
    {
        SystemSetting::set('password_require_mixed', '0');
        $this->get(route('password.code'))->assertSee('at least 8 characters')->assertDontSee('upper and lower case');
        $this->followingRedirects()->get(route('password.code', ['lang' => 'my']))->assertSee('အနည်းဆုံး စာလုံး 8 လုံး');
    }
}
