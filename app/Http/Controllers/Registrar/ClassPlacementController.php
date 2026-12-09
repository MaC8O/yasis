<?php

namespace App\Http\Controllers\Registrar;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Enrollment;
use App\Models\GradeLevel;
use App\Models\Section;
use App\Services\ClassPlacementService;
use Illuminate\Http\Request;

/**
 * Class placement (C6): one grade of one school year at a time, its classes with their counts, and
 * the students in them with whether each can still move. Moves go through ClassPlacementService.
 */
class ClassPlacementController extends Controller
{
    public function __construct(private ClassPlacementService $placement) {}

    public function index(Request $request)
    {
        $years = AcademicYear::orderByDesc('year_label')->get();
        $year = $years->firstWhere('id', $request->integer('academic_year')) ?? $years->firstWhere('is_active', true) ?? $years->first();

        // Grades that have a class this year, in school order.
        $sectionsThisYear = $year ? Section::active()->where('academic_year_id', $year->id)->whereNotNull('grade_level_id')->get() : collect();
        $grades = GradeLevel::whereIn('id', $sectionsThisYear->pluck('grade_level_id')->unique())->ordered()->get();
        $grade = $grades->firstWhere('id', $request->integer('grade')) ?? $grades->first();

        $sections = $grade
            ? Section::active()->where('academic_year_id', $year->id)->where('grade_level_id', $grade->id)
                ->withCount(['enrollments as active_count' => fn ($q) => $q->where('status', 'Active')])
                ->orderByGradeLevel()->get()
            : collect();

        $classFilter = $sections->firstWhere('id', $request->integer('class'));
        $search = $request->string('search')->trim()->value();

        $enrollments = Enrollment::with(['student', 'section'])
            ->whereIn('section_id', ($classFilter ? collect([$classFilter]) : $sections)->pluck('id'))
            ->where('status', 'Active')
            ->when($search !== '', fn ($q) => $q->whereHas('student', fn ($s) => $s->where(fn ($w) => $w->where('name', 'like', "%{$search}%")->orWhere('student_id_number', 'like', "%{$search}%"))))
            ->get()
            ->sortBy([fn ($e) => $e->section->name, fn ($e) => $e->student->name])
            ->values();

        $blockers = [];
        foreach ($enrollments->groupBy('section_id') as $sectionId => $rows) {
            $blockers += $this->placement->blockersIn($rows->first()->section, $rows->pluck('student_id'));
        }

        return view('registrar.placement.index', [
            'years' => $years,
            'year' => $year,
            'grades' => $grades,
            'grade' => $grade,
            'sections' => $sections,
            'classFilter' => $classFilter,
            'search' => $search,
            'enrollments' => $enrollments,
            'blockers' => $blockers,
        ]);
    }

    public function move(Request $request)
    {
        $data = $request->validate([
            'student_ids' => ['required', 'array', 'min:1'],
            'student_ids.*' => ['integer', 'distinct'],
            'target_section_id' => ['required', 'integer', 'exists:sections,id'],
        ], [
            'student_ids.required' => 'Select at least one student to move.',
            'target_section_id.required' => 'Choose the class to move them to.',
        ]);
        $target = Section::findOrFail($data['target_section_id']);

        $moved = $this->placement->move($request->user(), $data['student_ids'], $target);

        return back()->with('status', "{$moved} student(s) moved to {$target->name}.");
    }
}
