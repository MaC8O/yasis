<?php

namespace App\Http\Controllers\Principal;

use App\Exceptions\ActionRefused;
use App\Http\Controllers\Controller;
use App\Models\DocumentRequest;
use App\Models\Enrollment;
use App\Models\Grade;
use App\Models\GradeChangeRequest;
use App\Models\PromotionBatch;
use App\Services\AuditService;
use App\Services\ResultFreezeService;
use App\Services\ResultService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PrincipalApprovalController extends Controller
{
    public function index()
    {
        return view('principal.approvals.index', [
            'promotionBatches' => PromotionBatch::where('status', 'VP_Approved')->with(['fromSection.department', 'fromSection.academicYear', 'vpApprovedBy.user', 'items.student', 'items.toSection'])->get(),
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

    public function approvePromotion(Request $request, PromotionBatch $promotionBatch, AuditService $audit, ResultService $results)
    {
        abort_unless($promotionBatch->status === 'VP_Approved', 403);
        \App\Services\TermReopeningService::refuseIfOpen(\App\Models\TermReopening::openFor($promotionBatch->from_section_id), 'This promotion batch');

        // L3: a student whose SUPW is still Incomplete is not promoted, whatever the batch says.
        $recommendations = $results->promotionRecommendations($promotionBatch->fromSection);
        $held = $promotionBatch->items->filter(fn ($item) => in_array($item->action, ['Promote', 'Graduate'], true)
            && ($recommendations[$item->student_id]['action'] ?? null) === ResultService::HOLD);
        if ($held->isNotEmpty()) {
            throw new ActionRefused('Not applied: SUPW is still Incomplete for '.$held->map(fn ($item) => $item->student->name)->implode(', ')
                .', so promotion is held until it is Complete. Reject the batch so the Registrar can prepare it again.');
        }

        $principal = $request->user()->staffProfile;

        // All or nothing: every student's decision, the batch and the audit entry, or none of them.
        DB::transaction(function () use ($request, $promotionBatch, $principal, $audit) {
            // Locked and read again, so a batch sent twice at the same moment is applied once.
            $batch = PromotionBatch::lockForUpdate()->findOrFail($promotionBatch->id);
            abort_unless($batch->status === 'VP_Approved', 403);

            // A batch prepared earlier can still name a class of the same or an older year, or one archived since.
            $targets = PromotionBatch::targetSections($batch->fromSection)->pluck('id')->all();
            $wrong = $batch->items->filter(fn ($item) => $item->action === 'Promote' && $item->to_section_id && ! in_array($item->to_section_id, $targets, true));
            if ($wrong->isNotEmpty()) {
                throw new ActionRefused('Not applied: the class chosen for '.$wrong->map(fn ($item) => $item->student->name)->implode(', ')
                    ." isn't a class in use in a later school year. Reject the batch so the Registrar can prepare it again.");
            }

            foreach ($batch->items as $item) {
                $currentEnrollment = Enrollment::where('student_id', $item->student_id)
                    ->where('section_id', $batch->from_section_id)->where('status', 'Active')->first();

                if ($item->action === 'Graduate') {
                    $item->student->update(['enrollment_status' => 'Graduated']);
                    $currentEnrollment?->update(['status' => 'Completed']);
                } elseif ($item->action === 'Promote' && $item->to_section_id) {
                    $currentEnrollment?->update(['status' => 'Completed']);
                    Enrollment::firstOrCreate(
                        ['student_id' => $item->student_id, 'section_id' => $item->to_section_id],
                        ['status' => 'Active']
                    );
                }
                // 'Retain' and 'Promote' without a target section are left for the Registrar to place manually.
            }

            $batch->update(['status' => 'Applied', 'principal_approved_by' => $principal->id, 'principal_approved_at' => now(), 'applied_at' => now()]);

            $audit->log($request->user(), 'Principal co-approved and applied promotion batch', 'PromotionBatch', $batch->id);
        }, AuditService::ATTEMPTS); // a deadlock tries the whole batch again

        return back()->with('status', 'Promotion batch approved and applied.');
    }

    public function rejectPromotion(Request $request, PromotionBatch $promotionBatch, AuditService $audit)
    {
        abort_unless($promotionBatch->status === 'VP_Approved', 403);
        $reason = $this->optionalReason($request);

        $principal = $request->user()->staffProfile;
        $promotionBatch->update(['status' => 'Rejected', 'principal_approved_by' => $principal->id, 'principal_approved_at' => now(), 'return_reason' => $reason]);

        $audit->log($request->user(), 'Principal rejected promotion batch', 'PromotionBatch', $promotionBatch->id, $reason !== null ? ['reason' => $reason] : null);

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
