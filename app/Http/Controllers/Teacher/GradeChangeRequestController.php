<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use App\Models\Assessment;
use App\Models\Grade;
use App\Models\GradeChangeRequest;
use App\Models\Section;
use App\Models\Student;
use App\Models\Term;
use App\Services\AuditService;
use App\Services\ClassCheck;
use App\Services\ResultFreezeService;
use App\Services\TeacherScope;
use App\Services\TwoKeyApprovalService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Post-lock grade changes (§3.6 governance): while a term is unlocked the teacher edits
 * the gradebook directly; once the Principal locks it, changes go through this two-key
 * request — VP Academic reviews (first key), Principal co-approves and the system
 * applies it (second key). Every step lands in the audit log.
 */
class GradeChangeRequestController extends Controller
{
    public function store(Request $request, AuditService $audit, ClassCheck $check)
    {
        $data = $request->validate([
            'assessment_id' => ['required', 'exists:assessments,id'],
            'student_id' => ['required', 'exists:students,id'],
            'new_score' => ['required', 'numeric', 'min:0'],
            'reason' => ['required', 'string', 'max:255'],
        ]);

        $teacher = $request->user()->staffProfile;
        $assessment = Assessment::with('category.term')->findOrFail($data['assessment_id']);
        $category = $assessment->category;
        $term = $category->term;

        // Only the teacher who teaches this class and subject this school year may request a change for it.
        $check->guard($request->user(), 'Grade change request', fn () => app(TeacherScope::class)->assertTeaches($teacher, $category->section_id, $category->subject_id),
            $category->section_id, [$data['student_id']]);
        // And only for a student of the class, or one who left it: their locked marks can still be corrected.
        $section = Section::findOrFail($category->section_id);
        $check->assertOnList($request->user(), 'Grade change request', $section,
            [$data['student_id'] => "{$assessment->name}: corrected score {$data['new_score']}. Reason: {$data['reason']}"],
            $section->enrollments()->whereIn('status', ['Active', 'Left'])->pluck('student_id'), single: true);

        DB::transaction(function () use ($request, $data, $teacher, $assessment, $category, $term, $audit) {
            // The term first: a reopen of the class, or a second click, waits and then sees this request.
            $term = Term::lockForUpdate()->findOrFail($term->id);
            if (! $term->is_locked) {
                throw ValidationException::withMessages([
                    'assessment_id' => "{$term->name} is not locked — edit the score directly in the gradebook instead.",
                ]);
            }
            if ($open = \App\Models\TermReopening::openFor($category->section_id, $term->id)) {
                throw ValidationException::withMessages([
                    'assessment_id' => $open->status === \App\Models\TermReopening::APPROVED
                        ? "This class is reopened for corrections: change the score directly in the gradebook."
                        : "A reopen of this class is waiting for the VP Academic. If it is approved, you correct the score directly in the gradebook.",
                ]);
            }

            if ($problem = app(ResultFreezeService::class)->notListedProblem($term, $category->section, Student::findBasic($data['student_id']))) {
                throw ValidationException::withMessages(['student_id' => $problem]);
            }

            if ($data['new_score'] > (float) $assessment->max_score) {
                throw ValidationException::withMessages([
                    'new_score' => "Score cannot exceed the assessment's maximum of {$assessment->max_score}.",
                ]);
            }

            $duplicate = GradeChangeRequest::where('assessment_id', $assessment->id)
                ->where('student_id', $data['student_id'])
                ->whereIn('status', ['Pending', 'VP_Approved'])
                ->exists();
            if ($duplicate) {
                throw ValidationException::withMessages([
                    'assessment_id' => 'A change request for this student and assessment is already in the approval queue.',
                ]);
            }

            $existingGrade = Grade::where('assessment_id', $assessment->id)
                ->where('student_id', $data['student_id'])->first();

            $changeRequest = GradeChangeRequest::create([
                'assessment_id' => $assessment->id,
                'student_id' => $data['student_id'],
                'term_id' => $term->id,
                'old_score' => $existingGrade?->score,
                'new_score' => $data['new_score'],
                'reason' => $data['reason'],
                'status' => 'Pending',
                'requested_by' => $teacher->id,
            ]);

            $audit->log($request->user(), 'Requested post-lock grade change', 'GradeChangeRequest', $changeRequest->id);
        }, AuditService::ATTEMPTS);

        return back()->with('status', 'Grade-change request submitted — awaiting VP Academic review, then Principal co-approval.');
    }

    public function cancel(Request $request, GradeChangeRequest $gradeChangeRequest, TwoKeyApprovalService $approvals, ClassCheck $check)
    {
        $check->guard($request->user(), 'Cancel a grade change request', fn () => abort_unless($gradeChangeRequest->requested_by === $request->user()->staffProfile->id, 403),
            null, [$gradeChangeRequest->student_id], ClassCheck::NOT_THEIR_OWN, ['grade_change_request' => $gradeChangeRequest->id]);
        $approvals->cancelGradeChange($gradeChangeRequest, $request->user());

        return back()->with('status', 'Grade-change request cancelled.');
    }
}
