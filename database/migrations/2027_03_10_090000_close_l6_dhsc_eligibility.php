<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * L6, answered by the school on 9 December 2026 (sdp_doc/YASIS_School_Answers_3.md): a Grade 10
 * student may sit the DHSC with at least 40% in every subject of the term results, which is the
 * rule already applied (`dhsc_eligibility_min_mark` = 40 on each subject's year mark). Only the
 * L6 flag is cleared; the value is not touched. The Final column change is in ReportCardService.
 * Rolling back puts the L6 flag back on the rule.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('report_rules')->where('key', 'dhsc_eligibility_min_mark')->where('pending_question', 'L6')
            ->update(['pending_question' => null, 'updated_at' => now()]);
    }

    public function down(): void
    {
        DB::table('report_rules')->where('key', 'dhsc_eligibility_min_mark')->whereNull('pending_question')
            ->update(['pending_question' => 'L6', 'updated_at' => now()]);
    }
};
