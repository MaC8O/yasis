<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The school's timetable answers of 17 December 2026 (timetable PR A).
 *
 * - Confirmed: L22 (Monday to Friday), L27 (a double can cross a short break, not lunch), L28 (the
 *   Principal and VP see drafts), L30 (track subjects share a period), L31 (families see the teacher),
 *   L32 (each class has a home room; only track subjects use other rooms).
 * - L25 partly: every subject in a grade has the same number of periods a week. A new rule records it
 *   (still flagged L25), and `grade_levels.periods_per_week` holds the grade's number; a subject's own
 *   number still overrides it.
 * - L26 partly: Friday has 6 periods (in the default day only, see BellSchedule). Chapel is added as a
 *   timetable-only subject (`subjects.timetable_only`): placeable in any grade, not in any curriculum.
 * - `sections.home_room`: a class's fixed room (L32).
 *
 * A rule changes only while it still holds its first default and flag, so a value the Registrar or the
 * Admin already set is left alone; rollback undoes only rows that still hold this migration's values.
 * Bell schedules and timetables are not touched.
 */
return new class extends Migration
{
    /** key => [old value, old flag, new value, new flag] */
    private const RULES = [
        'double_across_break' => ['no', 'L27', 'short_breaks', null],
        'leaders_see_drafts' => ['yes', 'L28', 'yes', null],
        'track_subjects_share_period' => ['yes', 'L30', 'yes', null],
        'families_see_teacher' => ['yes', 'L31', 'yes', null],
        'rooms' => ['text', 'L32', 'home_room', null],
    ];

    public function up(): void
    {
        Schema::table('sections', function (Blueprint $table) {
            $table->string('home_room', 40)->nullable()->after('capacity');
        });
        Schema::table('grade_levels', function (Blueprint $table) {
            $table->unsignedTinyInteger('periods_per_week')->nullable()->after('sort_order');
        });
        Schema::table('subjects', function (Blueprint $table) {
            $table->boolean('timetable_only')->default(false)->after('department_id');
        });

        $this->applyAnswers();
    }

    /** The answers, kept apart from the schema changes so a test can run them. */
    public function applyAnswers(): void
    {
        $now = now();
        foreach (self::RULES as $key => [$oldValue, $oldFlag, $newValue, $newFlag]) {
            DB::table('timetable_rules')->where('key', $key)->where('value', $oldValue)->where('pending_question', $oldFlag)
                ->update(['value' => $newValue, 'pending_question' => $newFlag, 'updated_at' => $now]);
        }
        if (! DB::table('timetable_rules')->where('key', 'periods_per_week_basis')->exists()) {
            DB::table('timetable_rules')->insert(['key' => 'periods_per_week_basis', 'value' => 'same', 'pending_question' => 'L25', 'created_at' => $now, 'updated_at' => $now]);
        }
        DB::table('report_rules')->where('key', 'school_week')->where('value', 'mon_fri')->where('pending_question', 'L22')
            ->update(['pending_question' => null, 'updated_at' => $now]);

        if (! DB::table('subjects')->where('code', 'CHAPEL')->exists()) {
            DB::table('subjects')->insert(['code' => 'CHAPEL', 'name' => 'Chapel', 'department_id' => null, 'timetable_only' => true, 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        foreach (self::RULES as $key => [$oldValue, $oldFlag, $newValue, $newFlag]) {
            DB::table('timetable_rules')->where('key', $key)->where('value', $newValue)->whereNull('pending_question')
                ->update(['value' => $oldValue, 'pending_question' => $oldFlag]);
        }
        DB::table('timetable_rules')->where('key', 'periods_per_week_basis')->delete();
        DB::table('report_rules')->where('key', 'school_week')->where('value', 'mon_fri')->whereNull('pending_question')->update(['pending_question' => 'L22']);
        // Chapel goes only if nothing uses it (a timetable keeps it).
        $chapel = DB::table('subjects')->where('code', 'CHAPEL')->where('timetable_only', true)->value('id');
        if ($chapel && ! DB::table('timetable_entries')->where('subject_id', $chapel)->exists()) {
            DB::table('subjects')->where('id', $chapel)->delete();
        }
        Schema::table('subjects', fn (Blueprint $table) => $table->dropColumn('timetable_only'));
        Schema::table('grade_levels', fn (Blueprint $table) => $table->dropColumn('periods_per_week'));
        Schema::table('sections', fn (Blueprint $table) => $table->dropColumn('home_room'));
    }
};
