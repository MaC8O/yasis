<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use App\Services\TimetableWeek;
use Illuminate\Http\Request;

/** Timetable PR 3: My Timetable, every period the teacher teaches in the week, with the breaks. */
class TeacherTimetableController extends Controller
{
    public function index(Request $request, TimetableWeek $weeks)
    {
        $teacher = $request->user()->staffProfile;
        abort_unless($teacher, 403);
        $request->validate(['week' => ['nullable', 'date']]);
        $monday = TimetableWeek::weekOf($request->query('week'));

        $week = $weeks->forTeacher($teacher, $monday);
        // Lesson attendance PR 1: each period up to today links to its lesson's attendance.
        foreach ($week['cells'] as $key => $byDate) {
            foreach ($byDate as $date => $items) {
                foreach ($items as $n => $i) {
                    if ($i['kind'] === 'period' && isset($i['section_id'], $i['period']) && $date <= today()->toDateString()) {
                        $week['cells'][$key][$date][$n]['href'] = route('teacher.lesson-attendance.index', ['section' => $i['section_id'], 'date' => $date, 'period' => $i['period'], 'subject' => $i['subject_id']]);
                    }
                }
            }
        }

        return view('teacher.timetable.index', ['monday' => $monday, 'week' => $week]);
    }
}
