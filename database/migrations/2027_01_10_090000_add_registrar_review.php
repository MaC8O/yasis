<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Phase 10b: the Registrar reviews each class's results for a term, between the Principal's
     * lock and the release. A review is a report_acknowledgements row (role `registrar`, section,
     * no student) with an optional note and the freeze it reviewed: it counts only while that
     * freeze is in force and the class hasn't been re-frozen since. Existing rows are untouched.
     *
     * L9: releasing with classes not reviewed warns (`warn`, the default) or is refused (`require`).
     */
    public function up(): void
    {
        Schema::table('report_acknowledgements', function (Blueprint $table) {
            $table->string('note', 500)->nullable()->after('acknowledged_at');
            $table->foreignId('result_freeze_id')->nullable()->after('note')->constrained('result_freezes')->restrictOnDelete();
        });

        $now = now();
        DB::table('report_rules')->insert(['key' => 'registrar_review', 'value' => 'warn', 'pending_question' => 'L9', 'created_at' => $now, 'updated_at' => $now]);
    }

    public function down(): void
    {
        DB::table('report_rules')->where('key', 'registrar_review')->delete();

        Schema::table('report_acknowledgements', function (Blueprint $table) {
            $table->dropConstrainedForeignId('result_freeze_id');
            $table->dropColumn('note');
        });
    }
};
