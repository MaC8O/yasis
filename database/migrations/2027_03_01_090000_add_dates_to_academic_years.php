<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * R4b (section 11.4): a school year can be created ahead as a planned year, with its own start and
 * end dates and no terms yet. Existing years keep both empty: their dates come from their terms.
 * Rolling back is refused while a year has dates but no terms, since those dates would be lost.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('academic_years', function (Blueprint $table) {
            $table->date('starts_on')->nullable()->after('is_active');
            $table->date('ends_on')->nullable()->after('starts_on');
        });
    }

    public function down(): void
    {
        $orphans = DB::table('academic_years')
            ->whereNotNull('starts_on')
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('terms')->whereColumn('terms.academic_year_id', 'academic_years.id'))
            ->pluck('year_label');
        if ($orphans->isNotEmpty()) {
            throw new RuntimeException('Refused: '.$orphans->implode(', ').' has dates but no terms. Add its terms (Admin, Academic Year) or delete it first, or its dates are lost.');
        }

        Schema::table('academic_years', function (Blueprint $table) {
            $table->dropColumn(['starts_on', 'ends_on']);
        });
    }
};
