<?php

namespace Tests\Feature;

use App\Exceptions\ActionRefused;
use App\Models\Assessment;
use App\Models\AssessmentCategory;
use App\Models\AuditLog;
use App\Models\DocumentRequest;
use App\Models\Enrollment;
use App\Models\Grade;
use App\Models\GradeChangeRequest;
use App\Models\Section;
use App\Models\StaffProfile;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Term;
use App\Models\TermReopening;
use App\Models\TermReopeningSection;
use App\Services\ResultRevisionService;
use App\Services\TwoKeyApprovalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * Two people deciding the same grade change or transcript: the first decision wins, and the second
 * person sees what happened. A stale copy of the request stands for the page or click that came late.
 */
class TwoKeyOverlapTest extends TestCase
{
    use RefreshDatabase, SeedsCoreData;

    private StaffProfile $teacher;

    private StaffProfile $registrar;

    private StaffProfile $vp;

    private StaffProfile $principal;

    private Student $student;

    private Section $section;

    private Term $term;

    private Assessment $assessment;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $department = $this->seedDepartment();
        $this->term = $this->seedAcademicCalendar();
        foreach (['teacher' => 'Teacher', 'registrar' => 'Registrar', 'vp' => 'VP_Academic', 'principal' => 'Principal'] as $key => $type) {
            $this->{$key} = $this->makeStaff(strtolower($type), $type, "{$key}@test.local");
            $this->{$key}->user->update(['name' => "Invented {$type}"]);
        }
        $this->section = Section::create(['academic_year_id' => $this->term->academic_year_id, 'department_id' => $department->id, 'name' => 'Grade 9-A', 'capacity' => 35]);
        $this->student = Student::create(['student_id_number' => 'TK-1', 'name' => 'Two Keys', 'admission_date' => now()->subYear(), 'department_id' => $department->id, 'enrollment_status' => 'Enrolled', 'religion' => 'Invented religion']);
        Enrollment::create(['student_id' => $this->student->id, 'section_id' => $this->section->id, 'status' => 'Active']);
        $subject = Subject::create(['code' => 'MATH9', 'name' => 'Mathematics', 'department_id' => $department->id]);
        $category = AssessmentCategory::create(['section_id' => $this->section->id, 'subject_id' => $subject->id, 'term_id' => $this->term->id, 'name' => 'Test', 'weight_pct' => 100]);
        $this->assessment = Assessment::create(['category_id' => $category->id, 'name' => 'Term Test', 'max_score' => 100]);
        Grade::create(['assessment_id' => $this->assessment->id, 'student_id' => $this->student->id, 'score' => 58, 'entered_by' => $this->teacher->id]);
        $this->term->update(['is_locked' => true]);
    }

    private function change(string $status = 'Pending'): GradeChangeRequest
    {
        return GradeChangeRequest::create(['assessment_id' => $this->assessment->id, 'student_id' => $this->student->id, 'term_id' => $this->term->id, 'old_score' => 58, 'new_score' => 85,
            'reason' => 'Invented reason', 'status' => $status, 'requested_by' => $this->teacher->id] + ($status === 'Pending' ? [] : ['vp_approved_by' => $this->vp->id, 'vp_approved_at' => now()]));
    }

    private function transcript(string $status = 'Pending Approval'): DocumentRequest
    {
        return DocumentRequest::create(['student_id' => $this->student->id, 'type' => 'Transcript', 'status' => $status, 'prepared_by' => $this->registrar->id]
            + ($status === 'Approved' ? ['approved_by' => $this->vp->id, 'approved_at' => now()] : []));
    }

    /** The second click: refused with these words, and nothing at all is written. */
    private function assertTooLate(callable $act, string $words): void
    {
        $rows = fn () => array_map(fn ($t) => DB::table($t)->orderBy('id')->get()->toJson(), ['grade_change_requests', 'document_requests', 'grades', 'audit_logs', 'notifications']);
        $before = $rows();
        try {
            $act(app(TwoKeyApprovalService::class));
            $this->fail('The second decision was accepted.');
        } catch (ActionRefused $e) {
            $this->assertStringContainsString($words, $e->getMessage());
            $this->assertStringEndsWith('Nothing was changed.', $e->getMessage());
        }
        $this->assertSame($before, $rows());
    }

    public function test_a_grade_change_is_decided_once_by_each_key(): void
    {
        $stale = $this->change();
        $this->actingAs($this->vp->user)->post("/vp_academic/approvals/grade-changes/{$stale->id}/approve")->assertSessionHas('status');
        $said = 'already approved by the VP (Invented VP_Academic) on '.now()->format('j M Y');
        $this->assertTooLate(fn ($s) => $s->vpDecideGradeChange($stale, false, $this->vp->user), $said);
        $this->assertTooLate(fn ($s) => $s->vpDecideGradeChange($stale, true, $this->vp->user), $said);
        $this->assertTooLate(fn ($s) => $s->cancelGradeChange($stale, $this->teacher->user), $said);

        $stale = $stale->fresh();
        $this->actingAs($this->principal->user)->post("/principal/approvals/grade-changes/{$stale->id}/approve")->assertSessionHas('status');
        $said = 'already approved and applied by the Principal (Invented Principal)';
        $this->assertTooLate(fn ($s) => $s->applyGradeChange($stale, $this->principal->user), $said);
        $this->assertTooLate(fn ($s) => $s->principalRejectGradeChange($stale, $this->principal->user), $said);
        $this->assertSame(['Applied', 85.0], [$stale->fresh()->status, (float) Grade::sole()->score]);
        $this->assertSame(1, AuditLog::where('action', 'Principal co-approved and applied grade change')->count());

        // On the page it is a message, not an error page.
        $this->from('/principal/approvals')->followingRedirects()->post("/principal/approvals/grade-changes/{$stale->id}/reject")->assertOk()->assertSee($said);
    }

    public function test_a_rejected_or_cancelled_grade_change_never_reaches_the_mark(): void
    {
        $stale = $this->change('VP_Approved');
        $this->actingAs($this->principal->user)->post("/principal/approvals/grade-changes/{$stale->id}/reject")->assertSessionHas('status');
        $this->assertTooLate(fn ($s) => $s->applyGradeChange($stale, $this->principal->user), 'already rejected by the Principal');

        $second = $this->change();
        app(TwoKeyApprovalService::class)->cancelGradeChange($second, $this->teacher->user);
        $this->assertTooLate(fn ($s) => $s->vpDecideGradeChange($second->replicate()->setAttribute('id', $second->id), true, $this->vp->user), 'already cancelled by the teacher who asked for it (Invented Teacher)');
        $this->assertSame(58.0, (float) Grade::sole()->score);
    }

    public function test_a_transcript_is_decided_once_by_each_key(): void
    {
        $draft = $this->transcript('Draft');
        $stale = $draft->replicate()->setAttribute('id', $draft->id);
        $this->actingAs($this->registrar->user)->post("/registrar/documents/{$draft->id}/submit-for-approval")->assertSessionHas('status');
        $this->assertTooLate(fn ($s) => $s->submitTranscript($stale, $this->registrar->user), 'already submitted for approval');

        $this->actingAs($this->vp->user)->post("/vp_academic/approvals/transcripts/{$draft->id}/approve")->assertSessionHas('status');
        $said = 'This transcript was already approved by the VP (Invented VP_Academic)';
        $this->assertTooLate(fn ($s) => $s->vpDecideTranscript($draft, false, $this->vp->user), $said);
        // A late Submit can't send it back to the start.
        $this->assertTooLate(fn ($s) => $s->submitTranscript($stale, $this->registrar->user), $said);

        $this->actingAs($this->principal->user)->post("/principal/approvals/transcripts/{$draft->id}/reject", ['reason' => 'Invented reason'])->assertSessionHas('status');
        $this->assertTooLate(fn ($s) => $s->principalDecideTranscript($draft, true, $this->principal->user), 'already returned by the Principal (Invented Principal)');
        $this->assertSame(['Returned', 'Invented reason'], [$draft->fresh()->status, $draft->fresh()->return_reason]);

        $ready = $this->transcript('Approved');
        $this->post("/principal/approvals/transcripts/{$ready->id}/approve")->assertSessionHas('status');
        $this->assertTooLate(fn ($s) => $s->principalDecideTranscript($ready, false, $this->principal->user, 'Late'), 'already approved by the Principal');
        $this->assertSame(['Ready', null], [$ready->fresh()->status, $ready->fresh()->return_reason]);
    }

    public function test_the_second_key_still_waits_for_the_first(): void
    {
        $change = $this->change();
        $doc = $this->transcript();
        $draft = $this->transcript('Draft');
        $certificate = DocumentRequest::create(['student_id' => $this->student->id, 'type' => 'Completion Certificate', 'status' => 'Approved', 'prepared_by' => $this->registrar->id]);
        foreach (['approve', 'reject'] as $what) {
            $this->actingAs($this->principal->user)->post("/principal/approvals/grade-changes/{$change->id}/{$what}")->assertForbidden();
            foreach ([$doc, $draft, $certificate] as $d) {
                $this->post("/principal/approvals/transcripts/{$d->id}/{$what}")->assertForbidden();
            }
            $this->actingAs($this->vp->user)->post("/vp_academic/approvals/transcripts/{$draft->id}/{$what}")->assertForbidden();
        }
        $this->assertSame(['Pending', 'Pending Approval', 'Draft'], [$change->fresh()->status, $doc->fresh()->status, $draft->fresh()->status]);
    }

    public function test_a_transcript_waits_for_a_reopen_but_can_be_returned(): void
    {
        $reopening = TermReopening::create(['term_id' => $this->term->id, 'reason' => 'Invented', 'status' => TermReopening::APPROVED, 'requested_by' => $this->principal->user->id, 'requested_at' => now()]);
        TermReopeningSection::create(['term_reopening_id' => $reopening->id, 'section_id' => $this->section->id]);
        $doc = $this->transcript();
        $this->actingAs($this->vp->user)->post("/vp_academic/approvals/transcripts/{$doc->id}/approve")->assertSessionHas('warning', fn ($w) => str_contains($w, 'waits until the reopen'));
        $this->assertSame('Pending Approval', $doc->fresh()->status);
        $this->post("/vp_academic/approvals/transcripts/{$doc->id}/reject")->assertSessionHas('status');
        $this->assertSame('Returned', $doc->fresh()->status);

        // The Principal's key waits too, and so does a grade change: the class's marks are half corrected.
        $second = $this->transcript('Approved');
        $change = $this->change('VP_Approved');
        $this->actingAs($this->principal->user)->post("/principal/approvals/transcripts/{$second->id}/approve")->assertSessionHas('warning', fn ($w) => str_contains($w, "Two Keys's transcript waits until the reopen"));
        $this->post("/principal/approvals/grade-changes/{$change->id}/approve")->assertSessionHas('warning', fn ($w) => str_contains($w, 'This grade change waits until the reopen'));
        $this->assertSame(['Approved', 'VP_Approved', 58.0], [$second->fresh()->status, $change->fresh()->status, (float) Grade::sole()->score]);
    }

    public function test_asking_for_a_grade_change_locks_the_term_before_looking_for_a_reopen(): void
    {
        $this->mock(\App\Services\TeacherScope::class)->shouldReceive('assertTeaches');
        $queries = [];
        DB::listen(function ($q) use (&$queries) {
            $queries[] = $q->sql;
        });
        $this->actingAs($this->teacher->user)->post('/teacher/gradebook/change-requests', ['assessment_id' => $this->assessment->id, 'student_id' => $this->student->id, 'new_score' => 80, 'reason' => 'Invented'])->assertSessionHas('status');
        $at = fn (string $like) => collect($queries)->search(fn ($q) => (bool) preg_match($like, $q));
        $lock = $at('/from `terms`.*for update$/');
        $this->assertTrue($lock !== false && $lock < $at('/from `term_reopenings`/') && $lock < $at('/from `grade_change_requests`/'));
    }

    public function test_a_grade_change_that_fails_partway_saves_nothing(): void
    {
        $change = $this->change('VP_Approved');
        $audits = AuditLog::count();
        $this->mock(ResultRevisionService::class, function ($m) {
            $m->shouldReceive('snapshot')->andReturn([]);
            $m->shouldReceive('diff')->andThrow(new \RuntimeException('Failed partway (test).'));
        });
        $this->actingAs($this->principal->user)->post("/principal/approvals/grade-changes/{$change->id}/approve")->assertStatus(500);
        $this->assertSame(['VP_Approved', 58.0, $audits], [$change->fresh()->status, (float) Grade::sole()->score, AuditLog::count()]);
    }

    public function test_each_decision_locks_the_request_and_applying_locks_the_terms_first(): void
    {
        $change = $this->change('VP_Approved');
        $change->load('term');
        $actor = $this->principal->user;
        $actor->load('staffProfile');
        $queries = [];
        DB::listen(function ($q) use (&$queries) {
            $queries[] = $q->sql;
        });
        app(TwoKeyApprovalService::class)->applyGradeChange($change, $actor);
        // Nothing is read before the two locks, so everything after them is read as it is now.
        $this->assertMatchesRegularExpression('/from `terms`.*for update$/', $queries[0]);
        $this->assertMatchesRegularExpression('/from `grade_change_requests`.*for update$/', $queries[1]);

        $doc = $this->transcript('Approved');
        $queries = [];
        app(TwoKeyApprovalService::class)->principalDecideTranscript($doc, true, $actor);
        $this->assertMatchesRegularExpression('/from `document_requests`.*for update$/', $queries[0]);
    }

    public function test_the_vps_approvals_page_does_not_load_private_student_fields(): void
    {
        $this->change();
        $this->transcript();
        $page = $this->actingAs($this->vp->user)->get('/vp_academic/approvals')->assertOk()->assertSee('Two Keys');
        foreach (['transcripts', 'gradeChanges'] as $list) {
            $this->assertArrayNotHasKey('religion', $page->viewData($list)->sole()->student->getAttributes());
        }
    }
}
