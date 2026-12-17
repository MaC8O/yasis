<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Section;
use App\Models\Student;
use App\Services\TimetableWeek;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Timetable PR 3: a student's week (the student's own My Schedule and the guardian's Schedule): their
 * class this school year, and in Grades 10 to 12 only the subjects for everyone and their own track's.
 */
trait ShowsStudentWeek
{
    /** @return array{section: ?Section, track: ?string, monday: Carbon, week: ?array} */
    protected function studentWeek(Request $request, Student $student, bool $teachers = true): array
    {
        $request->validate(['week' => ['nullable', 'date']]);
        $monday = TimetableWeek::weekOf($request->query('week'));
        $section = Section::with('gradeLevel')->whereIn('id', $student->currentSectionIds())->first();
        $track = $section ? TimetableWeek::trackOf($student->id, $section) : null;
        $week = $section ? app(TimetableWeek::class)->forSection($section, $monday, $track, null, $teachers) : null;

        return ['section' => $section, 'track' => $track, 'monday' => $monday, 'week' => $week];
    }
}
