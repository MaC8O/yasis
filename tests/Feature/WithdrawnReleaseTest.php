<?php

namespace Tests\Feature;

use App\Models\Assessment;
use App\Models\AuditLog;
use App\Models\GradeChangeRequest;
use App\Models\Guardian;
use App\Models\ReportAcknowledgement;
use App\Models\ReportCardComment;
use App\Models\ReportCardRevision;
use App\Models\ReportRule;
use App\Models\Section;
use App\Models\StaffProfile;
use App\Models\Student;
use App\Models\Subject;
use App\Models\TeachingAssignment;
use App\Models\TermReopening;
use App\Models\User;
use App\Services\ReportCardActionsService;
use App\Services\ReportCardService;
use App\Services\ResultFreezeService;
use App\Services\ResultService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Feature\Concerns\BuildsResults;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * A release that was withdrawn, corrected and released again (the owner's question on PR #157):
 * marks must not change behind the VP's back, and families must be told what changed.
 */
class WithdrawnReleaseTest extends TestCase
{
    use BuildsResults, RefreshDatabase, SeedsCoreData;

    private StaffProfile $principal;

    private StaffProfile $vp;

    private StaffProfile $registrar;

    private StaffProfile $teacher;

    private Section $section;

    private Section $other;

    private Student $pupil;

    private Student $classmate;

    private User $guardian;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->seedYearWithTerms();
        $this->principal = $this->makeStaff('principal', 'Principal');
        $this->vp = $this->makeStaff('vp_academic', 'VP_Academic', 'vp@test.local');
        $this->registrar = $this->makeStaff('registrar', 'Registrar', 'registrar@test.local');
        $this->teacher = $this->makeStaff('teacher', 'Teacher', 'teacher@test.local');

        $this->section = $this->levelSection('Grade 2-A', '2');
        $this->other = $this->levelSection('Grade 2-B', '2');
        $this->section->update(['homeroom_teacher_id' => $this->teacher->id]);
        TeachingAssignment::create(['section_id' => $this->section->id, 'subject_id' => $this->subjectId('MATH'), 'teacher_id' => $this->teacher->id]);
        TeachingAssignment::create(['section_id' => $this->other->id, 'subject_id' => $this->subjectId('MATH'), 'teacher_id' => $this->teacher->id]);

        $this->pupil = $this->pupil('Sample Pupil', $this->section);
        $this->classmate = $this->pupil('Sample Classmate', $this->section);
        $this->setMarks($this->pupil, $this->section, $this->terms[0], array_fill_keys(self::KG_CODES, 80));
        $this->setMarks($this->classmate, $this->section, $this->terms[0], array_fill_keys(self::KG_CODES, 70));
        $this->setMarks($this->pupil('Other Pupil', $this->other), $this->other, $this->terms[0], array_fill_keys(self::KG_CODES, 75));

        $this->guardian = User::create(['name' => 'Sample Guardian', 'email' => 'guardian@test.local', 'password' => Hash::make('password'), 'status' => 'Active']);
        $this->guardian->assignRole('guardian');
        Guardian::create(['user_id' => $this->guardian->id, 'relationship' => 'Mother', 'phone' => '09'])->students()->attach($this->pupil->id, ['is_primary' => true]);

        ReportRule::where('key', 'registrar_review')->update(['value' => 'warn']);
        app(ResultFreezeService::class)->lock($this->terms[0], $this->principal->user);
        $this->terms[0]->refresh();
    }

    private function subjectId(string $code): int
    {
        return Subject::where('code', $code)->whereNull('department_id')->value('id');
    }

    private function exam(Section $section, string $code): Assessment
    {
        return Assessment::whereHas('category', fn ($q) => $q->where('section_id', $section->id)->where('subject_id', $this->subjectId($code))
            ->where('term_id', $this->terms[0]->id))->sole();
    }

    private function request(array $fields = [])
    {
        return $this->actingAs($this->principal->user)->post('/principal/reopenings', $fields + [
            'term_id' => $this->terms[0]->id, 'scope' => 'classes', 'sections' => [$this->section->id],
            'reason' => 'Maths marks were entered for the wrong exam (invented reason).',
        ]);
    }

    private function openAndApprove(): TermReopening
    {
        $this->request()->assertSessionHasNoErrors();
        $reopening = TermReopening::latest('id')->first();
        $this->actingAs($this->vp->user)->post("/vp_academic/approvals/reopenings/{$reopening->id}/approve")->assertSessionHas('status');

        return $reopening->fresh();
    }

    private function saveMath(Section $section, Student $student, $score)
    {
        return $this->actingAs($this->teacher->user)->put("/teacher/gradebook/assessments/{$this->exam($section, 'MATH')->id}/scores", ['scores' => [$student->id => $score]]);
    }

    private function stored(Student $student)
    {
        return app(ResultService::class)->sectionTerm($this->section, $this->terms[0])->for($student);
    }

    private function release(): void
    {
        $this->flushSession();
        $this->actingAs($this->principal->user)->post("/principal/governance/terms/{$this->terms[0]->id}/release")->assertSessionHas('status');
        $this->assertTrue((bool) $this->terms[0]->fresh()->results_released);
    }

    private function withdraw(): void
    {
        $this->flushSession();
        $this->actingAs($this->principal->user)->post("/principal/governance/terms/{$this->terms[0]->id}/withdraw-release", ['withdraw_reason' => 'Invented reason'])->assertSessionHas('status');
        $this->assertFalse((bool) $this->terms[0]->fresh()->results_released);
    }

    private function gradeChange(Student $student, int $from, int $to): void
    {
        $request = GradeChangeRequest::create(['assessment_id' => $this->exam($this->section, 'MATH')->id, 'student_id' => $student->id, 'term_id' => $this->terms[0]->id,
            'old_score' => $from, 'new_score' => $to, 'reason' => 'x', 'status' => 'VP_Approved', 'requested_by' => $this->teacher->id]);
        $this->actingAs($this->principal->user)->post("/principal/approvals/grade-changes/{$request->id}/approve")->assertSessionHas('status');
    }

    /** Corrects marks through a reopen the VP approved, and locks the class again. */
    private function reopenAndCorrect(array $scores, ?string $comment = null): void
    {
        $reopening = $this->openAndApprove();
        foreach ($scores as $studentId => $score) {
            $this->saveMath($this->section, Student::find($studentId), $score)->assertSessionHasNoErrors();
        }
        if ($comment !== null) {
            $this->actingAs($this->teacher->user)->post('/teacher/gradebook/comments/all', ['term_id' => $this->terms[0]->id, 'comments' => [$this->pupil->id => $comment]])->assertSessionHasNoErrors();
        }
        $this->actingAs($this->principal->user)->post("/principal/reopenings/{$reopening->id}/close")->assertSessionHas('status');
        $this->assertSame(TermReopening::CLOSED, $reopening->fresh()->status);
    }

    private function math(Student $student): string
    {
        return (string) $this->stored($student)->subject('MATH')->roundedMark;
    }

    private function revised(Student $student): bool
    {
        return app(ReportCardService::class)->build($student, $this->terms[0]->fresh(), family: true)['revision'] !== null;
    }

    private function page(): string
    {
        return html_entity_decode($this->actingAs($this->principal->user)->get('/principal/governance')->assertOk()->getContent(), ENT_QUOTES);
    }

    // ── No plain unlock once released ─────────────────────────────────────────

    public function test_a_term_whose_release_was_withdrawn_cannot_be_unlocked(): void
    {
        $this->assertStringContainsString('Unlock First to fix', $this->page()); // the current term, never released
        $this->release();
        $this->withdraw();

        $this->actingAs($this->principal->user)->post("/principal/governance/terms/{$this->terms[0]->id}/unlock", ['reason' => 'x'])
            ->assertSessionHas('warning', 'First\'s results were released before, so it can\'t be unlocked, even now that the release is withdrawn. Use "Reopen to fix mistakes": the VP Academic approves it.');
        $this->assertTrue($this->terms[0]->fresh()->is_locked);
        $this->assertSame(0, AuditLog::where('action', 'Unlocked term results')->count());

        $this->flushSession();
        $html = $this->page();
        $this->assertStringNotContainsString('id="unlock-reason"', $html);
        $this->assertStringNotContainsString('data-unlock-to-fix', $html);
        $this->assertStringContainsString('data-unlock-refused', $html);
        $this->assertStringContainsString('First is locked', $html);
        $this->assertStringNotContainsString('Unlocking lifts the freeze', $html);
        $this->assertStringContainsString('data-reopen-to-fix', $html);
        $this->assertStringNotContainsString('the Principal can also unlock the term', $html);
        // The reopen still needs the VP.
        $this->request()->assertSessionHasNoErrors();
        $this->assertSame(TermReopening::REQUESTED, TermReopening::sole()->status);
        $this->saveMath($this->section, $this->pupil, 60)->assertSessionHasErrors('term');
    }

    public function test_an_older_release_without_a_sign_off_counts_as_released_too(): void
    {
        $this->terms[0]->update(['results_released' => true]);
        $this->withdraw();
        $this->assertTrue($this->terms[0]->fresh()->everReleased());
        $this->actingAs($this->principal->user)->post("/principal/governance/terms/{$this->terms[0]->id}/unlock", ['reason' => 'x'])->assertSessionHas('warning');
        $this->assertTrue($this->terms[0]->fresh()->is_locked);
        $this->gradeChange($this->pupil, 80, 94);
        $this->release();
        $this->assertTrue($this->revised($this->pupil));
    }

    public function test_a_term_never_released_can_still_be_unlocked(): void
    {
        $this->assertFalse($this->terms[0]->everReleased());
        $this->actingAs($this->principal->user)->post("/principal/governance/terms/{$this->terms[0]->id}/unlock", ['reason' => 'x'])->assertSessionHas('status');
        $this->assertFalse($this->terms[0]->fresh()->is_locked);
    }

    public function test_the_confirmation_says_how_marks_can_be_corrected_afterwards(): void
    {
        $this->release();
        $this->assertMatchesRegularExpression('/return confirm\(.*Withdraw First.*Marks can then be corrected only through a reopen or a grade change request, which the VP approves\./', $this->page());
    }

    // ── The next release tells families what changed ─────────────────────────────

    public function test_cards_corrected_through_a_reopen_are_marked_at_the_next_release_and_others_are_not(): void
    {
        $this->release();
        $this->withdraw();
        $this->travel(1)->minutes();
        $this->reopenAndCorrect([$this->pupil->id => 94]); // still first of two: the classmate's card doesn't move
        $this->assertSame('94', $this->math($this->pupil));
        $this->assertSame(0, $this->guardian->notifications()->count()); // families see nothing yet
        $this->assertSame(1, AuditLog::where('action', 'Corrected results while a release was withdrawn')->count());
        $this->assertSame(0, AuditLog::where('action', 'Report card revised')->count());

        $this->travel(1)->minutes();
        $this->release();
        $this->assertStringContainsString('1 report card changed since families last saw them: marked "Revised", and the families are told.', session('status'));
        $this->assertTrue($this->revised($this->pupil));
        $this->assertFalse($this->revised($this->classmate));
        $revision = ReportCardRevision::sole();
        $math = collect($revision->changes)->first(fn ($c) => str_starts_with((string) $c['from'], '80') && str_starts_with((string) $c['to'], '94'));
        $this->assertNotNull($math, json_encode($revision->changes));
        $this->assertSame(TermReopening::sole()->id, $revision->term_reopening_id);
        $notice = $this->guardian->notifications()->sole();
        $this->assertSame("Sample Pupil's First report card was revised", $notice->data['title']);
        $this->assertSame($this->pupil->id, AuditLog::where('action', 'Report card revised')->sole()->entity_id);
    }

    public function test_a_grade_change_while_withdrawn_is_marked_at_the_next_release(): void
    {
        $this->release();
        $this->withdraw();
        $this->gradeChange($this->pupil, 80, 94);
        $this->assertSame(0, $this->guardian->notifications()->count());
        $this->release();
        $this->assertTrue($this->revised($this->pupil));
        $this->assertSame(GradeChangeRequest::sole()->id, ReportCardRevision::sole()->grade_change_request_id);
        $this->assertSame(1, $this->guardian->notifications()->count());
    }

    public function test_a_changed_comment_alone_marks_the_card(): void
    {
        ReportCardComment::create(['student_id' => $this->pupil->id, 'term_id' => $this->terms[0]->id, 'staff_id' => $this->teacher->id, 'comment' => 'Old words']);
        $this->release();
        $this->withdraw();
        $this->reopenAndCorrect([], 'New words');
        $this->release();
        $this->assertSame([['label' => 'Comment', 'from' => 'Old words', 'to' => 'New words']], ReportCardRevision::sole()->changes);
        $this->assertSame(1, $this->guardian->notifications()->count());
    }

    public function test_several_corrections_make_one_revision_and_a_change_put_back_makes_none(): void
    {
        $this->release();
        $this->withdraw();
        $this->gradeChange($this->pupil, 80, 94);
        $this->gradeChange($this->pupil, 94, 88);
        $this->gradeChange($this->classmate, 70, 74);
        $this->gradeChange($this->classmate, 74, 70);
        $this->release();

        $revision = ReportCardRevision::sole();
        $this->assertSame($this->pupil->id, $revision->student_id);
        $this->assertTrue(collect($revision->changes)->contains(fn ($c) => str_starts_with((string) $c['from'], '80') && str_starts_with((string) $c['to'], '88')));
        $this->assertFalse($this->revised($this->classmate));
        $this->assertSame(1, $this->guardian->notifications()->count());
    }

    public function test_releasing_again_without_changes_marks_nothing_and_a_later_cycle_starts_fresh(): void
    {
        $this->release();
        $this->withdraw();
        $this->release();
        $this->assertSame(0, ReportCardRevision::count());

        $this->travel(1)->minutes();
        $this->withdraw();
        $this->gradeChange($this->pupil, 80, 94);
        $this->release();
        $this->travel(1)->minutes();
        $this->withdraw();
        $this->travel(1)->minutes();
        $this->release(); // nothing changed since the last time: no second notice
        $this->assertSame(1, ReportCardRevision::count());
        $this->assertSame(1, $this->guardian->notifications()->count());
        $this->assertTrue($this->revised($this->pupil)); // it did change once
    }

    public function test_a_correction_before_the_first_release_marks_nothing(): void
    {
        $this->reopenAndCorrect([$this->pupil->id => 94]);
        $this->release();
        $this->assertSame(0, ReportCardRevision::count());
        $this->assertSame(0, $this->guardian->notifications()->count());
    }

    // ── The gaps the second review found ──────────────────────────────────────────

    public function test_corrections_in_two_classes_are_all_marked(): void
    {
        $this->release();
        $this->withdraw();
        $this->reopenAndCorrect([$this->pupil->id => 94]);
        $third = Student::where('name', 'Other Pupil')->sole();
        $request = GradeChangeRequest::create(['assessment_id' => $this->exam($this->other, 'MATH')->id, 'student_id' => $third->id, 'term_id' => $this->terms[0]->id,
            'old_score' => 75, 'new_score' => 60, 'reason' => 'x', 'status' => 'VP_Approved', 'requested_by' => $this->teacher->id]);
        $this->actingAs($this->principal->user)->post("/principal/approvals/grade-changes/{$request->id}/approve");
        $this->release();
        $this->assertEqualsCanonicalizing([[$this->pupil->id, $this->section->id], [$third->id, $this->other->id]],
            ReportCardRevision::get()->map(fn ($r) => [$r->student_id, $r->section_id])->all());
    }

    public function test_a_late_supw_complete_while_withdrawn_marks_the_card(): void
    {
        $nine = $this->levelSection('Grade 9-A', '9');
        $older = $this->pupil('Older Pupil', $nine);
        $supw = Subject::where('code', 'SUPW')->whereNull('department_id')->sole();
        $this->actingAs($this->principal->user)->post("/principal/governance/terms/{$this->terms[0]->id}/unlock", ['reason' => 'x']);
        $this->setMarks($older, $nine, $this->terms[0], ['MATH' => 70]);
        $this->setWord($older, $nine, $this->terms[0], 'Incomplete');
        app(ResultFreezeService::class)->lock($this->terms[0]->fresh(), $this->principal->user);
        $complete = fn () => app(\App\Services\SubjectStatusService::class)->save($nine, $supw, $this->terms[0]->fresh(), [$older->id => 'Complete'], $this->teacher->user);

        $this->release();
        $this->withdraw();
        $this->assertSame(1, $complete()); // the school's rule (Q5): allowed after the lock
        $this->release();
        $revision = ReportCardRevision::sole();
        $this->assertSame([$older->id, 'INCOMPLETE', 'COMPLETE'], [$revision->student_id, $revision->changes[0]['from'], $revision->changes[0]['to']]);
    }

    /** Every term locked and released, so the year is frozen and the last card prints it. */
    private function releaseYear(): void
    {
        foreach ([1, 2, 3] as $i) {
            $this->setMarks($this->pupil, $this->section, $this->terms[$i], array_fill_keys(self::KG_CODES, 80));
            $this->setMarks($this->classmate, $this->section, $this->terms[$i], array_fill_keys(self::KG_CODES, 75));
            app(ResultFreezeService::class)->lock($this->terms[$i], $this->principal->user);
        }
        $this->travelTo($this->terms[3]->end_date->copy()->addDay());
        $this->flushSession();
        foreach ($this->terms as $term) {
            $this->actingAs($this->principal->user)->post("/principal/governance/terms/{$term->id}/release")->assertSessionHas('status');
        }
    }

    public function test_an_earlier_terms_correction_also_marks_the_last_card_whose_final_column_moved(): void
    {
        $this->releaseYear();
        $last = $this->terms[3]->fresh();
        app(ReportCardActionsService::class)->guardianAcknowledge($this->pupil, $last, $this->guardian);
        $signed = fn () => ReportAcknowledgement::current()->where('role', ReportAcknowledgement::GUARDIAN)->where('term_id', $last->id)->count();

        $this->withdraw(); // the first term
        $this->gradeChange($this->pupil, 80, 40);
        $this->assertSame([1, 0], [$signed(), $this->guardian->notifications()->count()]);
        $this->assertNull(app(ReportCardService::class)->build($this->pupil, $last)['revision']); // waiting: on no card, staff's included
        $this->release();

        $cards = ReportCardRevision::where('student_id', $this->pupil->id)->pluck('changes', 'term_id');
        // Every later card prints the first term's column too.
        $this->assertEqualsCanonicalizing(collect($this->terms)->pluck('id')->all(), $cards->keys()->all());
        $this->assertStringStartsWith('First: ', $cards[$this->terms[1]->id][0]['label']);
        $this->assertTrue(collect($cards[$last->id])->contains(fn ($c) => str_starts_with($c['label'], 'Year')), json_encode($cards));
        $this->assertSame([0, 1], [$signed(), $this->guardian->notifications()->count()]); // one notice for all four cards
        $this->assertSame("Sample Pupil's First, Second, Third and Final report cards were revised", $this->guardian->notifications()->first()->data['title']);
        $this->assertNotNull(app(ReportCardService::class)->build($this->pupil, $last, family: true)['revision']);
        $this->assertStringContainsString('report cards changed since families last saw them', session('status'));
    }

    public function test_a_classmate_whose_position_moves_is_marked_only_on_the_cards_that_changed(): void
    {
        $this->releaseYear();
        // The pupil falls behind the classmate in the first term, and in the year.
        $this->withdraw();
        foreach (array_diff(self::KG_CODES, ['MATH']) as $code) {
            $this->setMark($this->pupil, $this->section, $code, $this->terms[0], 41);
        }
        $this->gradeChange($this->pupil, 80, 41);
        $this->release();
        $year = app(ResultService::class)->sectionYear($this->section);
        $this->assertGreaterThan($year->for($this->classmate)->position, $year->for($this->pupil)->position);
        $cards = ReportCardRevision::where('student_id', $this->classmate->id)->get()->keyBy('term_id');
        $this->assertSame('Position', $cards[$this->terms[0]->id]->changes[0]['label']);
        $this->assertContains('Year position', array_column($cards[$this->terms[3]->id]->changes, 'label'));
        $this->assertCount(4, $cards);
    }

    /** A VP-approved change of a maths mark in the last term, applied by the Principal. */
    private function changeLastTerm(float $from, float $to): void
    {
        $exam = Assessment::whereHas('category', fn ($q) => $q->where('section_id', $this->section->id)->where('subject_id', $this->subjectId('MATH'))
            ->where('term_id', $this->terms[3]->id))->sole();
        $request = GradeChangeRequest::create(['assessment_id' => $exam->id, 'student_id' => $this->pupil->id, 'term_id' => $this->terms[3]->id,
            'old_score' => $from, 'new_score' => $to, 'reason' => 'x', 'status' => 'VP_Approved', 'requested_by' => $this->teacher->id]);
        $this->actingAs($this->principal->user)->post("/principal/approvals/grade-changes/{$request->id}/approve");
    }

    public function test_the_last_card_waits_until_its_final_column_shows(): void
    {
        $this->releaseYear();
        $this->withdraw(); // the first term, so the last card's Final column is empty for families
        $this->changeLastTerm(80, 40);
        $this->assertSame([0, 0], [ReportCardRevision::whereNotNull('result_freeze_id')->count(), $this->guardian->notifications()->count()]);
        $this->release();
        $revision = ReportCardRevision::where('student_id', $this->pupil->id)->sole();
        $this->assertSame([$this->terms[3]->id, 1], [$revision->term_id, $this->guardian->notifications()->count()]);
        $this->assertStringStartsWith('Year', $revision->changes[0]['label']);
    }

    public function test_year_figures_corrected_and_put_back_by_another_term_mark_only_the_changed_columns(): void
    {
        $this->releaseYear();
        $this->withdraw();
        $this->gradeChange($this->pupil, 80, 60);
        $this->changeLastTerm(80, 100); // the year's average is as it was
        $this->release();
        $last = ReportCardRevision::where('student_id', $this->pupil->id)->where('term_id', $this->terms[3]->id)->sole();
        $this->assertSame([], array_filter(array_column($last->changes, 'label'), fn ($l) => str_starts_with($l, 'Year')), json_encode($last->changes));
    }

    public function test_a_column_families_never_saw_is_not_a_revision(): void
    {
        foreach ([1, 2, 3] as $i) {
            $this->setMarks($this->pupil, $this->section, $this->terms[$i], array_fill_keys(self::KG_CODES, 80));
            $this->setMarks($this->classmate, $this->section, $this->terms[$i], array_fill_keys(self::KG_CODES, 75));
            app(ResultFreezeService::class)->lock($this->terms[$i], $this->principal->user);
        }
        $this->travelTo($this->terms[3]->end_date->copy()->addDay());
        $this->flushSession();
        foreach ([1, 2, 3] as $i) {
            $this->actingAs($this->principal->user)->post("/principal/governance/terms/{$this->terms[$i]->id}/release")->assertSessionHas('status');
        }
        $this->gradeChange($this->pupil, 80, 40); // the first term, never released
        $this->release();
        $this->assertSame([0, 0], [ReportCardRevision::count(), $this->guardian->notifications()->count()]);
    }

    public function test_a_later_card_released_while_the_term_was_withdrawn_is_not_marked(): void
    {
        $this->release();
        $this->travel(1)->hours();
        $this->withdraw();
        $this->setMarks($this->pupil, $this->section, $this->terms[1], array_fill_keys(self::KG_CODES, 80));
        app(ResultFreezeService::class)->lock($this->terms[1], $this->principal->user);
        $this->travelTo($this->terms[1]->end_date->copy()->addDay());
        $this->flushSession();
        $this->actingAs($this->principal->user)->post("/principal/governance/terms/{$this->terms[1]->id}/release")->assertSessionHas('status');
        $this->gradeChange($this->pupil, 80, 40);
        $this->release();
        // The second term's card had an empty First column until now.
        $this->assertSame([$this->terms[0]->id], ReportCardRevision::where('student_id', $this->pupil->id)->pluck('term_id')->all());
    }

    public function test_a_released_terms_correction_marks_the_later_cards_at_once_with_one_notice(): void
    {
        $this->releaseYear();
        $this->gradeChange($this->pupil, 80, 40);
        $this->assertSame([4, 1], [ReportCardRevision::where('student_id', $this->pupil->id)->count(), $this->guardian->notifications()->count()]);
    }

    public function test_two_subjects_with_one_label_are_not_added_up_together(): void
    {
        $this->release();
        $this->withdraw();
        ReportCardRevision::create(['term_id' => $this->terms[0]->id, 'student_id' => $this->pupil->id, 'section_id' => $this->section->id, 'revised_by' => $this->principal->id, 'revised_at' => now(),
            'changes' => [['label' => 'SAME', 'from' => '80 A', 'to' => '94 A', 'subject' => 1, 'term' => $this->terms[0]->id], ['label' => 'SAME', 'from' => '70 B', 'to' => '80 A', 'subject' => 2, 'term' => $this->terms[0]->id]]]);
        $this->release();
        $this->assertSame([['label' => 'SAME', 'from' => '80 A', 'to' => '94 A'], ['label' => 'SAME', 'from' => '70 B', 'to' => '80 A']], ReportCardRevision::sole()->changes);
    }

    public function test_an_old_release_without_a_lock_must_be_locked_before_it_is_withdrawn(): void
    {
        $this->terms[1]->update(['results_released' => true]);
        $this->travelTo($this->terms[2]->start_date->copy()->addDay());
        $this->flushSession();
        $this->assertStringContainsString('Second was released without a lock, so its marks can still change. Lock it now.', $this->page());
        $this->actingAs($this->principal->user)->post("/principal/governance/terms/{$this->terms[1]->id}/withdraw-release", ['withdraw_reason' => 'x'])
            ->assertSessionHas('warning', 'Lock Second before you withdraw its release.');
        $this->assertTrue((bool) $this->terms[1]->fresh()->results_released);
    }

    public function test_the_issue_date_of_a_release_without_a_sign_off_is_left_out(): void
    {
        $this->terms[0]->update(['results_released' => true]);
        $this->withdraw();
        $this->gradeChange($this->pupil, 80, 94);
        $this->release();
        $this->assertNull(app(ReportCardService::class)->build($this->pupil, $this->terms[0]->fresh())['revision']['issued']);
    }
}
