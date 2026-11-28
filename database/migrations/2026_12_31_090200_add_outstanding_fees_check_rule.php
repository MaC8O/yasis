<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * FQ8: report cards and transcripts are released only when every invoice is paid, but ISMS
     * only imports the ledger, so nothing is blocked. When the Registrar prepares a Statement of
     * Marks for a student whose latest published fee statement is Owing, a warning shows the
     * balance (`warn`, the default) or nothing (`off`). The Registrar decides.
     */
    public function up(): void
    {
        $now = now();
        DB::table('report_rules')->insert(['key' => 'outstanding_fees_check', 'value' => 'warn', 'pending_question' => 'FQ8', 'created_at' => $now, 'updated_at' => $now]);
    }

    public function down(): void
    {
        DB::table('report_rules')->where('key', 'outstanding_fees_check')->delete();
    }
};
