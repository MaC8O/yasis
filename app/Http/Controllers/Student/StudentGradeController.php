<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Student\Concerns\ResolvesOwnStudent;
use App\Http\Controllers\ReportCardController;
use App\Models\AcademicYear;
use App\Models\Term;
use App\Services\FamilyResults;
use App\Services\ReportCardService;
use Illuminate\Http\Request;

/**
 * The student's own grades and report cards. FamilyResults decides what a term shows (released, being
 * checked, or during the term), the same for the guardian.
 */
class StudentGradeController extends Controller
{
    use ResolvesOwnStudent;

    public function index(Request $request, FamilyResults $results)
    {
        $student = $this->ownStudent($request);

        $activeYear = AcademicYear::where('is_active', true)->first();
        $terms = $results->termsFor($student, $activeYear?->terms()->orderBy('sequence')->get() ?? collect());
        $term = Term::familyDefault($terms, $request->integer('term') ?: null);
        $view = $results->for($student, $term);

        return view('student.grades.index', [
            'student' => $student,
            'terms' => $terms,
            'term' => $term,
            'view' => $view,
            // Acceptance test 1: without a class this school year there is no report card to open.
            'hasClass' => $view === null || $view->hasClass,
            'releasedTerms' => $view === null || $view->hasClass ? $terms->where('results_released', true) : collect(),
        ]);
    }

    /** The school's report card as a booklet PDF (released terms only). */
    public function reportCard(Request $request, ReportCardService $cards)
    {
        $student = $this->ownStudent($request);
        $term = Term::findOrFail($request->integer('term'));
        ReportCardController::assertReleased($term);

        return ReportCardController::stream($cards->build($student, $term, family: true) ?? abort(404, 'No report card for this term.'));
    }

    /** The same report card on screen. */
    public function showReportCard(Request $request, Term $term, ReportCardService $cards)
    {
        $student = $this->ownStudent($request);
        ReportCardController::assertReleased($term);

        return view('report-cards.show', [
            'card' => $cards->build($student, $term, family: true) ?? abort(404, 'No report card for this term.'),
            'pdfUrl' => route('student.grades.report-card', ['term' => $term->id]),
            'backUrl' => route('student.grades.index', ['term' => $term->id]),
            'portal' => 'student',
        ]);
    }
}
