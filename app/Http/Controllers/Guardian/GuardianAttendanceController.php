<?php

namespace App\Http\Controllers\Guardian;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Guardian\Concerns\ResolvesChild;
use App\Services\FamilyAttendanceService;
use Illuminate\Http\Request;

class GuardianAttendanceController extends Controller
{
    use ResolvesChild;

    public function index(Request $request, FamilyAttendanceService $family)
    {
        $children = $this->guardianChildren($request);
        $child = $this->selectedChild($request);

        // This school year only (advisor review): the same figures as the dashboard and the report card.
        $figures = $family->forStudent($child);

        return view('guardian.attendance.index', [
            'children' => $children,
            'child' => $child,
            'records' => $family->records($child),
            'figures' => $figures,
        ]);
    }
}
