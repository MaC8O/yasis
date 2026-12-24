<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use App\Services\TeacherScope;
use Illuminate\Http\Request;

class TeacherClassesController extends Controller
{
    public function index(Request $request)
    {
        $teacher = $request->user()->staffProfile;

        // This school year's classes only (phase 11b): last year's homeroom class no longer shows.
        $scope = app(TeacherScope::class);
        $taught = $scope->assignments($teacher);
        $homerooms = $scope->homerooms($teacher);

        $rows = $taught->map(fn ($assignment) => [
            'section' => $assignment->section,
            'subject' => $assignment->subject->name,
            'subject_id' => $assignment->subject_id,
            'students' => $assignment->section->enrollments()->where('status', 'Active')->count(),
            'gradebook' => true,
        ]);

        foreach ($homerooms as $section) {
            if (! $taught->contains(fn ($a) => $a->section_id === $section->id)) {
                $rows->push([
                    'section' => $section,
                    'subject' => 'Homeroom',
                    'students' => $section->enrollments()->where('status', 'Active')->count(),
                    'gradebook' => false,
                ]);
            }
        }

        return view('teacher.classes.index', [
            'rows' => $rows,
            'stats' => [
                // TCH-6: a class is a section; its students are counted once, however many subjects are taught there.
                'classes' => $rows->pluck('section.id')->unique()->count(),
                'students' => $rows->unique(fn ($r) => $r['section']->id)->sum('students'),
                'subjects' => $taught->pluck('subject_id')->unique()->count(),
            ],
        ]);
    }
}
