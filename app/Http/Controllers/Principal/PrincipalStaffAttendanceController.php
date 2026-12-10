<?php

namespace App\Http\Controllers\Principal;

use App\Http\Controllers\Controller;
use App\Models\StaffProfile;
use App\Services\StaffAttendanceSummary;
use Illuminate\Http\Request;

/**
 * The Principal's read-only view of staff attendance (usability review, 10 December 2026): a list
 * of every current staff member with the period's figures, and one person's page. HR records it;
 * HR's remarks are left out here, and there is no link into HR's staff records.
 */
class PrincipalStaffAttendanceController extends Controller
{
    public function index(Request $request, StaffAttendanceSummary $summary)
    {
        $period = $summary->period($request->integer('term') ?: null);
        $figures = $summary->everyone($period['range']);

        $staff = StaffProfile::with('user', 'department')
            ->whereIn('staff_profiles.status', ['Active', 'On Leave', 'Probation'])
            ->join('users', 'users.id', '=', 'staff_profiles.id')->orderBy('users.name')
            ->select('staff_profiles.*')->get();

        return view('principal.staff-attendance.index', [
            'period' => $period,
            'staff' => $staff,
            'figures' => $figures,
            'empty' => StaffAttendanceSummary::figuresFromCounts([]),
            'tabRoute' => fn (?int $termId) => route('principal.staff-attendance.index', array_filter(['term' => $termId])),
        ]);
    }

    public function show(Request $request, StaffProfile $staffProfile, StaffAttendanceSummary $summary)
    {
        $staffProfile->load('user', 'department');

        return view('principal.staff-attendance.show', [
            'staffMember' => $staffProfile,
            'page' => $summary->page($staffProfile, $request->integer('term') ?: null),
            'tabRoute' => fn (?int $termId) => route('principal.staff-attendance.show', array_filter(['staffProfile' => $staffProfile->id, 'term' => $termId])),
        ]);
    }
}
