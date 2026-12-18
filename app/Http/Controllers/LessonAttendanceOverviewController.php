<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\Section;
use App\Services\LessonAttendanceSummary;
use App\Services\TimetableClock;
use Illuminate\Http\Request;

/**
 * Lesson attendance, PR 2: the VP's and the Principal's read-only view, for a term so far.
 *  - every class: lessons held, taken, not taken, and the class's lesson attendance;
 *  - one class (?section=): per subject and per student, and "present but missed a lesson";
 *  - lessons not taken, by teacher, and one teacher's list (?teacher=).
 * Figures in periods, as LessonAttendanceSummary explains; none of them is the report card's.
 */
class LessonAttendanceOverviewController extends Controller
{
    public function index(Request $request, LessonAttendanceSummary $summary, TimetableClock $clock)
    {
        $request->validate(['term' => ['nullable', 'integer'], 'section' => ['nullable', 'integer'], 'teacher' => ['nullable', 'integer']]);
        [$terms, $term] = LessonAttendanceSummary::terms($request->integer('term') ?: null);
        $year = AcademicYear::where('is_active', true)->first();
        $sections = $year ? Section::with(['gradeLevel', 'homeroomTeacher.user'])->where('academic_year_id', $year->id)->active()->orderByGradeLevel()->get() : collect();
        $role = $request->user()->hasRole('principal') ? 'principal' : 'vp_academic';
        $view = ['role' => $role, 'terms' => $terms, 'term' => $term, 'sections' => $sections, 'section' => null];

        if ($term && $request->filled('section')) {
            $section = $sections->firstWhere('id', $request->integer('section'));
            abort_unless($section, 404);

            return view('lesson-attendance.overview', array_merge($view, ['mode' => 'class', 'section' => $section,
                'grid' => $summary->grid($section, $term), 'missed' => $summary->missed($section, $term)]));
        }

        $classRows = [];
        $missing = collect();
        foreach ($term ? $sections : [] as $section) {
            $c = $summary->coverage($section, $term);
            $classRows[] = ['section' => $section, 'figures' => $summary->classFigures($section, $term)] + $c;
            $missing = $missing->merge($c['missing']);
        }
        $byTeacher = $missing->groupBy(fn ($m) => $m['lesson']['teacher_id'] ?? 0)->map(fn ($g, $id) => [
            'id' => (int) $id, 'name' => $id ? $clock->teacherName((int) $id) : 'No teacher assigned',
            'lessons' => $g->count(), 'periods' => $g->sum(fn ($m) => count($m['lesson']['periods'])),
            'oldest' => $g->min('date'), 'classes' => $g->pluck('section.name')->unique()->sort()->values()->all(),
        ])->sortByDesc('periods')->values();

        if ($request->filled('teacher')) {
            $teacherId = $request->integer('teacher');

            return view('lesson-attendance.overview', array_merge($view, ['mode' => 'teacher', 'teacherName' => $teacherId ? $clock->teacherName($teacherId) : 'No teacher assigned',
                'list' => $missing->filter(fn ($m) => (int) ($m['lesson']['teacher_id'] ?? 0) === $teacherId)->sortBy(fn ($m) => [$m['date'], $m['lesson']['start']])->values()]));
        }

        return view('lesson-attendance.overview', array_merge($view, ['mode' => 'school', 'classRows' => $classRows, 'byTeacher' => $byTeacher]));
    }
}
