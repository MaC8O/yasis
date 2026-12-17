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

        return view('teacher.timetable.index', ['monday' => $monday, 'week' => $weeks->forTeacher($teacher, $monday)]);
    }
}
