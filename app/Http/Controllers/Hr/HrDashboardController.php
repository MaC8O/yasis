<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Department;
use App\Models\LeaveRequest;
use App\Models\StaffAttendance;
use App\Models\StaffProfile;
use App\Support\LeaveYear;

class HrDashboardController extends Controller
{
    public function index()
    {
        $totalStaff = StaffProfile::whereIn('status', ['Active', 'On Leave', 'Probation'])->count();
        $today = StaffAttendance::where('attendance_date', today()->toDateString())->get();
        // HR-1: decisions in the current leave year (the school year, or the calendar year), by the leave's first day.
        $leaveYear = LeaveYear::current();
        ['start' => $from, 'end' => $to] = LeaveYear::range($leaveYear);
        // A year whose end isn't known yet (no next school year) runs on from its start.
        $inYear = fn ($q) => $from
            ? $q->where('from_date', '>=', $from->toDateString())->when($to, fn ($q) => $q->where('from_date', '<=', $to->toDateString()))
            : $q->whereRaw('1 = 0');

        return view('hr.dashboard', [
            'totalStaff' => $totalStaff,
            'activeToday' => $today->whereIn('status', ['Present', 'Tardy'])->count(),
            'onLeaveToday' => $today->where('status', 'On-Leave')->count(),
            // HR-1: no figure until someone is marked today ("—", not 0%).
            'attendanceRate' => $today->count() > 0 ? round($today->whereIn('status', ['Present', 'Tardy'])->count() / $today->count() * 100) : null,
            'leaveYearLabel' => LeaveYear::label($leaveYear),
            'markedToday' => $today->count(),
            'pendingCount' => LeaveRequest::where('status', 'Pending')->count(),
            'pendingRequests' => LeaveRequest::where('status', 'Pending')->with(['staff.user', 'leaveType'])->latest()->take(3)->get(),
            'headcountByDepartment' => Department::withCount(['staffProfiles' => fn ($q) => $q->whereIn('status', ['Active', 'On Leave', 'Probation'])])
                ->having('staff_profiles_count', '>', 0)->orderByDesc('staff_profiles_count')->get(),
            'leaveStatusSegments' => [
                ['label' => 'Approved', 'value' => LeaveRequest::where('status', 'Approved')->where($inYear)->count(), 'color' => '#2E8B57'],
                ['label' => 'Pending', 'value' => LeaveRequest::where('status', 'Pending')->count(), 'color' => '#A8841B'],
                ['label' => 'Rejected', 'value' => LeaveRequest::where('status', 'Rejected')->where($inYear)->count(), 'color' => '#B0392B'],
            ],
            'activeYear' => AcademicYear::where('is_active', true)->first(),
        ]);
    }
}
