<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\ReportCardController;
use App\Models\Student;
use App\Models\Term;
use App\Services\AuditService;
use App\Services\ReportCardService;
use App\Services\StudentOverview;
use Illuminate\Http\Request;

/**
 * Admin → a student's overview and released report cards, read-only (Admin review, December 2026).
 * Every one opened is audited. The student arrives as an id, not a bound model: StudentOverview
 * loads only the columns these pages may read.
 */
class StudentOverviewController extends Controller
{
    public function __construct(private StudentOverview $overview, private AuditService $audit) {}

    public function show(Request $request, int $student)
    {
        $student = $this->overview->find($student);
        $this->audit->log($request->user(), 'Viewed student overview', 'Student', $student->id);

        return view('admin.students.show', $this->overview->for($student));
    }

    public function reportCard(Request $request, int $student, Term $term, ReportCardService $cards)
    {
        $student = $this->overview->find($student);

        return view('report-cards.show', [
            'card' => $this->card($request, $student, $term, $cards, 'Viewed report card'),
            'pdfUrl' => route('admin.users.student.report-card.pdf', [$student->id, $term]),
            'backUrl' => route('admin.users.student', $student->id),
            'portal' => 'admin',
        ]);
    }

    public function reportCardPdf(Request $request, int $student, Term $term, ReportCardService $cards)
    {
        return ReportCardController::stream($this->card($request, $this->overview->find($student), $term, $cards, 'Opened report card PDF'));
    }

    private function card(Request $request, Student $student, Term $term, ReportCardService $cards, string $action): array
    {
        abort_unless($this->overview->canOpenReportCard($student, $term), 403,
            "This report card can't be opened: its term, or an earlier term printed on it, hasn't been released.");
        $card = $cards->build($student, $term) ?? abort(404, 'No report card for this term.');
        // Under "changes", which the audit log page shows: which card it was.
        $this->audit->log($request->user(), $action, 'Student', $student->id, ['changes' => ['report_card' => "{$term->name}, {$term->academicYear->year_label}"]]);

        return $card;
    }
}
