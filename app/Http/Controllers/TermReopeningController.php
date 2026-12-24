<?php

namespace App\Http\Controllers;

use App\Models\Section;
use App\Models\Subject;
use App\Models\Term;
use App\Models\TermReopening;
use App\Services\TeacherScope;
use App\Services\TermReopeningService;
use Illuminate\Http\Request;

/**
 * Controlled reopen (defence follow-up, PR B): the Principal requests, cancels, reviews the summary
 * and locks again; the VP approves or rejects; a subject teacher marks their corrections done.
 */
class TermReopeningController extends Controller
{
    public function __construct(private TermReopeningService $reopenings) {}

    public function store(Request $request)
    {
        $request->merge(['reason' => trim((string) $request->input('reason')) ?: null]);
        $data = $request->validate([
            'term_id' => ['required', 'exists:terms,id'],
            'scope' => ['required', 'in:whole,classes'],
            'sections' => ['required_if:scope,classes', 'array'],
            'sections.*' => ['integer', 'exists:sections,id'],
            'count_again' => ['array'],
            'count_again.*' => ['array'],
            'count_again.*.*' => ['integer'],
            'reason' => ['required', 'string', 'max:1000'],
        ], [
            'reason.required' => 'Say why the classes are being reopened.',
            'sections.required_if' => 'Choose the classes to reopen, or the whole term.',
        ]);
        $term = Term::findOrFail($data['term_id']);
        $ids = $data['scope'] === 'whole' ? null : array_map('intval', $data['sections']);
        $reopening = $this->reopenings->request($term, $ids, $data['reason'], $request->user(), $data['count_again'] ?? []);

        return redirect()->route('principal.reopenings.show', $reopening)
            ->with('status', "Reopen of {$term->name} requested for {$reopening->sections()->count()} class(es). It waits for the VP Academic's approval.");
    }

    public function show(TermReopening $reopening)
    {
        $reopening->load(['term', 'sections.section', 'requestedBy', 'decidedBy', 'closedBy']);

        return view('principal.reopenings.show', [
            'reopening' => $reopening,
            'counted' => $this->reopenings->countedNames($reopening),
            'summary' => $reopening->status === TermReopening::APPROVED ? $this->reopenings->summary($reopening) : null,
        ]);
    }

    public function cancel(Request $request, TermReopening $reopening)
    {
        $this->reopenings->cancel($reopening, $request->user());

        return redirect()->route('principal.governance.index')->with('status', 'Reopen cancelled. Nothing was changed.');
    }

    public function close(Request $request, TermReopening $reopening)
    {
        $totals = $this->reopenings->close($reopening, $request->user());
        $message = $totals['changed'] === 0
            ? 'Locked again: nothing changed, so no report card was revised.'
            : "Locked again: {$totals['changed']} student(s) changed, {$totals['revised']} report card(s) marked as revised, {$totals['families_notified']} family notice(s) sent.";

        return redirect()->route('principal.reopenings.show', $reopening)->with('status', $message)
            ->with($totals['promotion_review'] ? ['warning' => "{$totals['promotion_review']} student(s)' promotion outcome changed. The promotion was not changed; the Registrar and the VP Academic were asked to review them."] : []);
    }

    public function approve(Request $request, TermReopening $reopening)
    {
        $note = trim((string) $request->input('note')) ?: null;
        $this->reopenings->decide($reopening, true, $note, $request->user());

        return back()->with('status', 'Reopen approved: the teachers of those classes can correct marks, comments and ratings now.');
    }

    public function reject(Request $request, TermReopening $reopening)
    {
        $request->merge(['note' => trim((string) $request->input('note')) ?: null]);
        $data = $request->validate(['note' => ['required', 'string', 'max:1000']], ['note.required' => 'Say why the reopen is rejected.']);
        $this->reopenings->decide($reopening, false, $data['note'], $request->user());

        return back()->with('status', 'Reopen rejected. The classes stay frozen.');
    }

    public function done(Request $request, TermReopening $reopening)
    {
        $data = $request->validate(['section_id' => ['required', 'exists:sections,id'], 'subject_id' => ['required', 'exists:subjects,id']]);
        app(\App\Services\ClassCheck::class)->guard($request->user(), 'Mark corrections as done', fn () => app(TeacherScope::class)->assertTeaches($request->user()->staffProfile, (int) $data['section_id'], (int) $data['subject_id']), (int) $data['section_id']);
        $subject = Subject::findOrFail($data['subject_id']);
        $this->reopenings->markDone($reopening, Section::findOrFail($data['section_id']), $subject, $request->user());

        return back()->with('status', "Corrections for {$subject->name} marked as done. The Principal sees it before locking the class again.");
    }
}
