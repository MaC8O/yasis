<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Guardian;
use App\Models\ReportAcknowledgement;
use App\Models\ReportRule;
use App\Models\Section;
use App\Models\StaffProfile;
use App\Models\Student;
use App\Models\User;
use App\Services\RegistrarReviewService;
use App\Services\ResultFreezeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Feature\Concerns\BuildsResults;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * Phase 10b: the Registrar reviews each class's term results between the Principal's lock and the
 * release (audited; stops counting after a relock or a re-freeze); the release warns about classes
 * not reviewed, or is refused with registrar_review = require (L9); the Top three page lists
 * places 1-3 per class from the stored positions, ties included (L10), provisional while open.
 */
class RegistrarReviewTest extends TestCase
{
    use BuildsResults, RefreshDatabase, SeedsCoreData;

    private StaffProfile $registrar;

    private StaffProfile $principal;

    private Section $section;

    /** @var array<string, Student> */
    private array $pupils = [];

    private const CONTROLS = ['promotion_window_open' => '1', 'transcript_issuance_enabled' => '0', 'principal_may_assist_registration' => '1', 'acknowledge_empty_categories' => '1'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->seedYearWithTerms();
        $this->registrar = $this->makeStaff('registrar', 'Registrar', 'registrar@test.local');
        $this->principal = $this->makeStaff('principal', 'Principal', 'principal@test.local');
        $this->section = $this->levelSection('Grade 2-A', '2');
        // Two students tie at the top; dense positions: 1, 1, 2, 3.
        foreach (['Aye Example' => 82, 'Bo Example' => 82, 'Chit Example' => 70, 'Daw Example' => 60] as $name => $math) {
            $this->pupils[$name] = $this->pupil($name, $this->section);
            $this->setMarks($this->pupils[$name], $this->section, $this->terms[0], array_merge(self::KG_EXAMPLE, ['MATH' => $math]));
            $this->setMarks($this->pupils[$name], $this->section, $this->terms[1], array_merge(self::KG_EXAMPLE, ['MATH' => 100 - $math]));
        }
    }

    private function lock(int $term = 1): void
    {
        app(ResultFreezeService::class)->lock($this->terms[$term - 1], $this->principal->user);
    }

    private function review(?string $note = null, int $term = 1)
    {
        return $this->actingAs($this->registrar->user)->post("/results-review/{$this->section->id}/{$this->terms[$term - 1]->id}", ['note' => $note]);
    }

    private function reviewPage(User $user, int $term = 1)
    {
        return $this->actingAs($user)->get("/results-review?section={$this->section->id}&term={$this->terms[$term - 1]->id}");
    }

    private function release(array $extra = [])
    {
        return $this->actingAs($this->principal->user)->put('/principal/governance', self::CONTROLS + ['grade_lock' => '1', 'results_released' => '1'] + $extra);
    }

    // ── The review ─────────────────────────────────────────────────────────

    public function test_the_registrar_reviews_a_locked_class_and_it_is_recorded_and_audited(): void
    {
        // Before the lock: refused, nothing recorded.
        $this->review()->assertSessionHas('warning', fn ($m) => str_contains($m, "isn't locked yet"));
        $this->assertSame(0, ReportAcknowledgement::where('role', 'registrar')->count());
        $this->reviewPage($this->registrar->user)->assertOk()->assertSee('You can review once the Principal has locked');

        $this->lock();
        $page = $this->reviewPage($this->registrar->user)->assertOk()
            ->assertSee('data-review-status="not-reviewed"', false)->assertSee('Mark Grade 2-A, First as reviewed');
        $page->assertSeeInOrder(['MATH', 'Aye Example', '82', 'Bo Example', '82', 'Chit Example', '70', 'Daw Example', '60']);

        $this->review('Checked Maths against the exam scripts.')->assertSessionHas('status');
        $row = ReportAcknowledgement::where('role', ReportAcknowledgement::REGISTRAR)->sole();
        $this->assertSame([$this->section->id, $this->terms[0]->id, $this->registrar->user->id, null, 'Checked Maths against the exam scripts.'],
            [$row->section_id, $row->term_id, $row->user_id, $row->student_id, $row->note]);
        $this->assertNotNull($row->result_freeze_id);
        $audit = AuditLog::where('action', 'Reviewed class results')->sole();
        $this->assertSame([$this->registrar->user->id, 'Section', $this->section->id], [$audit->user_id, $audit->entity_type, $audit->entity_id]);
        $this->assertSame('Checked Maths against the exam scripts.', $audit->details['note']);

        $this->reviewPage($this->registrar->user)->assertSee('data-review-status="reviewed"', false)
            ->assertSee('Reviewed by Registrar Test User')->assertSee('Checked Maths against the exam scripts.');
        // The VP and the Principal see the same, read-only.
        $vp = $this->makeStaff('vp_academic', 'VP_Academic', 'vp@test.local');
        foreach ([$vp->user, $this->principal->user] as $user) {
            $this->reviewPage($user)->assertOk()->assertSee('Reviewed by Registrar Test User')
                ->assertSee('Aye Example')->assertDontSee('Withdraw my review')->assertDontSee('name="note"', false);
        }
        // Twice: refused.
        $this->review()->assertSessionHas('warning', fn ($m) => str_contains($m, 'already reviewed'));
    }

    public function test_a_review_stops_counting_after_a_relock_or_a_re_freeze_and_can_be_withdrawn(): void
    {
        $this->lock();
        $this->review()->assertSessionHas('status');
        $reviews = app(RegistrarReviewService::class);
        $this->assertTrue($reviews->status($this->section, $this->terms[0])['current']);

        // Unlocked and locked again: a new freeze, so the marks the Registrar saw may have changed.
        $this->travel(1)->minutes();
        app(ResultFreezeService::class)->unlock($this->terms[0], $this->principal->user);
        $this->lock();
        $status = $reviews->status($this->section, $this->terms[0]->fresh());
        $this->assertFalse($status['current']);
        $this->assertStringContainsString('unlocked after this review', $status['stale']);
        $this->flushSession();
        $this->reviewPage($this->registrar->user)->assertSee('data-review-status="stale"', false)->assertSee('it no longer counts');

        // Reviewed again; then a grade change re-freezes the class.
        $this->review()->assertSessionHas('status');
        $this->assertTrue($reviews->status($this->section, $this->terms[0])['current']);
        $this->travel(1)->minutes();
        app(ResultFreezeService::class)->refreezeSection($this->section, $this->terms[0], $this->principal->user, 'Approved grade change');
        $status = $reviews->status($this->section, $this->terms[0]);
        $this->assertFalse($status['current']);
        $this->assertStringContainsString('re-frozen', $status['stale']);
        $this->assertSame(['Grade 2-A'], array_column($reviews->unreviewedSections($this->terms[0]), 'section'));

        // Withdrawn (audited); nothing left to withdraw afterwards.
        $this->flushSession();
        $this->actingAs($this->registrar->user)->post("/results-review/{$this->section->id}/{$this->terms[0]->id}/withdraw")->assertSessionHas('status');
        $this->assertSame(0, ReportAcknowledgement::current()->where('role', 'registrar')->count());
        $this->assertSame(1, AuditLog::where('action', 'Withdrew class results review')->count());
    }

    public function test_only_the_registrar_reviews_and_teachers_guardians_and_students_see_neither_page(): void
    {
        $this->lock();
        $url = "/results-review/{$this->section->id}/{$this->terms[0]->id}";
        $vp = $this->makeStaff('vp_academic', 'VP_Academic', 'vp@test.local');
        $teacher = $this->makeStaff('teacher', 'Teacher', 'teacher@test.local');
        $this->section->update(['homeroom_teacher_id' => $teacher->id]);
        $guardian = User::create(['name' => 'Parent Example', 'email' => 'parent@test.local', 'password' => Hash::make('password'), 'status' => 'Active']);
        $guardian->assignRole('guardian');
        Guardian::create(['user_id' => $guardian->id, 'relationship' => 'Mother', 'phone' => '09'])->students()->attach($this->pupils['Aye Example']->id, ['is_primary' => true]);
        $student = User::create(['name' => 'Aye Example', 'email' => 'aye@test.local', 'password' => Hash::make('password'), 'status' => 'Active']);
        $student->assignRole('student');
        $this->pupils['Aye Example']->update(['user_id' => $student->id]);

        foreach ([$vp->user, $this->principal->user, $teacher->user, $guardian, $student] as $user) {
            $this->actingAs($user)->post($url, ['note' => 'x'])->assertForbidden();
        }
        foreach ([$teacher->user, $guardian, $student] as $user) {
            $this->actingAs($user)->get('/results-review')->assertForbidden();
            $this->actingAs($user)->get('/results/top-three')->assertForbidden();
        }
        foreach ([$this->registrar->user, $vp->user, $this->principal->user] as $user) {
            $this->actingAs($user)->get('/results/top-three')->assertOk();
        }
        $this->assertSame(0, ReportAcknowledgement::where('role', 'registrar')->count());
    }

    // ── The Principal's release ─────────────────────────────────────────────

    public function test_with_warn_releasing_warns_about_classes_not_reviewed(): void
    {
        ReportRule::where('key', 'registrar_review')->update(['value' => 'warn']);
        $this->lock();
        $this->actingAs($this->principal->user)->get('/principal/governance')->assertOk()
            ->assertSee('data-unreviewed-sections', false)->assertSee('Not reviewed by the Registrar yet: 1 class')->assertSee('Grade 2-A');

        $this->release()->assertSessionHas('status')->assertSessionHas('warning');
        // QA suggestion: each kind of problem on its own line, the unreviewed classes included.
        $warnings = session('warning');
        $this->assertIsArray($warnings);
        $this->assertSame(['First results are released, but these classes have report cards the class teacher has not confirmed: Grade 2-A (4 of 4).',
            "First results are released, but the Registrar hasn't reviewed these classes: Grade 2-A."], $warnings);
        $this->actingAs($this->principal->user)->get('/principal/governance')->assertOk()
            ->assertSeeInOrder(['data-flash-list', '<li>First results are released, but these classes', "<li>First results are released, but the Registrar hasn&#039;t reviewed"], false);
        $this->assertTrue($this->terms[0]->fresh()->results_released);
    }

    public function test_by_default_the_release_is_refused_until_every_class_is_reviewed(): void
    {
        // L9 (the school, 3 December 2026): results aren't released until the Registrar has verified them.
        $this->assertSame(['require', null], [ReportRule::value('registrar_review'), ReportRule::where('key', 'registrar_review')->value('pending_question')]);
        $this->lock();
        $this->actingAs($this->principal->user)->get('/principal/governance')->assertOk()->assertSee('Releasing is refused until every class is reviewed');

        $this->release(['promotion_window_open' => '0'])->assertSessionHas('warning', fn ($m) => str_contains($m, "can't be released yet") && str_contains($m, 'Grade 2-A'));
        $this->assertFalse($this->terms[0]->fresh()->results_released);
        $this->assertTrue($this->terms[0]->fresh()->is_locked);
        $this->assertSame('1', \App\Models\SystemSetting::get('promotion_window_open', '1')); // nothing on the form changed

        $this->flushSession();
        $this->review()->assertSessionHas('status');
        $this->flushSession();
        // Released; only the class teacher's unconfirmed cards are still mentioned.
        $this->release()->assertSessionHas('status');
        $this->assertStringNotContainsString('Registrar', implode(' ', (array) session('warning')));
        $this->assertTrue($this->terms[0]->fresh()->results_released);
    }

    // ── Top three ─────────────────────────────────────────────────────────

    public function test_top_three_shows_tied_places_frozen_and_provisional(): void
    {
        $this->lock();
        $registrar = $this->registrar->user;

        // Term 1, frozen: Aye and Bo tie for 1st, Chit is 2nd, Daw 3rd (dense).
        $page = $this->actingAs($registrar)->get("/results/top-three?term={$this->terms[0]->id}")->assertOk()
            ->assertSee('data-frozen', false)->assertDontSee('data-provisional', false)
            ->assertSee('Tied: 2 students share this place.');
        $page->assertSeeInOrder(['data-place="1"', 'Aye Example', 'Bo Example', 'data-place="2"', 'Chit Example', 'data-place="3"', 'Daw Example'], false);

        // Term 2 is open: live positions, provisional. Its Maths marks are reversed (100 − Term 1): Daw (40) passes and is
        // first; Chit (30), Aye and Bo (18) fail Maths, so they aren't ranked and the top three leaves them out (L7).
        $this->actingAs($registrar)->get("/results/top-three?term={$this->terms[1]->id}")->assertOk()
            ->assertSee('data-provisional', false)->assertDontSee('data-frozen', false)
            ->assertSeeInOrder(['data-place="1"', 'Daw Example'], false)
            ->assertDontSee('Chit Example')->assertDontSee('Aye Example')->assertDontSee('Bo Example');

        // The year: not frozen until every term is locked.
        $this->actingAs($registrar)->get('/results/top-three?term=year')->assertOk()->assertSee('data-provisional', false);

        // Read-only for the Principal and the VP: the same lists, no actions.
        $vp = $this->makeStaff('vp_academic', 'VP_Academic', 'vp@test.local');
        foreach ([$vp->user, $this->principal->user] as $user) {
            $this->actingAs($user)->get("/results/top-three?term={$this->terms[0]->id}")->assertOk()
                ->assertSee('Aye Example')->assertDontSee('name="note"', false);
        }
    }
}
