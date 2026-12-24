<?php

namespace App\Http\Controllers\Principal;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\AttendanceRecord;
use App\Models\Department;
use App\Models\DocumentRequest;
use App\Models\GradeChangeRequest;
use App\Models\LeaveRequest;
use App\Models\PromotionBatch;
use App\Models\StaffAttendance;
use App\Models\StaffProfile;
use App\Services\MarkAverages;
use App\Services\ReportCardActionsService;
use App\Services\Sun\SunFeeOverview;
use App\Support\TimeAway;

class PrincipalDashboardController extends Controller
{
    public function index(SunFeeOverview $fees, MarkAverages $averages)
    {
        $activeYear = AcademicYear::where('is_active', true)->first();

        $enrollmentByDepartment = Department::whereIn('level', ['Secondary', 'Primary', 'Early Years'])
            ->withCount(['students' => fn ($q) => $q->currentlyEnrolled()])
            ->orderByDesc('students_count')->get();
        $totalEnrollment = $enrollmentByDepartment->sum('students_count');

        // Attendance is counted by the database, by day and status: loading the records took about
        // 0.5 s on 1,100 students (load test, 10 December).
        $byDay = TimeAway::excludeAll(AttendanceRecord::where('attendance_date', '>=', today()->subDays(21))->toBase(), 'attendance_records.attendance_date', 'attendance_records.student_id')
            ->select('attendance_date', 'status')->selectRaw('COUNT(*) AS records')
            ->groupBy('attendance_date', 'status')->get()
            ->groupBy(fn ($row) => substr((string) $row->attendance_date, 0, 10))
            ->map(fn ($rows) => $rows->mapWithKeys(fn ($row) => [$row->status => (int) $row->records])->all());
        $attendanceRate = \App\Services\AttendanceScoreService::pooledShareOfCounts($byDay->get(today()->toDateString(), []));

        // This school year's marks only (owner's decision, 10 December).
        $academicAverage = $activeYear ? $averages->forYear($activeYear) : null;

        // §2.2: the Principal reads fees as leadership: the published statements of the latest
        // financial year, the same figures families see.
        $feeSummary = $fees->publishedSummary();
        $feeDistribution = $feeSummary['distribution'];
        $feeTotals = $feeSummary['totals'];

        $pendingApprovals = PromotionBatch::where('status', 'VP_Approved')->count()
            + DocumentRequest::where('type', 'Transcript')->where('status', 'Approved')->count()
            + GradeChangeRequest::where('status', 'VP_Approved')->count();

        $staffToday = StaffAttendance::where('attendance_date', today()->toDateString())->get();

        // School-wide attendance rate per school day, most recent 10 recorded days.
        $attendanceTrend = $byDay
            ->sortKeys()
            ->take(-10)
            ->map(fn ($counts, $date) => [
                'label' => \Carbon\Carbon::parse($date)->format('j M'),
                'value' => \App\Services\AttendanceScoreService::pooledShareOfCounts($counts) ?? 0,
            ])
            ->values()
            ->all();

        return view('principal.dashboard', [
            'attendanceFlags' => app(ReportCardActionsService::class)->flagSummary(),
            'attendanceTrend' => $attendanceTrend,
            'feeStatusSegments' => [
                ['label' => 'Owing', 'value' => $feeDistribution['Owing'], 'color' => '#B0392B'],
                ['label' => 'Settled', 'value' => $feeDistribution['Settled'], 'color' => '#2E8B57'],
                ['label' => 'In credit', 'value' => $feeDistribution['In credit'], 'color' => '#3B6EA5'],
            ],
            'activeYear' => $activeYear,
            'waitingForRelease' => \App\Services\ResultRelease::waiting(),
            'totalEnrollment' => $totalEnrollment,
            'enrollmentByDepartment' => $enrollmentByDepartment,
            'attendanceRate' => $attendanceRate,
            'academicAverage' => $academicAverage,
            'feeOwingCount' => $feeDistribution['Owing'],
            'feeStudents' => $feeSummary['students'],
            'outstandingTotal' => $feeTotals['owing'],
            'creditTotal' => $feeTotals['credit'],
            'pendingApprovals' => $pendingApprovals,
            'staffHeadcount' => StaffProfile::whereIn('status', ['Active', 'On Leave', 'Probation'])->count(),
            'onLeaveToday' => $staffToday->where('status', 'On-Leave')->count(),
            'pendingLeave' => LeaveRequest::where('status', 'Pending')->count(),
        ]);
    }
}
