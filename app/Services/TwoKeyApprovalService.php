<?php

namespace App\Services;

use App\Exceptions\ActionRefused;
use App\Models\DocumentRequest;
use App\Models\Grade;
use App\Models\GradeChangeRequest;
use App\Models\Student;
use App\Models\TermReopening;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The two keys of a grade change in a locked term and of a transcript: the VP Academic decides
 * first, then the Principal. Every step (also the teacher's cancel and the Registrar's submit)
 * locks the request and reads its status again, so the first decision wins and the second person
 * sees what already happened. The status and its audit entry are saved together.
 * Promotion batches work the same way in {@see PromotionService}.
 */
class TwoKeyApprovalService
{
    public function __construct(private AuditService $audit, private ResultFreezeService $freezes, private ResultRevisionService $revisions) {}

    public function vpDecideGradeChange(GradeChangeRequest $request, bool $approve, User $vp): void
    {
        DB::transaction(function () use ($request, $approve, $vp) {
            $request = $this->lock($request, 'Pending');
            $request->update(['status' => $approve ? 'VP_Approved' : 'Rejected', 'vp_approved_by' => $vp->staffProfile->id, 'vp_approved_at' => now()]);
            $this->audit->log($vp, $approve ? 'VP approved grade-change request (first key)' : 'VP rejected grade-change request', 'GradeChangeRequest', $request->id);
        }, AuditService::ATTEMPTS);
    }

    public function principalRejectGradeChange(GradeChangeRequest $request, User $principal): void
    {
        DB::transaction(function () use ($request, $principal) {
            $request = $this->lock($request, 'VP_Approved', notYet: ['Pending']);
            $request->update(['status' => 'Rejected', 'principal_approved_by' => $principal->staffProfile->id, 'principal_approved_at' => now()]);
            $this->audit->log($principal, 'Principal rejected grade-change request', 'GradeChangeRequest', $request->id);
        }, AuditService::ATTEMPTS);
    }

    /** Second key: the score, the results frozen again, the cards that change and the audit entry, or none of it. */
    public function applyGradeChange(GradeChangeRequest $request, User $principal): void
    {
        // Loaded before the transaction: a plain read inside it, before the locks, would fix an old view of the releases.
        $term = $request->term;

        DB::transaction(function () use ($request, $term, $principal) {
            // Held to the end, so the release can't change while the correction is recorded.
            $term->lockYear();
            $request = $this->lock($request, 'VP_Approved', notYet: ['Pending']);

            // While the class is reopened its marks are half corrected: freezing it now would show them to families.
            $category = $request->assessment->category;
            TermReopeningService::refuseIfOpen(TermReopening::openFor($category->section_id, $term->id), 'This grade change');
            // Asked for before this was checked: applying it would change nothing anyone can see.
            if ($problem = $this->freezes->notListedProblem($category->term, $category->section, Student::findBasic($request->student_id))) {
                throw new ActionRefused($problem.' Reject the request instead.');
            }

            // The mark stays attributed to the requesting teacher; the approval chain lives on
            // the request row and in the audit log.
            Grade::updateOrCreate(
                ['assessment_id' => $request->assessment_id, 'student_id' => $request->student_id],
                ['score' => $request->new_score, 'entered_by' => $request->requested_by]
            );
            $request->update(['status' => 'Applied', 'principal_approved_by' => $principal->staffProfile->id, 'principal_approved_at' => now(), 'applied_at' => now()]);

            // A locked term's stored results are re-frozen for that section, with the freeze's own rules;
            // what changed is followed up as after a reopen (PR B): revisions, re-acknowledgement, promotion review.
            $before = $this->revisions->snapshot($category->section, $category->term);
            $this->freezes->refreezeSection($category->section, $category->term, $principal, "Grade change #{$request->id} applied");
            $changes = $this->revisions->diff($before, $this->revisions->snapshot($category->section, $category->term));
            $this->revisions->record($category->term, $category->section, $changes, $principal, gradeChange: $request);

            // Last: the correction's own entry follows those of what it changed.
            $this->audit->log($principal, 'Principal co-approved and applied grade change', 'GradeChangeRequest', $request->id);
        }, AuditService::ATTEMPTS); // a deadlock tries the whole correction again; its notices are database rows, so none is sent twice
    }

    /** The teacher takes their own request back, while the VP hasn't decided it. */
    public function cancelGradeChange(GradeChangeRequest $request, User $teacher): void
    {
        DB::transaction(function () use ($request, $teacher) {
            $request = $this->lock($request, 'Pending');
            $request->update(['status' => 'Cancelled']);
            $this->audit->log($teacher, 'Cancelled grade-change request', 'GradeChangeRequest', $request->id);
        }, AuditService::ATTEMPTS);
    }

    /** The Registrar sends a draft transcript to the VP. */
    public function submitTranscript(DocumentRequest $doc, User $registrar): void
    {
        DB::transaction(function () use ($doc, $registrar) {
            $doc = $this->lock($doc, 'Draft');
            $doc->update(['status' => 'Pending Approval']);
            $this->audit->log($registrar, 'Submitted transcript for two-key approval', 'DocumentRequest', $doc->id);
        }, AuditService::ATTEMPTS);
    }

    public function vpDecideTranscript(DocumentRequest $doc, bool $approve, User $vp): void
    {
        DB::transaction(function () use ($doc, $approve, $vp) {
            $doc = $this->lock($doc, 'Pending Approval', notYet: ['Draft']);
            if ($approve) {
                $this->refuseWhileReopened($doc);
            }
            $doc->update(['status' => $approve ? 'Approved' : 'Returned', 'approved_by' => $vp->staffProfile->id, 'approved_at' => now()]);
            $this->audit->log($vp, $approve ? 'VP approved transcript (first key)' : 'VP returned transcript to Registrar', 'DocumentRequest', $doc->id);
        }, AuditService::ATTEMPTS);
    }

    public function principalDecideTranscript(DocumentRequest $doc, bool $approve, User $principal, ?string $reason = null): void
    {
        DB::transaction(function () use ($doc, $approve, $principal, $reason) {
            $doc = $this->lock($doc, 'Approved', notYet: ['Draft', 'Pending Approval']);
            if ($approve) {
                $this->refuseWhileReopened($doc);
            }
            $doc->update(['status' => $approve ? 'Ready' : 'Returned', 'principal_approved_by' => $principal->staffProfile->id, 'principal_approved_at' => now()]
                + ($approve ? [] : ['return_reason' => $reason]));
            $this->audit->log($principal, $approve ? 'Principal co-approved transcript release' : 'Principal returned transcript to Registrar', 'DocumentRequest', $doc->id,
                $reason !== null ? ['reason' => $reason] : null);
        }, AuditService::ATTEMPTS);
    }

    /**
     * The request, locked and read again. Not this person's turn yet: 403. Decided meanwhile:
     * refused, saying what already happened.
     *
     * @template T of GradeChangeRequest|DocumentRequest
     *
     * @param  T  $row
     * @return T
     */
    private function lock(GradeChangeRequest|DocumentRequest $row, string $expected, array $notYet = []): GradeChangeRequest|DocumentRequest
    {
        $row = $row->newQuery()->lockForUpdate()->findOrFail($row->getKey());
        abort_if(in_array($row->status, $notYet, true), 403);
        if ($row->status !== $expected) {
            throw new ActionRefused($row->decidedText().' Nothing was changed.');
        }

        return $row;
    }

    private function refuseWhileReopened(DocumentRequest $doc): void
    {
        if ($open = TermReopening::openForStudent($doc->student_id)) {
            // Only the name: the VP's side never reads the private student fields.
            TermReopeningService::refuseIfOpen($open, Student::whereKey($doc->student_id)->value('name')."'s transcript");
        }
    }
}
