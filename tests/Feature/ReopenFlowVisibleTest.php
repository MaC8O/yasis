<?php

namespace Tests\Feature;

use App\Models\Section;
use App\Models\StaffProfile;
use App\Models\Subject;
use App\Models\TeachingAssignment;
use App\Models\TermReopening;
use App\Models\User;
use App\Notifications\ReopenNotice;
use App\Services\ReportCardActionsService;
use App\Services\ResultFreezeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuildsResults;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * The correction flow after a lock, made visible on Setup & Controls: beside each term of the calendar,
 * "Unlock to fix" (the current term, before release), "Lock again" (after unlocking), "Reopen to fix
 * mistakes" (released, or any older locked term), or the four-step tracker of a reopen in progress;
 * the notices to the VP, the teachers and the Principal; "Lock again" in place of "Freeze again".
 */
class ReopenFlowVisibleTest extends TestCase
{
    use BuildsResults, RefreshDatabase, SeedsCoreData;

    private StaffProfile $principal;

    private StaffProfile $vp;

    private StaffProfile $maths;

    private StaffProfile $english;

    private StaffProfile $homeroom;

    private Section $section;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->seedYearWithTerms();
        $this->principal = $this->makeStaff('principal', 'Principal');
        $this->vp = $this->makeStaff('vp_academic', 'VP_Academic', 'vp@test.local');
        $this->maths = $this->makeStaff('teacher', 'Teacher', 'maths@test.local');
        $this->english = $this->makeStaff('teacher', 'Teacher', 'english@test.local');
        $this->homeroom = $this->makeStaff('teacher', 'Teacher', 'homeroom@test.local');

        $this->section = $this->levelSection('Grade 2-A', '2');
        $this->section->update(['homeroom_teacher_id' => $this->homeroom->id]);
        TeachingAssignment::create(['section_id' => $this->section->id, 'subject_id' => $this->subjectId('MATH'), 'teacher_id' => $this->maths->id]);
        TeachingAssignment::create(['section_id' => $this->section->id, 'subject_id' => $this->subjectId('ENG'), 'teacher_id' => $this->english->id]);
        $this->setMarks($this->pupil('Sample Pupil', $this->section), $this->section, $this->terms[0], array_fill_keys(self::KG_CODES, 80));

        app(ResultFreezeService::class)->lock($this->terms[0], $this->principal->user);
        $this->terms[0]->refresh();
    }

    private function subjectId(string $code): int
    {
        return Subject::where('code', $code)->whereNull('department_id')->value('id');
    }

    private function page()
    {
        return $this->actingAs($this->principal->user)->get('/principal/governance')->assertOk();
    }

    /** The calendar row of actions under a term, or '' when there is none. */
    private function row(string $html, int $termId): string
    {
        return preg_match('/<tr[^>]*data-term-actions="'.$termId.'".*?<\/tr>/s', $html, $m) ? $m[0] : '';
    }

    private function release(): void
    {
        app(ReportCardActionsService::class)->setPrincipalRelease($this->terms[0], true, $this->principal->user);
        $this->terms[0]->update(['results_released' => true]);
    }

    private function notices(StaffProfile|User $who, string $kind)
    {
        $user = $who instanceof StaffProfile ? $who->user : $who;

        return $user->notifications()->get()->filter(fn ($n) => ($n->data['kind'] ?? null) === $kind)->values();
    }

    private function done(TermReopening $r, StaffProfile $teacher, string $code)
    {
        return $this->actingAs($teacher->user)->post("/teacher/gradebook/reopenings/{$r->id}/done", ['section_id' => $this->section->id, 'subject_id' => $this->subjectId($code)]);
    }

    public function test_the_current_term_locked_before_release_shows_unlock_to_fix_then_lock_again(): void
    {
        $html = $this->page()->assertSee('data-correction-flow-line', false)
            ->assertSee('Found a mistake after locking? Reopen the term or class, the VP approves, teachers fix it, then lock it again.')->getContent();
        $row = $this->row($html, $this->terms[0]->id);
        $this->assertStringContainsString('data-unlock-to-fix', $row);
        $this->assertStringContainsString('href="#unlock-reason"', $row);
        $this->assertStringContainsString('Unlock to fix', $row);
        $this->assertStringNotContainsString('data-reopen-to-fix', $row);
        $this->assertStringContainsString('Unlock First to fix', $html);
        // Terms that were never locked have no row of actions.
        $this->assertSame('', $this->row($html, $this->terms[1]->id));

        $this->actingAs($this->principal->user)->post("/principal/governance/terms/{$this->terms[0]->id}/unlock", ['reason' => 'A wrong mark (invented).'])->assertSessionHasNoErrors();
        $html = $this->page()->getContent();
        $row = $this->row($html, $this->terms[0]->id);
        $this->assertStringContainsString('data-lock-again', $row);
        $this->assertStringContainsString('href="#lock-term"', $row);
        $this->assertStringNotContainsString('data-unlock-to-fix', $row);
        $this->assertStringContainsString('id="lock-term"', $html);
        $this->assertMatchesRegularExpression('/data-lock-term>Lock First again</', $html);
    }

    public function test_a_released_term_never_shows_unlock_and_offers_the_reopen(): void
    {
        $this->release();
        $html = $this->page()->getContent();
        $row = $this->row($html, $this->terms[0]->id);
        $this->assertStringContainsString('data-reopen-to-fix', $row);
        $this->assertStringContainsString('reopen_term='.$this->terms[0]->id.'#reopen-request', html_entity_decode($row));
        $this->assertStringNotContainsString('Unlock', $row);
        $this->assertStringNotContainsString('id="unlock-reason"', $html);
        $this->assertStringNotContainsString('data-unlock-to-fix', $html);

        // The server refuses it too.
        $this->actingAs($this->principal->user)->post("/principal/governance/terms/{$this->terms[0]->id}/unlock", ['reason' => 'x'])->assertSessionHas('warning');
        $this->assertTrue($this->terms[0]->fresh()->is_locked);

        // The button opens the request with that term chosen.
        $this->actingAs($this->principal->user)->get('/principal/governance?reopen_term='.$this->terms[0]->id)
            ->assertSee('id="reopen-request"', false)
            ->assertSee('<option value="'.$this->terms[0]->id.'" selected>', false);
    }

    public function test_an_older_locked_term_shows_reopen_not_unlock_even_before_release(): void
    {
        // Term 2 is running now: Term 1 is an older locked term, not released.
        $this->terms[0]->update(['start_date' => today()->subWeeks(12), 'end_date' => today()->subWeeks(3)]);
        $this->terms[1]->update(['start_date' => today()->subWeeks(3)->addDay(), 'end_date' => today()->addWeeks(6)]);
        $html = $this->page()->getContent();
        $row = $this->row($html, $this->terms[0]->id);
        $this->assertFalse((bool) $this->terms[0]->fresh()->results_released);
        $this->assertStringContainsString('data-reopen-to-fix', $row);
        $this->assertStringNotContainsString('Unlock', $row);
        $this->assertStringNotContainsString('data-unlock-to-fix', $html);

        $this->actingAs($this->principal->user)->post("/principal/governance/terms/{$this->terms[0]->id}/unlock", ['reason' => 'x'])->assertSessionHas('warning');
        $this->assertTrue($this->terms[0]->fresh()->is_locked);
    }

    public function test_the_tracker_follows_the_reopen_and_the_three_notices_go_to_the_right_people(): void
    {
        $this->release();
        $this->actingAs($this->principal->user)->post('/principal/reopenings', [
            'term_id' => $this->terms[0]->id, 'scope' => 'classes', 'sections' => [$this->section->id], 'reason' => 'Maths marks for the wrong exam (invented).',
        ])->assertSessionHasNoErrors();
        $r = TermReopening::sole();

        // 1. Requested: the VP is told; the tracker replaces the button, waiting for the VP.
        $this->assertCount(1, $this->notices($this->vp, ReopenNotice::REQUESTED));
        $this->assertStringContainsString('Grade 2-A', $this->notices($this->vp, ReopenNotice::REQUESTED)[0]->data['body']);
        foreach ([$this->principal, $this->maths, $this->english, $this->homeroom] as $who) {
            $this->assertCount(0, $who->user->notifications);
        }
        $row = $this->row($this->page()->getContent(), $this->terms[0]->id);
        $this->assertStringContainsString('data-reopen-tracker="'.$r->id.'"', $row);
        $this->assertStringContainsString('data-current-step="2"', $row);
        $this->assertStringContainsString('Waiting for the VP Academic', $row);
        $this->assertStringContainsString('Principal Test User', $row);
        $this->assertStringNotContainsString('data-reopen-to-fix', $row);
        $this->assertSame(1, substr_count($row, 'aria-current="step"'));

        // 2. Approved: the subject teachers and the class teacher are told, once each.
        $this->actingAs($this->vp->user)->post("/vp_academic/approvals/reopenings/{$r->id}/approve")->assertSessionHas('status');
        foreach ([$this->maths, $this->english, $this->homeroom] as $who) {
            $this->assertCount(1, $this->notices($who, ReopenNotice::APPROVED));
        }
        $this->assertStringContainsString('Grade 2-A', $this->notices($this->maths, ReopenNotice::APPROVED)[0]->data['title']);
        $this->assertCount(0, $this->notices($this->principal, ReopenNotice::APPROVED));
        $this->assertCount(0, $this->notices($this->vp, ReopenNotice::APPROVED));
        $row = $this->row($this->page()->getContent(), $this->terms[0]->id);
        $this->assertStringContainsString('data-current-step="3"', $row);
        $this->assertStringContainsString('Vp_academic Test User', $row);
        $this->assertStringContainsString('0 of 2 subjects done', $row);

        // 3. One subject done: counted, the Principal not told yet.
        $this->done($r, $this->maths, 'MATH')->assertSessionHas('status');
        $row = $this->row($this->page()->getContent(), $this->terms[0]->id);
        $this->assertStringContainsString('1 of 2 subjects done', $row);
        $this->assertCount(0, $this->notices($this->principal, ReopenNotice::CLASS_READY));

        // 4. Every subject done: ready to lock again, and the Principal is told once.
        $this->done($r, $this->english, 'ENG')->assertSessionHas('status');
        $this->done($r, $this->english, 'ENG')->assertSessionHas('status');
        $ready = $this->notices($this->principal, ReopenNotice::CLASS_READY);
        $this->assertCount(1, $ready);
        $this->assertSame('Grade 2-A is ready to lock again', $ready[0]->data['title']);
        $this->assertStringEndsWith("/principal/reopenings/{$r->id}", $ready[0]->data['url']);
        $row = $this->row($this->page()->getContent(), $this->terms[0]->id);
        $this->assertStringContainsString('data-current-step="4"', $row);
        $this->assertStringContainsString('2 of 2 subjects done', $row);
        $this->assertStringContainsString('Review and lock again', $row);
        $this->assertSame(3, substr_count($row, 'data-step-state="done"'));

        // The summary page says "Lock again"; once locked again the tracker is gone and the button is back.
        $this->actingAs($this->principal->user)->get("/principal/reopenings/{$r->id}")
            ->assertSee('Before you lock again')->assertSee('Lock again')->assertDontSee('Freeze again')->assertDontSee('freeze again');
        $this->actingAs($this->principal->user)->post("/principal/reopenings/{$r->id}/close")->assertSessionHas('status');
        $row = $this->row($this->page()->assertDontSee('Review and freeze again')->getContent(), $this->terms[0]->id);
        $this->assertStringNotContainsString('data-reopen-tracker', $row);
        $this->assertStringContainsString('data-reopen-to-fix', $row);
    }

    public function test_a_rejected_reopen_tells_no_teacher(): void
    {
        $this->actingAs($this->principal->user)->post('/principal/reopenings', [
            'term_id' => $this->terms[0]->id, 'scope' => 'whole', 'reason' => 'Invented reason.',
        ])->assertSessionHasNoErrors();
        $this->assertStringContainsString('every class', $this->notices($this->vp, ReopenNotice::REQUESTED)[0]->data['body']);
        $this->actingAs($this->vp->user)->post('/vp_academic/approvals/reopenings/'.TermReopening::sole()->id.'/reject', ['note' => 'Not needed.'])->assertSessionHas('status');
        foreach ([$this->maths, $this->english, $this->homeroom] as $who) {
            $this->assertCount(0, $who->user->notifications);
        }
        // Back to the button on the calendar (the current term before release: Unlock to fix).
        $this->assertStringContainsString('data-unlock-to-fix', $this->row($this->page()->getContent(), $this->terms[0]->id));
    }
}
