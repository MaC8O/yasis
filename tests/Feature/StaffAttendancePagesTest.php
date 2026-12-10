<?php

namespace Tests\Feature;

use App\Models\StaffAttendance;
use App\Models\StaffProfile;
use App\Models\User;
use App\Services\StaffAttendanceSummary;
use App\Services\UserProvisioningService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Feature\Concerns\BuildsResults;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * Portal walkthrough PR D (10 December 2026): staff attendance for HR (each person) and "My
 * attendance" for every staff role. The rate is present and late over the days recorded, with leave
 * left out; late is its own figure. All names are invented.
 */
class StaffAttendancePagesTest extends TestCase
{
    use BuildsResults, RefreshDatabase, SeedsCoreData;

    private StaffProfile $hr;

    private StaffProfile $teacher;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->seedYearWithTerms();
        $this->hr = $this->makeStaff('hr_office', 'HR_Office');
        $this->teacher = $this->makeStaff('teacher', 'Teacher', 'teacher@test.local');

        // The first term: 6 present, 2 late, 1 absent, 2 on leave (leave doesn't count).
        // The second term, a week in: 1 present, 1 absent.
        $first = ['Present', 'Present', 'Present', 'Present', 'Present', 'Present', 'Tardy', 'Tardy', 'Absent', 'On-Leave', 'On-Leave'];
        foreach ($first as $i => $status) {
            $this->mark($this->teacher, $this->terms[0]->start_date->copy()->addDays($i), $status, $i === 8 ? 'Invented reason' : null);
        }
        $this->travelTo($this->terms[1]->start_date->copy()->addWeek());
        $this->mark($this->teacher, $this->terms[1]->start_date, 'Present');
        $this->mark($this->teacher, $this->terms[1]->start_date->copy()->addDay(), 'Absent');
        // Last year: not shown.
        $this->mark($this->teacher, $this->terms[0]->start_date->copy()->subYear(), 'Absent');
    }

    private function mark(StaffProfile $staff, $date, string $status, ?string $remark = null): void
    {
        StaffAttendance::create(['staff_id' => $staff->id, 'attendance_date' => $date->toDateString(), 'status' => $status,
            'remark' => $remark, 'recorded_by' => $this->hr->id]);
    }

    public function test_rate_is_present_and_late_over_days_recorded_without_leave(): void
    {
        $summary = app(StaffAttendanceSummary::class);

        // The first term: (6 + 2) / (6 + 2 + 1) = 89%; 2 on leave left out; late 2 on its own.
        $term = $summary->page($this->teacher, $this->terms[0]->id)['figures'];
        $this->assertSame(['present' => 6, 'late' => 2, 'absent' => 1, 'on_leave' => 2, 'recorded' => 11, 'counted' => 9, 'rate' => 89], $term);

        // The year so far: (7 + 2) / (7 + 2 + 2) = 82%; last year's absence not counted.
        $year = $summary->page($this->teacher, null)['figures'];
        $this->assertSame([7, 2, 2, 2, 13, 82], [$year['present'], $year['late'], $year['absent'], $year['on_leave'], $year['recorded'], $year['rate']]);

        // Only leave recorded: no rate rather than 0% or 100%.
        $this->assertNull(StaffAttendanceSummary::figures(collect([new StaffAttendance(['status' => 'On-Leave'])]))['rate']);
    }

    public function test_only_days_up_to_today_are_counted(): void
    {
        // Usability review TCH-5 (owner's decision, 11 December 2026): leave HR approved for later
        // is shown in the calendar and the list but isn't counted until the day comes.
        $this->mark($this->teacher, today(), 'Present');
        $later = today()->addDays(3);
        $this->mark($this->teacher, $later, 'On-Leave');

        $page = app(StaffAttendanceSummary::class)->page($this->teacher, null);
        $this->assertSame([8, 2, 2, 2, 14, 83], [$page['figures']['present'], $page['figures']['late'], $page['figures']['absent'], $page['figures']['on_leave'], $page['figures']['recorded'], $page['figures']['rate']]);
        $this->assertSame(1, $page['upcoming']);
        $this->assertSame(15, $page['records']->count());

        $html = $this->actingAs($this->teacher->user)->get('/my-attendance')->assertOk()
            ->assertSee('Only days up to today are counted.')
            ->assertSee('1 day still to come is in the calendar and the list, not in the figures yet.')
            ->assertSee('data-still-to-come', false)->getContent();
        $this->assertSame(15, substr_count($html, 'data-kind="'));
        $this->assertMatchesRegularExpression('/data-day="'.$later->toDateString().'" data-status="On-Leave"/', $html);

        // HR's page and the Principal's list count the same way.
        $this->actingAs($this->hr->user)->get(route('hr_office.attendance.staff', $this->teacher))->assertOk()
            ->assertSee('<span data-rate>83%</span>', false)->assertSee('1 day still to come');
        $principal = $this->makeStaff('principal', 'Principal', 'principal@test.local');
        $list = $this->actingAs($principal->user)->get(route('principal.staff-attendance.index'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/data-staff-row="'.$this->teacher->id.'".*?83%.*?<td[^>]*>8<\/td>\s*<td[^>]*>2<\/td>\s*<td[^>]*>2<\/td>\s*<td[^>]*>2<\/td>\s*<td[^>]*>14<\/td>/s', $list);

        // Once the day has come, it counts.
        $this->travelTo($later);
        $this->assertSame([3, 15, 0], [app(StaffAttendanceSummary::class)->page($this->teacher, null)['figures']['on_leave'],
            app(StaffAttendanceSummary::class)->page($this->teacher, null)['figures']['recorded'], app(StaffAttendanceSummary::class)->page($this->teacher, null)['upcoming']]);
    }

    public function test_hr_sees_each_person_with_term_tabs_calendar_and_filter(): void
    {
        $this->actingAs($this->hr->user)->get('/hr_office/attendance')->assertOk()
            ->assertSee(route('hr_office.attendance.staff', $this->teacher), false);
        $this->actingAs($this->hr->user)->get(route('hr_office.staff.show', $this->teacher))->assertOk()
            ->assertSee('Attendance this school year');

        $page = $this->actingAs($this->hr->user)->get(route('hr_office.attendance.staff', ['staffProfile' => $this->teacher, 'term' => $this->terms[0]->id]))->assertOk();
        $page->assertSee('Attendance: Teacher Test User')->assertSee('<span data-rate>89%</span>', false)->assertSee('<span data-late>2</span>', false)
            ->assertSee('with days on leave left out')->assertSee('Invented reason')
            ->assertSee('data-attendance-calendar', false)->assertSee('data-filter="leave"', false);
        $html = $page->getContent();
        $this->assertSame(2, substr_count($html, 'data-kind="late"'));
        $this->assertSame(2, substr_count($html, 'data-kind="leave"'));
        $this->assertSame(11, substr_count($html, 'data-kind="'));
        $absent = $this->terms[0]->start_date->copy()->addDays(8)->toDateString();
        $this->assertMatchesRegularExpression('/data-day="'.$absent.'" data-status="Absent"/', $html);

        // The year: the started terms as tabs, the year's figures; a term to come shows the year.
        $year = $this->actingAs($this->hr->user)->get(route('hr_office.attendance.staff', $this->teacher))->assertOk()
            ->assertSee('<span data-rate>82%</span>', false)->getContent();
        preg_match('/<nav aria-label="Attendance period".*?<\/nav>/s', $year, $nav);
        preg_match_all('/<a [^>]*>\s*(.*?)\s*<\/a>/s', $nav[0], $tabs);
        $this->assertSame(['This year', 'First', 'Second'], $tabs[1]);
        $this->actingAs($this->hr->user)->get(route('hr_office.attendance.staff', ['staffProfile' => $this->teacher, 'term' => $this->terms[3]->id]))
            ->assertOk()->assertSee('<span data-rate>82%</span>', false);
    }

    public function test_every_staff_role_sees_only_their_own_attendance(): void
    {
        // The teacher: their own figures; a staff parameter changes nothing.
        $this->actingAs($this->teacher->user)->get('/my-attendance?staffProfile='.$this->hr->id)->assertOk()
            ->assertSee('My attendance')->assertSee('<span data-rate>82%</span>', false)->assertSee('Invented reason');
        // HR's own page: nothing recorded for them.
        $this->actingAs($this->hr->user)->get('/my-attendance')->assertOk()
            ->assertSee('<span data-rate>—</span>', false)->assertDontSee('Invented reason');

        // Every staff role reaches it and has it in the menu.
        foreach (app(UserProvisioningService::class)->staffRoles() as $role) {
            $user = $role === 'teacher' ? $this->teacher->user : ($role === 'hr_office' ? $this->hr->user
                : $this->makeStaff($role, UserProvisioningService::STAFF_ROLE_TYPES[$role], "{$role}@test.local")->user);
            $this->actingAs($user)->get('/my-attendance')->assertOk()->assertSee(route('my-attendance'), false);
            $this->assertContains('my-attendance', array_column(config("portal_nav.$role.items"), 'route'), $role);
        }

        // A staff role without a staff record: told so, nothing else.
        $bare = User::create(['name' => 'Invented Admin', 'email' => 'bare@test.local', 'password' => Hash::make('password'), 'status' => 'Active']);
        $bare->assignRole('admin');
        $this->actingAs($bare)->get('/my-attendance')->assertOk()->assertSee('data-no-staff-record', false);
    }

    public function test_the_principal_sees_everyone_read_only_without_hr_remarks(): void
    {
        // Usability review: a list with the period's figures, and each person's page without HR's remarks.
        $principal = $this->makeStaff('principal', 'Principal', 'principal@test.local');
        $list = $this->actingAs($principal->user)->get(route('principal.staff-attendance.index', ['term' => $this->terms[0]->id]))->assertOk()
            ->assertSee('Staff, First')->assertSee(route('principal.staff-attendance.show', ['staffProfile' => $this->teacher, 'term' => $this->terms[0]->id]));
        $this->assertMatchesRegularExpression('/data-staff-row="'.$this->teacher->id.'".*?89%.*?<td[^>]*>6<\/td>\s*<td[^>]*>2<\/td>\s*<td[^>]*>1<\/td>\s*<td[^>]*>2<\/td>\s*<td[^>]*>11<\/td>/s', $list->getContent());
        $this->actingAs($principal->user)->get(route('principal.staff-attendance.index'))->assertOk()->assertSee('82%');
        $this->actingAs($principal->user)->get(route('principal.dashboard'))->assertSee(route('principal.staff-attendance.index'));

        $page = $this->actingAs($principal->user)->get(route('principal.staff-attendance.show', ['staffProfile' => $this->teacher, 'term' => $this->terms[0]->id]))->assertOk()
            ->assertSee('<span data-rate>89%</span>', false)->assertSee('data-attendance-calendar', false)
            ->assertDontSee('Invented reason')->assertDontSee('>Remark</th>', false)
            ->assertDontSee(route('hr_office.staff.show', $this->teacher));
        $this->assertSame(11, substr_count($page->getContent(), 'data-kind="'));
        // HR still sees the remark.
        $this->actingAs($this->hr->user)->get(route('hr_office.attendance.staff', ['staffProfile' => $this->teacher, 'term' => $this->terms[0]->id]))->assertSee('Invented reason');

        // The Vice Principal and a teacher are refused.
        $vp = $this->makeStaff('vp_academic', 'VP_Academic', 'vp@test.local');
        foreach ([$vp->user, $this->teacher->user] as $user) {
            $this->actingAs($user)->get(route('principal.staff-attendance.index'))->assertForbidden();
            $this->actingAs($user)->get(route('principal.staff-attendance.show', $this->hr))->assertForbidden();
        }
    }

    public function test_others_are_refused(): void
    {
        // Only HR sees another person's attendance.
        foreach (['teacher', 'registrar', 'principal'] as $role) {
            $user = $role === 'teacher' ? $this->teacher->user : $this->makeStaff($role, UserProvisioningService::STAFF_ROLE_TYPES[$role], "{$role}@test.local")->user;
            $this->actingAs($user)->get(route('hr_office.attendance.staff', $this->teacher))->assertForbidden();
        }
        // Students and guardians have no "My attendance" for staff.
        foreach (['student', 'guardian'] as $role) {
            $user = User::create(['name' => "Invented {$role}", 'email' => "{$role}@test.local", 'password' => Hash::make('password'), 'status' => 'Active']);
            $user->assignRole($role);
            $this->actingAs($user)->get('/my-attendance')->assertForbidden();
        }
        $this->app['auth']->forgetGuards();
        $this->get('/my-attendance')->assertRedirect('/login');
    }
}
