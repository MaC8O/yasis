<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 11a: a class is its grade level plus a letter ("Grade 10-A"), and the name is built from
 * them. The letter is filled where the name already follows "<grade level name>-<letter>"; no
 * class is renamed (a class whose name doesn't follow it keeps its name and gets a letter when the
 * Registrar edits it). One grade level and letter per school year, archived classes included.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sections', function (Blueprint $table) {
            $table->string('letter', 10)->nullable()->after('grade_level_id');
        });

        $levels = DB::table('grade_levels')->pluck('name', 'id');
        $taken = [];
        foreach (DB::table('sections')->whereNotNull('grade_level_id')->orderBy('id')->get(['id', 'academic_year_id', 'grade_level_id', 'name']) as $section) {
            $prefix = ($levels[$section->grade_level_id] ?? null).'-';
            $letter = str_starts_with($section->name, $prefix) ? substr($section->name, strlen($prefix)) : null;
            $key = "{$section->academic_year_id}:{$section->grade_level_id}:{$letter}";
            // The same name in two departments of one year: only the first gets the letter.
            if ($letter !== null && preg_match('/^[A-Z0-9]{1,10}$/', $letter) && ! isset($taken[$key])) {
                DB::table('sections')->where('id', $section->id)->update(['letter' => $letter]);
                $taken[$key] = true;
            }
        }

        Schema::table('sections', function (Blueprint $table) {
            $table->unique(['academic_year_id', 'grade_level_id', 'letter'], 'sections_year_level_letter_unique');
        });
    }

    public function down(): void
    {
        // MySQL let the year key use the new unique index and dropped its own: give it one back first.
        if (! collect(Schema::getIndexes('sections'))->contains(fn ($i) => $i['columns'] === ['academic_year_id'])) {
            Schema::table('sections', fn (Blueprint $table) => $table->index('academic_year_id', 'sections_academic_year_id_foreign'));
        }
        Schema::table('sections', function (Blueprint $table) {
            $table->dropUnique('sections_year_level_letter_unique');
            $table->dropColumn('letter');
        });
    }
};
