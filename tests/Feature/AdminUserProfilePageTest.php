<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Department;
use App\Models\Section;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\MakesPortalAccounts;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * Admin review, December 2026: "Open full profile" is a read-only page with its own Edit button,
 * Edit User returns to the user it was opened for, and says what it can't change and who does.
 */
class AdminUserProfilePageTest extends TestCase
{
    use MakesPortalAccounts, RefreshDatabase, SeedsCoreData;

    private User $admin;

    private User $teacher;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->admin = $this->makeStaff('admin', 'Admin', 'admin@test.local')->user;
        $this->teacher = $this->makeStaff('teacher', 'Teacher', 'teacher@test.local', ['staff_id_number' => 'T-9001'])->user;
        $this->actingAs($this->admin);
    }

    public function test_the_full_profile_is_read_only_with_a_separate_edit_button(): void
    {
        $this->get(route('admin.users.panel', $this->teacher))->assertSee('href="'.route('admin.users.show', $this->teacher).'"', false);
        $html = $this->get(route('admin.users.show', $this->teacher))->assertOk()
            ->assertSee('T-9001')->assertSee('Security')->assertSee('Activity')
            ->assertSee('data-edit-user', false)
            ->assertSee(route('admin.users.edit', ['user' => $this->teacher, 'from' => 'profile']), false)->getContent();
        // Nothing on the page itself can change anything: the only forms sign out.
        $this->assertSame(0, preg_match_all('#<form(?![^>]*/logout")[^>]+method="POST"#i', $html));
        $this->assertSame(0, preg_match_all('#<(input|select|textarea)(?![^>]*type="hidden")#i', $html));
    }

    public function test_cancel_and_save_return_to_the_same_user(): void
    {
        $data = ['name' => 'New Name', 'email' => 'teacher@test.local', 'role' => 'teacher'];
        $list = route('admin.users.index', ['selected' => $this->teacher->id]);
        $profile = route('admin.users.show', $this->teacher);

        $this->get(route('admin.users.edit', $this->teacher))->assertSee('href="'.$list.'"', false)->assertDontSee('name="from"', false);
        $this->put(route('admin.users.update', $this->teacher), $data)->assertRedirect($list);
        $this->get($list)->assertOk()->assertSee('User #'.$this->teacher->id);

        $edit = route('admin.users.edit', ['user' => $this->teacher, 'from' => 'profile']);
        $this->get($edit)->assertSee('href="'.$profile.'"', false)->assertSee('name="from" value="profile"', false);
        // A refused save comes back to the same form, which still returns to the profile.
        $this->from($edit)->put(route('admin.users.update', $this->teacher), ['name' => '', 'from' => 'profile'] + $data)->assertRedirect($edit)->assertSessionHasErrors('name');
        $this->put(route('admin.users.update', $this->teacher), $data + ['from' => 'profile'])->assertRedirect($profile);
        $this->get($profile)->assertOk()->assertSee('New Name');
        // Only the two known places: never an address from the request.
        $this->put(route('admin.users.update', $this->teacher), $data + ['from' => 'https://example.com'])->assertRedirect($list);
    }

    public function test_a_fixed_role_is_plain_text_and_a_staff_role_can_still_change(): void
    {
        $guardian = $this->makeGuardian('mother@test.local');
        $student = $this->makeAccount('student', 'pupil@test.local');
        $this->makeStudent($student);
        foreach ([$guardian->user, $student] as $user) {
            $html = $this->get(route('admin.users.edit', $user))->assertOk()->assertSee('data-fixed-role', false)->getContent();
            $this->assertStringNotContainsString('<select id="role"', $html);
            $this->assertSame(0, preg_match_all('#<select[^>]*name="role"#', $html));
            $role = $user->getRoleNames()->first();
            $this->put(route('admin.users.update', $user), ['name' => 'Renamed', 'email' => $user->email, 'role' => $role])->assertSessionHasNoErrors();
            $this->assertSame(['Renamed', [$role]], [$user->fresh()->name, $user->fresh()->getRoleNames()->all()]);
        }
        $this->get(route('admin.users.edit', $this->teacher))->assertDontSee('data-fixed-role', false)->assertSee('name="role"', false);
        $this->put(route('admin.users.update', $this->teacher), ['name' => 'T', 'email' => 'teacher@test.local', 'role' => 'registrar'])->assertSessionHasNoErrors();
        $this->assertTrue($this->teacher->fresh()->hasRole('registrar'));
    }

    public function test_only_this_years_homeroom_classes_are_listed(): void
    {
        $department = Department::create(['name' => 'High School', 'level' => 'High']);
        foreach (['2025-2026' => 'Grade 8-Old', '2026-2027' => 'Grade 9-Now'] as $label => $name) {
            $year = AcademicYear::create(['year_label' => $label, 'is_active' => $label === '2026-2027']);
            Section::create(['academic_year_id' => $year->id, 'department_id' => $department->id, 'name' => $name, 'capacity' => 30, 'homeroom_teacher_id' => $this->teacher->staffProfile->id]);
        }
        foreach (['admin.users.panel', 'admin.users.show', 'admin.users.edit'] as $route) {
            $this->get(route($route, $this->teacher))->assertOk()->assertSee('Grade 9-Now')->assertDontSee('Grade 8-Old');
        }
    }

    public function test_edit_user_says_who_manages_the_rest_and_links_only_where_the_admin_may_go(): void
    {
        $guardian = $this->makeGuardian('mother@test.local');
        $guardian->students()->attach($this->makeStudent()->id, ['is_primary' => true]);

        $staffPage = $this->get(route('admin.users.edit', $this->teacher))->assertSee('data-managed-by="hr"', false)->assertSee('Ask HR to change them.')->assertSee('The Registrar sets classes and homeroom teachers.')->getContent();
        $guardianPage = $this->get(route('admin.users.edit', $guardian->user))->assertSee('data-managed-by="registrar"', false)->assertSee('Ask the Registrar to change this.')->getContent();
        $profiles = $this->get(route('admin.users.show', $this->teacher))->getContent().$this->get(route('admin.users.show', $guardian->user))->getContent();

        foreach ([$staffPage, $guardianPage, $profiles] as $html) {
            $this->assertStringNotContainsString(url('/hr_office'), $html);
            $this->assertStringNotContainsString(url('/registrar'), $html);
        }
        // Every link on them opens for the Admin.
        preg_match_all('#href="('.preg_quote(url('/'), '#').'/(?:admin|behavior)[^"]*)"#', $staffPage.$guardianPage.$profiles, $links);
        $this->assertContains(route('admin.classes.index'), $links[1]);
        foreach (array_unique($links[1]) as $link) {
            $this->get(html_entity_decode($link))->assertOk();
        }
    }
}
