<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Services\LeaveEntitlementService;
use App\Models\Department;
use App\Models\Guardian;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\StaffProfile;
use App\Models\SystemSetting;
use App\Models\Term;
use App\Models\User;
use App\Notifications\LeaveBalanceNotice;
use App\Services\UserProvisioningService;
use App\Support\LeaveYear;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * Phase 10c: default entitlements (L18), HR's adjustments with a reason, the all-staff balances
 * page and CSV, the low-balance reminder (once, at the threshold; nothing for staff without a
 * login, L19), reminding by hand, and the leave year (a request counts in its start date's year).
 */
class LeaveEntitlementsTest extends TestCase
{
    use RefreshDatabase, SeedsCoreData;

    private StaffProfile $hr;

    private StaffProfile $teacher;

    private LeaveType $annual;

    private LeaveType $sick;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->seedLeaveTypes();
        $this->annual = LeaveType::where('name', 'Personal')->firstOrFail();
        $this->annual->update(['default_days' => 12, 'pending_question' => 'L18']);
        $this->sick = LeaveType::where('name', 'Sick')->firstOrFail();
        $this->sick->update(['default_days' => 10, 'pending_question' => 'L18']);
        $this->hr = $this->makeStaff('hr_office', 'HR_Office', 'hr@test.local');
        $this->teacher = $this->makeStaff('teacher', 'Teacher', 'teacher@test.local');
        Mail::fake();
        // Phase 10c's rules, from before L18 was answered: the calendar leave year, not yet confirmed.
        // C3's migration turns the school year on (LeaveYearSwitchTest).
        SystemSetting::whereIn('key', [LeaveYear::SETTING, \App\Services\LeaveEntitlementService::LEAVE_YEAR_CONFIRMED, 'leave_year_switch_undo'])->delete();
    }

    /** A personnel-only staff record: no role, so no login (L19). */
    private function staffWithoutLogin(string $name = 'Example Cleaner', ?int $departmentId = null): StaffProfile
    {
        $user = app(UserProvisioningService::class)->provisionStaff(
            ['name' => $name, 'email' => strtolower(str_replace(' ', '.', $name)).'@internal.yasis.edu'], null,
            ['staff_id_number' => 'NP-'.fake()->unique()->numberBetween(100, 999), 'job_title' => 'Cleaner', 'department_id' => $departmentId, 'joined_date' => now()->subYear()],
            $this->hr->user, invite: false,
        );

        return StaffProfile::findOrFail($user->id);
    }

    private function request(StaffProfile $staff, string $from, string $to, ?LeaveType $type = null): LeaveRequest
    {
        $this->actingAs($this->hr->user)->post('/hr_office/leave/on-behalf', [
            'staff_id' => $staff->id, 'leave_type_id' => ($type ?? $this->annual)->id, 'from_date' => $from, 'to_date' => $to,
        ])->assertSessionHasNoErrors();

        return LeaveRequest::where('staff_id', $staff->id)->latest('id')->firstOrFail();
    }

    private function approve(LeaveRequest $request): void
    {
        $this->actingAs($this->hr->user)->post("/hr_office/leave/{$request->id}/approve")->assertSessionHas('status');
    }

    private function balance(StaffProfile $staff, int $year, ?LeaveType $type = null): LeaveBalance
    {
        return LeaveBalance::where('staff_id', $staff->id)->where('leave_type_id', ($type ?? $this->annual)->id)->where('year', $year)->firstOrFail();
    }

    // ── Defaults and adjustments ───────────────────────────────────────────

    public function test_a_new_staff_member_gets_the_defaults_and_a_new_year_starts_from_them(): void
    {
        $cleaner = $this->staffWithoutLogin();
        $year = LeaveYear::current();
        $this->assertSame(12, $this->balance($cleaner, $year)->allocated);
        $this->assertSame(10, $this->balance($cleaner, $year, $this->sick)->allocated);
        $this->assertNull(LeaveBalance::where('staff_id', $cleaner->id)->whereHas('leaveType', fn ($q) => $q->where('name', 'Unpaid'))->first());

        // The first request of another leave year starts that year from the default too.
        $next = now()->addYear()->startOfYear()->addDays(10);
        $this->request($cleaner, $next->toDateString(), $next->copy()->addDays(1)->toDateString());
        $b = $this->balance($cleaner, $next->year);
        $this->assertSame([12, 2, 0], [$b->allocated, $b->pending, $b->used]);
    }

    public function test_hr_adjusts_an_allocation_with_a_reason_and_it_is_audited(): void
    {
        $year = LeaveYear::current();
        $url = '/hr_office/leave/balances/adjust';
        $form = ['staff_id' => $this->teacher->id, 'leave_type_id' => $this->annual->id, 'year' => $year, 'allocated' => 15];

        $this->actingAs($this->hr->user)->post($url, $form)->assertSessionHasErrors('reason');
        $this->actingAs($this->hr->user)->post($url, $form + ['reason' => 'Carried over 3 days approved by the Principal'])->assertSessionHas('status');
        $this->assertSame(15, $this->balance($this->teacher, $year)->allocated);
        $log = AuditLog::where('action', 'Adjusted leave allocation')->sole();
        $this->assertSame([$this->hr->user->id, 'StaffProfile', $this->teacher->id], [$log->user_id, $log->entity_type, $log->entity_id]);
        $this->assertSame(['leave_type' => 'Personal', 'year' => (string) $year, 'from' => 12, 'to' => 15, 'reason' => 'Carried over 3 days approved by the Principal'], $log->details);

        // Never below what is used or pending.
        $this->balance($this->teacher, $year)->update(['used' => 6, 'pending' => 2]);
        $this->actingAs($this->hr->user)->post($url, ['allocated' => 7, 'reason' => 'Too low'] + $form)
            ->assertSessionHas('warning', fn ($m) => str_contains($m, "can't be lower than that"));
        $this->assertSame(15, $this->balance($this->teacher, $year)->allocated);
    }

    // ── The all-staff page ─────────────────────────────────────────────────

    public function test_the_balances_page_shows_every_staff_members_figures_with_filters_and_csv(): void
    {
        $year = LeaveYear::current();
        $admin = Department::create(['name' => 'Administration', 'level' => 'Secondary']);
        $cleaner = $this->staffWithoutLogin('Example Cleaner', $admin->id);
        LeaveBalance::create(['staff_id' => $this->teacher->id, 'leave_type_id' => $this->annual->id, 'year' => $year, 'allocated' => 12, 'used' => 3, 'pending' => 2]);
        $this->balance($cleaner, $year)->update(['used' => 11]);

        $page = $this->actingAs($this->hr->user)->get('/hr_office/leave/balances')->assertOk();
        // Teacher: 12 allocated, 3 taken, 2 pending, 7 left. Cleaner: 12, 11 taken, 1 left, low, no login. HR (no row yet): the default, 12.
        $page->assertSeeInOrder(['Example Cleaner', 'No login', 'Personal', '12', '11', '0', '1', 'Low balance'], false)
            ->assertSeeInOrder(['Teacher Test User', 'Personal', '12', '3', '2', '7'], false)
            ->assertSee('Hr_office Test User');

        // Filters: the department shows the cleaner only; the type shows only that type.
        $this->actingAs($this->hr->user)->get("/hr_office/leave/balances?department={$admin->id}")->assertOk()
            ->assertSee('Example Cleaner')->assertDontSee('Teacher Test User');
        $this->actingAs($this->hr->user)->get("/hr_office/leave/balances?type={$this->sick->id}")->assertOk()
            ->assertSee('data-type="Sick"', false)->assertDontSee('data-type="Personal"', false);
        $this->actingAs($this->hr->user)->get('/hr_office/leave/balances?low=1')->assertOk()
            ->assertSee('Example Cleaner')->assertDontSee('Teacher Test User');

        $csv = $this->actingAs($this->hr->user)->get("/hr_office/leave/balances.csv?type={$this->annual->id}")->assertOk()->streamedContent();
        $lines = array_values(array_filter(explode("\n", trim($csv))));
        $this->assertSame('"Staff ID",Name,"Job title",Department,Login,"Leave type",Allocated,Taken,Pending,Remaining,"Low balance",Carried,"Unpaid days taken"', $lines[0]);
        $this->assertContains("{$cleaner->staff_id_number},\"Example Cleaner\",Cleaner,Administration,no,Personal,12,11,0,1,yes,0,0", $lines);
        $this->assertContains("{$this->teacher->staff_id_number},\"Teacher Test User\",Teacher,,yes,Personal,12,3,2,7,no,0,0", $lines);
        $this->assertSame(1, AuditLog::where('action', 'Exported leave balances')->count());
    }

    // ── Reminders ─────────────────────────────────────────────────────────

    public function test_the_low_balance_notice_fires_once_at_the_threshold_and_again_after_a_raise(): void
    {
        Notification::fake();
        $year = LeaveYear::current();
        LeaveBalance::create(['staff_id' => $this->teacher->id, 'leave_type_id' => $this->annual->id, 'year' => $year, 'allocated' => 6, 'used' => 0, 'pending' => 0]);
        $day = fn (int $n) => now()->startOfYear()->addDays($n)->toDateString();

        // 6 → 3 left: above the threshold (2), nothing.
        $this->approve($this->request($this->teacher, $day(10), $day(12)));
        Notification::assertNothingSent();
        // 3 → 2 left: one notice.
        $this->approve($this->request($this->teacher, $day(20), $day(20)));
        Notification::assertSentToTimes($this->teacher->user, LeaveBalanceNotice::class, 1);
        Notification::assertSentTo($this->teacher->user, LeaveBalanceNotice::class,
            fn ($n, $channels) => $n->remaining === 2 && $channels === ['database'] && $n->title() === 'Personal leave: 2 days left');
        // 2 → 1: not again.
        $this->approve($this->request($this->teacher, $day(30), $day(30)));
        Notification::assertSentToTimes($this->teacher->user, LeaveBalanceNotice::class, 1);

        // Raised back above the threshold, then down again: a second notice, e-mailed when mail is configured.
        $this->actingAs($this->hr->user)->post('/hr_office/leave/balances/adjust', ['staff_id' => $this->teacher->id, 'leave_type_id' => $this->annual->id, 'year' => $year, 'allocated' => 10, 'reason' => 'Extra days'])
            ->assertSessionHas('status');
        $this->assertNull($this->balance($this->teacher, $year)->low_balance_notified_at);
        $this->useRealMail();
        $this->approve($this->request($this->teacher, $day(40), $day(43)));
        Notification::assertSentToTimes($this->teacher->user, LeaveBalanceNotice::class, 2);
        Notification::assertSentTo($this->teacher->user, LeaveBalanceNotice::class, fn ($n, $channels) => $n->remaining === 1 && $channels === ['database', 'mail']);
    }

    public function test_staff_without_a_login_get_nothing_and_are_marked_on_the_page(): void
    {
        Notification::fake();
        $year = LeaveYear::current();
        $cleaner = $this->staffWithoutLogin();
        $this->balance($cleaner, $year)->update(['allocated' => 3]);

        $this->approve($this->request($cleaner, now()->startOfYear()->addDays(5)->toDateString(), now()->startOfYear()->addDays(6)->toDateString()));
        Notification::assertNothingSent();
        $this->assertNull($this->balance($cleaner, $year)->low_balance_notified_at);

        $this->actingAs($this->hr->user)->get('/hr_office/leave/balances')->assertOk()
            ->assertSeeInOrder(['Example Cleaner', 'No login', 'Personal', '1', 'Low balance'], false);
        // No reminder by hand either.
        $this->actingAs($this->hr->user)->post('/hr_office/leave/balances/remind', ['staff_id' => $cleaner->id, 'leave_type_id' => $this->annual->id, 'year' => $year])
            ->assertSessionHas('warning', fn ($m) => str_contains($m, 'has no login'));
        Notification::assertNothingSent();
    }

    public function test_remind_is_offered_only_for_a_low_balance_and_a_second_one_the_same_day_asks_first(): void
    {
        // QA suggestion: Remind was offered on every row (7 of 7 days left) and twice sent two reminders.
        $year = LeaveYear::current();
        $form = ['staff_id' => $this->teacher->id, 'leave_type_id' => $this->annual->id, 'year' => $year];
        // The teacher's actions cell in the table: from their Adjust field to the end of the cell.
        $cell = fn () => preg_match('/id="t-'.$this->teacher->id.'-'.$this->annual->id.'-days".*?<\/td>/s',
            $this->actingAs($this->hr->user)->get('/hr_office/leave/balances?type='.$this->annual->id)->assertOk()->getContent(), $m) ? $m[0] : '';

        // 12 days left, above the low-balance number (2): no Remind, and the server refuses one.
        $this->assertStringNotContainsString('data-remind', $cell());
        $this->actingAs($this->hr->user)->post('/hr_office/leave/balances/remind', $form)
            ->assertSessionHas('warning', 'Teacher Test User has 12 days of Personal leave left, more than the low-balance number (2), so no reminder is needed.');
        $this->assertSame(0, $this->teacher->user->notifications()->count());

        // Low: Remind is offered with no question; after one today, "Remind again" asks first.
        SystemSetting::set(LeaveEntitlementService::LOW_BALANCE_SETTING, '12');
        $this->assertStringContainsString('data-remind>Remind</button>', $cell());
        $this->assertStringNotContainsString('data-confirm', $cell());
        $this->actingAs($this->hr->user)->post('/hr_office/leave/balances/remind', $form)->assertSessionHas('status');
        $this->assertStringContainsString('data-remind>Remind again</button>', $cell());
        $this->assertStringContainsString('data-confirm="Teacher Test User was already reminded about Personal leave today. Send another reminder?"', $cell());

        // The next day, no question again.
        AuditLog::where('action', 'Sent leave balance reminder')->update(['created_at' => now()->subDay()]);
        $this->assertStringNotContainsString('data-confirm', $cell());
    }

    public function test_hr_reminds_by_hand_in_app_only_and_it_is_audited(): void
    {
        $this->useRealMail();
        $year = LeaveYear::current();
        // A reminder by hand is for a low balance: 12 days left is low here.
        SystemSetting::set(LeaveEntitlementService::LOW_BALANCE_SETTING, '12');
        $this->actingAs($this->hr->user)->post('/hr_office/leave/balances/remind', ['staff_id' => $this->teacher->id, 'leave_type_id' => $this->annual->id, 'year' => $year])
            ->assertSessionHas('status');

        $notice = $this->teacher->user->notifications()->sole();
        $this->assertSame('Personal leave: 12 days left', $notice->data['title']);
        $this->assertTrue($notice->data['by_hand']);
        Mail::assertNothingOutgoing();
        $this->assertSame(1, AuditLog::where('action', 'Sent leave balance reminder')->where('entity_id', $this->teacher->id)->count());
        // The teacher sees it.
        $this->actingAs($this->teacher->user)->get('/notifications')->assertOk()->assertSee('Personal leave: 12 days left')->assertSee('A reminder from the HR Office.');
    }

    // ── The leave year ─────────────────────────────────────────────────────

    public function test_a_request_across_the_year_end_counts_entirely_in_its_start_year(): void
    {
        foreach ([2026, 2027] as $y) {
            LeaveBalance::create(['staff_id' => $this->teacher->id, 'leave_type_id' => $this->annual->id, 'year' => $y, 'allocated' => 12, 'used' => 0, 'pending' => 0]);
        }
        $this->actingAs($this->teacher->user)->post('/teacher/leave', ['leave_type_id' => $this->annual->id, 'from_date' => '2026-12-28', 'to_date' => '2027-01-03'])
            ->assertSessionHasNoErrors();
        $this->assertSame([7, 0], [$this->balance($this->teacher, 2026)->pending, $this->balance($this->teacher, 2027)->pending]);

        $this->approve(LeaveRequest::where('staff_id', $this->teacher->id)->sole());
        $this->assertSame([0, 7], [$this->balance($this->teacher, 2026)->pending, $this->balance($this->teacher, 2026)->used]);
        $this->assertSame([0, 0], [$this->balance($this->teacher, 2027)->pending, $this->balance($this->teacher, 2027)->used]);
    }

    public function test_the_school_leave_year_follows_the_first_day_of_each_school_year(): void
    {
        foreach (['2026-2027' => '2026-06-01', '2027-2028' => '2027-06-01'] as $label => $start) {
            $year = AcademicYear::create(['year_label' => $label, 'is_active' => $label === '2026-2027']);
            Term::create(['academic_year_id' => $year->id, 'name' => 'Term 1', 'sequence' => 1, 'start_date' => $start, 'end_date' => date('Y-m-d', strtotime($start.' +60 days'))]);
        }
        $this->assertSame(2027, LeaveYear::of('2027-01-10')); // calendar by default
        SystemSetting::set(LeaveYear::SETTING, 'school');
        $this->assertSame(2026, LeaveYear::of('2027-01-10'));
        $this->assertSame(2026, LeaveYear::of('2026-06-01'));
        $this->assertSame(2027, LeaveYear::of('2027-06-02'));
        $this->assertSame(2025, LeaveYear::of('2025-12-01')); // before any school year: its calendar year
        $this->assertSame('2026-2027', LeaveYear::label(2026));
    }

    // ── Settings and access ────────────────────────────────────────────────

    public function test_hr_and_the_admin_edit_the_leave_settings_and_it_is_audited(): void
    {
        $admin = $this->makeStaff('admin', 'Admin', 'admin@test.local');
        $this->actingAs($admin->user)->get('/leave-settings')->assertOk()->assertSee('Waiting on the school')->assertDontSee('(L18)');
        $this->actingAs($admin->user)->put('/leave-settings', [
            'defaults' => [$this->annual->id => 14, $this->sick->id => 10], 'confirmed' => [$this->sick->id],
            'leave_year' => 'calendar', 'low_balance_days' => 3,
        ])->assertSessionHas('status');
        $this->assertSame([14, 'L18'], [$this->annual->fresh()->default_days, $this->annual->fresh()->pending_question]);
        $this->assertNull($this->sick->fresh()->pending_question);
        $this->assertSame('3', SystemSetting::get('leave_low_balance_days'));
        $changes = AuditLog::where('action', 'Updated leave settings')->sole()->details['changes'];
        $this->assertSame(['from' => 12, 'to' => 14, 'flag' => 'L18'], $changes['Personal default']);
        $this->assertSame(['from' => '2', 'to' => '3'], $changes['leave_low_balance_days']);

        $this->actingAs($this->hr->user)->put('/leave-settings', ['defaults' => [$this->annual->id => 14, $this->sick->id => 10], 'leave_year' => 'school', 'leave_year_confirmed' => '1', 'low_balance_days' => 3])
            ->assertSessionHas('status');
        $this->assertSame('school', LeaveYear::mode());

        // The Admin edits the settings only, not one staff member's allocation or the balances page.
        $this->actingAs($admin->user)->get('/hr_office/leave/balances')->assertForbidden();
        $this->actingAs($admin->user)->post('/hr_office/leave/balances/adjust', ['staff_id' => $this->teacher->id, 'leave_type_id' => $this->annual->id, 'year' => 2026, 'allocated' => 20, 'reason' => 'x'])->assertForbidden();
    }

    public function test_teachers_guardians_and_students_are_refused_on_the_hr_pages(): void
    {
        $guardian = User::create(['name' => 'Parent Example', 'email' => 'parent@test.local', 'password' => Hash::make('password'), 'status' => 'Active']);
        $guardian->assignRole('guardian');
        Guardian::create(['user_id' => $guardian->id, 'relationship' => 'Mother', 'phone' => '09']);
        $student = User::create(['name' => 'Student Example', 'email' => 'student@test.local', 'password' => Hash::make('password'), 'status' => 'Active']);
        $student->assignRole('student');
        $form = ['staff_id' => $this->teacher->id, 'leave_type_id' => $this->annual->id, 'year' => 2026];

        foreach ([$this->teacher->user, $guardian, $student] as $user) {
            $this->actingAs($user)->get('/hr_office/leave/balances')->assertForbidden();
            $this->actingAs($user)->get('/hr_office/leave/balances.csv')->assertForbidden();
            $this->actingAs($user)->post('/hr_office/leave/balances/adjust', $form + ['allocated' => 30, 'reason' => 'x'])->assertForbidden();
            $this->actingAs($user)->post('/hr_office/leave/balances/remind', $form)->assertForbidden();
            $this->actingAs($user)->get('/leave-settings')->assertForbidden();
            $this->actingAs($user)->put('/leave-settings', ['leave_year' => 'school', 'low_balance_days' => 0])->assertForbidden();
        }
        $this->assertSame('calendar', LeaveYear::mode());
        $this->assertSame(0, LeaveBalance::where('allocated', 30)->count());
    }
}
