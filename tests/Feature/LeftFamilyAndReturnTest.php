<?php

namespace Tests\Feature;

use App\Models\AbsenceNotice;
use App\Models\AcademicYear;
use App\Models\Announcement;
use App\Models\ArchivedAccount;
use App\Models\AttendanceRecord;
use App\Models\AuditLog;
use App\Models\Enrollment;
use App\Models\Grade;
use App\Models\Guardian;
use App\Models\ReportAcknowledgement;
use App\Models\PromotionBatch;
use App\Models\Section;
use App\Models\StaffProfile;
use App\Models\Student;
use App\Models\StudentLeaving;
use App\Models\Term;
use App\Models\User;
use App\Services\AttendanceScoreService;
use App\Services\AuditService;
use App\Services\PromotionService;
use App\Services\ReportCardActionsService;
use App\Services\ResultFreezeService;
use App\Services\ResultService;
use App\Services\StudentLeavingService;
use App\Services\YearStartAccounts;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\Feature\Concerns\BuildsResults;
use Tests\Feature\Concerns\MakesPortalAccounts;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * After a student leaves: what their family still sees (per child, until the next school year is
 * active), coming back in the same year, and the command that adds missing last school days.
 */
class LeftFamilyAndReturnTest extends TestCase
{
    use BuildsResults, MakesPortalAccounts, RefreshDatabase, SeedsCoreData;

    private StaffProfile $principal;

    private StaffProfile $registrar;

    private StaffProfile $homeroom;

    private Section $section;

    private Section $other;

    private Student $left;

    private Student $sibling;

    private Guardian $guardian;

    private User $own;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->seedYearWithTerms();
        $this->principal = $this->makeStaff('principal', 'Principal');
        $this->registrar = $this->makeStaff('registrar', 'Registrar', 'registrar@test.local');
        $this->homeroom = $this->makeStaff('teacher', 'Teacher', 'homeroom@test.local');
        $this->section = $this->levelSection('Grade 2-A', '2');
        $this->section->update(['homeroom_teacher_id' => $this->homeroom->id]);
        $this->other = $this->levelSection('Grade 2-B', '2');
        $this->left = $this->pupil('Leaving Child', $this->section);
        $this->sibling = $this->pupil('Staying Child', $this->section);
        $this->guardian = $this->makeGuardian();
        $this->guardian->students()->attach([$this->left->id => ['is_primary' => true], $this->sibling->id => ['is_primary' => true]]);
        $this->own = $this->makeAccount('student', 'leaver@test.local');
        $this->left->update(['user_id' => $this->own->id]);
    }

    /** Another day: whoever was signed in signs in again. */
    private function later(CarbonInterface $when): void
    {
        $this->travelTo($when);
        $this->flushSession();
    }

    private function marks(int $term = 0): void
    {
        $this->setMarks($this->left, $this->section, $this->terms[$term], array_fill_keys(self::KG_CODES, 88));
        $this->setMarks($this->sibling, $this->section, $this->terms[$term], array_fill_keys(self::KG_CODES, 77));
    }

    private function leave(string $lastDay): StudentLeaving
    {
        $this->actingAs($this->registrar->user)->post("/registrar/students/{$this->left->id}/transfer", ['last_day' => $lastDay])->assertSessionHas('status');

        return StudentLeaving::latest('id')->first();
    }

    private function comeBack(string $day, ?Section $section = null)
    {
        return $this->actingAs($this->registrar->user)->post("/registrar/students/{$this->left->id}/enrol-again", ['first_day' => $day, 'section_id' => ($section ?? $this->section)->id]);
    }

    private function lockAndRelease(Term $term): void
    {
        app(ResultFreezeService::class)->lock($term, $this->principal->user);
        $term->refresh()->update(['results_released' => true]);
    }

    private function attend(string $date, string $status = 'Present'): void
    {
        AttendanceRecord::create(['student_id' => $this->left->id, 'section_id' => $this->section->id, 'term_id' => $this->terms[0]->id,
            'attendance_date' => $date, 'status' => $status, 'recorded_by' => $this->homeroom->id]);
    }

    // --- What the family sees -------------------------------------------------------------------

    public function test_during_the_term_a_family_that_left_sees_no_marks_timetable_or_class_notices_and_the_sibling_is_unaffected(): void
    {
        $this->marks();
        Announcement::create(['title' => 'Class trip (invented)', 'body' => 'x', 'audience_type' => 'Section', 'audience_id' => $this->section->id, 'author_id' => $this->homeroom->user->id, 'published_at' => now()]);
        $this->actingAs($this->own->fresh())->get('/student/grades')->assertOk()->assertSee('data-running-subject', false);

        $on = $this->leave(today()->toDateString())->last_day->format('j M Y');

        $this->actingAs($this->own->fresh())->get('/student/grades')->assertOk()->assertDontSee('data-running-subject', false)
            ->assertSee('data-marks-stage="left"', false)->assertSee("Last school day: {$on}.");
        $this->get('/student/dashboard')->assertOk()->assertSee('data-left-school', false)->assertDontSee('88');
        $this->get('/student/schedule')->assertOk()->assertSee('data-no-timetable', false)->assertDontSee('data-week-nav', false);
        $this->get('/student/schedule/pdf')->assertNotFound();
        $this->get('/student/notices')->assertOk()->assertDontSee('Class trip (invented)');
        foreach (['attendance', 'fees', 'behavior'] as $page) {
            $this->get("/student/{$page}")->assertOk()->assertSee('data-left-school', false);
        }

        $child = "?child={$this->left->id}";
        $this->actingAs($this->guardian->user)->get("/guardian/grades{$child}")->assertOk()->assertDontSee('data-running-subject', false)->assertSee('Leaving Child has left the school.');
        $this->get("/guardian/dashboard{$child}")->assertOk()->assertDontSee('88')->assertDontSee('Let the school know in advance');
        $this->get("/guardian/schedule{$child}")->assertOk()->assertSee('data-no-timetable', false);
        $this->get("/guardian/schedule/pdf{$child}")->assertNotFound();
        foreach (['attendance', 'fees', 'behavior', 'absence-notices'] as $page) {
            $this->get("/guardian/{$page}{$child}")->assertOk()->assertSee('Leaving Child has left the school.');
        }

        // The brother or sister: everything as before, and first on the list.
        $child = "?child={$this->sibling->id}";
        $this->get('/guardian/dashboard')->assertOk()->assertSeeInOrder(['Staying Child', 'Leaving Child'])->assertDontSee('data-left-school', false)->assertSee('Let the school know in advance');
        $this->get("/guardian/grades{$child}")->assertOk()->assertSee('data-running-subject', false)->assertDontSee('data-left-school', false);
        $this->get('/guardian/notices')->assertOk()->assertSee('Class trip (invented)');
    }

    public function test_a_released_report_can_be_read_and_acknowledged_and_only_terms_the_student_was_in_are_listed(): void
    {
        $this->marks();
        $this->later($this->terms[1]->start_date->copy()->addDays(3));
        $this->lockAndRelease($this->terms[0]);
        $this->leave($this->terms[0]->end_date->toDateString());
        $this->later($this->terms[2]->start_date);
        $this->marks(1);
        Grade::where('student_id', $this->left->id)->whereHas('assessment.category', fn ($q) => $q->where('term_id', $this->terms[1]->id))->delete();
        $this->lockAndRelease($this->terms[1]);

        [$first, $second] = [$this->terms[0]->id, $this->terms[1]->id];
        $q = "?child={$this->left->id}";
        // Opens on the last term they were in, not on the newest released one.
        $this->actingAs($this->guardian->user)->get("/guardian/grades{$q}&term={$second}")->assertOk()
            ->assertSee("report-cards/{$first}?", false)->assertDontSee("report-cards/{$second}?", false)->assertDontSee('>Second</option>', false);
        $this->get("/guardian/report-cards/{$first}{$q}")->assertOk();
        $this->get("/guardian/report-cards/{$second}{$q}")->assertNotFound();

        $this->post("/guardian/report-cards/{$second}/acknowledge{$q}")->assertSessionHas('warning');
        $this->assertSame(0, ReportAcknowledgement::where('role', ReportAcknowledgement::GUARDIAN)->count());
        $this->post("/guardian/report-cards/{$first}/acknowledge{$q}")->assertSessionHas('status');
        $this->assertSame($this->left->id, ReportAcknowledgement::where('role', ReportAcknowledgement::GUARDIAN)->sole()->student_id);
        $this->actingAs($this->own->fresh())->get("/student/report-cards/{$first}")->assertOk();
        $this->get('/student/grades')->assertOk()->assertDontSee("report-cards/{$second}", false);
        // The sibling has both terms.
        $this->actingAs($this->guardian->user)->get("/guardian/grades?child={$this->sibling->id}")->assertSee("report-cards/{$second}?", false);
    }

    public function test_absence_notices_are_read_only_for_a_child_who_left(): void
    {
        $day = today()->addDays(10)->toDateString();
        $send = fn (Student $s) => $this->actingAs($this->guardian->user)->post('/guardian/absence-notices', ['student_id' => $s->id, 'from_date' => $day, 'to_date' => $day]);
        $send($this->left)->assertSessionHasNoErrors();
        $notice = AbsenceNotice::sole();
        $this->leave(today()->toDateString());

        $send($this->left)->assertSessionHas('warning', fn ($w) => str_contains($w, 'no longer at the school'));
        $this->put("/guardian/absence-notices/{$notice->id}", ['from_date' => $day, 'to_date' => $day, 'reason' => 'Changed'])->assertSessionHas('warning');
        $this->post("/guardian/absence-notices/{$notice->id}/cancel")->assertSessionHas('warning');
        $this->assertSame([1, 'Submitted', null], [AbsenceNotice::count(), $notice->fresh()->status, $notice->fresh()->reason]);
        $this->get("/guardian/absence-notices?child={$this->left->id}")->assertOk()->assertSee('Kept as a record.')->assertDontSee('Submit notice');

        $send($this->sibling)->assertSessionHas('status');
        $this->assertSame(2, AbsenceNotice::count());
        $stranger = $this->pupil('Not Theirs', $this->section);
        $send($stranger)->assertForbidden();
    }

    public function test_a_student_marked_as_left_before_last_days_were_recorded_has_no_timetable_or_class_notices_either(): void
    {
        Announcement::create(['title' => 'Class trip (invented)', 'body' => 'x', 'audience_type' => 'Section', 'audience_id' => $this->section->id, 'author_id' => $this->homeroom->user->id, 'published_at' => now()]);
        $this->actingAs($this->own->fresh())->get('/student/notices')->assertSee('Class trip (invented)');
        $this->left->update(['enrollment_status' => 'Transferred']); // the place stays Active
        $this->guardian->students()->detach($this->sibling->id);

        $this->actingAs($this->own->fresh())->get('/student/notices')->assertOk()->assertDontSee('Class trip (invented)');
        $this->get('/student/dashboard')->assertOk()->assertDontSee('Class trip (invented)')->assertDontSee('Today ·')->assertDontSee('up to that day');
        $this->get('/student/schedule/pdf')->assertNotFound();
        $this->actingAs($this->guardian->user)->get('/guardian/notices')->assertOk()->assertDontSee('Class trip (invented)');
        $this->get("/guardian/schedule/pdf?child={$this->left->id}")->assertNotFound();
    }

    public function test_department_notices_stop_for_the_child_who_left_only(): void
    {
        $elsewhere = $this->seedDepartment('Another Department');
        $this->sibling->update(['department_id' => $elsewhere->id]);
        $notice = fn (string $title, string $type, ?int $to) => Announcement::create(['title' => $title, 'body' => 'x', 'audience_type' => $type, 'audience_id' => $to, 'author_id' => $this->homeroom->id, 'published_at' => now()]);
        $notice('For their department', 'Department', $this->left->department_id);
        $notice('For the other department', 'Department', $elsewhere->id);
        $notice('For the whole school', 'School', null);
        $this->actingAs($this->own->fresh())->get('/student/notices')->assertSee('For their department');
        $this->get('/student/dashboard')->assertSee('For their department');
        $this->actingAs($this->guardian->user)->get('/guardian/notices')->assertSee('For their department')->assertSee('For the other department');

        $this->leave(today()->toDateString());
        $this->actingAs($this->own->fresh())->get('/student/notices')->assertOk()->assertDontSee('For their department')->assertSee('For the whole school');
        $this->get('/student/dashboard')->assertOk()->assertDontSee('For their department')->assertSee('For the whole school');
        $this->actingAs($this->guardian->user)->get('/guardian/notices')->assertOk()->assertDontSee('For their department')
            ->assertSee('For the other department')->assertSee('For the whole school');

        // A brother or sister still in that department brings its notices.
        $this->sibling->update(['department_id' => $this->left->department_id]);
        $this->actingAs($this->guardian->user->fresh())->get('/guardian/notices')->assertSee('For their department');
    }

    public function test_a_graduated_student_isnt_enrolled_again_this_year_only_undone(): void
    {
        $this->actingAs($this->registrar->user)->post("/registrar/students/{$this->left->id}/graduate", ['last_day' => today()->toDateString()])->assertSessionHas('status');
        $this->later(today()->addDay());
        $this->actingAs($this->registrar->user)->get("/registrar/students/{$this->left->id}")->assertOk()
            ->assertDontSee('data-enrol-again', false)->assertSee('data-graduated-no-return', false)->assertSee('data-undo-leaving', false);

        $rows = fn () => [$this->left->fresh()->enrollment_status, Enrollment::where('student_id', $this->left->id)->sole()->status, StudentLeaving::sole()->return_date];
        $before = $rows();
        $this->assertSame(['Graduated', 'Left', null], $before);
        $this->from("/registrar/students/{$this->left->id}");
        $refused = $this->comeBack(today()->toDateString());
        $this->assertSame($before, $rows());
        $this->followRedirects($refused)->assertSee('is marked Graduated, so they can\'t be enrolled again this school year. If that was a mistake, use "Undo leaving". Nothing was changed.');
        $problem = app(StudentLeavingService::class)->returnProblem($this->left->fresh(), $this->section->academic_year_id);
        $this->assertStringContainsString('use Undo leaving', $problem);
        $this->assertStringNotContainsString('Enrol again', $problem);

        $this->post("/registrar/students/{$this->left->id}/undo-leaving", ['undo_reason' => 'Wrong student (invented).'])->assertSessionHas('status');
        $this->assertSame(['Enrolled', 'Active', null], $rows());
    }

    public function test_attendance_shows_the_days_up_to_the_last_one_and_no_examination_rule(): void
    {
        $this->attend(today()->subDays(2)->toDateString());
        $this->attend(today()->subDay()->toDateString(), 'Absent');
        $this->attend(today()->toDateString(), 'Absent');
        $this->leave(today()->subDay()->toDateString());

        $this->actingAs($this->guardian->user)->get("/guardian/attendance?child={$this->left->id}")->assertOk()
            ->assertSee('<span data-days-absent>1</span>', false)->assertDontSee('data-minimum-rule', false);
    }

    public function test_the_next_school_year_ends_the_access_for_that_child_only(): void
    {
        $this->marks();
        $this->lockAndRelease($this->terms[0]);
        $this->leave(today()->toDateString());
        $next = AcademicYear::create(['year_label' => '2027-2028', 'is_active' => false, 'starts_on' => $this->terms[3]->end_date->copy()->addMonths(2)->toDateString()]);
        $section = Section::create(['academic_year_id' => $next->id, 'department_id' => $this->resultsDepartment->id, 'grade_level_id' => $this->section->grade_level_id, 'name' => 'Grade 3-A', 'capacity' => 30]);
        Enrollment::create(['student_id' => $this->sibling->id, 'section_id' => $section->id, 'status' => 'Active']);
        $this->later($next->starts_on);
        $admin = $this->makeStaff('admin', 'Admin', 'admin@test.local');
        app(YearStartAccounts::class)->activate($admin->user, $next, null, true);

        // The guardian keeps their account for the sibling; the student who left loses theirs.
        $this->assertSame(['Active', 'Inactive'], [$this->guardian->user->fresh()->status, $this->own->fresh()->status]);
        $this->actingAs($this->guardian->user->fresh())->get('/guardian/dashboard')->assertOk()->assertSee('Staying Child')->assertDontSee('Leaving Child');
        $this->get("/guardian/fees?child={$this->left->id}")->assertOk()->assertDontSee('Leaving Child');
        $this->get("/guardian/behavior?child={$this->left->id}")->assertForbidden();
        // An old page can't acknowledge the sibling's report in the other child's place.
        $this->post("/guardian/report-cards/{$this->terms[0]->id}/acknowledge?child={$this->left->id}")->assertForbidden();
        $this->assertSame(0, ReportAcknowledgement::where('role', ReportAcknowledgement::GUARDIAN)->count());

        $this->get("/guardian/report-cards/{$this->terms[0]->id}?child={$this->left->id}")->assertForbidden();

        // With no child at the school the list is empty, unless the Registrar reactivated the account by hand.
        $this->guardian->students()->detach($this->sibling->id);
        $this->get('/guardian/dashboard')->assertForbidden();
        ArchivedAccount::create(['user_id' => $this->guardian->user_id, 'academic_year_id' => $next->id, 'kind' => 'guardian', 'status_before' => 'Active', 'archived_at' => now(), 'reactivated_at' => now(), 'reactivated_how' => 'by hand']);
        $this->get('/guardian/dashboard')->assertOk()->assertSee('Leaving Child');
    }

    // --- Coming back in the same year -----------------------------------------------------------

    public function test_coming_back_restores_the_class_and_the_days_away_dont_count(): void
    {
        $this->marks();
        [$lastDay, $back] = [today()->toDateString(), today()->addDays(7)->toDateString()];
        $this->attend($lastDay);
        $leaving = $this->leave($lastDay);
        $this->attend(today()->addDays(3)->toDateString(), 'Absent');
        $this->later(today()->addDays(7)->setTime(9, 0));
        $this->actingAs($this->registrar->user)->get("/registrar/students/{$this->left->id}")->assertOk()->assertSee('data-enrol-again', false)->assertSee('data-only-their-class', false)->assertDontSee('Grade 2-B');

        $this->comeBack($back)->assertSessionHas('status', 'Leaving Child is Enrolled again in Grade 2-A.');

        $this->assertSame(['Enrolled', 'Active'], [$this->left->fresh()->enrollment_status, Enrollment::where('student_id', $this->left->id)->sole()->status]);
        $this->assertSame([$back, $this->registrar->id], [$leaving->fresh()->return_date->toDateString(), $leaving->fresh()->returned_by]);
        $on = fn (string $day) => $this->section->rosterOn($day)->contains('id', $this->left->id);
        $this->assertSame([true, false, false, true], [$on($lastDay), $on(today()->subDays(6)->toDateString()), $on(today()->subDay()->toDateString()), $on($back)]);
        $this->attend($back);
        $row = app(AttendanceScoreService::class)->forSectionTerm($this->section, $this->terms[0])['students'][$this->left->id];
        $this->assertSame([2, 0], [$row['present'], $row['absent']]);
        // Back before the term's last day: they have a position again.
        $this->app->forgetInstance(ResultService::class);
        $this->assertSame(1, app(ResultService::class)->sectionTerm($this->section, $this->terms[0])->for($this->left)->position);

        $this->assertSame('student_returned', $this->homeroom->user->notifications()->get()->firstWhere('data.kind', 'student_returned')?->data['kind']);
        $audit = AuditLog::where('action', 'Enrolled student again')->sole();
        $this->assertSame([$lastDay, $back, 'Grade 2-A'], [$audit->details['last_day'], $audit->details['first_day_back'], $audit->details['class']]);
        $this->actingAs($this->own->fresh())->get('/student/grades')->assertOk()->assertDontSee('data-left-school', false)->assertSee('data-running-subject', false);
        $this->actingAs($this->registrar->user)->get("/registrar/students/{$this->left->id}")->assertOk()->assertSee('data-time-away', false)->assertDontSee('data-undo-leaving', false);
        $this->get('/registrar/students')->assertOk();
        $this->actingAs($this->makeStaff('admin', 'Admin', 'admin@test.local')->user)->get('/admin/audit-logs')->assertOk();

        // Leaving again can't reach back into the days before the return, and undoing it leaves the first time away.
        $this->actingAs($this->registrar->user)->post("/registrar/students/{$this->left->id}/transfer", ['last_day' => today()->subDay()->toDateString()])->assertSessionHas('warning', fn ($w) => str_contains($w, 'came back on'));
        $this->leave(today()->toDateString());
        $this->post("/registrar/students/{$this->left->id}/undo-leaving", ['undo_reason' => 'Wrong (invented).'])->assertSessionHas('status');
        $this->assertSame([2, $back], [StudentLeaving::count(), $leaving->fresh()->return_date->toDateString()]);
        $this->assertFalse($on(today()->subDay()->toDateString()));
    }

    public function test_a_term_locked_while_away_stays_as_it_was_locked(): void
    {
        $this->marks();
        $this->attend(today()->toDateString());
        $this->leave(today()->toDateString());
        $this->later($this->terms[0]->end_date->copy()->addDay()->setTime(9, 0));
        app(ResultFreezeService::class)->lock($this->terms[0], $this->principal->user);
        $position = function () {
            $this->app->forgetInstance(ResultService::class);
            $r = app(ResultService::class)->sectionTerm($this->section, $this->terms[0]->fresh());

            return [$r->for($this->left)?->position, $r->for($this->sibling)->position, $r->for($this->sibling)->rankedCount];
        };
        $before = $position();
        $this->assertSame([null, 1, 1], $before);
        $this->later(now()->addMinutes(5));

        // The first day back is inside the locked term.
        $this->comeBack($this->terms[0]->end_date->copy()->subDays(5)->toDateString())->assertSessionHas('warning', fn ($w) => str_contains($w, 'First was locked while the student was away'));
        $this->assertSame($before, $position());
        app(ResultFreezeService::class)->refreezeSection($this->section, $this->terms[0]->fresh(), $this->principal->user, 'Invented reason');
        $this->assertSame($before, $position());
    }

    public function test_a_student_who_is_back_isnt_listed_in_a_term_they_missed_completely(): void
    {
        $this->marks();
        $this->attend(today()->toDateString());
        $this->leave($this->terms[0]->start_date->copy()->addWeeks(2)->toDateString());
        $this->later($this->terms[2]->start_date->copy()->addDay()->setTime(9, 0));
        app(ResultFreezeService::class)->lock($this->terms[1], $this->principal->user);
        $this->later(now()->addMinutes(5));
        $this->comeBack(today()->toDateString())->assertSessionHas('status');

        $actions = app(ReportCardActionsService::class);
        $ids = fn (int $t) => $actions->toConfirm(collect([$this->section->id]), $this->terms[$t]->fresh())->get($this->section->id)->sort()->values()->all();
        $both = collect([$this->left->id, $this->sibling->id])->sort()->values()->all();
        $this->assertSame([$both, [$this->sibling->id], $both], [$ids(0), $ids(1), $ids(2)]);
        $this->flushSession(); // the return's own message names the student
        $page = fn (int $t) => $this->actingAs($this->homeroom->user)->get("/report-cards?section={$this->section->id}&term={$this->terms[$t]->id}")->assertOk();
        $page(1)->assertSee('Staying Child')->assertDontSee('Leaving Child');
        $page(2)->assertSee('Leaving Child');
    }

    public function test_the_first_day_back_and_the_class_are_checked(): void
    {
        $lastDay = today()->toDateString();
        $this->leave($lastDay);
        $this->later(today()->addDays(3)->setTime(9, 0));
        $refused = fn ($response, string $why) => $response->assertSessionHas('warning', fn ($w) => str_contains($w, $why) && str_contains($w, 'Nothing was changed'));

        $refused($this->comeBack($lastDay), 'must be after the last school day');
        $refused($this->comeBack(today()->addDay()->toDateString()), "can't be in the future");
        $refused($this->comeBack(today()->toDateString(), $this->levelSection('Grade 3-A', '3')), "isn't a class of the same grade");
        $this->section->update(['capacity' => 1]);
        $refused($this->comeBack(today()->toDateString()), 'no open seat');
        $this->section->update(['capacity' => 30]);
        $this->section->update(['archived_at' => now()]);
        $refused($this->comeBack(today()->toDateString()), 'is archived');
        $this->section->update(['archived_at' => null]);
        $refused($this->actingAs($this->registrar->user)->post("/registrar/students/{$this->sibling->id}/enrol-again", ['first_day' => today()->toDateString(), 'section_id' => $this->section->id]), 'no class to come back to');
        $this->assertSame('Transferred', $this->left->fresh()->enrollment_status);
        foreach ([$this->homeroom->user, $this->principal->user, $this->guardian->user] as $user) {
            $this->actingAs($user)->post("/registrar/students/{$this->left->id}/enrol-again", ['first_day' => today()->toDateString(), 'section_id' => $this->section->id])->assertForbidden();
            $this->actingAs($user)->post("/registrar/students/{$this->left->id}/last-day", ['last_day' => $lastDay])->assertForbidden();
        }

        // Nothing recorded in their class: another class of the grade is open to them.
        $this->actingAs($this->registrar->user)->get("/registrar/students/{$this->left->id}")->assertSee('Grade 2-B');
        $this->comeBack(today()->toDateString(), $this->other)->assertSessionHas('status');
        $this->assertSame($this->other->id, Enrollment::where('student_id', $this->left->id)->sole()->section_id);
    }

    public function test_another_class_is_refused_when_anything_is_recorded(): void
    {
        $this->attend(today()->toDateString());
        $this->leave(today()->toDateString());
        $this->later(today()->addDays(3)->setTime(9, 0));
        $this->comeBack(today()->toDateString(), $this->other)->assertSessionHas('warning', fn ($w) => str_contains($w, 'has attendance in Grade 2-A this year, so can only come back to that class'));
        $this->assertSame('Transferred', $this->left->fresh()->enrollment_status);
        $this->comeBack(today()->toDateString())->assertSessionHas('status');
    }

    public function test_coming_back_gives_one_class_and_the_planned_one_waits_for_the_promotion(): void
    {
        $next = AcademicYear::create(['year_label' => '2027-2028', 'is_active' => false]);
        $planned = Section::create(['academic_year_id' => $next->id, 'department_id' => $this->resultsDepartment->id, 'grade_level_id' => $this->section->grade_level_id, 'name' => 'Grade 3-A', 'capacity' => 5]);
        $place = Enrollment::create(['student_id' => $this->left->id, 'section_id' => $planned->id, 'status' => 'Active']);
        $this->leave(today()->toDateString());
        $this->assertSame('Withdrawn', $place->fresh()->status);
        $this->later(today()->addDays(3)->setTime(9, 0));
        $says = "Their place in Grade 3-A for 2027-2028 isn't given back";
        $page = $this->actingAs($this->registrar->user)->get("/registrar/students/{$this->left->id}")->assertOk()->assertSee($says, false);
        $this->assertSame(2, substr_count($page->getContent(), 'data-not-given-back'), 'on Enrol again and on Undo leaving');
        $this->comeBack(today()->toDateString())->assertSessionHas('status')->assertSessionHas('warning', fn ($w) => str_contains($w, $says));
        $this->assertSame([$this->section->id => 'Active'], Enrollment::where('student_id', $this->left->id)->pluck('status', 'section_id')->all());
        $this->assertSame(["Grade 3-A (2027-2028), enrolment {$place->id}, removed"], AuditLog::where('action', 'Enrolled student again')->sole()->details['places_not_given_back']);

        // The promotion can still choose that same class.
        $batch = PromotionBatch::create(['from_section_id' => $this->section->id, 'prepared_by' => $this->registrar->id, 'status' => 'VP_Approved', 'vp_approved_by' => $this->registrar->id, 'vp_approved_at' => now()]);
        $batch->items()->create(['student_id' => $this->left->id, 'action' => 'Promote', 'to_section_id' => $planned->id]);
        app(PromotionService::class)->apply($batch, $this->principal->user);
        $this->assertSame([$this->section->id => 'Completed', $planned->id => 'Active'], Enrollment::where('student_id', $this->left->id)->orderBy('id')->pluck('status', 'section_id')->all());
    }

    public function test_coming_back_is_refused_with_another_class_already_there(): void
    {
        $this->leave(today()->toDateString());
        $this->later(today()->addDays(3)->setTime(9, 0));
        Enrollment::create(['student_id' => $this->left->id, 'section_id' => $this->other->id, 'status' => 'Active']);
        $this->comeBack(today()->toDateString())->assertSessionHas('warning', fn ($w) => str_contains($w, "already has a place in Grade 2-B") && str_ends_with($w, 'Nothing was changed.'));
        $this->assertSame(['Transferred', 1], [$this->left->fresh()->enrollment_status, Enrollment::where('student_id', $this->left->id)->where('status', 'Active')->count()]);
    }

    // --- The command for other installations ----------------------------------------------------

    /** Marked as left the way it worked before: the status and the audit entry, nothing else. */
    private function leftBefore(string $name, string $status = 'Transferred', ?string $action = 'Transferred/dropped student'): Student
    {
        $student = $this->pupil($name, $this->section);
        $student->update(['enrollment_status' => $status]);
        if ($action) {
            app(AuditService::class)->log($this->registrar->user, $action, 'Student', $student->id);
        }

        return $student;
    }

    public function test_the_command_shows_counts_first_and_changes_nothing_until_confirmed(): void
    {
        $day = today()->toDateString();
        $moved = $this->leftBefore('Invented Mover');
        $graduated = $this->leftBefore('Invented Graduate', 'Graduated', 'Processed graduation/exit');
        $noEntry = $this->leftBefore('Invented Unknown', action: null);
        $wrongEntry = $this->leftBefore('Invented Mixed', 'Graduated');
        $tooEarly = $this->leftBefore('Invented Early');
        $tooEarly->update(['admission_date' => today()->addMonth()]);
        $this->later(today()->addDays(3)->setTime(9, 0));
        $state = fn () => [StudentLeaving::count(), Enrollment::where('status', 'Left')->count(), AuditLog::where('action', 'Recorded last school day')->count()];

        foreach ([[], ['--actor' => 'homeroom@test.local']] as $options) {
            $this->assertSame(0, Artisan::call('students:record-last-days', $options));
            $output = Artisan::output();
            $this->assertStringContainsString('Nothing was changed', $output);
            $this->assertStringNotContainsString('Invented', $output, 'never a name');
        }
        $this->assertSame(1, Artisan::call('students:record-last-days', ['--confirm' => true]), 'no account given');
        $this->artisan('students:record-last-days', ['--actor' => 'registrar@test.local'])
            ->expectsTable(['Students marked as left with no last school day', 5], [
                ['The day is in the audit log: can be recorded', 2],
                ['No audit entry: the Registrar adds the day', 2],
                ["The entry's day can't be right: the Registrar adds the day", 1],
            ])->expectsConfirmation('Record the last school day of 2 students?', 'no')->expectsOutput('Nothing was changed.')->assertSuccessful();
        $this->assertSame([0, 0, 0], $state());

        $this->artisan('students:record-last-days', ['--actor' => 'registrar@test.local'])
            ->expectsConfirmation('Record the last school day of 2 students?', 'yes')->expectsOutput('Recorded: 2. Left for the Registrar: 3.')->assertSuccessful();
        $this->assertSame([2, 2, 2], $state());
        $this->assertSame([$day, $day], StudentLeaving::whereIn('student_id', [$moved->id, $graduated->id])->get()->map(fn ($l) => $l->last_day->toDateString())->all());
        $this->assertSame(['Transferred', 'Graduated'], [$moved->fresh()->enrollment_status, $graduated->fresh()->enrollment_status]);
        $this->artisan('students:record-last-days', ['--actor' => 'registrar@test.local', '--confirm' => true])->expectsOutput('Nothing to record.')->assertSuccessful();
        $this->assertSame([2, 2, 2], $state(), 'running it again changes nothing');

        // The rest are the Registrar's: listed, and the day added on the student's page.
        $this->actingAs($this->registrar->user)->get('/registrar/students')->assertOk()->assertSee('3 students who left have no last school day recorded.');
        $this->get('/registrar/students?no_last_day=1')->assertOk()->assertSee('Invented Unknown')->assertDontSee('Invented Mover');
        $this->get("/registrar/students/{$noEntry->id}")->assertOk()->assertSee('data-add-last-day', false);
        $this->post("/registrar/students/{$noEntry->id}/last-day", ['last_day' => $day])->assertSessionHas('status');
        $this->assertSame('Left', Enrollment::where('student_id', $noEntry->id)->sole()->status);
        $this->post("/registrar/students/{$noEntry->id}/last-day", ['last_day' => $day])->assertSessionHas('warning');
        $this->post("/registrar/students/{$this->sibling->id}/last-day", ['last_day' => $day])->assertSessionHas('warning');
        $this->assertSame('Active', Enrollment::where('student_id', $this->sibling->id)->sole()->status);
    }

    public function test_the_command_leaves_a_locked_term_as_it_was(): void
    {
        $student = $this->leftBefore('Invented Mover');
        $this->setMarks($student, $this->section, $this->terms[0], array_fill_keys(self::KG_CODES, 99));
        $this->marks();
        app(ResultFreezeService::class)->lock($this->terms[0], $this->principal->user);
        $this->later(now()->addMinutes(5));
        $place = function () use ($student) {
            $this->app->forgetInstance(ResultService::class);

            return app(ResultService::class)->sectionTerm($this->section, $this->terms[0]->fresh())->for($student)?->position;
        };
        $before = $place();
        Artisan::call('students:record-last-days', ['--actor' => 'registrar@test.local', '--confirm' => true]);
        $this->assertSame(1, StudentLeaving::count());
        app(ResultFreezeService::class)->refreezeSection($this->section, $this->terms[0]->fresh(), $this->principal->user, 'Invented reason');
        $this->assertSame($before, $place());
    }
}
