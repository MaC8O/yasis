<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Lesson attendance, PR 1: attendance taken in each timetabled lesson, kept apart from the daily
 * register (which still feeds the 80% check, days absent and the report card).
 *
 * One row per student, class, date, period and subject: the subject is part of the key because a
 * student with no track yet sits in both tracks' lessons of the same period. A double period is two
 * rows. `teacher_id` is the lesson's teacher on the date (from the timetable), `recorded_by` who saved
 * it (the subject teacher, the homeroom teacher or the Registrar).
 *
 * Six rules, set by the school's administrator (not questions to the school), are added to Report
 * Rules with their defaults.
 */
return new class extends Migration
{
    public const RULES = [
        'lesson_edit_school_days' => '2',
        'lesson_homeroom_may_record' => 'yes',
        'lesson_timetable_only' => 'no',
        'lesson_not_taken' => 'left_out',
        'lesson_family_view' => 'summary',
        'lesson_untracked_students' => 'both_tracks',
    ];

    public function up(): void
    {
        Schema::create('lesson_attendance', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('section_id')->constrained('sections')->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained('subjects');
            $table->foreignId('term_id')->constrained('terms');
            $table->date('lesson_date');
            $table->unsignedTinyInteger('period_number');
            $table->enum('status', ['Present', 'Absent', 'Tardy', 'Excused']);
            $table->string('remark', 150)->nullable();
            $table->foreignId('absence_notice_id')->nullable()->constrained('absence_notices')->nullOnDelete();
            $table->foreignId('teacher_id')->nullable()->constrained('staff_profiles')->nullOnDelete();
            $table->foreignId('recorded_by')->constrained('staff_profiles');
            $table->timestamps();
            $table->unique(['student_id', 'section_id', 'lesson_date', 'period_number', 'subject_id'], 'lesson_attendance_unique');
            $table->index(['section_id', 'lesson_date']);
            $table->index(['section_id', 'subject_id', 'term_id']);
        });

        $now = now();
        foreach (self::RULES as $key => $value) {
            DB::table('report_rules')->insertOrIgnore(['key' => $key, 'value' => $value, 'pending_question' => null, 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('lesson_attendance');
        DB::table('report_rules')->whereIn('key', array_keys(self::RULES))->delete();
    }
};
