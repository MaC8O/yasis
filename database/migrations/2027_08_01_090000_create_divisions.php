<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Timetable PR B: divisions, named groups of grades the Registrar edits, each able to have its own
 * bell schedule. The school has four, with different break times: Preschool, Elementary, Middle School
 * and High School. Which grades are in each waits for the school (L33); the defaults follow how the
 * school groups Chapel. A grade that doesn't exist here is skipped.
 *
 * - `grade_levels.division_id`: the grade's division now (one per grade).
 * - `bell_schedules.division_id`: the division a schedule belongs to. Its dated grade list stays in
 *   `bell_schedule_grade_level`, so moving a grade between divisions never rewrites past bell times.
 *
 * Existing bell schedules, grade schedules and timetables are not changed.
 */
return new class extends Migration
{
    /** name => grade level codes */
    public const DEFAULTS = [
        'Preschool' => ['KG1', 'KG2'],
        'Elementary' => ['1', '2', '3', '4'],
        'Middle School' => ['5', '6', '7'],
        'High School' => ['8', '9', '10', '11', '12'],
    ];

    public function up(): void
    {
        Schema::create('divisions', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60)->unique();
            $table->smallInteger('sort_order');
            $table->string('pending_question', 40)->nullable();
            $table->timestamps();
        });
        Schema::table('grade_levels', function (Blueprint $table) {
            $table->foreignId('division_id')->nullable()->after('sort_order')->constrained('divisions')->restrictOnDelete();
        });
        Schema::table('bell_schedules', function (Blueprint $table) {
            $table->foreignId('division_id')->nullable()->after('academic_year_id')->constrained('divisions')->restrictOnDelete();
        });
        $skipped = $this->seedDivisions();
        // A dry run (migrate --pretend) runs no lookups, so every grade would look missing: say nothing then.
        if ($skipped && ! DB::connection()->pretending()) {
            \Illuminate\Support\Facades\Log::warning('Divisions: grade levels not found, skipped: '.implode(', ', $skipped));
        }
    }

    /**
     * The four divisions, flagged L33, with their grades (only grades without a division yet).
     *
     * @return list<string> grade codes that don't exist and were skipped
     */
    public function seedDivisions(): array
    {
        $now = now();
        $skipped = [];
        $order = 0;
        foreach (self::DEFAULTS as $name => $codes) {
            $id = DB::table('divisions')->where('name', $name)->value('id')
                ?? DB::table('divisions')->insertGetId(['name' => $name, 'sort_order' => ++$order, 'pending_question' => 'L33', 'created_at' => $now, 'updated_at' => $now]);
            foreach ($codes as $code) {
                if (! DB::table('grade_levels')->where('code', $code)->exists()) {
                    $skipped[] = $code;

                    continue;
                }
                DB::table('grade_levels')->where('code', $code)->whereNull('division_id')->update(['division_id' => $id]);
            }
        }

        return $skipped;
    }

    public function down(): void
    {
        Schema::table('bell_schedules', function (Blueprint $table) {
            $table->dropConstrainedForeignId('division_id');
        });
        Schema::table('grade_levels', function (Blueprint $table) {
            $table->dropConstrainedForeignId('division_id');
        });
        Schema::dropIfExists('divisions');
    }
};
