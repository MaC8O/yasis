<?php

namespace Tests\Feature;

use App\Models\GradingScheme;
use App\Models\GradingSchemeBand;
use App\Models\PromotionBatch;
use App\Models\PromotionBatchItem;
use App\Models\ReportRule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuildsResults;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * The migration for the school's results answers (2027_01_25_090000): the state it leaves, and its
 * refusal to roll back while a batch holds a student. The full up and down (columns added and
 * dropped, so they can't run inside a test's transaction) is checked on a copy of a seeded database.
 */
class ResultsAnswersRound2MigrationTest extends TestCase
{
    use BuildsResults, RefreshDatabase, SeedsCoreData;

    public function test_the_answers_are_applied_and_the_flags_cleared(): void
    {
        $this->assertSame(['hold', null], [ReportRule::value('supw_incomplete_blocks_promotion'), ReportRule::where('key', 'supw_incomplete_blocks_promotion')->value('pending_question')]);
        // L6 was answered on 9 December 2026: 2027_03_10_090000 clears the flag and keeps the value.
        $this->assertSame(['40', null], [ReportRule::value('dhsc_eligibility_min_mark'), ReportRule::where('key', 'dhsc_eligibility_min_mark')->value('pending_question')]);
        $this->assertSame(['not_ranked'], GradingScheme::distinct()->pluck('failed_ranking')->all());
        $this->assertSame(['Q10'], GradingScheme::distinct()->pluck('pending_question')->all());
        $this->assertSame(0, GradingSchemeBand::where('pending_question', 'like', '%Q19%')->count());
        $this->assertSame('not_ranked', GradingScheme::create(['code' => 'X', 'name' => 'New', 'result_basis' => 'average', 'result_max' => 100,
            'mark_decimals' => 0, 'result_decimals' => 0, 'rounding_mode' => 'half_up', 'subject_fail_rule' => 'any_counted'])->fresh()->failed_ranking);
    }

    public function test_it_refuses_to_roll_back_while_a_batch_holds_a_student(): void
    {
        $this->seedRoles();
        $this->seedYearWithTerms();
        $registrar = $this->makeStaff('registrar', 'Registrar');
        $section = $this->levelSection('Grade 5-A', '5');
        $student = $this->pupil('Held Pupil', $section);
        $batch = PromotionBatch::create(['from_section_id' => $section->id, 'prepared_by' => $registrar->id, 'status' => 'Applied']);
        PromotionBatchItem::create(['promotion_batch_id' => $batch->id, 'student_id' => $student->id, 'action' => 'Hold']);
        $migration = require database_path('migrations/2027_01_25_090000_apply_results_answers_round_2.php');

        try {
            $migration->down();
            $this->fail('The rollback should have been refused.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Decide them before rolling back', $e->getMessage());
        }
        $this->assertSame('hold', ReportRule::value('supw_incomplete_blocks_promotion'));
    }
}
