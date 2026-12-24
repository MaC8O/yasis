<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\StaffProfile;
use App\Models\SystemSetting;
use App\Models\Term;
use App\Services\LeaveEntitlementService;
use App\Services\LeaveYearSwitch;
use App\Support\LeaveYear;
use Illuminate\Foundation\Testing\RefreshDatabase;
use App\Models\AuditLog;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * C3 (L18, answered 9 December 2026): the leave year becomes the school year, from each year's
 * start date (or its first term) to the day before the next. The dry run says what moves and
 * stops when a request falls outside every school year; HR's allocations are kept; balances of a
 * new school year start from the default. Invented staff and dates only.
 */
class LeaveYearSwitchTest extends TestCase
{
    use RefreshDatabase, SeedsCoreData;

    private StaffProfile $teacher;

    /** @var array{0: string, 1: ?string} the leave year setting and its confirmation as the migrations left them */
    private array $migrated;

    private LeaveType $personal;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->seedLeaveTypes();
        LeaveType::whereIn('name', ['Personal', 'Sick'])->update(['default_days' => 5]);
        $this->personal = LeaveType::where('name', 'Personal')->sole();
        $this->teacher = $this->makeStaff('teacher', 'Teacher', 'teacher@test.local', ['staff_id_number' => 'T-901']);
        // Two school years, by their terms: 2025-2026 from 2 June 2025, 2026-2027 from 1 June 2026.
        $this->year('2025-2026', '2025-06-02');
        $this->year('2026-2027', '2026-06-01', active: true);
        LeaveBalance::query()->delete(); // makeStaff's defaults; each test writes its own
        // The state before the switch: the migration already ran on the test database.
        $this->migrated = [LeaveYear::mode(), SystemSetting::get(LeaveEntitlementService::LEAVE_YEAR_CONFIRMED)];
        SystemSetting::whereIn('key', [LeaveYear::SETTING, LeaveEntitlementService::LEAVE_YEAR_CONFIRMED, 'leave_year_switch_undo'])->delete();
    }

    private function year(string $label, string $firstTerm, ?string $startsOn = null, bool $active = false): AcademicYear
    {
        $year = AcademicYear::create(['year_label' => $label, 'is_active' => $active, 'starts_on' => $startsOn]);
        Term::create(['academic_year_id' => $year->id, 'name' => 'First', 'sequence' => 1, 'start_date' => $firstTerm, 'end_date' => date('Y-m-d', strtotime($firstTerm.' +80 days'))]);

        return $year;
    }

    private function request(string $from, int $days, string $status = 'Approved'): LeaveRequest
    {
        return LeaveRequest::create(['staff_id' => $this->teacher->id, 'leave_type_id' => $this->personal->id, 'from_date' => $from, 'to_date' => $from,
            'days' => $days, 'reason' => 'Invented', 'status' => $status, 'submitted_by' => $this->teacher->id]);
    }

    private function balance(int $year, int $allocated, int $used, int $pending = 0): LeaveBalance
    {
        return LeaveBalance::create(['staff_id' => $this->teacher->id, 'leave_type_id' => $this->personal->id, 'year' => $year, 'allocated' => $allocated, 'used' => $used, 'pending' => $pending]);
    }

    public function test_a_migrated_database_uses_the_school_year_confirmed(): void
    {
        $this->assertSame(['school', '1'], $this->migrated);
    }

    public function test_the_dry_run_moves_requests_by_school_year_and_changes_nothing(): void
    {
        // Calendar 2026: 2 days in March (school year 2025-2026), 1 in September and 1 pending in
        // December (2026-2027), plus 1 seeded day no request explains. HR set the allocation to 7.
        $march = $this->request('2026-03-10', 2);
        $this->request('2026-09-14', 1);
        $this->request('2026-12-07', 1, 'Pending');
        $this->request('2026-04-01', 3, 'Rejected'); // never counted
        $balance = $this->balance(2026, 7, 4, 1);

        $switch = app(LeaveYearSwitch::class);
        $plan = $switch->plan();
        $this->assertSame([], $plan['stops']);
        $this->assertSame(3, $plan['requests']);
        $this->assertSame([['request' => $march->id, 'staff' => 'T-901', 'status' => 'Approved', 'from_date' => '2026-03-10', 'days' => 2, 'from' => 2026, 'to' => 2025]], $plan['moves']);
        $this->assertSame([['staff_id' => $this->teacher->id, 'leave_type_id' => $this->personal->id, 'year' => 2026, 'allocated' => 7, 'used' => 2, 'pending' => 1,
            'before' => ['allocated' => 7, 'used' => 4, 'pending' => 1]]], $plan['changed']);
        $this->assertSame([['staff_id' => $this->teacher->id, 'leave_type_id' => $this->personal->id, 'year' => 2025, 'allocated' => 5, 'used' => 2, 'pending' => 0]], $plan['created']);

        $text = implode("\n", $switch->describe($plan));
        $this->assertStringContainsString('2025-2026: leave year 2025-2026, 2 Jun 2025 (first term) to 31 May 2026', $text);
        $this->assertStringContainsString("#{$march->id} staff T-901, Approved, from 2026-03-10, 2 day(s): 2026 -> 2025-2026", $text);
        $this->assertStringContainsString('Balances: 0 keep their figures, 1 change, 1 new.', $text);
        $this->assertStringContainsString('Stops: none.', $text);
        $this->assertStringNotContainsString($this->teacher->user->name, $text);

        // Nothing changed by the dry run, nor by the command.
        $this->assertSame(0, Artisan::call('leave:school-year-plan'));
        $this->assertSame([4, 1, 1], [$balance->fresh()->used, $balance->fresh()->pending, LeaveBalance::count()]);
        $this->assertSame('calendar', LeaveYear::mode());
    }

    public function test_apply_makes_the_change_and_rolling_back_restores_it(): void
    {
        $this->request('2026-03-10', 2);
        $this->request('2026-09-14', 1);
        $balance = $this->balance(2026, 7, 3);

        $migration = require database_path('migrations/2027_03_30_090000_leave_year_is_the_school_year.php');
        $migration->up();

        $this->assertSame(['school', '1'], [LeaveYear::mode(), SystemSetting::get(LeaveEntitlementService::LEAVE_YEAR_CONFIRMED)]);
        $this->assertSame([7, 1], [$balance->fresh()->allocated, $balance->fresh()->used]); // HR's 7 kept
        $new = LeaveBalance::where('year', 2025)->sole();
        $this->assertSame([5, 2, 0], [$new->allocated, $new->used, $new->pending]);
        $this->assertSame('2026-2027', LeaveYear::label(LeaveYear::of('2026-09-14')));
        $this->assertSame(2025, LeaveYear::of('2026-05-31'));

        $migration->down();
        $this->assertSame('calendar', LeaveYear::mode());
        $this->assertNull(SystemSetting::get(LeaveEntitlementService::LEAVE_YEAR_CONFIRMED));
        $this->assertSame([7, 3], [$balance->fresh()->allocated, $balance->fresh()->used]);
        $this->assertSame(1, LeaveBalance::count());
    }

    public function test_it_stops_when_a_request_starts_before_every_school_year(): void
    {
        $r = $this->request('2025-01-15', 1);
        $balance = $this->balance(2025, 5, 1);
        $plan = app(LeaveYearSwitch::class)->plan();
        $this->assertCount(1, $plan['stops']);
        $this->assertStringContainsString("Leave request #{$r->id} (staff T-901, Approved, from 2025-01-15) starts before every school year.", $plan['stops'][0]);
        $this->assertSame(1, Artisan::call('leave:school-year-plan'));

        $migration = require database_path('migrations/2027_03_30_090000_leave_year_is_the_school_year.php');
        try {
            $migration->up();
            $this->fail('The migration should have stopped.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Stopped, nothing was changed', $e->getMessage());
        }
        $this->assertSame(['calendar', 1, 1], [LeaveYear::mode(), $balance->fresh()->used, LeaveBalance::count()]);
    }

    public function test_it_stops_when_two_school_years_start_in_the_same_calendar_year(): void
    {
        $this->year('2027-2028', '2027-01-10');
        $this->year('2027-2028b', '2027-06-01');
        $plan = app(LeaveYearSwitch::class)->plan();
        $this->assertSame(['School years 2027-2028 and 2027-2028b both start in 2027, so they would share a leave year. Correct their start dates first.'], $plan['stops']);
    }

    public function test_the_start_date_wins_over_the_first_term_and_the_year_ends_the_day_before_the_next(): void
    {
        AcademicYear::where('year_label', '2026-2027')->update(['starts_on' => '2026-05-18']);
        SystemSetting::set(LeaveYear::SETTING, 'school');

        $this->assertSame(2026, LeaveYear::of('2026-05-18'));
        $this->assertSame(2025, LeaveYear::of('2026-05-17'));
        $this->assertSame('2 Jun 2025 to 17 May 2026', LeaveYear::rangeText(2025));
        $this->assertSame('from 18 May 2026', LeaveYear::rangeText(2026));
        AcademicYear::where('year_label', '2026-2027')->update(['ends_on' => '2027-03-31']);
        $this->assertSame('18 May 2026 to 31 Mar 2027', LeaveYear::rangeText(2026));
        // Before every school year: the calendar year, as before.
        $this->assertSame(2024, LeaveYear::of('2024-12-01'));
    }

    // â”€â”€ After the switch: the dates are set through the app, and guarded â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€

    private function admin(): \App\Models\User
    {
        return \App\Models\User::where('email', 'admin@test.local')->first() ?? $this->makeStaff('admin', 'Admin', 'admin@test.local')->user;
    }

    /** The edit form as the Admin's page sends it: label, the year's own dates, and its terms. */
    private function editYear(AcademicYear $year, array $changes = [], array $termChanges = []): \Illuminate\Testing\TestResponse
    {
        // $termChanges moves the first term only (terms must stay in order, TermDates).
        $terms = $year->terms()->orderBy('sequence')->get()->values()->map(fn ($t, $i) => ['id' => $t->id,
            'start_date' => ($i === 0 ? $termChanges['start_date'] ?? null : null) ?? $t->start_date->toDateString(), 'end_date' => $t->end_date->toDateString()])->all();

        return $this->actingAs($this->admin())->from(route('admin.academic-year.index'))->put(route('admin.academic-year.update', $year), $changes + [
            'year_label' => $year->year_label, 'starts_on' => $year->starts_on?->toDateString(), 'ends_on' => $year->ends_on?->toDateString(), 'terms' => $terms,
        ]);
    }

    public function test_the_admin_sets_a_school_years_dates_and_the_leave_year_follows(): void
    {
        $year = AcademicYear::where('year_label', '2026-2027')->sole();
        $this->actingAs($this->admin())->get(route('admin.academic-year.index'))->assertOk()
            ->assertSee('School year starts on')->assertSee('(first term; no start date set)', false);

        $this->editYear($year, ['starts_on' => '2026-05-18', 'ends_on' => '2027-05-16'])->assertSessionHasNoErrors()->assertSessionHas('status');
        $this->assertSame(['2026-05-18', '2027-05-16'], [$year->fresh()->starts_on->toDateString(), $year->fresh()->ends_on->toDateString()]);
        $log = AuditLog::where('action', 'Edited academic year')->latest('id')->first();
        $this->assertSame([
            ['label' => 'School year start', 'from' => null, 'to' => '2026-05-18'],
            ['label' => 'School year end', 'from' => null, 'to' => '2027-05-16'],
        ], $log->details['changes']);

        SystemSetting::set(LeaveYear::SETTING, 'school');
        $this->assertSame('2026-2027 (18 May 2026 to 16 May 2027)', LeaveYear::describe(LeaveYear::of('2026-12-01')));
        $this->assertSame('2025-2026 (2 Jun 2025 to 17 May 2026)', LeaveYear::describe(2025));

        // The dates must hold the terms, match the name, and not overlap another year.
        $this->editYear($year, ['starts_on' => '2026-06-15'])->assertSessionHasErrors('starts_on');
        $this->editYear($year, ['starts_on' => '2025-12-01'])->assertSessionHasErrors('starts_on');
        $this->editYear($year, ['ends_on' => '2026-07-01'])->assertSessionHasErrors('ends_on');
        AcademicYear::where('year_label', '2025-2026')->update(['starts_on' => '2025-06-02', 'ends_on' => '2026-05-31']);
        $this->editYear($year, ['starts_on' => '2026-05-25'])->assertSessionHasErrors('starts_on');
        $this->assertSame('2026-05-18', $year->fresh()->starts_on->toDateString());
    }

    public function test_a_date_change_that_would_move_a_leave_request_is_refused(): void
    {
        SystemSetting::set(LeaveYear::SETTING, 'school');
        $year = AcademicYear::where('year_label', '2026-2027')->sole();
        $r = $this->request('2026-05-25', 1, 'Pending'); // 2025-2026 now (its first term starts 1 June 2026)

        $this->editYear($year, ['starts_on' => '2026-05-18'])->assertSessionHas('warning', "Not saved. This change would move 1 leave request into another leave year: #{$r->id} (staff T-901, Pending, from 25 May 2026). Their days are counted in their present leave year's balance. What to do next: a Pending request: the teacher cancels it (or HR rejects it), you save this change, then the leave is requested again, so it counts in its new leave year.");
        $this->assertNull($year->fresh()->starts_on);
        // An Approved one can't be undone in the app: the message says to keep the dates.
        $approved = $this->request('2026-05-27', 1);
        $this->editYear($year, ['starts_on' => '2026-05-18'])->assertSessionHas('warning', fn ($w) => str_contains($w, 'move 2 leave requests')
            && str_contains($w, "#{$approved->id} (staff T-901, Approved, from 27 May 2026)")
            && str_contains($w, "an Approved request can't be undone in the app: keep the dates so it stays in its leave year"));
        $approved->update(['status' => 'Rejected']);
        // The term editor too: moving the first term earlier moves the year's start.
        $this->editYear($year, [], ['start_date' => '2026-05-20'])->assertSessionHas('warning');
        $this->assertSame('2026-06-01', $year->terms()->min('start_date'));
        // A start that keeps the request where it is passes.
        $this->editYear($year, ['starts_on' => '2026-05-26'])->assertSessionHasNoErrors()->assertSessionMissing('warning');
        // Deleting the older year would leave the request before every school year.
        $old = AcademicYear::where('year_label', '2025-2026')->sole();
        $this->actingAs($this->admin())->from(route('admin.academic-year.index'))->delete(route('admin.academic-year.destroy', $old))
            ->assertSessionHas('warning', fn ($w) => str_contains($w, "1 leave request would then start before every school year: #{$r->id}")
                && str_contains($w, 'keep or add the earlier school year that holds it') && ! str_contains($w, 'into another leave year'));
        $this->assertNotNull($old->fresh());

        // In the calendar leave year the same date change moves nothing, so it is saved.
        SystemSetting::set(LeaveYear::SETTING, 'calendar');
        $this->editYear($year->fresh(), ['starts_on' => '2026-05-18'])->assertSessionMissing('warning')->assertSessionHasNoErrors();
    }

    public function test_a_request_already_before_every_school_year_does_not_block_unrelated_changes(): void
    {
        SystemSetting::set(LeaveYear::SETTING, 'school');
        // Entered by HR for a date before the first school year (2 June 2025): no school year, so its calendar year.
        $old = $this->request('2025-03-03', 1, 'Pending');
        $this->assertSame(2025, LeaveYear::of('2025-03-03'));

        $hr = $this->makeStaff('hr_office', 'HR_Office', 'hr@test.local')->user;
        $this->actingAs($hr)->from('/leave-settings')->put('/leave-settings', ['defaults' => [], 'leave_year' => 'school', 'low_balance_days' => 3])
            ->assertSessionMissing('warning')->assertSessionHas('status');
        $this->assertSame('3', SystemSetting::get(LeaveEntitlementService::LOW_BALANCE_SETTING));

        $year = AcademicYear::where('year_label', '2026-2027')->sole();
        $this->editYear($year, ['ends_on' => '2027-05-28'])->assertSessionMissing('warning')->assertSessionHasNoErrors();
        $this->actingAs($this->admin())->post(route('admin.academic-year.store'), ['year_label' => '2027-2028', 'start_date' => '2027-06-01'])
            ->assertSessionMissing('warning')->assertSessionHas('status');

        // A change that does move it is still refused: a 2024-2025 year from September 2024 would take it from 2025 to 2024-2025.
        $this->actingAs($this->admin())->from(route('admin.academic-year.index'))->post(route('admin.academic-year.store'), ['year_label' => '2024-2025', 'start_date' => '2024-09-02'])
            ->assertSessionHas('warning', fn ($w) => str_contains($w, "#{$old->id}"));
        $this->assertFalse(AcademicYear::where('year_label', '2024-2025')->exists());
    }

    public function test_switching_the_leave_year_on_the_settings_page_is_guarded_and_keeps_the_confirmation(): void
    {
        $hr = $this->makeStaff('hr_office', 'HR_Office', 'hr@test.local')->user;
        $form = ['defaults' => [], 'leave_year' => 'school', 'low_balance_days' => 2];
        $r = $this->request('2026-03-10', 1, 'Pending'); // calendar 2026, school 2025-2026
        $this->actingAs($hr)->from('/leave-settings')->put('/leave-settings', $form)->assertSessionHas('warning', fn ($w) => str_contains($w, "#{$r->id}"));
        $this->assertSame('calendar', LeaveYear::mode());

        $r->update(['status' => 'Cancelled']);
        $this->actingAs($hr)->put('/leave-settings', $form + ['leave_year_confirmed' => 1])->assertSessionHas('status');
        $this->assertSame(['school', '1'], [LeaveYear::mode(), SystemSetting::get(LeaveEntitlementService::LEAVE_YEAR_CONFIRMED)]);
        // Saved again without the box (it is no longer shown): the confirmation stays.
        $this->actingAs($hr)->put('/leave-settings', ['defaults' => [], 'leave_year' => 'school', 'low_balance_days' => 3])->assertSessionHas('status');
        $this->assertSame('1', SystemSetting::get(LeaveEntitlementService::LEAVE_YEAR_CONFIRMED));

        $this->actingAs($hr)->get('/leave-settings')->assertOk()->assertDontSee('Waiting on the school (L18)')
            ->assertSee('Now: leave year 2026-2027 (from 1 Jun 2026).', false)
            ->assertSee('2025-2026: 2 Jun 2025 to 31 May 2026', false);
    }

    public function test_the_leave_pages_show_the_leave_years_dates(): void
    {
        SystemSetting::set(LeaveYear::SETTING, 'school');
        AcademicYear::where('year_label', '2026-2027')->update(['ends_on' => '2027-05-30']);
        $text = 'Leave year 2026-2027 (1 Jun 2026 to 30 May 2027)';
        $hr = $this->makeStaff('hr_office', 'HR_Office', 'hr@test.local')->user;
        $this->actingAs($this->teacher->user)->get(route('teacher.leave.index'))->assertOk()->assertSee($text);
        $this->actingAs($this->teacher->user)->get(route('teacher.dashboard'))->assertOk()->assertSee($text);
        $this->actingAs($hr)->get(route('hr_office.leave.index'))->assertOk()->assertSee($text);
        $this->actingAs($hr)->get('/hr_office/leave/balances')->assertOk()->assertSee('leave year 2026-2027 (1 Jun 2026 to 30 May 2027)');
        $this->actingAs($hr)->get(route('hr_office.staff.show', $this->teacher))->assertOk()->assertSee($text);
    }

    public function test_the_low_balance_reminder_starts_again_with_each_school_year(): void
    {
        Notification::fake();
        SystemSetting::set(LeaveYear::SETTING, 'school');
        $hr = $this->makeStaff('hr_office', 'HR_Office', 'hr@test.local')->user;
        // Reminded in 2025-2026 already.
        $old = $this->balance(2025, 5, 3);
        $old->update(['low_balance_notified_at' => now()->subMonth()]);

        $onBehalf = fn (string $from, string $to) => $this->actingAs($hr)->post('/hr_office/leave/on-behalf', [
            'staff_id' => $this->teacher->id, 'leave_type_id' => $this->personal->id, 'from_date' => $from, 'to_date' => $to,
        ])->assertSessionHasNoErrors();
        $approveLatest = fn () => $this->actingAs($hr)->post('/hr_office/leave/'.LeaveRequest::latest('id')->value('id').'/approve')->assertSessionHas('status');

        // 31 May 2026 is still 2025-2026: no second reminder there.
        $onBehalf('2026-05-31', '2026-05-31');
        $approveLatest();
        Notification::assertNothingSent();
        $this->assertSame(4, $old->fresh()->used);

        // 1 June 2026 starts 2026-2027 with 5 days again; 3 taken leaves 2, so a new reminder.
        $onBehalf('2026-06-01', '2026-06-03');
        $approveLatest();
        $new = LeaveBalance::where('year', 2026)->sole();
        $this->assertSame([5, 3], [$new->allocated, $new->used]);
        $this->assertNotNull($new->low_balance_notified_at);
        Notification::assertSentTo($this->teacher->user, \App\Notifications\LeaveBalanceNotice::class);
    }

    public function test_calendar_mode_is_unchanged(): void
    {
        $this->assertSame('calendar', LeaveYear::mode());
        $this->assertSame([2026, '2026'], [LeaveYear::of('2026-03-10'), LeaveYear::label(2026)]);
        $this->assertSame('1 Jan 2026 to 31 Dec 2026', LeaveYear::rangeText(2026));
    }
}
