<?php

namespace Tests\Feature;

use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\StaffProfile;
use App\Models\SystemSetting;
use App\Services\LeaveEntitlementService;
use App\Support\LeaveYear;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * One staff member can't have two Pending or Approved leave requests on the same day: a new
 * request, an edit and HR's on-behalf entry are refused, naming the other request's type and
 * dates. Cancelled and Rejected requests don't count; a split request's halves never overlap.
 * Calendar leave year, "today" fixed at 1 February 2027.
 */
class LeaveOverlapTest extends TestCase
{
    use RefreshDatabase, SeedsCoreData;

    private StaffProfile $hr;

    private StaffProfile $teacher;

    private LeaveType $personal;

    private LeaveType $sick;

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

    private function existing(string $status, string $from = '2027-02-08', string $to = '2027-02-10', ?LeaveType $type = null): LeaveRequest
    {
        return LeaveRequest::create(['staff_id' => $this->teacher->id, 'leave_type_id' => ($type ?? $this->sick)->id, 'from_date' => $from, 'to_date' => $to,
            'days' => Carbon::parse($from)->diffInDays(Carbon::parse($to)) + 1, 'status' => $status, 'submitted_by' => $this->teacher->id]);
    }

    private function teacherAsks(string $from, string $to, array $extra = [])
    {
        return $this->actingAs($this->teacher->user)->from('/teacher/leave')
            ->post('/teacher/leave', $extra + ['leave_type_id' => $this->personal->id, 'from_date' => $from, 'to_date' => $to]);
    }

    public function test_the_teacher_is_refused_a_request_that_overlaps_a_pending_or_approved_one(): void
    {
        $this->existing('Pending');
        $this->teacherAsks('2027-02-10', '2027-02-11')
            ->assertSessionHasErrors(['from_date' => 'These dates overlap another leave request: Sick leave, 8 Feb 2027 to 10 Feb 2027 (Pending). Choose other dates, or have that request cancelled first.']);

        $this->existing('Approved', '2027-02-15', '2027-02-15', $this->personal);
        $this->teacherAsks('2027-02-12', '2027-02-20')
            ->assertSessionHasErrors(['from_date' => 'These dates overlap another leave request: Personal leave, 15 Feb 2027 (Approved). Choose other dates, or have that request cancelled first.']);

        $this->assertSame(2, LeaveRequest::count());
        $this->assertSame(0, (int) LeaveBalance::where('leave_type_id', $this->personal->id)->sum('pending'));
    }

    public function test_hr_is_refused_an_on_behalf_entry_that_overlaps(): void
    {
        $this->existing('Approved');
        $this->actingAs($this->hr->user)->from('/hr_office/leave')->post('/hr_office/leave/on-behalf', [
            'staff_id' => $this->teacher->id, 'leave_type_id' => $this->personal->id, 'from_date' => '2027-02-06', 'to_date' => '2027-02-08',
        ])->assertSessionHasErrors(['from_date' => 'These dates overlap another leave request: Sick leave, 8 Feb 2027 to 10 Feb 2027 (Approved). Choose other dates, or have that request cancelled first.']);
        $this->assertSame(1, LeaveRequest::count());

        // Another staff member's leave on the same days is no overlap.
        $this->actingAs($this->hr->user)->post('/hr_office/leave/on-behalf', [
            'staff_id' => $this->hr->id, 'leave_type_id' => $this->personal->id, 'from_date' => '2027-02-08', 'to_date' => '2027-02-09',
        ])->assertSessionHasNoErrors();
        $this->assertSame(2, LeaveRequest::count());
    }

    public function test_requests_next_to_each_other_and_after_a_rejected_or_cancelled_one_are_allowed(): void
    {
        $this->existing('Pending');
        $this->teacherAsks('2027-02-11', '2027-02-12')->assertSessionHasNoErrors(); // the day after
        $this->teacherAsks('2027-02-05', '2027-02-07')->assertSessionHasNoErrors(); // the days before

        $this->existing('Rejected', '2027-03-01', '2027-03-03');
        $this->existing('Cancelled', '2027-03-04', '2027-03-04');
        $this->teacherAsks('2027-03-01', '2027-03-04', ['leave_type_id' => $this->sick->id])->assertSessionHasNoErrors();
        $this->assertSame(6, LeaveRequest::count());
    }

    public function test_an_edit_that_would_overlap_is_refused_and_an_edit_of_its_own_days_is_not(): void
    {
        $this->existing('Approved', '2027-02-15', '2027-02-16');
        $mine = $this->existing('Pending', '2027-02-08', '2027-02-10');
        LeaveBalance::create(['staff_id' => $this->teacher->id, 'leave_type_id' => $this->sick->id, 'year' => 2027, 'allocated' => 10, 'carried' => 0, 'used' => 2, 'pending' => 3]);

        $this->actingAs($this->teacher->user)->from('/teacher/leave')->put("/teacher/leave/{$mine->id}", ['from_date' => '2027-02-09', 'to_date' => '2027-02-15'])
            ->assertSessionHasErrors(['from_date' => 'These dates overlap another leave request: Sick leave, 15 Feb 2027 to 16 Feb 2027 (Approved). Choose other dates, or have that request cancelled first.']);
        $this->assertSame('2027-02-10', $mine->fresh()->to_date->toDateString());

        // Moving within or over its own days is fine.
        $this->actingAs($this->teacher->user)->put("/teacher/leave/{$mine->id}", ['from_date' => '2027-02-09', 'to_date' => '2027-02-12'])->assertSessionHasNoErrors();
        $this->assertSame(['2027-02-09', '2027-02-12', 4], [$mine->fresh()->from_date->toDateString(), $mine->fresh()->to_date->toDateString(), $mine->fresh()->days]);
    }

    public function test_the_split_request_still_works_and_its_halves_cannot_be_edited_onto_each_other(): void
    {
        LeaveType::where('name', 'Unpaid')->update(['enabled' => true]);
        LeaveBalance::create(['staff_id' => $this->teacher->id, 'leave_type_id' => $this->sick->id, 'year' => 2027, 'allocated' => 5, 'carried' => 0, 'used' => 3, 'pending' => 0]);

        $this->teacherAsks('2027-02-08', '2027-02-12', ['leave_type_id' => $this->sick->id, 'split' => 1])->assertSessionHasNoErrors();
        [$sick, $unpaid] = LeaveRequest::orderBy('id')->get()->all();
        $this->assertSame(['2027-02-08', '2027-02-09', '2027-02-10', '2027-02-12'], [$sick->from_date->toDateString(), $sick->to_date->toDateString(), $unpaid->from_date->toDateString(), $unpaid->to_date->toDateString()]);
        $this->assertSame($sick->id, $unpaid->split_of_id);

        // Stretching the Sick half into the Unpaid half's days is refused.
        $this->actingAs($this->teacher->user)->from('/teacher/leave')->put("/teacher/leave/{$sick->id}", ['from_date' => '2027-02-08', 'to_date' => '2027-02-10'])
            ->assertSessionHasErrors(['from_date' => 'These dates overlap another leave request: Unpaid leave, 10 Feb 2027 to 12 Feb 2027 (Pending). Choose other dates, or have that request cancelled first.']);
        // Asking again for the same days (split or not) is refused too.
        $this->teacherAsks('2027-02-08', '2027-02-12', ['leave_type_id' => $this->sick->id, 'split' => 1])->assertSessionHasErrors('from_date');
        $this->assertSame(2, LeaveRequest::count());
    }
}
