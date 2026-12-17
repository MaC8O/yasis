<?php

namespace App\Http\Controllers\Guardian;

use App\Http\Controllers\Concerns\ShowsStudentWeek;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Guardian\Concerns\ResolvesChild;
use Illuminate\Http\Request;

/** Timetable PR 3: the chosen child's week, with who teaches each subject (L31). */
class GuardianScheduleController extends Controller
{
    use ResolvesChild, ShowsStudentWeek;

    public function index(Request $request)
    {
        $child = $this->selectedChild($request);

        return view('guardian.schedule.index', ['children' => $this->guardianChildren($request), 'child' => $child] + $this->studentWeek($request, $child));
    }
}
