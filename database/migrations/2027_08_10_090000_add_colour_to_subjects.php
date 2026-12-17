<?php

use App\Support\SubjectPalette;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Timetable PR 3, suggestion H: `subjects.colour`, a fixed colour (1 to 24, see SubjectPalette) used for
 * the subject in every timetable view. Handed out in catalogue order (by code): each subject gets the
 * lowest colour no subject it shares a grade with has, in every grade it belongs to; Chapel and any
 * other timetable-only subject differ from every subject.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subjects', function (Blueprint $table) {
            $table->unsignedTinyInteger('colour')->nullable()->after('timetable_only');
        });
        foreach ($this->colours() as $id => $colour) {
            DB::table('subjects')->where('id', $id)->update(['colour' => $colour]);
        }
    }

    /** @return array<int, int> subject id => colour */
    public function colours(): array
    {
        $subjects = DB::table('subjects')->orderBy('code')->get(['id', 'timetable_only']);
        $grades = DB::table('subject_offerings')->get(['grade_level_id', 'subject_id'])->groupBy('grade_level_id')
            ->map(fn ($rows) => $rows->pluck('subject_id')->map(fn ($v) => (int) $v)->unique()->values()->all())->all();
        $all = $subjects->pluck('id')->map(fn ($v) => (int) $v)->all();
        $only = $subjects->filter(fn ($s) => (bool) $s->timetable_only)->pluck('id')->map(fn ($v) => (int) $v)->all();

        return SubjectPalette::assign($all, SubjectPalette::neighbours($grades, $only, $all));
    }

    public function down(): void
    {
        Schema::table('subjects', function (Blueprint $table) {
            $table->dropColumn('colour');
        });
    }
};
