<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The school's answers of 3 December 2026 on results (sdp_doc/YASIS_School_Answers_2.md, L3, L5,
 * L6, L7).
 *
 * - `result_freezes.result_rules`: the result rules that live in Report Rules (SUPW Incomplete and
 *   the DHSC pass mark) are stored with each freeze, like the scheme copies. Existing freezes get
 *   the SUPW rule as it was before this migration, so frozen years keep their recommendations.
 * - `student_results.outcome` (pass, fail, incomplete; old rows are read from `passed`) and
 *   `dhsc_eligible` (Grade 10 year rows).
 * - L3: `supw_incomplete_blocks_promotion` = hold (the result is Incomplete and promotion is
 *   held), FQ3 cleared.
 * - L7: every scheme's `failed_ranking` = not_ranked (students who fail aren't ranked; their
 *   position reads "Fail"), Q20 cleared.
 * - L5, L6: the Grade 10 bands are MYUM's scheme, so Q19 is cleared from the scheme and its bands.
 *   New rule `dhsc_eligibility_min_mark` = 40, flagged L6.
 * - `promotion_batch_items.action` can be Hold (SUPW Incomplete).
 *
 * What was changed is kept in the setting `migration.results_answers_2` so that down() can put it back.
 */
return new class extends Migration
{
    private const UNDO = 'migration.results_answers_2';

    public function up(): void
    {
        $now = now();
        $undo = [];

        Schema::table('result_freezes', function (Blueprint $table) {
            $table->json('result_rules')->nullable()->after('attendance_rules');
        });
        Schema::table('student_results', function (Blueprint $table) {
            $table->string('outcome', 12)->nullable()->after('passed');
            $table->boolean('dhsc_eligible')->nullable()->after('outcome');
        });

        // Freezes keep the SUPW rule they were made under.
        $supw = DB::table('report_rules')->where('key', 'supw_incomplete_blocks_promotion')->first(['value', 'pending_question']);
        DB::table('result_freezes')->update(['result_rules' => json_encode(['supw_incomplete' => $supw->value ?? 'no'])]);

        // L3.
        $undo['supw'] = $supw ? (array) $supw : null;
        if ($supw) {
            DB::table('report_rules')->where('key', 'supw_incomplete_blocks_promotion')->update(['value' => 'hold', 'pending_question' => null, 'updated_at' => $now]);
        } else {
            DB::table('report_rules')->insert(['key' => 'supw_incomplete_blocks_promotion', 'value' => 'hold', 'pending_question' => null, 'created_at' => $now, 'updated_at' => $now]);
        }

        // L6.
        $undo['min_mark_existed'] = DB::table('report_rules')->where('key', 'dhsc_eligibility_min_mark')->exists();
        DB::table('report_rules')->updateOrInsert(['key' => 'dhsc_eligibility_min_mark'],
            ['value' => '40', 'pending_question' => 'L6', 'created_at' => $now, 'updated_at' => $now]);

        // L7 and Q19.
        $undo['schemes'] = DB::table('grading_schemes')->get(['id', 'failed_ranking', 'pending_question'])->map(fn ($s) => (array) $s)->all();
        foreach (DB::table('grading_schemes')->get(['id', 'pending_question']) as $scheme) {
            DB::table('grading_schemes')->where('id', $scheme->id)->update([
                'failed_ranking' => 'not_ranked', 'pending_question' => $this->without($scheme->pending_question, ['Q19', 'Q20']), 'updated_at' => $now,
            ]);
        }
        Schema::table('grading_schemes', function (Blueprint $table) {
            $table->string('failed_ranking', 20)->default('not_ranked')->change();
        });
        $undo['bands'] = DB::table('grading_scheme_bands')->where('pending_question', 'like', '%Q19%')->get(['id', 'pending_question'])->map(fn ($b) => (array) $b)->all();
        foreach ($undo['bands'] as $band) {
            DB::table('grading_scheme_bands')->where('id', $band['id'])->update(['pending_question' => $this->without($band['pending_question'], ['Q19']), 'updated_at' => $now]);
        }

        DB::statement("ALTER TABLE promotion_batch_items MODIFY action ENUM('Promote', 'Retain', 'Graduate', 'Hold') NOT NULL DEFAULT 'Promote'");

        DB::table('system_settings')->updateOrInsert(['key' => self::UNDO], ['value' => json_encode($undo), 'created_at' => $now, 'updated_at' => $now]);
    }

    public function down(): void
    {
        if (DB::table('promotion_batch_items')->where('action', 'Hold')->exists()) {
            throw new RuntimeException('Promotion batches hold students with the decision Hold (SUPW Incomplete). Decide them before rolling back.');
        }
        $now = now();
        $undo = json_decode((string) DB::table('system_settings')->where('key', self::UNDO)->value('value'), true) ?? [];

        DB::statement("ALTER TABLE promotion_batch_items MODIFY action ENUM('Promote', 'Retain', 'Graduate') NOT NULL DEFAULT 'Promote'");

        foreach ($undo['bands'] ?? [] as $band) {
            DB::table('grading_scheme_bands')->where('id', $band['id'])->update(['pending_question' => $band['pending_question'], 'updated_at' => $now]);
        }
        Schema::table('grading_schemes', function (Blueprint $table) {
            $table->string('failed_ranking', 20)->default('together')->change();
        });
        foreach ($undo['schemes'] ?? [] as $scheme) {
            DB::table('grading_schemes')->where('id', $scheme['id'])->update([
                'failed_ranking' => $scheme['failed_ranking'], 'pending_question' => $scheme['pending_question'], 'updated_at' => $now,
            ]);
        }

        if (! ($undo['min_mark_existed'] ?? false)) {
            DB::table('report_rules')->where('key', 'dhsc_eligibility_min_mark')->delete();
        }
        if ($undo['supw'] ?? null) {
            DB::table('report_rules')->where('key', 'supw_incomplete_blocks_promotion')
                ->update(['value' => $undo['supw']['value'], 'pending_question' => $undo['supw']['pending_question'], 'updated_at' => $now]);
        } else {
            DB::table('report_rules')->where('key', 'supw_incomplete_blocks_promotion')->delete();
        }

        Schema::table('student_results', function (Blueprint $table) {
            $table->dropColumn(['outcome', 'dhsc_eligible']);
        });
        Schema::table('result_freezes', function (Blueprint $table) {
            $table->dropColumn('result_rules');
        });

        DB::table('system_settings')->where('key', self::UNDO)->delete();
    }

    /** A comma-separated flag list without the given questions, or null when none is left. */
    private function without(?string $flags, array $remove): ?string
    {
        $kept = array_values(array_filter(array_map('trim', explode(',', (string) $flags)), fn ($q) => $q !== '' && ! in_array($q, $remove, true)));

        return $kept ? implode(',', $kept) : null;
    }
};
