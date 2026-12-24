<?php

namespace App\Http\Controllers\Guardian;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Guardian\Concerns\ResolvesChild;
use App\Http\Controllers\ReportCardController;
use App\Models\AcademicYear;
use App\Models\ReportAcknowledgement;
use App\Models\Student;
use App\Models\Term;
use App\Services\FamilyResults;
use App\Services\ReportCardActionsService;
use App\Services\ReportCardService;
use Illuminate\Http\Request;

/**
 * A guardian's read-only view of a linked child's grades and report cards. FamilyResults decides what
 * a term shows (released, being checked, or during the term), the same for the student.
 * The guardian acknowledges each released report here.
 */
class GuardianGradeController extends Controller
{
    use ResolvesChild;

    public function index(Request $request, FamilyResults $results)
    {
        $children = $this->guardianChildren($request);
        $child = $this->selectedChild($request);

        $activeYear = AcademicYear::where('is_active', true)->first();
        $terms = $results->termsFor($child, $activeYear?->terms()->orderBy('sequence')->get() ?? collect());
        $term = Term::familyDefault($terms, $request->integer('term') ?: null);
        $view = $results->for($child, $term);

        return view('guardian.grades.index', [
            'children' => $children,
            'child' => $child,
            'terms' => $terms,
            'term' => $term,
            'view' => $view,
            // Acceptance test 1: without a class this school year there is no report card to open.
            'hasClass' => $view === null || $view->hasClass,
            'releasedTerms' => $view === null || $view->hasClass ? $terms->where('results_released', true) : collect(),
        ]);
    }

    /** An old link to a child who is no longer listed never opens a brother's or sister's card. */
    private function cardChild(Request $request): Student
    {
        return $request->filled('child') ? Student::findOrFail($this->chosenChild($request, $request->integer('child'))->id) : $this->selectedChild($request);
    }

    /** The school's report card as a booklet PDF (released terms only). */
    public function reportCard(Request $request, ReportCardService $cards)
    {
        $child = $this->cardChild($request);
        $term = Term::findOrFail($request->integer('term'));
        ReportCardController::assertReleased($term);

        return ReportCardController::stream($cards->build($child, $term, family: true) ?? abort(404, 'No report card for this term.'));
    }

    /** The same report card on screen, with "I acknowledge this report". */
    public function showReportCard(Request $request, Term $term, ReportCardService $cards)
    {
        $child = $this->cardChild($request);
        ReportCardController::assertReleased($term);

        return view('report-cards.show', [
            'card' => $cards->build($child, $term, family: true) ?? abort(404, 'No report card for this term.'),
            'pdfUrl' => route('guardian.grades.report-card', ['child' => $child->id, 'term' => $term->id]),
            'backUrl' => route('guardian.grades.index', ['child' => $child->id, 'term' => $term->id]),
            'portal' => 'guardian',
            'acknowledgeUrl' => route('guardian.report-cards.acknowledge', ['term' => $term->id, 'child' => $child->id]),
            'acknowledged' => ReportAcknowledgement::current()->where('term_id', $term->id)->where('student_id', $child->id)
                ->where('role', ReportAcknowledgement::GUARDIAN)->with('user')->first(),
        ]);
    }

    public function acknowledge(Request $request, Term $term, ReportCardActionsService $actions)
    {
        $child = $this->cardChild($request);
        $actions->guardianAcknowledge($child, $term, $request->user());

        return back()->with('status', "Thank you. {$child->name}'s {$term->name} report is acknowledged.");
    }
}
