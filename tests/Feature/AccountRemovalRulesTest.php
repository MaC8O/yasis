<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Guardian;
use App\Models\StaffAttendance;
use App\Models\Student;
use App\Models\User;
use App\Services\UserAccountService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * Advisor review, 4 December 2026, point 4: the Admin's "Delete account" deleted any account the
 * database didn't block, and some links cascade: a guardian who never signed in lost their guardian
 * record, children's links and absence notices; staff lost their attendance and leave. Now only an
 * account never used is deleted ("Delete (never used)"); any other is erased ("Erase personal
 * details") and every record kept. All names are invented.
 */
class AccountRemovalRulesTest extends TestCase
{
    use RefreshDatabase, SeedsCoreData;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->admin = $this->makeStaff('admin', 'Admin', 'admin@test.local')->user;
    }

    private function guardianAccount(string $email): array
    {
        $user = User::create(['name' => 'Invented Guardian', 'email' => $email, 'password' => Hash::make('x'), 'status' => 'Pending', 'phone' => '0912345678', 'address' => 'Invented Road']);
        $user->assignRole('guardian');

        return [$user, Guardian::create(['user_id' => $user->id, 'relationship' => 'Mother', 'phone' => '0912345678'])];
    }

    public function test_a_never_used_account_is_deleted(): void
    {
        [$user, $guardian] = $this->guardianAccount('new@test.local');
        $this->assertSame([], app(UserAccountService::class)->historyReasons($user));

        $this->actingAs($this->admin)->get(route('admin.users.panel', $user))->assertOk()
            ->assertSee('Delete (never used)')->assertDontSee('Erase personal details');
        $this->delete(route('admin.users.destroy', $user), ['current_password' => 'password'])->assertSessionHas('status', fn ($m) => str_contains($m, 'was never used, so it was deleted'));
        $this->assertDatabaseMissing('users', ['id' => $user->id]);
        $this->assertSame('never used', AuditLog::where('action', 'Deleted user')->sole()->details['reason']);
    }

    public function test_a_guardian_who_never_signed_in_but_has_children_is_erased_not_deleted(): void
    {
        [$user, $guardian] = $this->guardianAccount('parent@test.local');
        $department = Department::create(['name' => 'Invented School', 'level' => 'Secondary']);
        $child = Student::create(['student_id_number' => 'R-11111', 'name' => 'Invented Child', 'admission_date' => now()->subYear(), 'department_id' => $department->id, 'enrollment_status' => 'Enrolled']);
        $guardian->students()->attach($child->id, ['is_primary' => true]);

        $this->assertSame(['it is linked to children'], app(UserAccountService::class)->historyReasons($user));
        $this->actingAs($this->admin)->get(route('admin.users.panel', $user))->assertOk()
            ->assertSee('Erase personal details')->assertDontSee('Delete (never used)')->assertSee('because it is linked to children');

        $this->delete(route('admin.users.destroy', $user), ['current_password' => 'password'])->assertSessionHas('status', fn ($m) => str_contains($m, 'personal details were erased'));
        $erased = $user->fresh();
        $this->assertSame("Erased User #{$user->id}", $erased->name);
        $this->assertSame('Inactive', $erased->status);
        $this->assertNull($erased->phone);
        $this->assertNull($erased->address);
        // The guardian record and the child's link are kept.
        $this->assertTrue($guardian->fresh()->students()->whereKey($child->id)->exists());
        $this->assertSame(['it is linked to children'], AuditLog::where('action', 'like', 'Erased user PII%')->sole()->details['kept_because']);
    }

    public function test_staff_with_attendance_is_erased_and_their_attendance_kept(): void
    {
        $driver = $this->makeStaff('teacher', 'Teacher', 'staff@test.local');
        StaffAttendance::create(['staff_id' => $driver->id, 'attendance_date' => today()->toDateString(), 'status' => 'Tardy', 'recorded_by' => $driver->id]);

        $this->assertContains('it has staff attendance', app(UserAccountService::class)->historyReasons($driver->user));
        $this->actingAs($this->admin)->delete(route('admin.users.destroy', $driver->user), ['current_password' => 'password']);
        $this->assertDatabaseHas('users', ['id' => $driver->id, 'status' => 'Inactive']);
        $this->assertSame(1, StaffAttendance::where('staff_id', $driver->id)->count());
    }

    public function test_an_account_that_signed_in_is_erased(): void
    {
        [$user] = $this->guardianAccount('signed@test.local');
        $user->forceFill(['last_login_at' => now()->subDay()])->save();

        $this->assertSame(['it has signed in'], app(UserAccountService::class)->historyReasons($user));
        $this->actingAs($this->admin)->delete(route('admin.users.destroy', $user), ['current_password' => 'password']);
        $this->assertDatabaseHas('users', ['id' => $user->id, 'status' => 'Inactive']);
    }
}
