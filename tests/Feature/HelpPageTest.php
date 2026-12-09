<?php

namespace Tests\Feature;

use App\Http\Controllers\HelpController;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * Advisor review, 4 December 2026, point 6: Help in every role's menu and on the public pages opens
 * docs/user-manual.md inside the app, rendered from the Markdown, at that role's section.
 */
class HelpPageTest extends TestCase
{
    use RefreshDatabase, SeedsCoreData;

    public function test_every_section_the_menus_open_exists_in_the_manual(): void
    {
        [$html, $toc] = HelpController::render();
        foreach (HelpController::SECTIONS as $who => $id) {
            $this->assertStringContainsString("id=\"{$id}\"", $html, "No section for {$who}");
        }
        $this->assertContains('Admin', array_column($toc, 'text'));
        // Rendered from the Markdown: tables and lists, no raw Markdown left.
        $this->assertStringContainsString('<table>', $html);
        $this->assertStringNotContainsString('## ', $html);
    }

    public function test_every_role_has_help_in_its_menu_opening_its_section(): void
    {
        $this->seedRoles();
        $roles = ['admin' => 'Admin', 'principal' => 'Principal', 'vp_academic' => 'VP_Academic', 'registrar' => 'Registrar',
            'teacher' => 'Teacher', 'treasurer' => 'Treasurer', 'hr_office' => 'HR_Office'];
        foreach ($roles as $role => $type) {
            $user = $this->makeStaff($role, $type, "{$role}@test.local")->user;
            $this->actingAs($user)->get('/help')->assertOk()
                ->assertSee('data-help-menu', false)
                ->assertSee('href="'.HelpController::urlFor($role).'"', false)
                ->assertSee('id="'.HelpController::SECTIONS[$role].'"', false);
        }
        foreach (['guardian', 'student'] as $role) {
            $user = User::create(['name' => "Invented {$role}", 'email' => "{$role}@test.local", 'password' => Hash::make('password'), 'status' => 'Active']);
            $user->assignRole($role);
            $this->actingAs($user)->get('/help')->assertOk()->assertSee('href="'.HelpController::urlFor($role).'"', false);
        }
    }

    public function test_the_public_pages_and_sign_in_link_to_help(): void
    {
        // PR C2: "Back to online registration" only while online registration is on (off by default).
        $this->get('/help')->assertOk()->assertSee('Applying online (parents)')->assertDontSee('Back to online registration');
        \App\Models\SystemSetting::set(\App\Support\OnlineRegistration::SETTING, '1');
        $this->get('/help')->assertOk()->assertSee('Back to online registration');
        $this->get('/login')->assertOk()->assertSee('href="'.HelpController::urlFor('sign-in').'"', false);
        $this->get('/apply')->assertOk()->assertSee('href="'.HelpController::urlFor('public').'"', false);
        $this->get('/apply?lang=my');
        $this->get('/apply')->assertSee('အကူအညီ');
    }
}
