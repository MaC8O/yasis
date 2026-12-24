<?php

namespace Tests\Feature;

use App\Models\Enrollment;
use App\Models\GradingScheme;
use App\Models\PromotionBatch;
use App\Models\PromotionBatchItem;
use App\Models\ReportRule;
use App\Models\ResultFreeze;
use App\Models\Section;
use App\Models\StaffProfile;
use App\Models\Student;
use App\Models\StudentResult;
use App\Models\Subject;
use App\Models\TeachingAssignment;
use App\Services\ReportCardService;
use App\Services\ResultFreezeService;
use App\Services\ResultService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuildsResults;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * The school's answers of 3 December 2026 on results: SUPW Incomplete holds promotion (L3),
 * students who fail aren't ranked (L7), and Grade 10's result is MYUM's DHSC (L5, L6), with
 * frozen terms and years keeping what they were frozen with. Invented names only.
 */
class ResultsAnswersRound2Test extends TestCase
{
    use BuildsResults, RefreshDatabase, SeedsCoreData;

    private StaffProfile $principal;

    private StaffProfile $registrar;

    private StaffProfile $vp;

    private StaffProfile $supwTeacher;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->seedYearWithTerms();
        $this->principal = $this->makeStaff('principal', 'Principal', 'principal@test.local');
        $this->registrar = $this->makeStaff('registrar', 'Registrar', 'registrar@test.local');
        $this->vp = $this->makeStaff('vp_academic', 'VP_Academic', 'vp@test.local');
        $this->supwTeacher = $this->makeStaff('teacher', 'Teacher', 'supw.teacher@test.local');
    }

    private function lockAll(): void
    {
        foreach ($this->terms as $term) {
            app(ResultFreezeService::class)->lock($term, $this->principal->user);
        }
    }

    /** A Grade 5 class: Held Five (SUPW Incomplete in the last term) and Passes Five (SUPW Pass), both 75 in every subject. */
    private function gradeFive(): array
    {
        $section = $this->levelSection('Grade 5-A', '5');
        TeachingAssignment::create(['section_id' => $section->id, 'subject_id' => Subject::where('code', 'SUPW')->value('id'), 'teacher_id' => $this->supwTeacher->id]);
        $nine = ['MORAL', 'MYAN', 'ENG', 'MATH', 'SCI', 'SOCST', 'COMP', 'PE', 'MUSIC'];
        $held = $this->pupil('Held Five', $section);
        $passes = $this->pupil('Passes Five', $section);
        foreach ($this->terms as $term) {
            foreach ([$held, $passes] as $student) {
                $this->setMarks($student, $section, $term, array_fill_keys($nine, 75));
                $this->setWord($student, $section, $term, 'Pass');
            }
        }
        $this->setWord($held, $section, $this->terms[3], 'Incomplete');

        return [$section, $held, $passes];
    }

    private function batch(Section $section, array $actions)
    {
        return $this->actingAs($this->registrar->user)->post("/registrar/promotions/{$section->id}", ['actions' => $actions]);
    }

    private function approve(PromotionBatch $batch)
    {
        $this->actingAs($this->vp->user)->post("/vp_academic/approvals/promotions/{$batch->id}/approve")->assertSessionHasNoErrors();

        return $this->actingAs($this->principal->user)->post("/principal/approvals/promotions/{$batch->id}/approve");
    }

    // --- L3: SUPW Incomplete holds promotion ---------------------------------------------------------

    public function test_supw_incomplete_holds_promotion_until_it_is_complete(): void
    {
        [$section, $held, $passes] = $this->gradeFive();
        $grade6 = $this->levelSection('Grade 6-A', '6');
        $grade6->update(['academic_year_id' => \App\Models\AcademicYear::create(['year_label' => '2090-2091', 'is_active' => false])->id]);
        $this->lockAll();

        $year = app(ResultService::class)->sectionYear($section);
        $this->assertSame(['incomplete', 'Hold', true], [$year->for($held)->outcome(), $year->for($held)->recommendation, $year->for($held)->passed]);
        $this->assertSame(['pass', 'Promote'], [$year->for($passes)->outcome(), $year->for($passes)->recommendation]);
        // Held students are still ranked: both 75, tied first.
        $this->assertSame([1, 1], [$year->for($held)->position, $year->for($passes)->position]);
        $this->assertSame('incomplete', StudentResult::where('student_id', $held->id)->whereHas('freeze', fn ($q) => $q->whereNull('term_id'))->value('outcome'));

        $this->actingAs($this->registrar->user)->get("/registrar/promotions/{$section->id}/create")->assertOk()
            ->assertSee('Incomplete (SUPW)')->assertSee('Hold (SUPW incomplete)');

        // Promote is refused, whatever the reason; Retain needs one; Hold is accepted.
        $this->batch($section, [
            ['student_id' => $held->id, 'action' => 'Promote', 'to_section_id' => $grade6->id, 'override_reason' => 'Will finish it in June'],
            ['student_id' => $passes->id, 'action' => 'Promote', 'to_section_id' => $grade6->id],
        ])->assertSessionHasErrors(['actions.0.action' => "Held Five: SUPW is Incomplete, so Held Five can't be promoted until it is Complete. Choose Hold, or Retain with a reason."]);
        $this->batch($section, [['student_id' => $held->id, 'action' => 'Retain'], ['student_id' => $passes->id, 'action' => 'Promote', 'to_section_id' => $grade6->id]])
            ->assertSessionHasErrors('actions.0.override_reason');
        // Hold only for a held student.
        $this->batch($section, [['student_id' => $held->id, 'action' => 'Hold'], ['student_id' => $passes->id, 'action' => 'Hold']])
            ->assertSessionHasErrors('actions.1.action');
        $this->batch($section, [['student_id' => $held->id, 'action' => 'Hold'], ['student_id' => $passes->id, 'action' => 'Promote', 'to_section_id' => $grade6->id]])
            ->assertSessionHasNoErrors();

        $batch = PromotionBatch::sole();
        $this->assertSame(['Hold', 'Hold'], [$batch->items->firstWhere('student_id', $held->id)->action, $batch->items->firstWhere('student_id', $held->id)->recommended_action]);
        $this->approve($batch)->assertSessionHas('status');
        // Hold leaves the student in the class; the other is promoted.
        $this->assertSame('Active', Enrollment::where('student_id', $held->id)->where('section_id', $section->id)->value('status'));
        $this->assertSame('Completed', Enrollment::where('student_id', $passes->id)->where('section_id', $section->id)->value('status'));

        // The final report card says promotion is held.
        $this->actingAs($this->registrar->user)->get("/report-cards/{$section->id}/{$this->terms[3]->id}/{$held->id}")->assertOk()
            ->assertSee('Promotion held: SUPW is Incomplete.');
        $this->assertTrue(app(ReportCardService::class)->build($held, $this->terms[3])['promotionHeld']);
        $this->assertFalse(app(ReportCardService::class)->build($passes, $this->terms[3])['promotionHeld']);

        // SUPW recorded Complete after the lock: the outcome and recommendation follow.
        $this->actingAs($this->supwTeacher->user)->put('/teacher/gradebook/words', [
            'section_id' => $section->id, 'subject_id' => Subject::where('code', 'SUPW')->value('id'),
            'term_id' => $this->terms[3]->id, 'words' => [$held->id => 'Complete'],
        ])->assertSessionHas('status');
        $year = app(ResultService::class)->sectionYear($section)->for($held);
        $this->assertSame(['pass', 'Promote'], [$year->outcome(), $year->recommendation]);
        $this->assertFalse(app(ReportCardService::class)->build($held, $this->terms[3])['promotionHeld']);

        // The follow-up batch lists only the held student, and now promotes them.
        $this->actingAs($this->registrar->user)->get("/registrar/promotions/{$section->id}/create")->assertOk()
            ->assertSee('data-held-only', false)->assertSee('Held Five')->assertDontSee('Passes Five');
        $this->batch($section, [['student_id' => $passes->id, 'action' => 'Promote', 'to_section_id' => $grade6->id]])
            ->assertSessionHasErrors('actions.0.action');
        $this->batch($section, [['student_id' => $held->id, 'action' => 'Promote', 'to_section_id' => $grade6->id]])->assertSessionHasNoErrors();
        $this->approve(PromotionBatch::latest('id')->first())->assertSessionHas('status');
        $this->assertSame('Active', Enrollment::where('student_id', $held->id)->where('section_id', $grade6->id)->value('status'));
        $this->assertNull(PromotionBatch::undecidedStudentIds($section->id)?->first());
    }

    public function test_a_held_student_already_placed_next_year_still_stops_the_batch(): void
    {
        [$section, $held] = $this->gradeFive();
        $grade6 = $this->levelSection('Grade 6-A', '6');
        $grade6->update(['academic_year_id' => \App\Models\AcademicYear::create(['year_label' => '2090-2091', 'is_active' => false])->id]);
        $this->lockAll();
        Enrollment::create(['student_id' => $held->id, 'section_id' => $grade6->id, 'status' => 'Active']);
        $batch = PromotionBatch::create(['from_section_id' => $section->id, 'prepared_by' => $this->registrar->id, 'status' => 'VP_Approved']);
        $batch->items()->create(['student_id' => $held->id, 'action' => 'Promote']);
        $this->actingAs($this->principal->user)->post("/principal/approvals/promotions/{$batch->id}/approve")
            ->assertSessionHas('warning', fn ($w) => str_contains($w, 'SUPW is still Incomplete for Held Five'));
        $this->assertSame('VP_Approved', $batch->fresh()->status);
    }

    public function test_the_principal_cannot_apply_a_batch_that_promotes_a_held_student(): void
    {
        [$section, $held] = $this->gradeFive();
        $this->lockAll();
        $batch = PromotionBatch::create(['from_section_id' => $section->id, 'prepared_by' => $this->registrar->id, 'status' => 'VP_Approved']);
        PromotionBatchItem::create(['promotion_batch_id' => $batch->id, 'student_id' => $held->id, 'action' => 'Promote']);

        $this->actingAs($this->principal->user)->post("/principal/approvals/promotions/{$batch->id}/approve")
            ->assertSessionHas('warning', fn ($m) => str_contains($m, 'SUPW is still Incomplete for Held Five'));
        $this->assertSame('VP_Approved', $batch->fresh()->status);
    }

    public function test_a_freeze_keeps_the_supw_rule_it_was_made_under_until_the_principal_recalculates(): void
    {
        [$section, $held] = $this->gradeFive();
        ReportRule::where('key', 'supw_incomplete_blocks_promotion')->update(['value' => 'no']);
        $this->lockAll();
        $this->assertSame(['no', 40], [ResultFreeze::whereNull('term_id')->sole()->result_rules['supw_incomplete'], ResultFreeze::whereNull('term_id')->sole()->result_rules['dhsc_min_mark']]);
        $this->assertSame('Promote', app(ResultService::class)->sectionYear($section)->for($held)->recommendation);

        // The rule changes; a re-freeze after a grade change uses the freeze's own rule.
        ReportRule::where('key', 'supw_incomplete_blocks_promotion')->update(['value' => 'hold']);
        app(ResultFreezeService::class)->refreezeSection($section, $this->terms[3], $this->principal->user, 'Corrected a mark');
        $this->assertSame('Promote', app(ResultService::class)->sectionYear($section)->for($held)->recommendation);

        // Unlocked and locked again with the current rules (with a reason): now held.
        $freezes = app(ResultFreezeService::class);
        $freezes->unlock($this->terms[3], $this->principal->user);
        $freezes->lock($this->terms[3], $this->principal->user, ResultFreeze::RULES_CURRENT, 'The school answered L3');
        $this->assertSame('Hold', app(ResultService::class)->sectionYear($section)->for($held)->recommendation);
    }

    // --- L7: students who fail aren't ranked -------------------------------------------------------

    public function test_a_failed_student_reads_fail_in_the_position_row_and_frozen_terms_keep_their_positions(): void
    {
        $section = $this->levelSection('Grade 2-A', '2');
        $codes = self::KG_CODES;
        $seventy = $this->pupil('Passes Seventy', $section);
        $failed = $this->pupil('Fails Maths', $section);
        $sixty = $this->pupil('Passes Sixty', $section);
        foreach ($this->terms as $term) {
            $this->setMarks($seventy, $section, $term, array_fill_keys($codes, 70));
            $this->setMarks($failed, $section, $term, array_merge(array_fill_keys($codes, 99), ['MATH' => 20]));
            $this->setMarks($sixty, $section, $term, array_fill_keys($codes, 60));
        }

        // Term 1 frozen while everyone was ranked together (before L7).
        GradingScheme::where('code', 'KG_9')->update(['failed_ranking' => 'together']);
        app(ResultFreezeService::class)->lock($this->terms[0], $this->principal->user);
        GradingScheme::where('code', 'KG_9')->update(['failed_ranking' => 'not_ranked']);

        $card = app(ReportCardService::class)->build($failed, $this->terms[1]);
        // Term 1 keeps its frozen position (1st, ranked together); Term 2 is live: "Fail". Everyone counts in the class size.
        $this->assertSame(['1', 'Fail'], [$card['positionRow'][1], $card['positionRow'][2]]);
        $this->assertSame(['3', '3'], [$card['totalRow'][1], $card['totalRow'][2]]);
        $this->assertSame(['2', '1'], [app(ReportCardService::class)->build($seventy, $this->terms[1])['positionRow'][1], app(ReportCardService::class)->build($seventy, $this->terms[1])['positionRow'][2]]);

        $this->actingAs($this->registrar->user)->get("/results-review?section={$section->id}&term={$this->terms[1]->id}")->assertOk()
            ->assertSeeInOrder(['Fails Maths', 'Fail'])->assertSee('A student who fails isn');
        $this->actingAs($this->registrar->user)->get("/results/top-three?term={$this->terms[1]->id}")->assertOk()
            ->assertSeeInOrder(['data-place="1"', 'Passes Seventy', 'data-place="2"', 'Passes Sixty'], false)->assertDontSee('Fails Maths');

        // A relock with the previous rules keeps "together"; with the current rules (and a reason), Term 1 follows L7.
        $freezes = app(ResultFreezeService::class);
        $freezes->unlock($this->terms[0], $this->principal->user);
        $freezes->lock($this->terms[0], $this->principal->user);
        $this->assertSame(1, app(ResultService::class)->sectionTerm($section, $this->terms[0])->for($failed)->position);
        $freezes->unlock($this->terms[0], $this->principal->user);
        $freezes->lock($this->terms[0], $this->principal->user, ResultFreeze::RULES_CURRENT, 'The school answered L7');
        $this->assertSame('Fail', app(ResultService::class)->sectionTerm($section, $this->terms[0])->for($failed)->positionText());
    }

    // --- L5, L6: Grade 10 ----------------------------------------------------------------------------

    /** A Grade 10 science student with the same seven counted marks every term. */
    private function tenth(Section $section, string $name, array $marks): Student
    {
        $student = $this->pupil($name, $section);
        $this->setTrack($student, 'science');
        foreach ($this->terms as $term) {
            $this->setMarks($student, $section, $term, array_combine(['MORAL', 'MYAN', 'ENG', 'MATH', 'BIO', 'CHEM', 'PHYS'], $marks));
        }

        return $student;
    }

    public function test_grade_10_eligibility_and_the_recommendation_wait_for_the_dhsc_result(): void
    {
        $section = $this->levelSection('Grade 10-A', '10');
        $eligible = $this->tenth($section, 'Eligible Ten', [80, 80, 80, 80, 80, 80, 80]);
        $notEligible = $this->tenth($section, 'Low Maths Ten', [80, 80, 80, 35, 80, 80, 80]);
        $sitsAnyway = $this->tenth($section, 'Sits Anyway Ten', [70, 70, 70, 38, 70, 70, 70]);
        $results = app(ResultService::class);

        // Provisional (the year isn't frozen): no recommendation yet for anyone.
        $live = $results->sectionYear($section);
        $this->assertSame([true, false], [$live->for($eligible)->dhscEligible, $live->for($notEligible)->dhscEligible]);
        $recs = $results->promotionRecommendations($section);
        $this->assertNull($recs[$notEligible->id]['action']);
        $this->assertStringContainsString('Not eligible so far: Below 40: MATHEMATICS 35.', $recs[$notEligible->id]['basis']);

        $this->lockAll();
        $year = $results->sectionYear($section);
        $this->assertSame([true, false, null, null], [$year->for($eligible)->dhscEligible, $year->for($notEligible)->dhscEligible, $year->for($eligible)->passed, $year->for($eligible)->classLabel]);
        $this->assertSame(['80', 'Average 80'], [$year->for($eligible)->value, $year->for($eligible)->summary()]);
        $recs = $results->promotionRecommendations($section);
        // Eligible: waiting for MYUM. Not eligible on the frozen year: Retain.
        $this->assertSame([null, 'No recommendation: waiting for the DHSC result. Eligible to sit it.'], [$recs[$eligible->id]['action'], $recs[$eligible->id]['basis']]);
        $this->assertSame('Retain', $recs[$notEligible->id]['action']);
        $this->assertStringStartsWith('Not eligible for the DHSC: Retain. Below 40: MATHEMATICS 35.', $recs[$notEligible->id]['basis']);

        // A DHSC result decides, even for a student who wasn't eligible.
        $put = fn (Student $s, array $marks) => $this->actingAs($this->registrar->user)->put("/dhsc-results/{$section->id}/{$s->id}", [
            'marks' => array_combine(Subject::whereNull('department_id')->whereIn('code', ['MORAL', 'MYAN', 'ENG', 'MATH', 'BIO', 'CHEM', 'PHYS'])->pluck('id', 'code')
                ->sortBy(fn ($id, $code) => array_search($code, ['MORAL', 'MYAN', 'ENG', 'MATH', 'BIO', 'CHEM', 'PHYS']))->values()->all(), $marks),
        ]);
        $put($sitsAnyway, [70, 70, 70, 50, 70, 70, 70])->assertSessionHas('status');
        $put($eligible, [30, 30, 30, 30, 30, 30, 30])->assertSessionHas('status');
        $recs = $results->promotionRecommendations($section);
        $this->assertSame('Promote', $recs[$sitsAnyway->id]['action']);
        // Six C+ (8 points) and a C- (6): 54 points, Second.
        $this->assertStringStartsWith('DHSC result: 54 points · Second (pass).', $recs[$sitsAnyway->id]['basis']);
        $this->assertSame('Retain', $recs[$eligible->id]['action']);

        // The page shows eligibility (flagged L6) to the Registrar, the VP and the Principal.
        foreach ([$this->registrar, $this->vp, $this->principal] as $staff) {
            $this->actingAs($staff->user)->get("/dhsc-results?section={$section->id}")->assertOk()
                ->assertSee('as the school decided.')->assertDontSee('(L6)')->assertDontSee('Waiting on the school (L6)')->assertSee('Not eligible. Below 40: MATHEMATICS 35.')->assertSee('Eligible');
        }
    }

    public function test_grade_10_results_frozen_before_l5_keep_their_point_total_and_class_pending(): void
    {
        $section = $this->levelSection('Grade 10-A', '10');
        $student = $this->tenth($section, 'Old Freeze Ten', [80, 80, 80, 80, 80, 80, 80]);
        app(ResultFreezeService::class)->lock($this->terms[0], $this->principal->user);
        // As stored by a freeze made before L5.
        StudentResult::where('student_id', $student->id)->update(['result_basis' => 'point_total', 'result_value' => 63, 'average_value' => 80, 'class_label' => null, 'class_pending' => 'Q19', 'outcome' => null]);

        $r = app(ResultService::class)->sectionTerm($section, $this->terms[0])->for($student);
        $this->assertSame(['Point total', '63', '80', 'Point total 63 · class pending school answer (Q19)'], [$r->resultLabel, $r->value, $r->average, $r->summary()]);
        $card = app(ReportCardService::class)->build($student, $this->terms[0]);
        $this->assertSame('80', $card['gpaRow'][1]);
    }

    public function test_a_student_still_incomplete_when_the_year_changes_can_only_be_held_or_retained(): void
    {
        [$section, $held, $passes] = $this->gradeFive();
        $next = \App\Models\AcademicYear::create(['year_label' => '2090-2091', 'is_active' => false]);
        $grade6 = $this->levelSection('Grade 6-A', '6');
        $grade6->update(['academic_year_id' => $next->id]);
        $this->lockAll();
        $this->batch($section, [['student_id' => $held->id, 'action' => 'Hold'], ['student_id' => $passes->id, 'action' => 'Promote', 'to_section_id' => $grade6->id]])->assertSessionHasNoErrors();
        $this->approve(PromotionBatch::sole())->assertSessionHas('status');
        $page = fn () => $this->actingAs($this->registrar->user)->get("/registrar/promotions/{$section->id}/create")->assertOk();
        $page()->assertDontSee('data-held-earlier-year', false);

        $this->year->update(['is_active' => false]);
        $next->update(['is_active' => true]);
        $page()->assertSee('data-held-earlier-year', false)->assertSee('Held Five');
        $this->batch($section, [['student_id' => $held->id, 'action' => 'Promote', 'to_section_id' => $grade6->id, 'override_reason' => 'x']])->assertSessionHasErrors('actions.0.action');

        // A held student who has left the school no longer keeps the class in the list.
        $list = fn () => $this->get('/registrar/promotions')->assertOk();
        $list()->assertSee(route('registrar.promotions.create', $section), false);
        $held->update(['enrollment_status' => 'Transferred']);
        $list()->assertDontSee(route('registrar.promotions.create', $section), false);
    }
}
