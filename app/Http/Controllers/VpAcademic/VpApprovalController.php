<?php

namespace App\Http\Controllers\VpAcademic;

use App\Http\Controllers\Controller;
use App\Models\DocumentRequest;
use App\Models\GradeChangeRequest;
use App\Models\PromotionBatch;
use App\Models\Student;
use App\Services\PromotionService;
use App\Services\TermReopeningService;
use App\Services\TwoKeyApprovalService;
use Illuminate\Http\Request;

class VpApprovalController extends Controller
{
    public function index(PromotionService $promotions, TermReopeningService $reopenings)
    {
        // Never the whole student record: religion and other private fields are for the Registrar and Principal.
        $basic = fn ($q) => $q->select(Student::BASIC);
        $batches = PromotionBatch::where('status', 'Pending')->with(['fromSection.department', 'fromSection.academicYear', 'preparedBy.user', 'items.student' => $basic, 'items.toSection'])->get();

        $requested = \App\Models\TermReopening::where('status', \App\Models\TermReopening::REQUESTED)->with(['term', 'sections.section', 'requestedBy'])->oldest('id')->get();

        return view('vp_academic.approvals.index', [
            'promotionBatches' => $batches,
            'promotionChanges' => $batches->mapWithKeys(fn ($b) => [$b->id => $promotions->sentences($b, $promotions->plan($b))]),
            'transcripts' => DocumentRequest::where('type', 'Transcript')->where('status', 'Pending Approval')->with(['student' => $basic, 'preparedBy.user'])->get(),
            'gradeChanges' => GradeChangeRequest::where('status', 'Pending')
                ->with(['assessment.category.section', 'assessment.category.subject', 'student' => $basic, 'term', 'requestedBy.user'])
                ->latest()->get(),
            'reopenings' => $requested,
            'countAgain' => $requested->mapWithKeys(fn ($r) => [$r->id => $reopenings->countAgainPreview($r)]),
        ]);
    }

    public function approveGradeChange(Request $request, GradeChangeRequest $gradeChangeRequest, TwoKeyApprovalService $approvals)
    {
        $approvals->vpDecideGradeChange($gradeChangeRequest, true, $request->user());

        return back()->with('status', 'Grade change approved — awaiting Principal co-approval.');
    }

    public function rejectGradeChange(Request $request, GradeChangeRequest $gradeChangeRequest, TwoKeyApprovalService $approvals)
    {
        $approvals->vpDecideGradeChange($gradeChangeRequest, false, $request->user());

        return back()->with('status', 'Grade-change request rejected.');
    }

    public function approvePromotion(Request $request, PromotionBatch $promotionBatch, PromotionService $promotions)
    {
        $promotions->vpApprove($promotionBatch, $request->user());

        return back()->with('status', 'Promotion batch approved — awaiting Principal co-approval.');
    }

    public function rejectPromotion(Request $request, PromotionBatch $promotionBatch, PromotionService $promotions)
    {
        $promotions->vpReturn($promotionBatch, $request->user());

        return back()->with('status', 'Promotion batch returned to Registrar.');
    }

    public function approveTranscript(Request $request, DocumentRequest $documentRequest, TwoKeyApprovalService $approvals)
    {
        abort_unless($documentRequest->type === 'Transcript', 403);
        $approvals->vpDecideTranscript($documentRequest, true, $request->user());

        return back()->with('status', 'Transcript approved — awaiting Principal co-approval.');
    }

    public function rejectTranscript(Request $request, DocumentRequest $documentRequest, TwoKeyApprovalService $approvals)
    {
        abort_unless($documentRequest->type === 'Transcript', 403);
        $approvals->vpDecideTranscript($documentRequest, false, $request->user());

        return back()->with('status', 'Transcript returned to Registrar.');
    }
}
