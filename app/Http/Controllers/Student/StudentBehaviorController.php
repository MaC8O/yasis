<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Behavior\BehaviorStudentController;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Student\Concerns\ResolvesOwnStudent;
use Illuminate\Http\Request;

/** Student → Behavior: their own score, stage, office visits and reports. Read only. */
class StudentBehaviorController extends Controller
{
    use ResolvesOwnStudent;

    public function index(Request $request)
    {
        $student = $this->ownStudent($request);

        return view('family.behavior', BehaviorStudentController::record($student) + [
            'student' => $student, 'role' => 'student', 'children' => null,
        ]);
    }
}
