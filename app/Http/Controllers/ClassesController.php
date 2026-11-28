<?php

namespace App\Http\Controllers;

use App\Services\ClassesOverview;
use Illuminate\Http\Request;

/**
 * Classes & Teachers, read-only (phase 11a): the Admin, Principal and VP see each school year's
 * classes and who teaches what, by class and by teacher. Only the Registrar changes them
 * (registrar.sections.*, registrar.teaching-assignments.*). Routed per portal
 * (<role>.classes.index), like the fee schedule.
 */
class ClassesController extends Controller
{
    public function index(Request $request, ClassesOverview $overview)
    {
        $year = $overview->year($request->integer('academic_year') ?: null);

        return view('classes.index', [
            'portal' => strtok($request->route()->getName(), '.'),
            'years' => $overview->years(),
            'year' => $year,
            'overview' => $year ? $overview->forYear($year) : ['classes' => collect(), 'teachers' => collect(), 'unassigned' => 0],
            'tab' => $request->query('tab') === 'teachers' ? 'teachers' : 'classes',
        ]);
    }
}
