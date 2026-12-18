<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Announcement;
use App\Models\TeachingAssignment;
use App\Models\Term;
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
        // Item 1 of the usability review: the latest term with released results, as the Grades page opens on.
        $currentTerm = Term::familyDefault($activeYear?->terms()->orderBy('sequence')->get() ?? collect(), $request->integer('term') ?: null);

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
            'today' => app(\App\Services\TimetableToday::class)->forStudent($student),
            'term' => $currentTerm,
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
