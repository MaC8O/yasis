<?php

namespace App\Http\Controllers\Guardian;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Guardian\Concerns\ResolvesChild;
use App\Models\AcademicYear;
use App\Models\Term;
use App\Services\FamilyAttendanceService;
use App\Services\ResultService;
use App\Services\Sun\SunFamilyStatements;
use Illuminate\Http\Request;

class GuardianDashboardController extends Controller
{
    use ResolvesChild;

    public function index(Request $request, ResultService $results, SunFamilyStatements $statements, FamilyAttendanceService $family)
    {
        $children = $this->guardianChildren($request);
        $child = $this->selectedChild($request);

        // This school year only, with the school's rules: the same figures as the Attendance page and the report card.
        $attendance = $family->forStudent($child);

        $activeYear = AcademicYear::where('is_active', true)->first();
        // Item 1 of the usability review: the latest term with released results, as the Grades page opens on.
        $currentTerm = Term::familyDefault($activeYear?->terms()->orderBy('sequence')->get() ?? collect(), $request->integer('term') ?: null);

        // The same figures as the grades page and the report card.
        $report = $currentTerm ? $results->studentTerm($child, $currentTerm) : null;
        $snapshot = collect($report?->subjects() ?? [])->filter(fn ($s) => $s->mark !== null)->values();

        // The latest published fee statement's status (Owing, Settled or In credit).
        $latestFees = $statements->forStudent($child)->first();

        return view('guardian.dashboard', [
            // Timetable PR 4: a Today card for each child, teachers' names while L31 says yes.
            'todays' => $children->map(fn ($c) => ['child' => $c, 'card' => app(\App\Services\TimetableToday::class)->forStudent($c, \App\Models\TimetableRule::allows('families_see_teacher'))])
                ->filter(fn ($t) => $t['card'] !== null)->values(),
            'term' => $currentTerm,
            'children' => $children,
            'child' => $child,
            'attendance' => $attendance,
            'attendanceRate' => $attendance['rate'],
            'report' => $report,
            'feeStatus' => $latestFees?->status() ?? 'No records',
            'snapshot' => $snapshot->take(6),
            'attendanceSegments' => FamilyAttendanceService::segments($attendance),
        ]);
    }
}
