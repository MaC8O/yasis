<?php

namespace App\Http\Controllers\Principal;

use App\Http\Controllers\Controller;
use App\Models\DocumentRequest;
use App\Models\GradeChangeRequest;
use App\Models\PromotionBatch;
use App\Models\Student;
use App\Services\PromotionService;
use App\Services\TwoKeyApprovalService;
use Illuminate\Http\Request;

class PrincipalApprovalController extends Controller
{
    public function index(PromotionService $promotions)
    {
        $batches = PromotionBatch::where('status', 'VP_Approved')->with(['fromSection.department', 'fromSection.academicYear', 'vpApprovedBy.user', 'items.student', 'items.toSection'])->get();

        return view('principal.approvals.index', [
            'promotionBatches' => $batches,
            'promotionChanges' => $batches->mapWithKeys(fn ($b) => [$b->id => $promotions->sentences($b, $promotions->plan($b))]),
            'transcripts' => DocumentRequest::where('type', 'Transcript')->where('status', 'Approved')->with(['student', 'approvedBy.user'])->get(),
            'graduates' => $promotions->graduates(),
            'gradeChanges' => GradeChangeRequest::where('status', 'VP_Approved')
                ->with(['assessment.category.section', 'assessment.category.subject', 'student', 'term', 'requestedBy.user', 'vpApprovedBy.user'])
                ->latest()->get(),
        ]);
    }

    public function approveGradeChange(Request $request, GradeChangeRequest $gradeChangeRequest, TwoKeyApprovalService $approvals)
    {
        $approvals->applyGradeChange($gradeChangeRequest, $request->user());

        return back()->with('status', 'Grade change approved and applied.');
    }

    public function rejectGradeChange(Request $request, GradeChangeRequest $gradeChangeRequest, TwoKeyApprovalService $approvals)
    {
        $approvals->principalRejectGradeChange($gradeChangeRequest, $request->user());

        return back()->with('status', 'Grade-change request rejected.');
    }

    /** Applies the batch; students who left or are already placed next year are reported (PromotionService). */
    public function approvePromotion(Request $request, PromotionBatch $promotionBatch, PromotionService $promotions)
    {
        $result = $promotions->apply($promotionBatch, $request->user());
        $notes = array_merge($result['skipped'] ? ['Skipped: '.implode(' ', $result['skipped'])] : [], $result['kept'] ? ['Kept their class: '.implode(' ', $result['kept'])] : []);

        return back()->with('status', 'Promotion batch approved and applied.')
            ->with('warning', $notes ? implode(' ', $notes) : null);
    }

    public function rejectPromotion(Request $request, PromotionBatch $promotionBatch, PromotionService $promotions)
    {
        $promotions->principalReturn($promotionBatch, $request->user(), $this->optionalReason($request));

        return back()->with('status', 'Promotion batch rejected.');
    }

    /** One student graduated by a batch by mistake. The reason is required and kept in the audit log. */
    public function undoGraduation(Request $request, PromotionBatch $promotionBatch, string $student, PromotionService $promotions)
    {
        $student = Student::findBasic($student);
        $data = $request->validate(['undo_reason' => ['required', 'string', 'max:255']], ['undo_reason.required' => "Say why {$student->name}'s graduation is undone."], ['undo_reason' => 'reason']);
        $notes = $promotions->undoGraduation($promotionBatch, $student->id, $request->user(), $data['undo_reason']);

        return back()->with('status', "{$student->name}'s graduation is undone. They are Enrolled again, and the Registrar can prepare a new batch for them.")
            ->with('warning', $notes ? implode(' ', $notes) : null);
    }

    public function approveTranscript(Request $request, DocumentRequest $documentRequest, TwoKeyApprovalService $approvals)
    {
        abort_unless($documentRequest->type === 'Transcript', 403);
        $approvals->principalDecideTranscript($documentRequest, true, $request->user());

        return back()->with('status', 'Transcript approved — ready for the Registrar to issue.');
    }

    public function rejectTranscript(Request $request, DocumentRequest $documentRequest, TwoKeyApprovalService $approvals)
    {
        abort_unless($documentRequest->type === 'Transcript', 403);
        $approvals->principalDecideTranscript($documentRequest, false, $request->user(), $this->optionalReason($request));

        return back()->with('status', 'Transcript returned to Registrar.');
    }

    /**
     * Usability review LEAD-4 (owner's decision, 11 December 2026): an optional reason for a
     * return, shown to the Registrar and kept in the audit entry.
     */
    private function optionalReason(Request $request): ?string
    {
        $reason = trim((string) ($request->validate(['reason' => ['nullable', 'string', 'max:500']])['reason'] ?? ''));

        return $reason === '' ? null : $reason;
    }
}
