<?php

namespace Tests\Feature;

use App\Models\Assessment;
use App\Models\AuditLog;
use App\Models\GradeChangeRequest;
use App\Models\Guardian;
use App\Models\PersonalityRating;
use App\Models\PromotionBatch;
use App\Models\PromotionBatchItem;
use App\Models\ReportAcknowledgement;
use App\Models\ReportCardComment;
use App\Models\ReportCardRevision;
use App\Models\Section;
use App\Models\StaffProfile;
use App\Models\Student;
use App\Models\StudentResult;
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
 * Defence follow-up, PR B: a controlled reopen of a locked term. The Principal asks with a reason,
 * the VP approves, the class's teachers correct marks, SUPW words, comments and ratings (comments and
 * ratings as pending edits), and the Principal freezes it again after a summary. Families keep the
 * frozen card until then; afterwards a changed card is marked "Revised" and acknowledged again. The
 * one-mark grade change does the same. A changed promotion outcome is flagged, never changed.
 */
class TermReopeningTest extends TestCase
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
        app(ReportCardActionsService::class)->setPrincipalRelease($this->terms[0], true, $this->principal->user);
        $this->terms[0]->update(['results_released' => true]);
    }

    public function test_a_reopen_needs_a_reason_a_locked_term_and_no_waiting_grade_change(): void
    {
        $this->request(['reason' => ' '])->assertSessionHasErrors(['reason' => 'Say why the classes are being reopened.']);
        $this->request(['term_id' => $this->terms[1]->id])->assertSessionHas('warning');

        GradeChangeRequest::create(['assessment_id' => $this->exam($this->section, 'MATH')->id, 'student_id' => $this->pupil->id, 'term_id' => $this->terms[0]->id,
            'old_score' => 80, 'new_score' => 85, 'reason' => 'x', 'status' => 'Pending', 'requested_by' => $this->teacher->id]);
        $this->request()->assertSessionHas('warning', '1 grade change request(s) for First are still waiting in: Grade 2-A. Decide them first, so the two never touch the same mark.');
        $this->assertSame(0, TermReopening::count());

        // Another class is free; a second reopen of the same class is refused.
        $this->request(['sections' => [$this->other->id]])->assertSessionHasNoErrors();
        $this->request(['sections' => [$this->other->id]])->assertSessionHas('warning', 'These classes already have a reopen for First waiting or in progress: Grade 2-B.');
        $this->assertSame(1, TermReopening::count());
        $this->assertSame('Requested reopening', AuditLog::where('entity_type', 'TermReopening')->sole()->action);
    }

    public function test_nothing_can_change_until_the_vp_approves_and_a_rejection_needs_a_note(): void
    {
        $this->request()->assertSessionHasNoErrors();
        $reopening = TermReopening::sole();
        $this->assertSame(TermReopening::REQUESTED, $reopening->status);
        $this->saveMath($this->section, $this->pupil, 60)->assertSessionHasErrors('term');

        $this->actingAs($this->vp->user)->get('/vp_academic/approvals')->assertOk()->assertSee('Reopen requests')->assertSee('Maths marks were entered for the wrong exam');
        $this->actingAs($this->vp->user)->get('/vp_academic/dashboard')->assertOk()->assertSee('Reopen requests awaiting review');
        $this->actingAs($this->vp->user)->post("/vp_academic/approvals/reopenings/{$reopening->id}/reject", ['note' => ''])->assertSessionHasErrors('note');
        $this->actingAs($this->vp->user)->post("/vp_academic/approvals/reopenings/{$reopening->id}/reject", ['note' => 'Use a grade change for one mark.'])->assertSessionHas('status');
        $this->assertSame(TermReopening::REJECTED, $reopening->fresh()->status);
        $this->saveMath($this->section, $this->pupil, 60)->assertSessionHasErrors('term');

        // A waiting reopen can be cancelled by the Principal; a decided one can't.
        $this->request()->assertSessionHasNoErrors();
        $second = TermReopening::latest('id')->first();
        $this->actingAs($this->principal->user)->post("/principal/reopenings/{$second->id}/cancel")->assertSessionHas('status');
        $this->assertSame(TermReopening::CANCELLED, $second->fresh()->status);
        $this->actingAs($this->principal->user)->post("/principal/reopenings/{$reopening->id}/cancel")->assertSessionHas('warning');
        $this->assertSame(['Requested reopening', 'Rejected reopening', 'Requested reopening', 'Cancelled reopening'],
            AuditLog::where('entity_type', 'TermReopening')->orderBy('id')->pluck('action')->all());
    }

    public function test_the_reopened_class_corrects_marks_but_not_items_and_other_classes_stay_locked(): void
    {
        $reopening = $this->openAndApprove();

        $this->actingAs($this->teacher->user)->get("/teacher/gradebook?section={$this->section->id}&subject={$this->subjectId('MATH')}&term={$this->terms[0]->id}")
            ->assertOk()->assertSee('data-reopened-banner', false)->assertSee('Reopened for corrections by')->assertDontSee('Request a grade change');
        $this->saveMath($this->section, $this->pupil, 60)->assertSessionHasNoErrors();
        $this->assertSame($reopening->id, AuditLog::where('action', 'like', 'Entered scores for item%')->latest('id')->first()->details['reopening']);

        // Items stay as they were; the other class stays locked; no grade change request for the reopened class.
        $category = $this->exam($this->section, 'MATH')->category;
        $this->actingAs($this->teacher->user)->post('/teacher/gradebook/assessments', ['category_id' => $category->id, 'name' => 'Extra', 'max_score' => 10])
            ->assertSessionHasErrors(['term' => 'First is reopened for corrections, but items and categories stay as they were. Only marks, SUPW words, comments and ratings can be corrected.']);
        $this->saveMath($this->other, Student::where('name', 'Other Pupil')->sole(), 10)->assertSessionHasErrors('term');
        $this->actingAs($this->teacher->user)->post('/teacher/gradebook/change-requests', [
            'assessment_id' => $this->exam($this->section, 'MATH')->id, 'student_id' => $this->pupil->id, 'new_score' => 70, 'reason' => 'x',
        ])->assertSessionHasErrors(['assessment_id' => 'This class is reopened for corrections: change the score directly in the gradebook.']);

        // The stored (frozen) result hasn't moved yet.
        $this->assertSame('80', $this->stored($this->pupil)->value);

        $this->actingAs($this->teacher->user)->post("/teacher/gradebook/reopenings/{$reopening->id}/done", ['section_id' => $this->section->id, 'subject_id' => $this->subjectId('MATH')])
            ->assertSessionHas('status');
        $this->assertArrayHasKey($this->subjectId('MATH'), $reopening->sections()->sole()->done_subjects);
    }

    public function test_what_stays_blocked_while_a_reopen_is_open(): void
    {
        $id = $this->openAndApprove()->id;
        $actions = app(ReportCardActionsService::class);

        $this->actingAs($this->teacher->user)->post("/report-cards/{$this->section->id}/{$this->terms[0]->id}/confirm")
            ->assertSessionHas('warning', "Confirming Grade 2-A's reports waits until the reopen of First (#{$id}) is locked again.");
        $this->actingAs($this->registrar->user)->post("/results-review/{$this->section->id}/{$this->terms[0]->id}", ['note' => ''])->assertSessionHas('warning');
        $this->actingAs($this->registrar->user)->get("/results-review?section={$this->section->id}&term={$this->terms[0]->id}")->assertOk()->assertSee('data-reopened-banner', false);
        $this->actingAs($this->principal->user)->post("/principal/governance/terms/{$this->terms[0]->id}/unlock", ['reason' => 'x'])
            ->assertSessionHas('warning', 'First has a reopen waiting or in progress, so it can\'t be unlocked. Lock the reopened classes again first.');
        $this->assertTrue($this->terms[0]->fresh()->is_locked);
        $this->actingAs($this->principal->user)->post("/principal/governance/terms/{$this->terms[0]->id}/release")
            ->assertSessionHas('warning', "Changing First's release waits until the reopen of First (#{$id}) is locked again.");
        $this->assertFalse((bool) $this->terms[0]->fresh()->results_released);
        $this->actingAs($this->registrar->user)->get("/registrar/promotions/{$this->section->id}/create")->assertRedirect();
        $this->actingAs($this->registrar->user)->post('/registrar/documents', ['document_student_id' => $this->pupil->student_id_number, 'document_type' => 'Transcript'])
            ->assertSessionHas('warning', "Sample Pupil's transcript waits until the reopen of First (#{$id}) is locked again.");
        $this->assertSame(0, \App\Models\DocumentRequest::count());
        $this->assertSame(0, ReportAcknowledgement::count());
        $this->assertNotNull($actions);
    }

    public function test_families_keep_the_frozen_card_until_it_is_frozen_again_then_see_it_revised(): void
    {
        $this->release();
        $actions = app(ReportCardActionsService::class);
        $actions->confirm($this->section, $this->terms[0], $this->teacher->user);
        $actions->guardianAcknowledge($this->pupil, $this->terms[0], $this->guardian);
        $reopening = $this->openAndApprove();

        $this->saveMath($this->section, $this->pupil, 94)->assertSessionHasNoErrors();
        // Families still see the frozen card, unrevised.
        $card = app(ReportCardService::class)->build($this->pupil, $this->terms[0]);
        $this->assertNull($card['revision']);
        $this->assertSame('80', $this->stored($this->pupil)->value);

        $page = $this->actingAs($this->principal->user)->get("/principal/reopenings/{$reopening->id}")->assertOk();
        $page->assertSee('data-summary-counts', false)->assertSee('Lock again')->assertDontSee('data-promotion-warning', false)
            ->assertSee('MATHEMATICS', false);
        $this->assertSame('80', $this->stored($this->pupil)->value, 'the summary saves nothing');

        $this->actingAs($this->principal->user)->post("/principal/reopenings/{$reopening->id}/close")->assertSessionHas('status');
        $this->assertSame(TermReopening::CLOSED, $reopening->fresh()->status);
        $this->assertSame('82', $this->stored($this->pupil)->value);

        // The pupil's card is revised; the family is asked again and notified; the class teacher confirms again.
        $revision = ReportCardRevision::where('student_id', $this->pupil->id)->sole();
        $this->assertSame($reopening->id, $revision->term_reopening_id);
        $card = app(ReportCardService::class)->build($this->pupil, $this->terms[0]);
        $this->assertSame(now()->format('j M Y'), $card['revision']['revised']);
        $this->assertSame(0, ReportAcknowledgement::current()->where('role', ReportAcknowledgement::GUARDIAN)->count());
        $this->assertSame(1, ReportAcknowledgement::whereNotNull('withdrawn_at')->where('role', ReportAcknowledgement::GUARDIAN)->count());
        $this->assertSame(1, $this->guardian->notifications()->count());
        $this->assertSame('report_revised', $this->guardian->notifications()->first()->data['kind']);
        $this->actingAs($this->guardian)->get("/guardian/report-cards/{$this->terms[0]->id}?child={$this->pupil->id}")->assertOk()
            ->assertSee('data-revised', false)->assertSee('This report replaces the one issued on')->assertSee('I acknowledge this report');
        $changedIds = ReportCardRevision::pluck('student_id')->all();
        $this->assertSame(count($changedIds), ReportAcknowledgement::whereNotNull('withdrawn_at')->where('role', ReportAcknowledgement::CLASS_TEACHER)->count());

        $this->assertSame(1, AuditLog::where('action', 'Closed reopening')->count());
        $this->assertSame($reopening->id, AuditLog::where('action', 'Re-froze section results')->sole()->details['reopening']);
        $this->assertSame(count($changedIds), AuditLog::where('action', 'Report card revised')->count());
        // Confirming again works now.
        $actions->confirm($this->section, $this->terms[0], $this->teacher->user);
    }

    public function test_comments_and_ratings_wait_as_pending_edits_until_frozen_again(): void
    {
        ReportCardComment::create(['student_id' => $this->pupil->id, 'term_id' => $this->terms[0]->id, 'staff_id' => $this->teacher->id, 'comment' => 'Steady work.']);
        PersonalityRating::create(['student_id' => $this->pupil->id, 'term_id' => $this->terms[3]->id, 'trait' => 'character', 'rating' => 'B', 'rated_by' => $this->teacher->user->id]);
        $this->release();
        $reopening = $this->openAndApprove();

        $this->actingAs($this->teacher->user)->post('/teacher/gradebook/comments', ['student_id' => $this->pupil->id, 'term_id' => $this->terms[0]->id, 'comment' => 'Excellent work.'])
            ->assertSessionHas('status', 'Comment saved. Families see it when the class is locked again.');
        $this->actingAs($this->teacher->user)->post('/teacher/gradebook/comments', ['student_id' => $this->classmate->id, 'term_id' => $this->terms[0]->id, 'comment' => 'A first comment.'])
            ->assertSessionHasNoErrors();
        $this->assertSame(['Steady work.', 'Excellent work.'], ReportCardComment::where('student_id', $this->pupil->id)->sole()->only(['comment', 'pending_comment']) ? array_values(ReportCardComment::where('student_id', $this->pupil->id)->sole()->only(['comment', 'pending_comment'])) : []);
        $this->actingAs($this->guardian)->get("/guardian/grades?child={$this->pupil->id}&term={$this->terms[0]->id}")->assertOk()
            ->assertSee('Steady work.')->assertDontSee('Excellent work.');

        $page = $this->actingAs($this->principal->user)->get("/principal/reopenings/{$reopening->id}")->assertOk();
        $page->assertSee('2 pending comment(s)', false)->assertSee('Comment: Steady work. → Excellent work.', false);

        $this->actingAs($this->principal->user)->post("/principal/reopenings/{$reopening->id}/close")->assertSessionHas('status');
        $this->assertSame([null, 'Excellent work.'], [ReportCardComment::where('student_id', $this->pupil->id)->sole()->pending_comment, ReportCardComment::where('student_id', $this->pupil->id)->sole()->comment]);
        $this->assertSame('A first comment.', ReportCardComment::where('student_id', $this->classmate->id)->sole()->comment);
        $this->actingAs($this->guardian)->get("/guardian/grades?child={$this->pupil->id}&term={$this->terms[0]->id}")->assertOk()->assertSee('Excellent work.');
        $this->assertSame(2, $reopening->fresh()->close_summary['comments_published']);
        $this->assertSame(1, ReportCardRevision::where('student_id', $this->pupil->id)->count());
        $this->assertSame('Comment', ReportCardRevision::where('student_id', $this->pupil->id)->sole()->changes[0]['label']);
    }

    public function test_a_rating_changed_while_reopened_is_pending(): void
    {
        $last = $this->terms[3];
        foreach ([1, 2, 3] as $i) {
            app(ResultFreezeService::class)->lock($this->terms[$i], $this->principal->user);
        }
        PersonalityRating::create(['student_id' => $this->pupil->id, 'term_id' => $last->id, 'trait' => 'character', 'rating' => 'B', 'rated_by' => $this->teacher->user->id]);
        $this->request(['term_id' => $last->id])->assertSessionHasNoErrors();
        $reopening = TermReopening::latest('id')->first();
        $this->actingAs($this->vp->user)->post("/vp_academic/approvals/reopenings/{$reopening->id}/approve");

        $this->actingAs($this->teacher->user)->put("/report-cards/{$this->section->id}/{$last->id}/personality", ['ratings' => [$this->pupil->id => ['character' => 'A', 'social' => 'B']]])
            ->assertSessionHas('status');
        $character = PersonalityRating::where('student_id', $this->pupil->id)->where('trait', 'character')->sole();
        $social = PersonalityRating::where('student_id', $this->pupil->id)->where('trait', 'social')->sole();
        $this->assertSame(['B', 'A', null, 'B'], [$character->rating, $character->pending_rating, $social->rating, $social->pending_rating]);
        $this->assertSame(['character' => 'B'], app(ReportCardService::class)->build($this->pupil, $last)['personality']['ratings']);

        $this->actingAs($this->principal->user)->post("/principal/reopenings/{$reopening->id}/close");
        $this->assertSame(['character' => 'A', 'social' => 'B'], collect(app(ReportCardService::class)->build($this->pupil, $last)['personality']['ratings'])->sortKeys()->all());
        $this->assertSame(2, $reopening->fresh()->close_summary['ratings_published']);
    }

    public function test_a_changed_pass_or_fail_in_a_class_with_an_applied_promotion_is_flagged_not_changed(): void
    {
        $batch = PromotionBatch::create(['from_section_id' => $this->section->id, 'prepared_by' => $this->registrar->id, 'status' => 'Applied', 'applied_at' => now()]);
        PromotionBatchItem::create(['promotion_batch_id' => $batch->id, 'student_id' => $this->pupil->id, 'action' => 'Promote']);
        $reopening = $this->openAndApprove();

        $this->saveMath($this->section, $this->pupil, 10)->assertSessionHasNoErrors();
        $page = $this->actingAs($this->principal->user)->get("/principal/reopenings/{$reopening->id}")->assertOk();
        $page->assertSee('data-promotion-warning', false)->assertSee('1 student(s) would change pass or fail', false)
            ->assertSee('Sample Pupil (Grade 2-A): promotion decision Promote, batch applied', false);

        $this->actingAs($this->principal->user)->post("/principal/reopenings/{$reopening->id}/close")
            ->assertSessionHas('warning', "1 student(s)' promotion outcome changed. The promotion was not changed; the Registrar and the VP Academic were asked to review them.");
        $this->assertFalse($this->stored($this->pupil)->passed);
        $this->assertSame(['Promote', 'Applied'], [PromotionBatchItem::sole()->action, $batch->fresh()->status]);
        $this->assertSame(1, $this->registrar->user->notifications()->where('data->kind', 'promotion_review')->count());
        $this->assertSame(1, $this->vp->user->notifications()->where('data->kind', 'promotion_review')->count());
        $this->assertSame([$this->pupil->id], AuditLog::where('action', 'Promotion outcomes to review after a correction')->sole()->details['students']);
        $this->assertSame(1, $reopening->fresh()->close_summary['promotion_review']);

        // A student the batch skipped has no promotion to review.
        $changes = [$this->pupil->id => [['label' => 'Pass or fail']]];
        $this->assertCount(1, app(\App\Services\ResultRevisionService::class)->promotionFlags($this->section, $changes));
        // Nor has one whose graduation was undone.
        foreach (['Skipped', 'Undone'] as $outcome) {
            PromotionBatchItem::query()->update(['outcome' => $outcome]);
            $this->assertCount(0, app(\App\Services\ResultRevisionService::class)->promotionFlags($this->section, $changes));
        }
    }

    public function test_freezing_again_with_no_changes_closes_without_revisions(): void
    {
        $this->release();
        $reopening = $this->openAndApprove();
        $this->actingAs($this->principal->user)->get("/principal/reopenings/{$reopening->id}")->assertOk()->assertSee('Close: no changes');
        $this->actingAs($this->principal->user)->post("/principal/reopenings/{$reopening->id}/close")
            ->assertSessionHas('status', 'Locked again: nothing changed, so no report card was revised.');
        $this->assertSame(0, ReportCardRevision::count());
        $this->assertSame(0, $this->guardian->notifications()->count());
        // Closed: the class is locked again.
        $this->saveMath($this->section, $this->pupil, 60)->assertSessionHasErrors('term');
    }

    public function test_the_one_mark_grade_change_also_marks_the_card_revised_and_asks_again(): void
    {
        $this->release();
        app(ReportCardActionsService::class)->guardianAcknowledge($this->pupil, $this->terms[0], $this->guardian);

        $this->actingAs($this->teacher->user)->post('/teacher/gradebook/change-requests', [
            'assessment_id' => $this->exam($this->section, 'MATH')->id, 'student_id' => $this->pupil->id, 'new_score' => 94, 'reason' => 'Added up wrongly (invented).',
        ])->assertSessionHasNoErrors();
        $request = GradeChangeRequest::sole();
        $this->actingAs($this->vp->user)->post("/vp_academic/approvals/grade-changes/{$request->id}/approve");
        $this->actingAs($this->principal->user)->post("/principal/approvals/grade-changes/{$request->id}/approve")->assertSessionHas('status');

        $revision = ReportCardRevision::where('student_id', $this->pupil->id)->sole();
        $this->assertSame([$request->id, null], [$revision->grade_change_request_id, $revision->term_reopening_id]);
        $this->assertSame(0, ReportAcknowledgement::current()->where('role', ReportAcknowledgement::GUARDIAN)->count());
        $this->assertSame(1, $this->guardian->notifications()->count());
        $this->assertNotNull(app(ReportCardService::class)->build($this->pupil, $this->terms[0])['revision']);
    }

    public function test_before_release_a_correction_marks_nothing_revised_but_confirmations_are_given_again(): void
    {
        app(ReportCardActionsService::class)->confirm($this->section, $this->terms[0], $this->teacher->user);
        $reopening = $this->openAndApprove();
        $this->saveMath($this->section, $this->pupil, 94);
        $this->actingAs($this->principal->user)->post("/principal/reopenings/{$reopening->id}/close");

        $this->assertSame(0, ReportCardRevision::count());
        $this->assertSame(0, $this->guardian->notifications()->count());
        $this->assertSame(0, ReportAcknowledgement::current()->where('role', ReportAcknowledgement::CLASS_TEACHER)->where('student_id', $this->pupil->id)->count());
    }

    /**
     * Comment and rating are nullable since this PR: a comment or rating first written while a class
     * is reopened exists only as a pending edit. Families' pages and the card must show nothing for
     * it (never the pending text, never "null"), and the PDF must still build.
     */
    public function test_pending_only_comments_and_ratings_are_never_shown_to_families(): void
    {
        $last = $this->terms[3];
        foreach ([1, 2, 3] as $i) {
            app(ResultFreezeService::class)->lock($this->terms[$i], $this->principal->user);
        }
        foreach ($this->terms as $t) {
            $t->refresh();
            $t->update(['results_released' => true]);
        }
        foreach ([$this->terms[0], $last] as $t) {
            ReportCardComment::create(['student_id' => $this->pupil->id, 'term_id' => $t->id, 'staff_id' => $this->teacher->id,
                'comment' => null, 'pending_comment' => 'Unpublished comment']);
        }
        PersonalityRating::create(['student_id' => $this->pupil->id, 'term_id' => $last->id, 'trait' => 'character',
            'rating' => null, 'pending_rating' => 'A', 'rated_by' => $this->teacher->user->id]);
        $studentUser = User::create(['name' => 'Pupil Account', 'email' => 'pupil@test.local', 'password' => Hash::make('password'), 'status' => 'Active']);
        $studentUser->assignRole('student');
        $this->pupil->update(['user_id' => $studentUser->id]);

        $clean = function ($response) {
            $body = $response->assertOk()->getContent();
            $this->assertStringNotContainsString('Unpublished comment', $body);
            $this->assertDoesNotMatchRegularExpression('/>\s*null\s*</i', $body);
        };
        foreach ([$this->terms[0], $last] as $t) {
            $clean($this->actingAs($this->guardian)->get("/guardian/grades?child={$this->pupil->id}&term={$t->id}"));
            $clean($this->actingAs($studentUser)->get("/student/grades?term={$t->id}"));
            $clean($this->actingAs($this->guardian)->get("/guardian/report-cards/{$t->id}?child={$this->pupil->id}"));
            $clean($this->actingAs($studentUser)->get("/student/report-cards/{$t->id}"));
            $clean($this->actingAs($this->principal->user)->get("/report-cards/{$this->section->id}/{$t->id}/{$this->pupil->id}"));
            // The PDF builds (its text is compressed, so only that is checked).
            $this->actingAs($this->guardian)->get("/guardian/grades/report-card?child={$this->pupil->id}&term={$t->id}")
                ->assertOk()->assertHeader('content-type', 'application/pdf');
            $this->actingAs($this->principal->user)->get("/report-cards/{$this->section->id}/{$t->id}/{$this->pupil->id}/pdf")
                ->assertOk()->assertHeader('content-type', 'application/pdf');
        }
        // The card's personality block has no rating for the unpublished trait.
        $this->assertSame([], app(ReportCardService::class)->build($this->pupil, $last)['personality']['ratings']);
    }

    /**
     * Staging, 17 December 2026: "Report card revised" stores `changes` as a number and the Admin audit
     * log page counted it (500). The rows are hash-chained and can't change, so the page reads every
     * shape. One row of every action this feature writes, from the real flow, on the page and in the
     * CSV export.
     */
    public function test_the_admin_audit_log_shows_every_reopen_action(): void
    {
        $admin = $this->makeStaff('admin', 'Admin', 'admin@test.local');
        // A rejected and a cancelled reopen.
        $this->request()->assertSessionHasNoErrors();
        $rejected = TermReopening::latest('id')->first();
        $this->actingAs($this->vp->user)->post("/vp_academic/approvals/reopenings/{$rejected->id}/reject", ['note' => 'Use a grade change.'])->assertSessionHas('status');
        $this->request()->assertSessionHasNoErrors();
        $cancelled = TermReopening::latest('id')->first();
        $this->actingAs($this->principal->user)->post("/principal/reopenings/{$cancelled->id}/cancel")->assertSessionHas('status');

        // An approved one that changes a mark (pass to fail, in a class with an applied promotion), a
        // comment and a rating, on a released and acknowledged card.
        $batch = PromotionBatch::create(['from_section_id' => $this->section->id, 'prepared_by' => $this->registrar->id, 'status' => 'Applied', 'applied_at' => now()]);
        PromotionBatchItem::create(['promotion_batch_id' => $batch->id, 'student_id' => $this->pupil->id, 'action' => 'Promote']);
        ReportCardComment::create(['student_id' => $this->pupil->id, 'term_id' => $this->terms[0]->id, 'staff_id' => $this->teacher->id, 'comment' => 'Steady work.']);
        $this->release();
        $actions = app(ReportCardActionsService::class);
        $actions->confirm($this->section, $this->terms[0], $this->teacher->user);
        $actions->guardianAcknowledge($this->pupil, $this->terms[0], $this->guardian);
        $reopening = $this->openAndApprove();
        $this->saveMath($this->section, $this->pupil, 10)->assertSessionHasNoErrors();
        $this->actingAs($this->teacher->user)->post('/teacher/gradebook/comments', ['student_id' => $this->pupil->id, 'term_id' => $this->terms[0]->id, 'comment' => 'Excellent work.'])
            ->assertSessionHasNoErrors();
        PersonalityRating::create(['student_id' => $this->pupil->id, 'term_id' => $this->terms[0]->id, 'trait' => 'character', 'rating' => 'B', 'pending_rating' => 'A', 'rated_by' => $this->teacher->user->id]);
        $this->actingAs($this->teacher->user)->post("/teacher/gradebook/reopenings/{$reopening->id}/done", ['section_id' => $this->section->id, 'subject_id' => $this->subjectId('MATH')])
            ->assertSessionHas('status');
        $this->actingAs($this->principal->user)->post("/principal/reopenings/{$reopening->id}/close")->assertSessionHas('status');

        $expected = ['Requested reopening', 'Rejected reopening', 'Cancelled reopening', 'Approved reopening', 'Marked corrections done',
            'Re-froze section results', 'Published report-card comment after a reopening', 'Published personality ratings after a reopening',
            'Withdrew report confirmations after a correction', 'Report card revised', 'Promotion outcomes to review after a correction', 'Closed reopening'];
        foreach ($expected as $action) {
            $this->assertGreaterThanOrEqual(1, AuditLog::where('action', $action)->count(), $action);
        }
        $revised = AuditLog::where('action', 'Report card revised')->where('entity_id', $this->pupil->id)->sole();
        $this->assertIsInt($revised->details['changes']);

        // The page: every action listed, each row sensible, no "Assessment #?" for rows without one.
        $page = $this->actingAs($admin->user)->get('/admin/audit-logs?per_page=all')->assertOk();
        foreach ($expected as $action) {
            $page->assertSee($action);
        }
        $html = $page->getContent();
        $this->assertStringNotContainsString('Assessment #?', $html);
        $this->assertStringNotContainsString('student #?', $html);
        $page->assertSee('data-change-count="'.$revised->id.'"', false)->assertSee($revised->details['changes'].' value change(s)');
        $ratings = AuditLog::where('action', 'Published personality ratings after a reopening')->sole();
        $page->assertSee('data-change-lines="'.$ratings->id.'"', false)
            ->assertSee('Student #'.$this->pupil->id.', '.PersonalityRating::TRAITS['character'].':', false)->assertSee('B → A');
        $this->assertSame([['label' => 'Student #'.$this->pupil->id.', '.PersonalityRating::TRAITS['character'], 'from' => 'B', 'to' => 'A', 'value' => null]], $ratings->changeLines());
        $this->assertSame([], $revised->changeLines());
        $this->assertSame('Grades & Assessment', AuditLog::where('action', 'Closed reopening')->sole()->category);
        $this->actingAs($admin->user)->get('/admin/audit-logs?category='.urlencode('Grades & Assessment').'&per_page=all')->assertOk()->assertSee('Closed reopening');

        // The CSV export has every action too.
        $csv = $this->actingAs($admin->user)->get('/admin/audit-logs/export')->assertOk()->streamedContent();
        foreach ($expected as $action) {
            $this->assertStringContainsString($action, $csv, $action);
        }

        // Older shapes of `changes` still read: a field map with from/to, a field map of values, a list with a nested value.
        $shapes = new AuditLog(['action' => 'x', 'details' => ['changes' => ['grace_days' => ['from' => 3, 'to' => 5], 'mode' => 'school', 'list' => [['label' => 'Fee', 'from' => ['a' => 1], 'to' => null]]]]]);
        $this->assertSame([
            ['label' => 'Grace days', 'from' => '3', 'to' => '5', 'value' => null],
            ['label' => 'Mode', 'from' => null, 'to' => null, 'value' => 'school'],
            ['label' => 'List', 'from' => null, 'to' => null, 'value' => '[{"label":"Fee","from":{"a":1},"to":null}]'],
        ], $shapes->changeLines());
    }

    public function test_a_new_year_cant_be_activated_while_a_reopen_is_open(): void
    {
        $id = $this->openAndApprove()->id;
        $next = \App\Models\AcademicYear::create(['year_label' => '2027-2028', 'is_active' => false]);
        $admin = $this->makeStaff('admin', 'Admin', 'admin@test.local');

        $this->actingAs($admin->user)->post("/admin/academic-year/{$next->id}/activate", ['expected' => 0])
            ->assertSessionHas('warning', "Making 2027-2028 the active year waits until the reopen of First (#{$id}) is locked again.");
        $this->assertFalse((bool) $next->fresh()->is_active);
    }

    public function test_a_whole_term_reopen_lists_every_class(): void
    {
        $this->request(['scope' => 'whole', 'sections' => []])->assertSessionHasNoErrors();
        $this->assertSame(2, TermReopening::sole()->sections()->count());
        $this->actingAs($this->principal->user)->get('/principal/governance')->assertOk()->assertSee('data-reopenings', false)->assertSee('Waiting for the VP');
    }
}
