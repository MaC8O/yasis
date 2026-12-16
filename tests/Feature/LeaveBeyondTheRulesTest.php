<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\StaffAttendance;
use App\Models\StaffProfile;
use App\Models\SystemSetting;
use App\Services\LeaveEntitlementService;
use App\Services\LeaveRequestService;
use App\Support\LeaveYear;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * Leave beyond the rules (defence question, 16 December 2026): Unpaid leave with no limit, on or
 * off (L20); a request over the balance offered as Sick + Unpaid in one step; unused days carried
 * into the next leave year (L21, default 0); unpaid days on Leave Balances and its CSV; all audited.
 * Calendar leave year, "today" fixed at 1 February 2027.
 */
class LeaveBeyondTheRulesTest extends TestCase
{
    use RefreshDatabase, SeedsCoreData;

    private StaffProfile $hr;

    private StaffProfile $teacher;

    private LeaveType $personal;

    private LeaveType $sick;

    private LeaveType $unpaid;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2027-02-01 09:00:00');
        $this->seedRoles();
        $this->seedLeaveTypes();
        $this->personal = LeaveType::where('name', 'Personal')->firstOrFail();
        $this->personal->update(['default_days' => 5]);
        $this->sick = LeaveType::where('name', 'Sick')->firstOrFail();
        $this->sick->update(['default_days' => 5]);
        $this->unpaid = LeaveType::where('name', 'Unpaid')->firstOrFail();
        $this->hr = $this->makeStaff('hr_office', 'HR_Office', 'hr@test.local');
        $this->teacher = $this->makeStaff('teacher', 'Teacher', 'teacher@test.local');
        Mail::fake();
        SystemSetting::whereIn('key', [LeaveYear::SETTING, LeaveEntitlementService::LEAVE_YEAR_CONFIRMED])->delete();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function sickUsed(int $used, int $year = 2027): LeaveBalance
    {
        return LeaveBalance::create(['staff_id' => $this->teacher->id, 'leave_type_id' => $this->sick->id, 'year' => $year, 'allocated' => 5, 'carried' => 0, 'used' => $used, 'pending' => 0]);
    }

    private function form(array $extra = []): array
    {
        return $extra + ['leave_type_id' => $this->sick->id, 'from_date' => '2027-02-08', 'to_date' => '2027-02-12', 'reason' => 'Example illness'];
    }

    private function settings(array $extra = []): array
    {
        return $extra + ['defaults' => [$this->personal->id => 5, $this->sick->id => 5], 'leave_year' => 'calendar', 'low_balance_days' => 2];
    }

    // ── Unpaid leave: a no-limit type, switched off on a new install ─────────

    public function test_a_new_install_has_unpaid_leave_with_no_limit_switched_off_and_flagged_l20(): void
    {
        $this->assertSame([false, false, 'L20', false], [$this->unpaid->limited, $this->unpaid->enabled, $this->unpaid->pending_question, $this->unpaid->keepsBalance()]);
        $this->assertTrue($this->sick->keepsBalance());
        $this->assertNull(LeaveType::unpaidOption());

        $this->actingAs($this->teacher->user)->get('/teacher/leave')->assertOk()
            ->assertDontSee('Unpaid leave')->assertSee('Sick leave');
        $this->actingAs($this->hr->user)->get('/hr_office/leave')->assertOk()
            ->assertDontSee('>Unpaid</option>', false);
    }

    public function test_with_unpaid_off_a_request_over_the_balance_is_refused_with_no_offer_and_unpaid_cannot_be_posted(): void
    {
        $this->sickUsed(3);

        $this->actingAs($this->teacher->user)->from('/teacher/leave')->post('/teacher/leave', $this->form())
            ->assertSessionHasErrors(['from_date' => 'You have 2 sick-leave days left; this request is 5 days.'])
            ->assertSessionMissing(LeaveRequestService::SPLIT_OFFER);
        // Asking for the split anyway changes nothing.
        $this->actingAs($this->teacher->user)->from('/teacher/leave')->post('/teacher/leave', $this->form(['split' => 1]))->assertSessionHasErrors('from_date');
        // Unpaid itself is refused on the server, not only hidden.
        $this->actingAs($this->teacher->user)->from('/teacher/leave')->post('/teacher/leave', $this->form(['leave_type_id' => $this->unpaid->id]))
            ->assertSessionHasErrors('leave_type_id');
        $this->actingAs($this->hr->user)->from('/hr_office/leave')->post('/hr_office/leave/on-behalf', $this->form(['staff_id' => $this->teacher->id, 'leave_type_id' => $this->unpaid->id]))
            ->assertSessionHasErrors('leave_type_id');

        $this->assertSame(0, LeaveRequest::count());
        $this->assertSame(0, LeaveBalance::where('leave_type_id', $this->sick->id)->sole()->pending);
        $this->assertSame(0, AuditLog::where('action', 'like', 'Submitted%')->count());
    }

    // ── Split requests ──────────────────────────────────────────────────────

    public function test_the_teacher_is_offered_the_rest_as_unpaid_and_makes_both_requests_in_one_step(): void
    {
        $this->unpaid->update(['enabled' => true]);
        $this->sickUsed(3);

        $this->actingAs($this->teacher->user)->from('/teacher/leave')->post('/teacher/leave', $this->form())
            ->assertSessionHasErrors(['from_date' => 'You have 2 sick-leave days left; this request is 5 days. You can request 2 days as Sick leave and 3 days as Unpaid leave.'])
            ->assertSessionHas(LeaveRequestService::SPLIT_OFFER, fn ($o) => $o['limited_days'] === 2 && $o['unpaid_days'] === 3);
        $this->assertSame(0, LeaveRequest::count());
        $this->actingAs($this->teacher->user)->get('/teacher/leave')->assertOk()
            ->assertSee('Request 2 days as Sick and 3 days as Unpaid')->assertSee('name="split" value="1"', false);

        $this->actingAs($this->teacher->user)->post('/teacher/leave', $this->form(['split' => 1]))->assertSessionHasNoErrors()->assertSessionHas('status');

        [$sick, $unpaid] = LeaveRequest::orderBy('id')->get()->all();
        $this->assertSame([$this->sick->id, '2027-02-08', '2027-02-09', 2, null], [$sick->leave_type_id, $sick->from_date->toDateString(), $sick->to_date->toDateString(), $sick->days, $sick->split_of_id]);
        $this->assertSame([$this->unpaid->id, '2027-02-10', '2027-02-12', 3, $sick->id], [$unpaid->leave_type_id, $unpaid->from_date->toDateString(), $unpaid->to_date->toDateString(), $unpaid->days, $unpaid->split_of_id]);
        $this->assertSame(['Pending', 'Pending'], [$sick->status, $unpaid->status]);
        $this->assertSame([3, 2, 0], [LeaveBalance::where('leave_type_id', $this->sick->id)->sole()->used, LeaveBalance::where('leave_type_id', $this->sick->id)->sole()->pending, LeaveBalance::where('leave_type_id', $this->unpaid->id)->count()]);

        $log = AuditLog::where('action', 'Submitted split leave request')->sole();
        $this->assertSame([$this->teacher->user->id, 'LeaveRequest', $unpaid->id], [$log->user_id, $log->entity_type, $log->entity_id]);
        $this->assertSame(['request' => $sick->id, 'days' => 2], $log->details['Sick']);
        $this->assertSame(['request' => $unpaid->id, 'days' => 3], $log->details['Unpaid']);
        $this->assertSame(5, $log->details['requested']);
        $this->assertArrayNotHasKey('entered_by_hr', $log->details);

        // Both pages show the pair; each half is decided on its own and covers its own days.
        $this->actingAs($this->teacher->user)->get('/teacher/leave')->assertSee('Part of a split request, with Unpaid leave (3 days)');
        $this->actingAs($this->hr->user)->get('/hr_office/leave')->assertSee('Part of a split request, with Sick leave')->assertSee('Unpaid leave: no limit and no balance');
        $this->actingAs($this->hr->user)->post("/hr_office/leave/{$sick->id}/approve")->assertSessionHas('status');
        $this->actingAs($this->hr->user)->post("/hr_office/leave/{$unpaid->id}/approve")->assertSessionHas('status');
        $this->assertSame(2, StaffAttendance::where('leave_request_id', $sick->id)->count());
        $this->assertSame(3, StaffAttendance::where('leave_request_id', $unpaid->id)->count());
        $this->assertSame([5, 0], [LeaveBalance::where('leave_type_id', $this->sick->id)->sole()->used, LeaveBalance::where('leave_type_id', $this->sick->id)->sole()->pending]);
    }

    public function test_hr_splits_a_request_entered_on_behalf_and_with_nothing_left_it_is_all_unpaid(): void
    {
        $this->unpaid->update(['enabled' => true]);
        $form = $this->form(['staff_id' => $this->teacher->id]);
        $this->sickUsed(4);

        $this->actingAs($this->hr->user)->from('/hr_office/leave')->post('/hr_office/leave/on-behalf', $form)
            ->assertSessionHasErrors(['from_date' => 'You have 1 sick-leave day left; this request is 5 days. You can request 1 day as Sick leave and 4 days as Unpaid leave.']);
        $this->actingAs($this->hr->user)->get('/hr_office/leave')->assertSee('Request 1 day as Sick and 4 days as Unpaid')
            ->assertSee('name="staff_id" value="'.$this->teacher->id.'"', false);
        $this->actingAs($this->hr->user)->post('/hr_office/leave/on-behalf', $form + ['split' => 1])->assertSessionHasNoErrors();
        $this->assertSame([1, 4], LeaveRequest::orderBy('id')->pluck('days')->all());
        $this->assertTrue(AuditLog::where('action', 'Submitted split leave request')->sole()->details['entered_by_hr']);
        $this->assertSame($this->hr->id, LeaveRequest::latest('id')->first()->submitted_by);

        // Nothing left: the offer is all Unpaid, and the split makes one Unpaid request.
        LeaveRequest::query()->delete();
        AuditLog::query()->delete();
        LeaveBalance::query()->update(['used' => 5, 'pending' => 0]);
        $this->actingAs($this->hr->user)->from('/hr_office/leave')->post('/hr_office/leave/on-behalf', $form)
            ->assertSessionHasErrors(['from_date' => 'You have 0 sick-leave days left; this request is 5 days. You can request 5 days as Unpaid leave.']);
        $this->actingAs($this->hr->user)->post('/hr_office/leave/on-behalf', $form + ['split' => 1])->assertSessionHasNoErrors();
        $only = LeaveRequest::sole();
        $this->assertSame([$this->unpaid->id, 5, '2027-02-08'], [$only->leave_type_id, $only->days, $only->from_date->toDateString()]);
        $this->assertSame(1, AuditLog::where('action', 'Submitted split leave request')->count());
    }

    public function test_a_request_within_the_balance_is_unchanged_by_the_split_flag(): void
    {
        $this->unpaid->update(['enabled' => true]);
        $this->actingAs($this->teacher->user)->post('/teacher/leave', $this->form(['split' => 1, 'to_date' => '2027-02-09']))->assertSessionHasNoErrors();
        $this->assertSame([$this->sick->id], LeaveRequest::pluck('leave_type_id')->all());
        $this->assertSame(0, AuditLog::where('action', 'Submitted split leave request')->count());
        $this->assertSame(1, AuditLog::where('action', 'Submitted leave request')->count());
    }

    // ── Settings: on/off, carry-over, questions; audited ──────────────────────

    public function test_hr_turns_unpaid_on_and_off_and_sets_carry_over_and_each_change_is_audited(): void
    {
        $this->actingAs($this->hr->user)->get('/leave-settings')->assertOk()
            ->assertSee('Waiting on the school · L20')->assertSee('Waiting on the school · L21')
            ->assertSee('Staff can request Unpaid leave')->assertSee('days carried into the next school year');

        // A form without the Unpaid box (an older page) leaves it as it is.
        $this->actingAs($this->hr->user)->put('/leave-settings', $this->settings())->assertSessionHas('status', 'Nothing was changed.');
        $this->assertFalse($this->unpaid->fresh()->enabled);

        $this->actingAs($this->hr->user)->put('/leave-settings', $this->settings(['unpaid_on_form' => 1, 'unpaid_enabled' => 1, 'carry_over' => [$this->personal->id => 2, $this->sick->id => 0]]))
            ->assertSessionHas('status', 'Leave settings saved.');
        $this->assertTrue($this->unpaid->fresh()->enabled);
        $this->assertSame([2, 0], [$this->personal->fresh()->carry_over_days, $this->sick->fresh()->carry_over_days]);
        $on = AuditLog::where('action', 'Turned Unpaid leave on')->sole();
        $this->assertSame(['leave_type' => 'Unpaid', 'flag' => 'L20'], $on->details);
        $carry = AuditLog::where('action', 'Changed leave carry-over')->sole();
        $this->assertSame(['changes' => ['Personal' => ['from' => 0, 'to' => 2]], 'flag' => 'L21'], $carry->details);
        $this->assertSame(0, AuditLog::where('action', 'Updated leave settings')->count());

        // Off again (box unticked), the L20 and L21 questions confirmed.
        $admin = $this->makeStaff('admin', 'Admin', 'admin@test.local');
        $this->actingAs($admin->user)->put('/leave-settings', $this->settings(['unpaid_on_form' => 1, 'confirmed' => [$this->unpaid->id], 'carry_over' => [$this->personal->id => 2, $this->sick->id => 0], 'carry_over_confirmed' => 1]))
            ->assertSessionHas('status', 'Leave settings saved.');
        $this->assertSame([false, null], [$this->unpaid->fresh()->enabled, $this->unpaid->fresh()->pending_question]);
        $this->assertTrue(LeaveType::carryOverConfirmed());
        $this->assertSame(['leave_type' => 'Unpaid', 'flag' => null], AuditLog::where('action', 'Turned Unpaid leave off')->sole()->details);
        $this->assertSame(['changes' => [], 'flag' => null, 'confirmed' => true], AuditLog::where('action', 'Changed leave carry-over')->latest('id')->first()->details);
        $this->assertSame(['Unpaid question' => ['from' => 'L20', 'to' => null]], AuditLog::where('action', 'Updated leave settings')->sole()->details['changes']);
        $this->actingAs($admin->user)->get('/leave-settings')->assertOk()->assertDontSee('· L20')->assertDontSee('· L21');
    }

    // ── Carry-over at the year change ─────────────────────────────────────────

    public function test_with_carry_over_0_a_new_year_starts_from_the_default_as_before(): void
    {
        $this->sickUsed(1, 2026);
        $b = app(LeaveEntitlementService::class)->balance($this->teacher->id, $this->sick, 2027);
        $this->assertSame([5, 0], [$b->allocated, $b->carried]);
        $this->actingAs($this->teacher->user)->get('/teacher/leave')->assertOk()->assertSee('5 of 5 days left')->assertDontSee('carried');
    }

    public function test_with_carry_over_set_a_new_year_adds_last_years_unused_days_up_to_the_number(): void
    {
        $this->sick->update(['carry_over_days' => 2]);
        $this->personal->update(['carry_over_days' => 2]);
        $this->sickUsed(1, 2026); // 4 unused: 2 carried
        LeaveBalance::create(['staff_id' => $this->teacher->id, 'leave_type_id' => $this->personal->id, 'year' => 2026, 'allocated' => 5, 'carried' => 0, 'used' => 4, 'pending' => 0]); // 1 unused: 1 carried

        // Leave Balances, before the year's rows exist, shows what they will carry.
        $this->actingAs($this->hr->user)->get('/hr_office/leave/balances?year=2027')->assertOk()->assertSee('5 + 2 carried')->assertSee('5 + 1 carried');

        $this->actingAs($this->teacher->user)->get('/teacher/leave')->assertOk()
            ->assertSee('7 of 7 days left')->assertSee('(5 + 2 carried)')->assertSee('(5 + 1 carried)');
        $sick = LeaveBalance::where(['leave_type_id' => $this->sick->id, 'year' => 2027])->sole();
        $this->assertSame([7, 2, 0, 0], [$sick->allocated, $sick->carried, $sick->used, $sick->pending]);
        $this->assertSame([6, 1], [LeaveBalance::where(['leave_type_id' => $this->personal->id, 'year' => 2027])->sole()->allocated, LeaveBalance::where(['leave_type_id' => $this->personal->id, 'year' => 2027])->sole()->carried]);

        // The carried days can be used: 7 days of sick leave fit.
        $this->actingAs($this->teacher->user)->post('/teacher/leave', $this->form(['to_date' => '2027-02-14']))->assertSessionHasNoErrors();
        $this->assertSame(7, $sick->fresh()->pending);

        $csv = $this->actingAs($this->hr->user)->get('/hr_office/leave/balances.csv?year=2027&type='.$this->sick->id)->assertOk()->streamedContent();
        $this->assertStringContainsString('Teacher Test User",Teacher,,yes,Sick,7,0,7,0,yes,2,0', $csv);
        // Last year's balance and its figures are not changed.
        $this->assertSame([5, 1], [LeaveBalance::where(['leave_type_id' => $this->sick->id, 'year' => 2026])->sole()->allocated, LeaveBalance::where(['leave_type_id' => $this->sick->id, 'year' => 2026])->sole()->used]);
    }

    public function test_a_balance_made_ahead_of_its_year_gets_its_carry_when_the_year_starts(): void
    {
        $this->sick->update(['carry_over_days' => 3]);
        $this->sickUsed(0, 2027);

        // In February 2027, a request for January 2028: next year's row carries nothing yet.
        $this->actingAs($this->teacher->user)->post('/teacher/leave', $this->form(['from_date' => '2028-01-10', 'to_date' => '2028-01-10']))->assertSessionHasNoErrors();
        $next = LeaveBalance::where(['leave_type_id' => $this->sick->id, 'year' => 2028])->sole();
        $this->assertSame([5, null, 1], [$next->allocated, $next->carried, $next->pending]);

        // 2027 ends with 2 days used; once 2028 starts, the row gets its 3 carried days.
        LeaveBalance::where(['leave_type_id' => $this->sick->id, 'year' => 2027])->update(['used' => 2]);
        Carbon::setTestNow('2028-01-03 09:00:00');
        $b = app(LeaveEntitlementService::class)->balance($this->teacher->id, $this->sick, 2028);
        $this->assertSame([8, 3, 1], [$b->allocated, $b->carried, $b->pending]);
        // Only once.
        $b = app(LeaveEntitlementService::class)->balance($this->teacher->id, $this->sick, 2028);
        $this->assertSame([8, 3], [$b->fresh()->allocated, $b->fresh()->carried]);
    }

    public function test_hr_lowering_an_allocation_below_the_carried_days_keeps_the_figures_consistent(): void
    {
        LeaveBalance::create(['staff_id' => $this->teacher->id, 'leave_type_id' => $this->sick->id, 'year' => 2027, 'allocated' => 7, 'carried' => 2, 'used' => 0, 'pending' => 0]);
        $this->actingAs($this->hr->user)->post('/hr_office/leave/balances/adjust', ['staff_id' => $this->teacher->id, 'leave_type_id' => $this->sick->id, 'year' => 2027, 'allocated' => 1, 'reason' => 'Example correction'])
            ->assertSessionHas('status');
        $b = LeaveBalance::where(['leave_type_id' => $this->sick->id, 'year' => 2027])->sole();
        $this->assertSame([1, 1, 0], [$b->allocated, $b->carried, $b->own_days]);
    }

    // ── Unpaid days on Leave Balances and the CSV ────────────────────────────

    public function test_leave_balances_and_its_csv_show_the_unpaid_days_taken_in_the_leave_year(): void
    {
        $this->unpaid->update(['enabled' => true]);
        $make = fn (string $from, int $days, string $status) => LeaveRequest::create(['staff_id' => $this->teacher->id, 'leave_type_id' => $this->unpaid->id,
            'from_date' => $from, 'to_date' => Carbon::parse($from)->addDays($days - 1)->toDateString(), 'days' => $days, 'status' => $status, 'submitted_by' => $this->teacher->id]);
        $make('2027-01-10', 3, 'Approved');
        $make('2027-03-01', 2, 'Approved');
        $make('2027-04-01', 4, 'Pending');   // not taken
        $make('2027-05-01', 1, 'Rejected');  // not taken
        $make('2026-12-30', 6, 'Approved');  // counts in 2026, the year of its first day
        $this->sickUsed(0, 2026); // so 2026 is in the year filter

        $this->actingAs($this->hr->user)->get('/hr_office/leave/balances')->assertOk()->assertSee('Unpaid taken: 5 days');
        $this->actingAs($this->hr->user)->get('/hr_office/leave/balances?year=2026')->assertOk()->assertSee('Unpaid taken: 6 days');

        $csv = $this->actingAs($this->hr->user)->get('/hr_office/leave/balances.csv')->assertOk()->streamedContent();
        $lines = array_values(array_filter(explode("\n", trim($csv))));
        $header = str_getcsv($lines[0]);
        $this->assertSame(['Carried', 'Unpaid days taken'], array_slice($header, -2));
        $teacherRows = array_map('str_getcsv', array_values(array_filter($lines, fn ($l) => str_contains($l, 'Teacher Test User'))));
        $this->assertSame(['Personal', 'Sick'], array_column($teacherRows, 5));
        $this->assertSame(['5', '5'], array_column($teacherRows, 12)); // on every row of the person
        $this->assertSame(['0', '0'], array_column($teacherRows, 11));
        $hrRow = str_getcsv(array_values(array_filter($lines, fn ($l) => str_contains($l, 'Hr_office Test User')))[0]);
        $this->assertSame('0', $hrRow[12]);
    }
}
