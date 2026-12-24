<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\Section;
use App\Models\Student;
use App\Models\Term;
use App\Services\RegistrarReviewService;
use App\Services\ReportCardActionsService;
use App\Services\ResultService;
use Illuminate\Http\Request;

/**
 * Phase 10b. The Registrar's read-only review of a class's results for a term (each subject's
 * marks and the class's positions), with "Mark as reviewed"; the VP and the Principal see the same
 * page read-only. And the "Top three" page: per class, places 1 to 3 from the stored positions
 * (dense ties: a place can hold several students, L10), provisional while a term is open.
 */
class ResultsReviewController extends Controller
{
    public function __construct(private ResultService $results, private RegistrarReviewService $reviews) {}

    private function year(): AcademicYear
    {
        return AcademicYear::where('is_active', true)->first() ?? abort(404, 'There is no active school year.');
    }

    private function sections(AcademicYear $year)
    {
        return Section::where('academic_year_id', $year->id)->whereNull('archived_at')->orderByGradeLevel()->orderBy('name')->get();
    }

    /** The term asked for, else the latest locked one, else the one running today, else the year's first. */
    private function term($terms, Request $request): ?Term
    {
        return $terms->firstWhere('id', $request->integer('term'))
            ?? $terms->where('is_locked', true)->sortByDesc('sequence')->first()
            ?? $terms->first(fn ($t) => $t->start_date->lte(today()) && $t->end_date->gte(today()))
            ?? $terms->first();
    }

    public function index(Request $request, ReportCardActionsService $reports)
    {
        $year = $this->year();
        $sections = $this->sections($year);
        abort_if($sections->isEmpty(), 404, 'There are no classes this year.');
        $terms = Term::where('academic_year_id', $year->id)->orderBy('sequence')->get();
        $term = $this->term($terms, $request);
        // Opens on the class asked for, else the first class with positions in the term, else the first class.
        $section = $sections->firstWhere('id', $request->integer('section'))
            ?? $sections->first(fn ($s) => $this->results->sectionTerm($s, $term)->students->contains(fn ($r) => $r->position !== null))
            ?? $sections->first();

        $results = $this->results->sectionTerm($section, $term);
        // Those who left come last, with their last school day and no position.
        $left = $reports->leftIn($section, $term);
        $students = Student::query()->select(Student::BASIC)->whereIn('id', $reports->roster($section))->orderBy('name')->get();
        // Columns: every subject a student of the class takes, in the curriculum's order.
        $subjects = $results->students->flatMap(fn ($r) => collect($r->subjects)->filter->taken)
            ->unique('code')->sortBy('sortOrder')->values();

        return view('results-review.index', [
            'role' => $request->user()->getRoleNames()->first(),
            'canReview' => $request->user()->hasRole('registrar'),
            'sections' => $sections, 'section' => $section, 'terms' => $terms, 'term' => $term,
            'results' => $results, 'students' => $students->sortBy(fn ($s) => [$results->for($s)?->position ?? PHP_INT_MAX, $s->name])->values()->concat($left),
            'subjects' => $subjects,
            'status' => $this->reviews->status($section, $term),
        ]);
    }

    public function store(Request $request, Section $section, Term $term)
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);
        $this->reviews->review($section, $term, $request->user(), $data['note'] ?? null);

        return back()->with('status', "{$section->name}'s {$term->name} results are marked as reviewed.");
    }

    public function withdraw(Request $request, Section $section, Term $term)
    {
        $this->reviews->withdraw($section, $term, $request->user());

        return back()->with('status', "Your review of {$section->name}'s {$term->name} results is withdrawn.");
    }

    /**
     * The result as shown beside a place. A point total (Grade 10 frozen before L5) also shows its
     * average: the school ranks Grade 10 by the printed average, so a lower total can sit above a higher one.
     */
    private function rankedBy($r): string
    {
        return $r->average !== null && $r->basis !== 'average' ? $r->summary()." · average {$r->average}" : $r->summary();
    }

    /** Places 1, 2 and 3 in each class, for a term or the year. */
    public function topThree(Request $request)
    {
        $year = $this->year();
        $terms = Term::where('academic_year_id', $year->id)->orderBy('sequence')->get();
        $period = $request->input('term') === 'year' ? 'year' : ($this->term($terms, $request)?->id);
        $term = $period === 'year' ? null : $terms->firstWhere('id', $period);

        $classes = [];
        foreach ($this->sections($year) as $section) {
            $results = $term ? $this->results->sectionTerm($section, $term) : $this->results->sectionYear($section);
            $placed = $results->students->filter(fn ($r) => $r->position !== null && $r->position <= 3);
            $names = Student::whereIn('id', $placed->keys())->pluck('name', 'id');
            $classes[] = [
                'section' => $section,
                'frozen' => $results->frozen,
                'lockedWithoutFreeze' => $results->lockedWithoutFreeze,
                'places' => collect([1, 2, 3])->mapWithKeys(fn ($p) => [$p => $placed->where('position', $p)
                    ->map(fn ($r) => ['name' => $names[$r->studentId] ?? '—', 'result' => $this->rankedBy($r)])->sortBy('name')->values()]),
                'pending' => $results->students->filter(fn ($r) => $r->classPending)->count(),
                'ranked' => $results->students->filter(fn ($r) => $r->position !== null)->count(),
            ];
        }

        return view('results-review.top-three', [
            'role' => $request->user()->getRoleNames()->first(),
            'terms' => $terms, 'term' => $term, 'period' => $period, 'year' => $year, 'classes' => $classes,
        ]);
    }
}
