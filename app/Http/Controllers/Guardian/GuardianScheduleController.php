<?php

namespace App\Http\Controllers\Guardian;

use App\Http\Controllers\Concerns\ShowsStudentWeek;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Guardian\Concerns\ResolvesChild;
use Illuminate\Http\Request;

/** Timetable PR 3: the chosen child's week, with who teaches each subject while L31 says yes. */
class GuardianScheduleController extends Controller
{
    use ResolvesChild, ShowsStudentWeek;

    public function index(Request $request)
    {
        $child = $this->selectedChild($request);

        $teachers = \App\Models\TimetableRule::allows('families_see_teacher');

        return view('guardian.schedule.index', ['children' => $this->guardianChildren($request), 'child' => $child, 'teachers' => $teachers]
            + $this->studentWeek($request, $child, $teachers));
    }
}
