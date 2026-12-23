<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\MakesPortalAccounts;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * Admin review, December 2026: erasing or deleting an account, and erasing a student or guardian,
 * need the Admin's own password: checked on the server, limited, and wrong tries audited.
 */
class OwnPasswordCheckTest extends TestCase
{
    use MakesPortalAccounts, RefreshDatabase, SeedsCoreData;

    private User $admin;

    private User $target;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->admin = $this->makeStaff('admin', 'Admin', 'admin@test.local')->user;
        $this->target = $this->makeStaff('teacher', 'Teacher', 'teacher@test.local')->user;
        $this->target->forceFill(['last_login_at' => now()])->save();
        $this->actingAs($this->admin)->from(route('admin.users.index', ['selected' => $this->target->id]));
    }

    private function erase(?string $password)
    {
        return $this->delete(route('admin.users.destroy', $this->target), ['_removal' => $this->target->id] + ($password === null ? [] : ['current_password' => $password]));
    }

    public function test_nothing_is_erased_without_the_password_and_the_dialog_opens_again(): void
    {
        $this->erase(null)->assertSessionHasErrors(['current_password' => 'Enter your own password to confirm.']);
        $this->erase('Wrong-guess-1')->assertSessionHasErrors(['current_password' => 'That is not your password. Nothing was changed.']);
        $this->assertSame('teacher@test.local', $this->target->fresh()->email);
        $this->assertStringNotContainsString('Wrong-guess-1', json_encode(session()->all()));

        $this->get(route('admin.users.index', ['selected' => $this->target->id]))->assertOk()
            ->assertSee('x-init="$nextTick(() => $refs.removal.showModal())"', false)->assertSee('That is not your password.');
        $this->get(route('admin.users.index', ['selected' => $this->target->id]))->assertDontSee('x-init="$nextTick(() => $refs.removal.showModal())"', false);
    }

    public function test_a_wrong_password_is_audited_without_what_was_typed(): void
    {
        $this->erase('Wrong-guess-1');
        $log = AuditLog::where('action', 'like', 'Wrong own password%')->sole();
        $this->assertSame([$this->admin->id, 'User', $this->target->id], [$log->user_id, $log->entity_type, $log->entity_id]);
        $this->assertSame(1, $log->details['attempt']);
        $this->assertStringNotContainsString('Wrong-guess-1', $log->toJson());
        $this->assertSame('Authentication', $log->category);
    }

    public function test_tries_are_limited_even_with_the_right_password_and_the_account_is_not_locked(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->erase('Wrong-guess-1');
        }
        $this->erase('password')->assertSessionHasErrors('current_password');
        $this->assertStringContainsString('Too many wrong passwords', session('errors')->first('current_password'));
        $this->assertSame('teacher@test.local', $this->target->fresh()->email);
        $this->assertFalse($this->admin->fresh()->isLocked());
        $this->assertSame(5, AuditLog::where('action', 'like', 'Wrong own password%')->count());

        $this->travel(16)->minutes();
        $this->erase('password')->assertSessionHasNoErrors();
        $this->assertSame("Erased User #{$this->target->id}", $this->target->fresh()->name);
    }

    public function test_the_other_admins_password_or_the_targets_does_not_count(): void
    {
        $this->admin->forceFill(['password' => 'Own-secret-1'])->save();
        $this->erase('password')->assertSessionHasErrors('current_password');
        $this->erase('Own-secret-1')->assertSessionHasNoErrors();
    }

    public function test_the_data_retention_form_needs_it_too(): void
    {
        $guardian = $this->makeGuardian('parent@test.local');
        $data = ['subject_type' => 'guardian', 'identifier' => "G-{$guardian->id}", 'reason' => 'Family request'];
        $this->post(route('admin.retention-actions.store'), $data)->assertSessionHasErrors('current_password');
        $this->post(route('admin.retention-actions.store'), $data + ['current_password' => 'Wrong-guess-1'])->assertSessionHasErrors('current_password');
        $this->assertSame('parent@test.local', $guardian->user->fresh()->email);
        $this->assertSame('Guardian', AuditLog::where('action', 'like', 'Wrong own password%')->sole()->entity_type);
        foreach ([route('admin.users.index'), route('admin.backup.index')] as $page) {
            $this->from($page)->post(route('admin.retention-actions.store'), $data + ['current_password' => 'Wrong-guess-1']);
            $this->get($page)->assertSee("G-{$guardian->id}")->assertSee('That is not your password.');
        }
        $this->post(route('admin.retention-actions.store'), $data + ['current_password' => 'password'])->assertSessionHasNoErrors();
        $this->assertNotSame('parent@test.local', $guardian->user->fresh()->email);
    }
}
