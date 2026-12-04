<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Announcement;
use App\Models\TeachingAssignment;
use App\Services\FamilyAttendanceService;
use App\Services\ResultService;
use Illuminate\Http\Request;

class StudentDashboardController extends Controller
{
    public function index(Request $request, ResultService $results, FamilyAttendanceService $family)
    {
        $student = $request->user()->student;
        abort_unless($student, 403, 'No student record linked to this account.');

        // This school year only, with the school's rules: the same figures as the Attendance page and the report card.
        $attendance = $family->forStudent($student);
        $sectionIds = $student->currentSectionIds();

        $activeYear = AcademicYear::where('is_active', true)->first();
        $currentTerm = $activeYear?->terms()->where('start_date', '<=', today())->where('end_date', '>=', today())->first();

        $assignments = TeachingAssignment::current()->whereIn('section_id', $sectionIds)->with('subject')->get();
        // The same figures as the grades page and the report card.
        $report = $currentTerm ? $results->studentTerm($student, $currentTerm) : null;
        $snapshot = collect($report?->subjects() ?? [])->filter(fn ($s) => $s->mark !== null)->values();

        $departmentId = $student->department_id;
        $notices = Announcement::where(fn ($q) => $q->whereIn('audience_type', ['School', 'Students'])
            ->orWhere(fn ($q2) => $q2->where('audience_type', 'Department')->where('audience_id', $departmentId))
            ->orWhere(fn ($q3) => $q3->where('audience_type', 'Section')->whereIn('audience_id', $sectionIds)))
            ->latest('published_at')->take(5)->get();

        return view('student.dashboard', [
            'student' => $student,
            'attendance' => $attendance,
            'attendanceRate' => $attendance['rate'],
            'report' => $report,
            'classesCount' => $assignments->count(),
            'snapshot' => $snapshot->take(3),
            'notices' => $notices,
            'recentAttendance' => $family->records($student, 3),
            'attendanceSegments' => FamilyAttendanceService::segments($attendance),
            'subjectResults' => $snapshot->map(fn ($s) => [
                'label' => $s->label,
                'value' => (float) $s->roundedMark,
                'display' => $s->roundedMark.(($text = $report->bandText($s)) ? " ({$text})" : ''),
            ])->values(),
        ]);
    }
}
