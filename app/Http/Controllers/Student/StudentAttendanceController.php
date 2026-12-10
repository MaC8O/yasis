<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Services\FamilyAttendanceService;
use Illuminate\Http\Request;

class StudentAttendanceController extends Controller
{
    public function index(Request $request, FamilyAttendanceService $family)
    {
        $student = $request->user()->student;
        abort_unless($student, 403);

        // This school year only (advisor review): the same figures as the dashboard and the report
        // card; a tab per term that has started (PR C).
        return view('student.attendance.index', [
            'student' => $student,
            'page' => $family->page($student, $request->integer('term') ?: null),
            'tabRoute' => fn (?int $termId) => route('student.attendance.index', array_filter(['term' => $termId])),
        ]);
    }
}
