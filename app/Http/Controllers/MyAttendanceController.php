<?php

namespace App\Http\Controllers;

use App\Services\StaffAttendanceSummary;
use Illuminate\Http\Request;

/**
 * "My attendance" (portal walkthrough PR D): every staff role sees their own attendance as HR
 * recorded it, read-only. Only the signed-in person's own record: there is no staff parameter.
 */
class MyAttendanceController extends Controller
{
    public function index(Request $request, StaffAttendanceSummary $summary)
    {
        $staff = $request->user()->staffProfile;

        return view('my-attendance.index', [
            'page' => $staff ? $summary->page($staff, $request->integer('term') ?: null) : null,
            'tabRoute' => fn (?int $termId) => route('my-attendance', array_filter(['term' => $termId])),
        ]);
    }
}
