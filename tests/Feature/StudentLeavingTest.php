<?php

namespace Tests\Feature;

use App\Models\Assessment;
use App\Models\AttendanceRecord;
use App\Models\AuditLog;
use App\Models\DocumentRequest;
use App\Models\Enrollment;
use App\Models\Grade;
use App\Models\GradeChangeRequest;
use App\Models\ReportAcknowledgement;
use App\Models\ReportCardComment;
use App\Models\ReportCardRevision;
use App\Models\Section;
use App\Models\StaffProfile;
use App\Models\Student;
use App\Models\StudentLeaving;
use App\Models\StudentResult;
use App\Models\Subject;
use App\Models\TeachingAssignment;
use App\Models\Term;
use App\Models\TermReopening;
use App\Services\AttendanceScoreService;
use App\Services\ReportCardActionsService;
use App\Services\ReportCardService;
use App\Services\ResultFreezeService;
use App\Services\ResultService;
use App\Services\RetentionService;
use App\Services\StudentLeavingService;
use App\Services\TermReopeningService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\BuildsResults;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * The Left status: a student leaves during the year. Their last school day counts, later days don't;
 * a student who left before a term's last day has no position there and isn't in "out of" (Morgan's
 * rule); a locked term never moves because somebody left since; a mistake can be undone.
 */
class StudentLeavingTest extends TestCase
{
    use BuildsResults, RefreshDatabase, SeedsCoreData;

    private StaffProfile $principal;

    private StaffProfile $vp;

    private StaffProfile $registrar;

    private StaffProfile $teacher;

    private StaffProfile $homeroom;

    private Section $section;

    /** @var array<string, Student> places 1 to 5 by mark */
    private array $class = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->seedYearWithTerms();
        $this->principal = $this->makeStaff('principal', 'Principal');
        $this->vp = $this->makeStaff('vp_academic', 'VP_Academic', 'vp@test.local');
        $this->registrar = $this->makeStaff('registrar', 'Registrar', 'registrar@test.local');
        $this->teacher = $this->makeStaff('teacher', 'Teacher', 'teacher@test.local');
        $this->homeroom = $this->makeStaff('teacher', 'Teacher', 'homeroom@test.local');
        $this->section = $this->levelSection('Grade 2-A', '2');
        $this->section->update(['homeroom_teacher_id' => $this->homeroom->id]);
        TeachingAssignment::create(['section_id' => $this->section->id, 'subject_id' => $this->mathId(), 'teacher_id' => $this->teacher->id]);
        foreach (['First' => 95, 'Second' => 90, 'Third' => 85, 'Fourth' => 80, 'Fifth' => 75] as $name => $mark) {
            $this->class[$name] = $this->pupil("{$name} Pupil", $this->section);
            $this->setMarks($this->class[$name], $this->section, $this->terms[0], array_fill_keys(self::KG_CODES, $mark));
        }
    }

    private function mathId(): int
    {
        return Subject::where('code', 'MATH')->whereNull('department_id')->value('id');
    }

    private function leave(Student $student, string $lastDay, string $how = 'transfer')
    {
        return $this->actingAs($this->registrar->user)->post("/registrar/students/{$student->id}/{$how}", ['last_day' => $lastDay]);
    }

    private function undo(Student $student, string $reason = 'Wrong student (invented).')
    {
        return $this->actingAs($this->registrar->user)->post("/registrar/students/{$student->id}/undo-leaving", ['undo_reason' => $reason]);
    }

    private function lock(Term $term): void
    {
        app(ResultFreezeService::class)->lock($term, $this->principal->user);
        $term->refresh();
    }

    /** Each student's position, "out of" number and the card's class total in a term. */
    private function places(Term $term): array
    {
        $this->app->forgetInstance(ResultService::class);
        $results = app(ResultService::class)->sectionTerm($this->section, $term);

        return collect($this->class)->map(function ($s) use ($results, $term) {
            $total = app(ReportCardService::class)->build($s->fresh(), $term)['totalRow'][$term->sequence] ?? null;

            return [$results->for($s)?->position, $results->for($s)?->rankedCount, $total === null ? null : (int) $total];
        })->all();
    }

    private function attend(Student $student, string $date, string $status = 'Present', ?Term $term = null): AttendanceRecord
    {
        return AttendanceRecord::create(['student_id' => $student->id, 'section_id' => $this->section->id, 'term_id' => ($term ?? $this->terms[0])->id,
            'attendance_date' => $date, 'status' => $status, 'recorded_by' => $this->homeroom->id]);
    }

    private function mathExam(): Assessment
    {
        return Assessment::whereHas('category', fn ($q) => $q->where('section_id', $this->section->id)->where('subject_id', $this->mathId())->where('term_id', $this->terms[0]->id))->sole();
    }

    // --- Locked terms ---------------------------------------------------------------------------

    public function test_a_grade_change_and_a_reopen_leave_every_place_as_it_was_when_classmates_have_left_since(): void
    {
        $this->lock($this->terms[0]);
        $before = $this->places($this->terms[0]);
        $this->assertSame([1, 2, 3, 4, 5], array_column($before, 0));
        $this->assertSame([5, 5], [$before['First'][1], $before['First'][2]]);

        // One leaves in Term 2; another is recorded late, with a last day before Term 1 ended. Both in the middle.
        $this->travelTo($this->terms[1]->start_date->copy()->addDays(10));
        $this->leave($this->class['Second'], today()->subDay()->toDateString())->assertSessionHas('status');
        $this->leave($this->class['Third'], $this->terms[0]->end_date->copy()->subWeeks(2)->toDateString())->assertSessionHas('status');
        $this->assertSame($before, $this->places($this->terms[0]), 'leaving moves nobody in a locked term');

        // A grade change that takes the last student past nobody.
        $this->actingAs($this->teacher->user)->post('/teacher/gradebook/change-requests', [
            'assessment_id' => $this->mathExam()->id, 'student_id' => $this->class['Fifth']->id, 'new_score' => 77, 'reason' => 'Added up wrongly (invented).',
        ])->assertSessionHasNoErrors();
        $request = GradeChangeRequest::sole();
        $this->actingAs($this->vp->user)->post("/vp_academic/approvals/grade-changes/{$request->id}/approve")->assertSessionHas('status');
        $this->actingAs($this->principal->user)->post("/principal/approvals/grade-changes/{$request->id}/approve")->assertSessionHas('status');
        $this->assertSame('77', app(ResultService::class)->sectionTerm($this->section, $this->terms[0])->for($this->class['Fifth'])->subject('MATH')->roundedMark);
        $this->assertSame($before, $this->places($this->terms[0]), 'the grade change');

        // A reopen, with one mark corrected.
        $this->reopenAndCorrect($this->class['Fifth'], 79);
        $this->assertSame($before, $this->places($this->terms[0]), 'the reopen');

        // Only the corrected student's own change moves places: to first place, past those who left as well.
        $this->reopenAndCorrect($this->class['Fifth'], 100, array_diff(self::KG_CODES, ['MATH']));
        $after = $this->places($this->terms[0]);
        $this->assertSame(['First' => 2, 'Second' => 3, 'Third' => 4, 'Fourth' => 5, 'Fifth' => 1], array_map(fn ($p) => $p[0], $after));
        $this->assertSame([5, 5, 5, 5, 5], array_column($after, 2));
    }

    /** Someone placed in the class after its lock, with better marks than everyone in the term that is locked. */
    private function joinLater(array $terms): Student
    {
        $this->travel(1)->minutes();
        $joined = $this->pupil('Joined Later', $this->section);
        foreach ($terms as $term) {
            $this->setMarks($joined, $this->section, $term, array_fill_keys(self::KG_CODES, 100));
        }

        return $joined;
    }

    private function assertNoStoredResult(Student $student, string $when): void
    {
        $this->assertSame(0, StudentResult::where('student_id', $student->id)->count(), "{$when}: no row for the one who joined later");
    }

    public function test_someone_who_joined_after_the_lock_changes_nothing_in_it(): void
    {
        $this->lock($this->terms[0]);
        $before = $this->places($this->terms[0]);
        $this->travelTo($this->terms[1]->start_date->copy()->addDays(10));
        $joined = $this->joinLater([$this->terms[0]]);
        $this->leave($this->class['Second'], today()->subDay()->toDateString())->assertSessionHas('status');

        $this->actingAs($this->teacher->user)->post('/teacher/gradebook/change-requests', [
            'assessment_id' => $this->mathExam()->id, 'student_id' => $this->class['Fifth']->id, 'new_score' => 77, 'reason' => 'Added up wrongly (invented).',
        ])->assertSessionHasNoErrors();
        $request = GradeChangeRequest::sole();
        $this->actingAs($this->vp->user)->post("/vp_academic/approvals/grade-changes/{$request->id}/approve")->assertSessionHas('status');
        $this->actingAs($this->principal->user)->post("/principal/approvals/grade-changes/{$request->id}/approve")->assertSessionHas('status');
        $this->assertSame('77', app(ResultService::class)->sectionTerm($this->section, $this->terms[0])->for($this->class['Fifth'])->subject('MATH')->roundedMark);
        $this->assertNoStoredResult($joined, 'the grade change');
        $this->assertSame($before, $this->places($this->terms[0]), 'the grade change');

        $this->reopenAndCorrect($this->class['Fifth'], 79);
        $this->assertSame('79', app(ResultService::class)->sectionTerm($this->section, $this->terms[0])->for($this->class['Fifth'])->subject('MATH')->roundedMark);
        $this->assertNoStoredResult($joined, 'the reopen');
        $this->assertSame($before, $this->places($this->terms[0]), 'the reopen');
        // Only the corrected student's card changed.
        $this->assertSame(1, TermReopening::latest('id')->first()->close_summary['changed']);

        // A term locked after they joined counts them as usual.
        $this->lock($this->terms[1]);
        $this->assertNotNull(app(ResultService::class)->sectionTerm($this->section, $this->terms[1])->for($joined));
    }

    public function test_a_grade_change_is_refused_for_someone_with_no_result_in_the_locked_term(): void
    {
        $this->lock($this->terms[0]);
        $joined = $this->joinLater([]);
        $ask = ['assessment_id' => $this->mathExam()->id, 'student_id' => $joined->id, 'new_score' => 77, 'reason' => 'Invented.'];
        $page = "/teacher/gradebook?section={$this->section->id}&subject={$this->mathId()}&term={$this->terms[0]->id}";
        $this->actingAs($this->teacher->user)->get($page)->assertOk()
            ->assertSee('<option value="'.$this->class['Fifth']->id.'"', false)->assertDontSee('<option value="'.$joined->id.'"', false);
        $this->post('/teacher/gradebook/change-requests', $ask)->assertSessionHasErrors(['student_id' => "Joined Later wasn't in Grade 2-A when First was locked, so they have no result in it and no mark to correct."]);
        $this->assertSame(0, GradeChangeRequest::count());

        // One that was already waiting can only be rejected.
        $waiting = GradeChangeRequest::create($ask + ['term_id' => $this->terms[0]->id, 'status' => 'VP_Approved', 'requested_by' => $this->teacher->id]);
        $this->actingAs($this->principal->user)->post("/principal/approvals/grade-changes/{$waiting->id}/approve");
        $this->assertSame('VP_Approved', $waiting->fresh()->status);
        $this->assertSame(0, Grade::where('student_id', $joined->id)->count());
        $this->post("/principal/approvals/grade-changes/{$waiting->id}/reject")->assertSessionHasNoErrors();
        $this->assertSame('Rejected', $waiting->fresh()->status);
    }

    public function test_a_comment_in_a_reopen_revises_no_card_for_someone_who_joined_after_the_lock(): void
    {
        $this->lock($this->terms[0]);
        $this->terms[0]->update(['results_released' => true]);
        $joined = $this->joinLater([]);
        $this->actingAs($this->principal->user)->post('/principal/reopenings', ['term_id' => $this->terms[0]->id, 'scope' => 'classes', 'sections' => [$this->section->id], 'reason' => 'Invented reason.'])->assertSessionHasNoErrors();
        $reopening = TermReopening::latest('id')->first();
        $this->actingAs($this->vp->user)->post("/vp_academic/approvals/reopenings/{$reopening->id}/approve")->assertSessionHas('status');
        foreach ([$joined, $this->class['First']] as $student) {
            ReportCardComment::create(['student_id' => $student->id, 'term_id' => $this->terms[0]->id, 'staff_id' => $this->homeroom->id, 'comment' => null, 'pending_comment' => 'Invented comment.']);
        }
        $this->actingAs($this->principal->user)->post("/principal/reopenings/{$reopening->id}/close")->assertSessionHas('status');

        $this->assertSame([$this->class['First']->id], ReportCardRevision::pluck('student_id')->all());
        $this->assertSame(1, $reopening->fresh()->close_summary['changed']);
        $this->assertSame(2, ReportCardComment::where('comment', 'Invented comment.')->count(), 'both comments are kept');
    }

    public function test_someone_who_joined_after_the_year_was_locked_changes_nothing_in_the_year_either(): void
    {
        foreach ([1, 2, 3] as $i) {
            foreach (['First' => 95, 'Second' => 90, 'Third' => 85, 'Fourth' => 80, 'Fifth' => 75] as $name => $mark) {
                $this->setMarks($this->class[$name], $this->section, $this->terms[$i], array_fill_keys(self::KG_CODES, $mark));
            }
        }
        foreach ($this->terms as $term) {
            $this->lock($term);
        }
        $year = function () {
            $results = app(ResultService::class)->sectionYear($this->section);

            return [$results->classTotal(), $results->students->map(fn ($r) => [$r->position, $r->rankedCount])->all()];
        };
        $before = $year();
        $this->assertSame(5, $before[0]);
        $joined = $this->joinLater($this->terms);
        $this->reopenAndCorrect($this->class['Fifth'], 76);
        $this->assertSame($before, $year());
        $this->assertNoStoredResult($joined, 'the year');
    }

    private function reopenAndCorrect(Student $student, int $score, array $alsoSubjects = []): void
    {
        $this->actingAs($this->principal->user)->post('/principal/reopenings', ['term_id' => $this->terms[0]->id, 'scope' => 'classes', 'sections' => [$this->section->id], 'reason' => 'Invented reason.'])->assertSessionHasNoErrors();
        $reopening = TermReopening::latest('id')->first();
        $this->actingAs($this->vp->user)->post("/vp_academic/approvals/reopenings/{$reopening->id}/approve")->assertSessionHas('status');
        $this->actingAs($this->teacher->user)->put("/teacher/gradebook/assessments/{$this->mathExam()->id}/scores", ['scores' => [$student->id => $score]])->assertSessionHasNoErrors();
        foreach ($alsoSubjects as $code) {
            $this->setMark($student, $this->section, $code, $this->terms[0], $score);
        }
        $this->actingAs($this->principal->user)->post("/principal/reopenings/{$reopening->id}/close")->assertSessionHas('status');
    }

    public function test_a_leaving_undone_after_the_lock_moves_nobody_either(): void
    {
        $this->leave($this->class['Second'], today()->toDateString())->assertSessionHas('status');
        $this->travel(1)->minutes();
        $this->lock($this->terms[0]);
        $before = $this->places($this->terms[0]);
        $this->assertSame([[1, 4, 4], [null, null, 4], [2, 4, 4]], [$before['First'], $before['Second'], $before['Third']]);

        $this->travel(1)->minutes();
        $this->actingAs($this->registrar->user)->get("/registrar/students/{$this->class['Second']->id}")->assertOk()->assertSee('data-locked-without', false);
        $this->undo($this->class['Second'])->assertSessionHas('warning', fn ($w) => str_contains($w, 'First was locked in the meantime, so the student has no position there.'));
        $this->assertSame($before, $this->places($this->terms[0]));
        $this->reopenAndCorrect($this->class['Fifth'], 79);
        $this->assertSame($before, $this->places($this->terms[0]));
    }

    // --- Positions ------------------------------------------------------------------------------

    public function test_leaving_before_the_last_day_gives_no_position_and_leaving_on_it_does(): void
    {
        $this->travelTo($this->terms[0]->end_date);
        $this->leave($this->class['Second'], today()->subDay()->toDateString())->assertSessionHas('status');
        $this->leave($this->class['Third'], today()->toDateString())->assertSessionHas('status');

        $expected = ['First' => [1, 4, 4], 'Second' => [null, null, 4], 'Third' => [2, 4, 4], 'Fourth' => [3, 4, 4], 'Fifth' => [4, 4, 4]];
        $this->assertSame($expected, $this->places($this->terms[0]), 'before the lock');
        $this->travel(1)->minutes();
        $this->lock($this->terms[0]);
        $this->assertSame($expected, $this->places($this->terms[0]), 'and after it');

        // The marks are kept, and the card says why there is no place.
        $result = app(ResultService::class)->sectionTerm($this->section, $this->terms[0])->for($this->class['Second']);
        $this->assertSame(['90', null], [$result->subject('MATH')->roundedMark, $result->positionText()]);
        $card = app(ReportCardService::class)->build($this->class['Second']->fresh(), $this->terms[0]);
        $this->assertStringContainsString('so no position', implode(' ', $card['notes']));

        // No card and no line for a term they were never in.
        $this->assertNull(app(ReportCardService::class)->build($this->class['Second']->fresh(), $this->terms[1]));
        $this->assertNull(app(ResultService::class)->liveSectionTerm($this->section, $this->terms[1])->for($this->class['Third']));
    }

    // --- Attendance -----------------------------------------------------------------------------

    public function test_attendance_counts_up_to_the_last_day_and_not_after(): void
    {
        $x = $this->class['Second'];
        $days = collect(range(5, 1))->map(fn ($n) => today()->subDays($n)->toDateString());
        foreach ($days as $i => $day) {
            $this->attend($this->class['First'], $day);
            if ($i !== 1) {
                $this->attend($x, $day, $i < 3 ? 'Present' : 'Absent'); // days 4 and 5 are absences after the last day
            }
        }
        $this->leave($x, $days[2])->assertSessionHas('status');

        $figures = app(AttendanceScoreService::class)->forSectionTerm($this->section, $this->terms[0])['students'];
        $this->assertEquals([2, 0, 1], [$figures[$x->id]['Present'] ?? $figures[$x->id]['present'] ?? null, $figures[$x->id]['Absent'] ?? $figures[$x->id]['absent'] ?? null, $figures[$x->id]['missing']]);
        $this->assertSame(0, $figures[$this->class['First']->id]['missing']);
        $this->assertSame(4, AttendanceRecord::where('student_id', $x->id)->count(), 'the records are kept');
    }

    public function test_the_register_lists_the_student_up_to_the_last_day_and_refuses_later_days(): void
    {
        $x = $this->class['Second'];
        $this->leave($x, today()->subDays(2)->toDateString())->assertSessionHas('status');
        $page = fn (int $ago) => $this->actingAs($this->homeroom->user)->get('/teacher/attendance?section='.$this->section->id.'&date='.today()->subDays($ago)->toDateString())->assertOk();
        $page(2)->assertSee('Second Pupil');
        $page(1)->assertDontSee('Second Pupil')->assertSee('Third Pupil');

        $post = fn (int $ago) => $this->actingAs($this->homeroom->user)->post('/teacher/attendance', ['section_id' => $this->section->id, 'term_id' => $this->terms[0]->id,
            'attendance_date' => today()->subDays($ago)->toDateString(), 'statuses' => [['student_id' => $x->id, 'status' => 'Present'], ['student_id' => $this->class['Third']->id, 'status' => 'Present']]]);
        $post(1)->assertSessionHas('warning', fn ($w) => str_contains($w, 'Second Pupil left the school.') && str_contains($w, 'Nothing was saved.'));
        $this->assertSame(0, AttendanceRecord::count());
        $post(2)->assertSessionHasNoErrors();
        $this->assertSame(2, AttendanceRecord::count());
    }

    // --- The form -------------------------------------------------------------------------------

    public function test_the_form_shows_the_class_later_attendance_and_blank_marks_before_confirming(): void
    {
        $x = $this->class['Second'];
        $this->attend($x, today()->subDays(2)->toDateString());
        $this->attend($x, today()->subDay()->toDateString());
        $this->attend($x, today()->toDateString(), 'Absent');
        $this->setMark($x, $this->section, 'MATH', $this->terms[0], null);
        $this->setMark($x, $this->section, 'ENG', $this->terms[0], null);

        $url = "/registrar/students/{$x->id}/leave/transfer";
        $page = $this->actingAs($this->registrar->user)->get($url.'?last_day='.today()->subDays(2)->toDateString())->assertOk();
        $page->assertSeeInOrder(['Second Pupil', 'Grade 2-A', '2 days and 0 lessons', '2 marks still blank'])->assertSee('Mathematics: 1 of 1')
            ->assertSee('they have no position')->assertSee('Transfer/Leaving Certificate');
        $this->get($url)->assertOk()->assertSee('None recorded.');
        $this->assertSame(['Enrolled', 0], [$x->fresh()->enrollment_status, StudentLeaving::count()], 'looking changes nothing');

        // Refused dates, on the page and on the post.
        foreach ([today()->addDay()->toDateString() => "can't be in the future", now()->subYears(2)->toDateString() => 'admission date', $this->terms[0]->start_date->copy()->subDay()->toDateString() => 'before that school year began'] as $date => $why) {
            $this->get("{$url}?last_day={$date}")->assertOk()->assertSee($why)->assertDontSee('data-leave-form', false);
            $this->leave($x, $date)->assertSessionHas('warning', fn ($w) => str_contains($w, $why));
        }
        $this->actingAs($this->registrar->user)->post("/registrar/students/{$x->id}/transfer")->assertSessionHasErrors('last_day');
        $this->assertSame('Enrolled', $x->fresh()->enrollment_status);

        // Both places that used to post at once now open the form.
        foreach (["/registrar/students/{$x->id}", "/registrar/students/{$x->id}/panel"] as $from) {
            $this->get($from)->assertOk()->assertSee($url, false)->assertDontSee("/registrar/students/{$x->id}/transfer\"", false);
        }
        $this->actingAs($this->teacher->user)->get($url)->assertForbidden();
    }

    // --- Lists ----------------------------------------------------------------------------------

    public function test_the_class_lists_move_the_student_to_left_and_the_seat_is_free(): void
    {
        $x = $this->class['Second'];
        $this->leave($x, today()->toDateString())->assertSessionHas('status');
        $this->assertSame('Left', Enrollment::where('student_id', $x->id)->value('status'));
        $on = today()->format('j M Y');

        $this->actingAs($this->registrar->user)->get("/registrar/sections/{$this->section->id}?tab=students")->assertOk()->assertSee("Left on {$on}")->assertSee('Students (4)');
        $this->get("/registrar/students/{$x->id}")->assertOk()->assertSee("Left on {$on}")->assertSee('Undo leaving');
        $this->get("/results-review?section={$this->section->id}&term={$this->terms[0]->id}")->assertOk()->assertSee('data-left-on', false);
        $this->actingAs($this->teacher->user)->get("/teacher/gradebook?section={$this->section->id}")->assertOk()
            ->assertSee('data-left-student="'.$x->id.'"', false)->assertSee('Exam: 90 / 100. Result: 90')->assertDontSee("[{$x->id}]\"", false);
        $this->get('/teacher/classes')->assertOk()->assertSeeInOrder(['Grade 2-A', '4'])->assertDontSee('5 students');
        $this->actingAs($this->homeroom->user)->get("/report-cards?section={$this->section->id}&term={$this->terms[0]->id}")->assertOk()->assertSee('data-left-students', false);
        $this->get("/report-cards/{$this->section->id}/{$this->terms[0]->id}/{$x->id}")->assertOk();

        // A new mark is refused; the student stays out of the entry list.
        $this->actingAs($this->teacher->user)->put("/teacher/gradebook/assessments/{$this->mathExam()->id}/scores", ['scores' => [$x->id => 10]]);
        $this->assertSame('90.00', $this->mathExam()->grades()->where('student_id', $x->id)->value('score'));
    }

    public function test_the_class_teacher_confirms_a_leaver_only_in_terms_with_a_result(): void
    {
        $this->lock($this->terms[0]);
        $this->travel(1)->minutes();
        $this->leave($this->class['Second'], today()->toDateString())->assertSessionHas('status');
        $actions = app(ReportCardActionsService::class);
        $this->assertSame(5, $actions->confirm($this->section, $this->terms[0], $this->homeroom->user));
        $this->assertSame(1, ReportAcknowledgement::where('student_id', $this->class['Second']->id)->count());
        $this->actingAs($this->homeroom->user)->get("/report-cards?section={$this->section->id}&term={$this->terms[0]->id}")->assertOk()
            ->assertSee('Every report in Grade 2-A is confirmed.')->assertSee('· Confirmed');
        $this->travelTo($this->terms[1]->end_date);
        $this->lock($this->terms[1]);
        $this->assertSame(4, $actions->confirm($this->section, $this->terms[1], $this->homeroom->user));
    }

    // --- Undo -----------------------------------------------------------------------------------

    public function test_undo_puts_back_the_student_the_places_and_the_drafts(): void
    {
        $x = $this->class['Second'];
        $before = $this->places($this->terms[0]);
        $next = \App\Models\AcademicYear::create(['year_label' => '2027-2028', 'is_active' => false]);
        $later = Section::create(['academic_year_id' => $next->id, 'department_id' => $this->resultsDepartment->id, 'grade_level_id' => $this->section->grade_level_id, 'name' => 'Grade 3-A', 'capacity' => 30]);
        Enrollment::create(['student_id' => $x->id, 'section_id' => $later->id, 'status' => 'Active']);
        $this->attend($x, today()->toDateString(), 'Absent');

        $this->leave($x, today()->subDay()->toDateString(), 'graduate')->assertSessionHas('status');
        $this->assertSame(['Left', 'Withdrawn'], Enrollment::where('student_id', $x->id)->orderBy('id')->pluck('status')->all());
        $this->assertSame(2, DocumentRequest::where('student_id', $x->id)->count());

        $this->actingAs($this->registrar->user)->post("/registrar/students/{$x->id}/undo-leaving", ['undo_reason' => ''])->assertSessionHasErrors('undo_reason');
        $this->section->update(['capacity' => 4]);
        $this->undo($x)->assertSessionHas('status')->assertSessionHas('warning', "Grade 2-A now has 5 students for 4 seats. Their place in Grade 3-A for 2027-2028 isn't given back: a student has one class at a time. Choose a class for that year with their promotion.");
        // Two places before; only this year's comes back, and nothing keeps the student out of the other class later.
        $this->assertSame([$this->section->id => 'Active'], Enrollment::where('student_id', $x->id)->pluck('status', 'section_id')->all());
        $this->assertMatchesRegularExpression('/^Grade 3-A \(2027-2028\), enrolment \d+, removed$/', AuditLog::where('action', 'Undid leaving')->sole()->details['places_not_given_back'][0]);
        $this->assertSame(['Enrolled', 0], [$x->fresh()->enrollment_status, DocumentRequest::where('student_id', $x->id)->count()]);
        $this->assertSame($before, $this->places($this->terms[0]));
        $this->assertSame('Wrong student (invented).', StudentLeaving::sole()->undo_reason, 'kept, marked as undone');
        $this->assertSame('Wrong student (invented).', AuditLog::where('action', 'Undid leaving')->sole()->details['reason']);

        $this->undo($x)->assertSessionHas('warning', 'There is no leaving to undo for Second Pupil. Nothing was changed.');
        $this->leave($x, today()->toDateString())->assertSessionHas('status'); // and can leave again
    }

    /** A batch prepared while the later place existed has no class for them, and a class with records keeps its row. */
    public function test_undo_names_a_waiting_batch_and_keeps_a_place_with_records(): void
    {
        $x = $this->class['Second'];
        $next = \App\Models\AcademicYear::create(['year_label' => '2027-2028', 'is_active' => false]);
        $later = Section::create(['academic_year_id' => $next->id, 'department_id' => $this->resultsDepartment->id, 'grade_level_id' => $this->section->grade_level_id, 'name' => 'Grade 3-A', 'capacity' => 30]);
        $place = Enrollment::create(['student_id' => $x->id, 'section_id' => $later->id, 'status' => 'Active']);
        $batch = \App\Models\PromotionBatch::create(['from_section_id' => $this->section->id, 'prepared_by' => $this->registrar->id, 'status' => 'Pending']);
        $item = $batch->items()->create(['student_id' => $x->id, 'action' => 'Promote', 'to_section_id' => null]);
        \App\Models\AttendanceRecord::create(['student_id' => $x->id, 'section_id' => $later->id, 'term_id' => $this->terms[0]->id, 'attendance_date' => today()->toDateString(), 'status' => 'Present', 'recorded_by' => $this->registrar->id]);
        $this->leave($x, today()->toDateString())->assertSessionHas('status');
        $says = 'A promotion batch that waits for approval has no class they can go to. Ask the VP or the Principal to return it.';
        $this->undo($x)->assertSessionHas('warning', fn ($w) => str_contains($w, $says) && str_contains($w, 'Choose another class for that year'));
        $this->assertSame('Withdrawn', $place->fresh()->status);
        $this->assertSame(["Grade 3-A (2027-2028), enrolment {$place->id}, kept as given up"], AuditLog::where('action', 'Undid leaving')->sole()->details['places_not_given_back']);

        // A batch for that same class can't take them there either; one for another class needs nothing.
        $other = Section::create(['academic_year_id' => $next->id, 'department_id' => $this->resultsDepartment->id, 'grade_level_id' => $this->section->grade_level_id, 'name' => 'Grade 3-B', 'capacity' => 30]);
        foreach ([[$later, true], [$other, false]] as [$class, $named]) {
            $item->update(['to_section_id' => $class->id]);
            $place->fresh()->update(['status' => 'Active']);
            $this->leave($x, today()->toDateString())->assertSessionHas('status');
            $this->undo($x);
            $warning = (string) session('warning');
            $this->assertStringContainsString("Their place in Grade 3-A for 2027-2028 isn't given back", $warning);
            $this->assertSame($named, str_contains($warning, $says), $class->name);
        }
    }

    /** Promoted, then marked as left by mistake: the class of next year is their only one, so it comes back. */
    public function test_undo_gives_a_promoted_student_their_next_class_back(): void
    {
        $x = $this->class['Second'];
        $next = \App\Models\AcademicYear::create(['year_label' => '2027-2028', 'is_active' => false]);
        $class = fn (string $name) => Section::create(['academic_year_id' => $next->id, 'department_id' => $this->resultsDepartment->id, 'grade_level_id' => $this->section->grade_level_id, 'name' => $name, 'capacity' => 30]);
        [$later, $other] = [$class('Grade 3-A'), $class('Grade 3-B')];
        Enrollment::where('student_id', $x->id)->update(['status' => 'Completed']);
        $place = Enrollment::create(['student_id' => $x->id, 'section_id' => $later->id, 'status' => 'Active']);
        $this->leave($x, today()->toDateString())->assertSessionHas('status');
        $this->assertSame('Withdrawn', $place->fresh()->status);
        $this->actingAs($this->registrar->user)->get("/registrar/students/{$x->id}")->assertOk()->assertDontSee('data-not-given-back', false);

        // Given another class in the meantime: a second one isn't added.
        $second = Enrollment::create(['student_id' => $x->id, 'section_id' => $other->id, 'status' => 'Active']);
        $this->undo($x)->assertSessionHas('warning', "Second Pupil already has a place in Grade 3-B (2027-2028), so can't be given a second one. Nothing was changed.");
        $this->assertSame(['Transferred', 'Withdrawn'], [$x->fresh()->enrollment_status, $place->fresh()->status]);
        $second->delete();

        $this->undo($x)->assertSessionHas('status')->assertSessionMissing('warning');
        $this->assertSame(['Enrolled', 'Active'], [$x->fresh()->enrollment_status, $place->fresh()->status]);
        $this->assertSame(1, Enrollment::where('student_id', $x->id)->where('status', 'Active')->count());
    }

    public function test_undo_keeps_the_documents_once_one_was_printed(): void
    {
        $x = $this->class['Second'];
        $this->leave($x, today()->toDateString(), 'graduate')->assertSessionHas('status');
        DocumentRequest::where('student_id', $x->id)->where('type', 'Completion Certificate')->first()->forceFill(['generated_at' => now()])->save();
        $this->undo($x)->assertSessionHas('warning', fn ($w) => str_contains($w, 'Completion Certificate was already printed'));
        $this->assertSame(2, DocumentRequest::where('student_id', $x->id)->count());
    }

    // --- Teachers' notices ----------------------------------------------------------------------

    public function test_the_class_teachers_are_told_when_a_student_leaves_and_when_it_is_undone(): void
    {
        $outside = $this->makeStaff('teacher', 'Teacher', 'outside@test.local');
        $x = $this->class['Second'];
        $this->leave($x, today()->toDateString())->assertSessionHas('status');
        foreach ([$this->teacher, $this->homeroom] as $staff) {
            $notice = $staff->user->notifications()->sole();
            $this->assertSame(['student_left', 'Second Pupil left Grade 2-A', [$x->id]], [$notice->data['kind'], $notice->data['title'], $notice->data['student_ids']]);
            $this->assertStringContainsString('Last school day: '.today()->format('j M Y'), $notice->data['body']);
        }
        $this->undo($x)->assertSessionHas('status');
        $this->assertSame(2, $this->teacher->user->notifications()->count());
        $this->assertTrue($this->teacher->user->notifications()->get()->contains(fn ($n) => $n->data['title'] === 'Second Pupil is back in Grade 2-A'));
        $this->assertSame([0, 0], [$outside->user->notifications()->count(), $this->principal->user->notifications()->count()]);
        $this->actingAs($this->teacher->user)->get('/teacher/dashboard')->assertOk();
    }

    // --- Coming back ----------------------------------------------------------------------------

    public function test_a_later_school_year_ends_the_time_away_and_the_same_year_is_refused(): void
    {
        $x = $this->class['Second'];
        $this->leave($x, today()->toDateString())->assertSessionHas('status');
        $service = app(StudentLeavingService::class);
        $this->assertStringContainsString('left Grade 2-A this school year', $service->returnProblem($x->fresh(), $this->year->id));

        $next = \App\Models\AcademicYear::create(['year_label' => '2027-2028', 'is_active' => false, 'starts_on' => '2028-06-01']);
        $this->assertNull($service->returnProblem($x->fresh(), $next->id));
        $service->returned($this->registrar->user, $x->fresh(), $next->id);
        $this->assertSame('2028-06-01', StudentLeaving::sole()->return_date->toDateString());
        $this->assertNull($service->undoable($x->fresh()), 'nothing left to undo');
        $this->assertNull($this->places($this->terms[0])['Second'][0], 'still away in the year they left');
    }

    public function test_coming_back_into_a_planned_year_without_dates_waits_for_the_end_of_the_year_they_left(): void
    {
        $x = $this->class['Second'];
        $this->leave($x, today()->toDateString())->assertSessionHas('status');
        $before = $this->places($this->terms[0]);
        $next = \App\Models\AcademicYear::create(['year_label' => '2027-2028', 'is_active' => false]);
        app(StudentLeavingService::class)->returned($this->registrar->user, $x->fresh(), $next->id);
        $this->assertSame($this->terms[3]->end_date->copy()->addDay()->toDateString(), StudentLeaving::sole()->return_date->toDateString());
        $this->assertSame($before, $this->places($this->terms[0]));
        $this->assertNull($before['Second'][0]);
    }

    // --- More on locked terms -------------------------------------------------------------------

    public function test_editing_a_locked_terms_dates_doesnt_change_who_had_left(): void
    {
        $this->leave($this->class['Second'], today()->toDateString())->assertSessionHas('status');
        $this->travel(1)->minutes();
        $this->lock($this->terms[0]);
        $before = $this->places($this->terms[0]);
        $this->assertSame([null, null, 4], $before['Second']);
        $this->terms[0]->update(['end_date' => today()->subDay()]);
        $this->assertSame($before, $this->places($this->terms[0]));
        $this->reopenAndCorrect($this->class['Fifth'], 79);
        $this->assertSame($before, $this->places($this->terms[0]));
    }

    public function test_the_locked_year_keeps_its_places_too(): void
    {
        foreach ([1, 2, 3] as $i) {
            foreach (['First' => 95, 'Second' => 90, 'Third' => 85, 'Fourth' => 80, 'Fifth' => 75] as $name => $mark) {
                $this->setMarks($this->class[$name], $this->section, $this->terms[$i], array_fill_keys(self::KG_CODES, $mark));
            }
        }
        $this->travelTo($this->terms[3]->end_date);
        $this->leave($this->class['Fourth'], today()->subDay()->toDateString())->assertSessionHas('status');
        $this->travel(1)->minutes();
        foreach ($this->terms as $term) {
            $this->lock($term);
        }
        $year = fn () => app(ResultService::class)->sectionYear($this->section)->students->map(fn ($r) => [$r->position, $r->rankedCount])->all();
        $before = $year();
        $id = fn ($name) => $this->class[$name]->id;
        $this->assertSame([[2, 4], [null, null], [4, 4]], [$before[$id('Second')], $before[$id('Fourth')], $before[$id('Fifth')]]);
        $this->assertSame(4, app(ResultService::class)->sectionYear($this->section)->classTotal());

        $this->travel(1)->minutes();
        $this->leave($this->class['Second'], today()->subDay()->toDateString())->assertSessionHas('status');
        $this->undo($this->class['Fourth'])->assertSessionHas('status');
        $this->reopenAndCorrect($this->class['Fifth'], 76);
        $this->assertSame($before, $year());
        $this->assertSame(4, app(ResultService::class)->sectionYear($this->section)->classTotal());
    }

    // --- Access, corrections and erasure --------------------------------------------------------

    public function test_only_the_registrar_can_record_or_undo_a_leaving(): void
    {
        $x = $this->class['Second'];
        foreach ([$this->teacher, $this->vp, $this->principal, $this->makeStaff('admin', 'Admin', 'admin@test.local')] as $staff) {
            foreach (['transfer', 'graduate', 'undo-leaving'] as $what) {
                $this->actingAs($staff->user)->post("/registrar/students/{$x->id}/{$what}", ['last_day' => today()->toDateString(), 'undo_reason' => 'x'])->assertForbidden();
            }
        }
        $this->assertSame(['Enrolled', 0], [$x->fresh()->enrollment_status, StudentLeaving::count()]);
    }

    public function test_a_day_after_the_last_one_cant_be_corrected(): void
    {
        $record = $this->attend($this->class['Second'], today()->toDateString(), 'Absent');
        $this->leave($this->class['Second'], today()->subDay()->toDateString())->assertSessionHas('status');
        $this->actingAs($this->registrar->user)->put("/registrar/attendance-corrections/{$record->id}", ['status' => 'Present'])
            ->assertSessionHas('warning', fn ($w) => str_contains($w, "so this day doesn't count"));
        $this->assertSame('Absent', $record->fresh()->status);
    }

    public function test_an_erased_leaver_cant_be_enrolled_again_by_undo_and_the_notice_is_cleared(): void
    {
        $x = $this->class['Second'];
        $this->leave($x, today()->toDateString())->assertSessionHas('status');
        app(RetentionService::class)->eraseStudent($x->fresh(), 'Invented request', $this->registrar->user);
        $this->assertSame('Notice erased', $this->teacher->user->notifications()->sole()->data['title']);
        $this->undo($x->fresh())->assertSessionHas('warning', fn ($w) => str_contains($w, 'There is no leaving to undo'));
        $this->assertSame('Left', Enrollment::where('student_id', $x->id)->value('status'));
    }

    public function test_undo_keeps_a_document_that_was_sent_for_approval(): void
    {
        $x = $this->class['Second'];
        $this->leave($x, today()->toDateString(), 'graduate')->assertSessionHas('status');
        DocumentRequest::where('student_id', $x->id)->where('type', 'Transcript')->update(['status' => 'Pending Approval']);
        $this->undo($x)->assertSessionHas('warning', 'Transcript was already sent for approval, so it was kept on Documents.');
        $this->assertSame(['Transcript'], DocumentRequest::where('student_id', $x->id)->pluck('type')->all());
    }

    public function test_the_export_shows_left_and_never_a_date(): void
    {
        $this->leave($this->class['Second'], today()->toDateString())->assertSessionHas('status');
        $row = DB::table('enrollments')->where('student_id', $this->class['Second']->id)->first(['id', 'student_id', 'section_id', 'status']);
        $this->assertSame('Left', app(\App\Services\UnreleasedOutcomes::class)->clean('enrollments', $row)->status);
        $this->assertNotContains('student_leavings', app(\App\Http\Controllers\Admin\DataExportController::class)->tableNames());
    }

    // --- The migration --------------------------------------------------------------------------

    public function test_rolling_back_puts_left_places_back_and_running_again_changes_no_row(): void
    {
        $this->leave($this->class['Second'], today()->toDateString())->assertSessionHas('status');
        $migration = require database_path('migrations/2027_09_10_090000_add_left_status_and_student_leavings.php');
        try {
            $migration->down();
            $this->assertSame(['Active' => 5], DB::table('enrollments')->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status')->all());
        } finally {
            $migration->up();
        }
        $this->assertSame(['Active' => 5], DB::table('enrollments')->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status')->all());
    }
}
