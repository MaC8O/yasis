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
use Illuminate\Support\Facades\Artisan;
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
        $this->assertSame('2 June 2025 to 17 May 2026', LeaveYear::rangeText(2025));
        $this->assertSame('from 18 May 2026', LeaveYear::rangeText(2026));
        AcademicYear::where('year_label', '2026-2027')->update(['ends_on' => '2027-03-31']);
        $this->assertSame('18 May 2026 to 31 March 2027', LeaveYear::rangeText(2026));
        // Before every school year: the calendar year, as before.
        $this->assertSame(2024, LeaveYear::of('2024-12-01'));
    }

    public function test_calendar_mode_is_unchanged(): void
    {
        $this->assertSame('calendar', LeaveYear::mode());
        $this->assertSame([2026, '2026'], [LeaveYear::of('2026-03-10'), LeaveYear::label(2026)]);
        $this->assertSame('1 January 2026 to 31 December 2026', LeaveYear::rangeText(2026));
    }
}
