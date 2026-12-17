<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Concerns\ShowsStudentWeek;
use App\Http\Controllers\Controller;
use App\Models\TeachingAssignment;
use Illuminate\Http\Request;

/** My Schedule: the week (timetable PR 3), then the subjects and their teachers. */
class StudentScheduleController extends Controller
{
    use ShowsStudentWeek;

    public function index(Request $request)
    {
        $student = $request->user()->student;
        abort_unless($student, 403);

        // This school year's class only (advisor review), never last year's or a planned year's.
        $assignments = TeachingAssignment::current()->whereIn('section_id', $student->currentSectionIds())
            ->with(['subject', 'section', 'teacher.user'])->get();

        return view('student.schedule.index', ['student' => $student, 'assignments' => $assignments] + $this->studentWeek($request, $student));
    }
}
