<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\DhscResult;
use App\Models\Section;
use App\Models\Student;
use App\Services\DhscResultService;
use Illuminate\Http\Request;

/**
 * L5, L6: Grade 10's DHSC result. Each Grade 10 class with its students' year marks, whether they
 * are eligible to sit the DHSC (flagged L6) and MYUM's result. The Registrar enters and changes
 * the result; the VP and the Principal see the same page read-only.
 */
class DhscResultController extends Controller
{
    public function __construct(private DhscResultService $dhsc) {}

    private function year(): AcademicYear
    {
        return AcademicYear::where('is_active', true)->first() ?? abort(404, 'There is no active school year.');
    }

    public function index(Request $request)
    {
        $year = $this->year();
        $sections = $this->dhsc->sections($year);
        $section = $sections->firstWhere('id', $request->integer('section')) ?? $sections->first();

        return view('dhsc-results.index', [
            'role' => $request->user()->getRoleNames()->first(),
            'canEdit' => $request->user()->hasRole('registrar'),
            'year' => $year,
            'sections' => $sections,
            'section' => $section,
            'rows' => $section ? $this->dhsc->overview($section) : collect(),
            'minMark' => $section ? $this->dhsc->minMark($section) : null,
            'documents' => \App\Models\DhscResultDocument::with('uploadedBy')->where('academic_year_id', $year->id)->latest()->get(),
        ]);
    }

    public function edit(Request $request, Section $section, Student $student)
    {
        abort_unless($this->dhsc->isDhscSection($section), 404);
        abort_unless($section->enrollments()->where('student_id', $student->id)->where('status', '!=', 'Withdrawn')->exists(), 404);

        return view('dhsc-results.edit', [
            'section' => $section,
            'student' => $student,
            'subjects' => $this->dhsc->subjectsFor($section, $student),
            'result' => DhscResult::with('subjects')->where('student_id', $student->id)->where('academic_year_id', $section->academic_year_id)->first(),
            'classes' => $this->dhsc->classes($section),
        ]);
    }

    public function update(Request $request, Section $section, Student $student)
    {
        abort_unless($this->dhsc->isDhscSection($section), 404);
        $data = $request->validate([
            'marks' => ['required', 'array'],
            'marks.*' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'class_label' => ['nullable', 'string', 'max:20'],
            'class_reason' => ['nullable', 'string', 'max:500'],
        ]);

        $result = $this->dhsc->save($section, $student, $data['marks'], $data['class_label'] ?? null, $data['class_reason'] ?? null, $request->user());

        return redirect()->route('dhsc-results.index', ['section' => $section->id])
            ->with('status', "{$student->name}'s DHSC result is saved: {$result->summary()}, ".($result->passed ? 'pass' : 'fail').'.');
    }
}
