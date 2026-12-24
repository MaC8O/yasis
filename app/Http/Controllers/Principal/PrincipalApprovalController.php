<?php

namespace App\Http\Controllers\Principal;

use App\Exceptions\ActionRefused;
use App\Http\Controllers\Controller;
use App\Models\DocumentRequest;
use App\Models\Grade;
use App\Models\GradeChangeRequest;
use App\Models\PromotionBatch;
use App\Services\AuditService;
use App\Services\PromotionService;
use App\Services\ResultFreezeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PrincipalApprovalController extends Controller
{
    public function index(PromotionService $promotions)
    {
        $batches = PromotionBatch::where('status', 'VP_Approved')->with(['fromSection.department', 'fromSection.academicYear', 'vpApprovedBy.user', 'items.student', 'items.toSection'])->get();

        return view('principal.approvals.index', [
            'promotionBatches' => $batches,
            'promotionChanges' => $batches->mapWithKeys(fn ($b) => [$b->id => $promotions->sentences($b, $promotions->plan($b))]),
            'transcripts' => DocumentRequest::where('type', 'Transcript')->where('status', 'Approved')->with(['student', 'approvedBy.user'])->get(),
            'gradeChanges' => GradeChangeRequest::where('status', 'VP_Approved')
                ->with(['assessment.category.section', 'assessment.category.subject', 'student', 'term', 'requestedBy.user', 'vpApprovedBy.user'])
                ->latest()->get(),
        ]);
    }

    public function approveGradeChange(Request $request, GradeChangeRequest $gradeChangeRequest, AuditService $audit, ResultFreezeService $freezes)
    {
        abort_unless($gradeChangeRequest->status === 'VP_Approved', 403);

        $principal = $request->user()->staffProfile;
        // Loaded before the transaction: a plain read inside it, before the lock, would fix an old view of the releases.
        $term = $gradeChangeRequest->term;

        DB::transaction(function () use ($request, $gradeChangeRequest, $principal, $audit, $freezes, $term) {
            // Held to the end, so the release can't change while the correction is recorded.
            $term->lockYear();
            // Second key: apply the change. The mark stays attributed to the requesting
            // teacher; the approval chain lives on the request row and in the audit log.
            Grade::updateOrCreate(
                ['assessment_id' => $gradeChangeRequest->assessment_id, 'student_id' => $gradeChangeRequest->student_id],
                ['score' => $gradeChangeRequest->new_score, 'entered_by' => $gradeChangeRequest->requested_by]
            );

            $gradeChangeRequest->update([
                'status' => 'Applied',
                'principal_approved_by' => $principal->id,
                'principal_approved_at' => now(),
                'applied_at' => now(),
            ]);

            // A locked term's stored results are re-frozen for that section, with the freeze's own rules;
            // what changed is followed up as after a reopen (PR B): revisions, re-acknowledgement, promotion review.
            $category = $gradeChangeRequest->assessment->category;
            $revisions = app(\App\Services\ResultRevisionService::class);
            $before = $revisions->snapshot($category->section, $category->term);
            $freezes->refreezeSection($category->section, $category->term, $request->user(), "Grade change #{$gradeChangeRequest->id} applied");
            $changes = $revisions->diff($before, $revisions->snapshot($category->section, $category->term));
            $revisions->record($category->term, $category->section, $changes, $request->user(), gradeChange: $gradeChangeRequest);

            // Last, so the audit chain's turn isn't held during the recalculation above.
            $audit->log($request->user(), 'Principal co-approved and applied grade change', 'GradeChangeRequest', $gradeChangeRequest->id);
        });

        return back()->with('status', 'Grade change approved and applied.');
    }

    public function rejectGradeChange(Request $request, GradeChangeRequest $gradeChangeRequest, AuditService $audit)
    {
        abort_unless($gradeChangeRequest->status === 'VP_Approved', 403);

        $principal = $request->user()->staffProfile;
        $gradeChangeRequest->update(['status' => 'Rejected', 'principal_approved_by' => $principal->id, 'principal_approved_at' => now()]);

        $audit->log($request->user(), 'Principal rejected grade-change request', 'GradeChangeRequest', $gradeChangeRequest->id);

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

    public function approveTranscript(Request $request, DocumentRequest $documentRequest, AuditService $audit)
    {
        abort_unless($documentRequest->type === 'Transcript' && $documentRequest->status === 'Approved', 403);
        \App\Services\TermReopeningService::refuseIfOpen(\App\Models\TermReopening::openForStudent($documentRequest->student_id), "{$documentRequest->student->name}'s transcript");

        $principal = $request->user()->staffProfile;
        $documentRequest->update(['status' => 'Ready', 'principal_approved_by' => $principal->id, 'principal_approved_at' => now()]);

        $audit->log($request->user(), 'Principal co-approved transcript release', 'DocumentRequest', $documentRequest->id);

        return back()->with('status', 'Transcript approved — ready for the Registrar to issue.');
    }

    public function rejectTranscript(Request $request, DocumentRequest $documentRequest, AuditService $audit)
    {
        abort_unless($documentRequest->type === 'Transcript' && $documentRequest->status === 'Approved', 403);
        $reason = $this->optionalReason($request);

        $principal = $request->user()->staffProfile;
        $documentRequest->update(['status' => 'Returned', 'principal_approved_by' => $principal->id, 'principal_approved_at' => now(), 'return_reason' => $reason]);

        $audit->log($request->user(), 'Principal returned transcript to Registrar', 'DocumentRequest', $documentRequest->id, $reason !== null ? ['reason' => $reason] : null);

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
