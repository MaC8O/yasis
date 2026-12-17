<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Timetable PR 1: the settings behind the timetable.
 *
 * - `bell_schedules`: the day's rows for a school year, for the whole school (no grade levels) or for
 *   some grades. Dated: a change to a schedule already in effect is a new row from a date, the old
 *   one ending the day before, so the bell times on any past day can still be found.
 * - `bell_slots`: one period, break, lunch or assembly of a schedule, with its times and the days it
 *   applies to (null: every school day; ISO numbers, Monday 1 ... Sunday 7, as SchoolDays uses).
 * - `bell_schedule_grade_level`: the grades a grade schedule covers.
 * - `timetable_rules`: the timetable's yes/no rules (L27-L32), each flagged until the school answers.
 * - `subject_offerings.periods_per_week`: the planned periods a week (null: not planned yet, L25).
 *   Not part of a freeze's stored curriculum.
 * - `report_rules.school_week` gets the question L22 (which days the school meets), shown on the
 *   Admin's and the Principal's Report Card Rules pages until confirmed. Rollback clears it only if
 *   it is still L22.
 *
 * No bell schedule is created here: the Registrar starts each year's from the defaults on the page.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bell_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('academic_year_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->date('effective_from');
            $table->date('effective_until')->nullable();
            $table->foreignId('replaces_id')->nullable()->constrained('bell_schedules')->nullOnDelete();
            $table->string('pending_question', 40)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['academic_year_id', 'effective_from']);
        });

        Schema::create('bell_schedule_grade_level', function (Blueprint $table) {
            $table->foreignId('bell_schedule_id')->constrained()->cascadeOnDelete();
            $table->foreignId('grade_level_id')->constrained()->cascadeOnDelete();
            $table->primary(['bell_schedule_id', 'grade_level_id']);
        });

        Schema::create('bell_slots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bell_schedule_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('sequence');
            $table->enum('kind', ['period', 'break', 'lunch', 'assembly']);
            $table->unsignedTinyInteger('period_number')->nullable();
            $table->string('label', 40)->nullable();
            $table->time('starts_at');
            $table->time('ends_at');
            $table->json('days')->nullable();
            $table->timestamps();
            $table->index(['bell_schedule_id', 'sequence']);
        });

        Schema::create('timetable_rules', function (Blueprint $table) {
            $table->id();
            $table->string('key', 60)->unique();
            $table->string('value', 120);
            $table->string('pending_question', 40)->nullable();
            $table->timestamps();
        });
        $now = now();
        DB::table('timetable_rules')->insert(array_map(fn ($r) => $r + ['created_at' => $now, 'updated_at' => $now], [
            ['key' => 'double_across_break', 'value' => 'no', 'pending_question' => 'L27'],
            ['key' => 'leaders_see_drafts', 'value' => 'yes', 'pending_question' => 'L28'],
            ['key' => 'past_effective_dates', 'value' => 'no', 'pending_question' => 'L29'],
            ['key' => 'track_subjects_share_period', 'value' => 'yes', 'pending_question' => 'L30'],
            ['key' => 'families_see_teacher', 'value' => 'yes', 'pending_question' => 'L31'],
            ['key' => 'rooms', 'value' => 'text', 'pending_question' => 'L32'],
        ]));

        Schema::table('subject_offerings', function (Blueprint $table) {
            $table->unsignedTinyInteger('periods_per_week')->nullable()->after('credit_hours');
        });

        DB::table('report_rules')->where('key', 'school_week')->whereNull('pending_question')->update(['pending_question' => 'L22', 'updated_at' => $now]);
    }

    public function down(): void
    {
        DB::table('report_rules')->where('key', 'school_week')->where('pending_question', 'L22')->update(['pending_question' => null]);
        Schema::table('subject_offerings', function (Blueprint $table) {
            $table->dropColumn('periods_per_week');
        });
        Schema::dropIfExists('timetable_rules');
        Schema::dropIfExists('bell_slots');
        Schema::dropIfExists('bell_schedule_grade_level');
        Schema::dropIfExists('bell_schedules');
    }
};
