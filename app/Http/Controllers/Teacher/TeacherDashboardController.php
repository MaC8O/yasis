<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use App\Models\AbsenceNotice;
use App\Models\AcademicYear;
use App\Models\Announcement;
use App\Models\AssessmentCategory;
use App\Models\AttendanceRecord;
use App\Models\Enrollment;
use App\Models\LeaveBalance;
use App\Models\Student;
use App\Services\GradebookTemplateService;
use App\Services\TeacherScope;
use App\Support\TimeAway;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TeacherDashboardController extends Controller
{
    public function index(Request $request)
    {
        $teacher = $request->user()->staffProfile;

        // This school year's classes only (phase 11b).
        $scope = app(TeacherScope::class);
        $taught = $scope->assignments($teacher);
        $homerooms = $scope->homerooms($teacher);
        $allSections = $taught->pluck('section')->concat($homerooms)->unique('id')->values();

        $activeYear = AcademicYear::where('is_active', true)->first();
        $term = $activeYear?->terms()->where('start_date', '<=', today())->where('end_date', '>=', today())->first()
            ?? $activeYear?->terms()->orderBy('sequence')->first();

        $attendancePending = $allSections->filter(function ($section) {
            $roster = $section->rosterOn(today())->pluck('id');
            $rosterCount = $roster->count();
            $markedCount = AttendanceRecord::where('section_id', $section->id)->where('attendance_date', today())->whereIn('student_id', $roster)->count();

            return $rosterCount > 0 && $markedCount < $rosterCount;
        })->values();

        // Advisor review, 4 December 2026, point 3: a gradebook on the school's fixed template has its
        // weights set (100%), even before its categories are first created, so it never "needs weights".
        $templates = app(GradebookTemplateService::class);
        $gradebookOverview = $taught->map(function ($assignment) use ($term, $templates) {
            if ($templates->appliesTo($assignment->section)) {
                return ['section' => $assignment->section->name, 'weight' => 100.0, 'ready' => true, 'template' => true];
            }
            $weight = AssessmentCategory::active()->where('section_id', $assignment->section_id)
                ->where('subject_id', $assignment->subject_id)->where('term_id', $term?->id)->sum('weight_pct');

            return [
                'section' => $assignment->section->name,
                'weight' => (float) $weight,
                'ready' => (float) $weight === 100.0,
                'template' => false,
            ];
        });

        $leaveBalances = LeaveBalance::where('staff_id', $teacher->id)->where('year', \App\Support\LeaveYear::current())->with('leaveType')->get();

        // §3.6 dashboard spec: flag students in my sections whose 3 most recent
        // recorded days are all Absent (consecutive-absence early warning).
        // Only each student's 3 newest records are read; loading the whole year took about 500 ms
        // for a teacher with 5 classes (load test, 10 December).
        $newest = AttendanceRecord::query()->toBase()
            ->select(['student_id', 'status'])
            ->selectRaw('ROW_NUMBER() OVER (PARTITION BY student_id ORDER BY attendance_date DESC, id DESC) AS newest')
            ->whereIn('section_id', $allSections->pluck('id'));
        $consecutiveAbsentIds = DB::query()->fromSub($newest, 'newest_records')->where('newest', '<=', 3)->get()
            ->groupBy('student_id')
            ->filter(fn ($records) => $records->count() === 3 && $records->every(fn ($r) => $r->status === 'Absent'))
            ->keys();
        $consecutiveAbsentees = Student::whereIn('id', $consecutiveAbsentIds)
            ->whereHas('enrollments', fn ($q) => $q->whereIn('section_id', $allSections->pluck('id'))->where('status', 'Active'))->get();

        // §3.6 dashboard spec: guardian absence-notice flags for my homeroom.
        $homeroomStudentIds = Enrollment::whereIn('section_id', $homerooms->pluck('id'))->where('status', 'Active')->pluck('student_id');
        $pendingNotices = AbsenceNotice::whereIn('student_id', $homeroomStudentIds)
            ->where('status', 'Submitted')
            ->with('student')
            ->get();

        // Attendance rate per section over the last 10 recorded school days.
        $sectionAttendance = $allSections->map(function ($section) {
            $rows = TimeAway::forSections([$section->id])->exclude(AttendanceRecord::where('section_id', $section->id)
                ->where('attendance_date', '>=', today()->subDays(14)), 'attendance_date')->get();

            return [
                'label' => $section->name,
                'value' => \App\Services\AttendanceScoreService::pooledShare($rows) ?? 0,
            ];
        })->filter(fn ($row) => $row['value'] > 0)->values();

        return view('teacher.dashboard', [
            // Lesson attendance PR 2: the teacher's lessons this term with no attendance yet.
            'lessonsToTake' => $teacher ? count(app(\App\Services\LessonAttendanceSummary::class)->stillToTake($teacher)) : 0,
            'today' => $teacher ? app(\App\Services\TimetableToday::class)->forTeacher($teacher) : null,
            'sectionAttendance' => $sectionAttendance,
            'consecutiveAbsentees' => $consecutiveAbsentees,
            'pendingNotices' => $pendingNotices,
            'assignedClasses' => $allSections->count(),
            'attendancePending' => $attendancePending,
            'gradebookOverview' => $gradebookOverview,
            'gradebookTasksCount' => $gradebookOverview->where('ready', false)->count(),
            'announcementsCount' => Announcement::where('author_id', $teacher->id)->count(),
            'todaySections' => $allSections,
            'leaveBalances' => $leaveBalances,
        ]);
    }
}
