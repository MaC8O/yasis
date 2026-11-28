<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 11a: an assignment runs from starts_on to ended_on, so a change of teacher ends one row
 * and opens another instead of overwriting it. One open assignment per class and subject: a
 * unique index over (section, subject, open_key), where open_key is 1 while the row is open and
 * NULL once it has ended (NULLs don't clash). Existing rows start at their school year's start.
 * The class and teacher keys stop cascading: a class or teacher with assignments isn't deleted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('teaching_assignments', function (Blueprint $table) {
            $table->date('starts_on')->nullable()->after('teacher_id');
            $table->date('ended_on')->nullable()->after('starts_on');
        });

        $yearStarts = DB::table('terms')->groupBy('academic_year_id')->selectRaw('academic_year_id, MIN(start_date) AS starts')->pluck('starts', 'academic_year_id');
        foreach (DB::table('teaching_assignments')->join('sections', 'sections.id', '=', 'teaching_assignments.section_id')
            ->get(['teaching_assignments.id', 'teaching_assignments.created_at', 'sections.academic_year_id']) as $row) {
            $starts = $yearStarts[$row->academic_year_id] ?? ($row->created_at ? substr($row->created_at, 0, 10) : now()->toDateString());
            DB::table('teaching_assignments')->where('id', $row->id)->update(['starts_on' => $starts]);
        }

        Schema::table('teaching_assignments', function (Blueprint $table) {
            $table->date('starts_on')->nullable(false)->change();
            $table->boolean('open_key')->storedAs('IF(ended_on IS NULL, 1, NULL)')->after('ended_on');
            // The section key keeps an index of its own once the old unique pair goes.
            $table->index('section_id', 'teaching_assignments_section_id_index');
        });

        Schema::table('teaching_assignments', function (Blueprint $table) {
            $table->dropUnique('teaching_assignments_section_id_subject_id_unique');
            $table->unique(['section_id', 'subject_id', 'open_key'], 'teaching_assignments_open_unique');
            $table->dropForeign(['section_id']);
            $table->dropForeign(['teacher_id']);
        });

        Schema::table('teaching_assignments', function (Blueprint $table) {
            $table->foreign('section_id')->references('id')->on('sections')->restrictOnDelete();
            $table->foreign('teacher_id')->references('id')->on('staff_profiles')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        $ended = DB::table('teaching_assignments')->whereNotNull('ended_on')->count();
        if ($ended > 0) {
            throw new RuntimeException("Not rolled back: {$ended} ended teaching assignment(s) would be lost (the old table keeps one row per class and subject). Remove them first if that is really intended.");
        }

        Schema::table('teaching_assignments', function (Blueprint $table) {
            $table->dropForeign(['section_id']);
            $table->dropForeign(['teacher_id']);
        });

        Schema::table('teaching_assignments', function (Blueprint $table) {
            $table->unique(['section_id', 'subject_id']);
            $table->dropUnique('teaching_assignments_open_unique');
            $table->dropIndex('teaching_assignments_section_id_index');
            $table->dropColumn(['open_key', 'ended_on', 'starts_on']);
        });

        Schema::table('teaching_assignments', function (Blueprint $table) {
            $table->foreign('section_id')->references('id')->on('sections')->cascadeOnDelete();
            $table->foreign('teacher_id')->references('id')->on('staff_profiles')->cascadeOnDelete();
        });
    }
};
