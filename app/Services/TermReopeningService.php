<?php

namespace App\Services;

use App\Exceptions\ActionRefused;
use App\Models\GradeChangeRequest;
use App\Models\PersonalityRating;
use App\Models\ReportCardComment;
use App\Models\ResultFreeze;
use App\Models\Section;
use App\Models\Student;
use App\Models\Subject;
use App\Models\TeachingAssignment;
use App\Models\Term;
use App\Models\TermReopening;
use App\Models\TermReopeningSection;
use App\Models\User;
use App\Notifications\ReopenNotice;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Controlled reopen of a locked term (defence follow-up, PR B). The term stays locked: only the
 * reopened classes' marks, SUPW words, comments and ratings can be corrected, comments and ratings
 * as pending edits; items, categories and rules stay as they were. Locking again recalculates the
 * classes with the rules they were frozen with, publishes the pending edits and records what
 * changed (ResultRevisionService). Every step is in the audit log.
 */
class TermReopeningService
{
    public function __construct(private AuditService $audit, private ResultFreezeService $freezes, private ResultRevisionService $revisions) {}

    /**
     * The Principal asks to reopen classes of a locked term (null: every class of its year).
     *
     * @param  ?list<int>  $sectionIds
     */
    public function request(Term $term, ?array $sectionIds, string $reason, User $principal): TermReopening
    {
        return DB::transaction(function () use ($term, $sectionIds, $reason, $principal) {
            $term = Term::lockForUpdate()->findOrFail($term->id);
            if (! $term->is_locked || ! ResultFreeze::active()->where('term_id', $term->id)->exists()) {
                throw new ActionRefused("{$term->name} isn't locked with frozen results, so there is nothing to reopen. Teachers can still change its marks.");
            }
            $all = Section::where('academic_year_id', $term->academic_year_id)->orderBy('name')->get();
            $sections = $sectionIds === null ? $all : $all->whereIn('id', $sectionIds)->values();
            if ($sections->isEmpty() || ($sectionIds !== null && $sections->count() !== count(array_unique($sectionIds)))) {
                throw new ActionRefused('Choose at least one class of '.$term->name."'s school year.");
            }

            $busy = $sections->filter(fn (Section $s) => TermReopening::openFor($s->id, $term->id));
            if ($busy->isNotEmpty()) {
                throw new ActionRefused("These classes already have a reopen for {$term->name} waiting or in progress: ".$busy->pluck('name')->implode(', ').'.');
            }
            $waiting = GradeChangeRequest::where('term_id', $term->id)->whereIn('status', ['Pending', 'VP_Approved'])
                ->whereHas('assessment.category', fn ($q) => $q->whereIn('section_id', $sections->pluck('id')))
                ->with('assessment.category.section')->get();
            if ($waiting->isNotEmpty()) {
                $names = $waiting->map(fn ($r) => $r->assessment->category->section->name)->unique()->sort()->implode(', ');
                throw new ActionRefused("{$waiting->count()} grade change request(s) for {$term->name} are still waiting in: {$names}. Decide them first, so the two never touch the same mark.");
            }

            $reopening = TermReopening::create([
                'term_id' => $term->id, 'reason' => $reason, 'status' => TermReopening::REQUESTED,
                'requested_by' => $principal->id, 'requested_at' => now(),
            ]);
            foreach ($sections as $section) {
                TermReopeningSection::create(['term_reopening_id' => $reopening->id, 'section_id' => $section->id]);
            }
            $this->audit->log($principal, 'Requested reopening', 'TermReopening', $reopening->id, [
                'term' => $term->name, 'whole_term' => $sectionIds === null, 'sections' => $sections->pluck('name')->all(), 'reason' => $reason,
            ]);
            $classes = $sectionIds === null ? 'every class' : $sections->pluck('name')->implode(', ');
            $this->notify(User::role('vp_academic')->where('status', 'Active')->get(), new ReopenNotice(ReopenNotice::REQUESTED, $reopening->id,
                "Reopen of {$term->name} waiting for your approval",
                "{$principal->name} asks to reopen {$term->name} for {$classes}: {$reason}", route('vp_academic.approvals.index')));

            return $reopening;
        });
    }

    public function cancel(TermReopening $reopening, User $principal): void
    {
        DB::transaction(function () use ($reopening, $principal) {
            $reopening = TermReopening::lockForUpdate()->findOrFail($reopening->id);
            if ($reopening->status !== TermReopening::REQUESTED) {
                throw new ActionRefused('Only a reopen still waiting for the VP Academic can be cancelled.');
            }
            $reopening->update(['status' => TermReopening::CANCELLED, 'closed_by' => $principal->id, 'closed_at' => now()]);
            $this->audit->log($principal, 'Cancelled reopening', 'TermReopening', $reopening->id, ['term' => $reopening->term->name]);
        });
    }

    /** The VP approves (the classes open for corrections) or rejects (a note is required). */
    public function decide(TermReopening $reopening, bool $approve, ?string $note, User $vp): void
    {
        DB::transaction(function () use ($reopening, $approve, $note, $vp) {
            $reopening = TermReopening::lockForUpdate()->findOrFail($reopening->id);
            if ($reopening->status !== TermReopening::REQUESTED) {
                throw new ActionRefused('This reopen has already been decided.');
            }
            if (! $approve && ! $note) {
                throw new ActionRefused('Say why the reopen is rejected.');
            }
            $reopening->update([
                'status' => $approve ? TermReopening::APPROVED : TermReopening::REJECTED,
                'decided_by' => $vp->id, 'decided_at' => now(), 'decision_note' => $note,
            ]);
            $this->audit->log($vp, $approve ? 'Approved reopening' : 'Rejected reopening', 'TermReopening', $reopening->id,
                ['term' => $reopening->term->name, 'note' => $note]);
            if ($approve) {
                $this->notifyTeachers($reopening);
            }
        });
    }

    /** A subject teacher says their corrections for a reopened class are done (shown to the Principal). */
    public function markDone(TermReopening $reopening, Section $section, Subject $subject, User $teacher): void
    {
        DB::transaction(function () use ($reopening, $section, $subject, $teacher) {
            $row = TermReopeningSection::where('term_reopening_id', $reopening->id)->where('section_id', $section->id)->lockForUpdate()->first();
            if (! $row || $reopening->status !== TermReopening::APPROVED) {
                throw new ActionRefused("{$section->name} isn't reopened for corrections now.");
            }
            $done = $row->done_subjects ?? [];
            $subjects = $this->classSubjects($section->id);
            $wasReady = $subjects !== [] && array_diff($subjects, array_keys($done)) === [];
            $done[$subject->id] = ['subject' => $subject->name, 'by' => $teacher->name, 'at' => now()->toDateTimeString()];
            $row->update(['done_subjects' => $done]);
            $this->audit->log($teacher, 'Marked corrections done', 'TermReopening', $reopening->id,
                ['term' => $reopening->term->name, 'section' => $section->name, 'subject' => $subject->name]);
            if (! $wasReady && $subjects !== [] && array_diff($subjects, array_keys($done)) === []) {
                $this->notify(User::role('principal')->where('status', 'Active')->get(), new ReopenNotice(ReopenNotice::CLASS_READY, $reopening->id,
                    "{$section->name} is ready to lock again",
                    "Every subject of {$section->name} marked its {$reopening->term->name} corrections done.", route('principal.reopenings.show', $reopening)));
            }
        });
    }

    /**
     * The tracker's count: the subjects taught now in the reopened classes, and how many are marked done.
     *
     * @return array{done: int, total: int, ready: bool}
     */
    public function progress(TermReopening $reopening): array
    {
        $done = 0;
        $total = 0;
        foreach ($reopening->sections as $row) {
            $subjects = $this->classSubjects($row->section_id);
            $total += count($subjects);
            $done += count(array_intersect($subjects, array_keys($row->done_subjects ?? [])));
        }

        return ['done' => $done, 'total' => $total, 'ready' => $total > 0 && $done === $total];
    }

    /** @return array<int, int> the subject ids taught in the class now */
    private function classSubjects(int $sectionId): array
    {
        return TeachingAssignment::current()->where('section_id', $sectionId)->distinct()->pluck('subject_id')->map(fn ($id) => (int) $id)->all();
    }

    /** The subject and class teachers of the reopened classes, told that they can correct now. */
    private function notifyTeachers(TermReopening $reopening): void
    {
        $sectionIds = $reopening->sections()->pluck('section_id');
        $staff = TeachingAssignment::current()->whereIn('section_id', $sectionIds)->pluck('teacher_id')
            ->merge(Section::whereIn('id', $sectionIds)->whereNotNull('homeroom_teacher_id')->pluck('homeroom_teacher_id'))->unique();
        $users = User::whereIn('id', $staff)->where('status', 'Active')->get(); // a staff profile shares its user's id
        $term = $reopening->term;
        $classes = Section::whereIn('id', $sectionIds)->orderBy('name')->pluck('name')->implode(', ');
        $this->notify($users, new ReopenNotice(ReopenNotice::APPROVED, $reopening->id,
            "{$term->name} reopened for corrections: {$classes}",
            "Correct the marks in your gradebook, then press \"My corrections are done\" for each subject. Reason: {$reopening->reason}",
            route('teacher.gradebook.index')));
    }

    private function notify(Collection $users, ReopenNotice $notice): void
    {
        if ($users->isNotEmpty()) {
            DB::afterCommit(fn () => Notification::send($users, $notice));
        }
    }

    /**
     * What locking again would change, without changing it: per class, student id => changes; the
     * students whose promotion outcome changes in a class with an approved or applied batch; and
     * how many pending comments and ratings would be published.
     *
     * @return array{sections: array<int, array{section: Section, changes: array, promotion: array, done: array}>, students: Collection, changed: int, promotion: int, pending_comments: int, pending_ratings: int}
     */
    public function summary(TermReopening $reopening): array
    {
        $term = $reopening->term;
        $sections = $this->sections($reopening);
        $snapshot = fn (Section $s, Term $t) => $this->revisions->snapshot($s, $t);
        $previews = $this->freezes->preview($sections, $term, $snapshot);
        $pending = $this->pending($term, $sections);

        $out = [];
        foreach ($sections as $section) {
            $changes = $this->revisions->diff($previews[$section->id]['before'], $previews[$section->id]['after']);
            $changes = $this->withPending($changes, $pending, $section);
            $out[$section->id] = [
                'section' => $section,
                'changes' => $changes,
                'promotion' => $this->revisions->promotionFlags($section, $changes),
                'done' => $reopening->sections->firstWhere('section_id', $section->id)?->done_subjects ?? [],
            ];
        }
        $ids = collect($out)->flatMap(fn ($s) => array_merge(array_keys($s['changes']), array_keys($s['promotion'])))->unique();

        return [
            'sections' => $out,
            'students' => Student::whereIn('id', $ids)->get()->keyBy('id'),
            'changed' => collect($out)->sum(fn ($s) => count($s['changes'])),
            'promotion' => collect($out)->sum(fn ($s) => count($s['promotion'])),
            'pending_comments' => $pending['comments']->count(),
            'pending_ratings' => $pending['ratings']->count(),
        ];
    }

    /** The Principal freezes the reopened classes again (decision 1: the Principal alone, after the summary). */
    public function close(TermReopening $reopening, User $principal): array
    {
        // Loaded before the transaction: a plain read inside it, before the lock, would fix an old view of the marks and comments.
        $term = $reopening->term;

        return DB::transaction(function () use ($reopening, $principal, $term) {
            $reopening = TermReopening::lockForUpdate()->findOrFail($reopening->id);
            if ($reopening->status !== TermReopening::APPROVED) {
                throw new ActionRefused('Only an approved reopen can be locked again.');
            }
            $term = $term->lockYear();
            $sections = $this->sections($reopening);
            $pending = $this->pending($term, $sections);
            $totals = ['changed' => 0, 'confirmations_withdrawn' => 0, 'revised' => 0, 'families_notified' => 0, 'promotion_review' => 0,
                'comments_published' => 0, 'ratings_published' => 0];

            // Every class is recalculated first; the audit rows (which take the chain's turn until
            // commit) are written afterwards, so a whole-term freeze doesn't hold it during the work.
            $done = [];
            foreach ($sections as $section) {
                $before = $this->revisions->snapshot($section, $term);
                $result = $this->freezes->recalculateSection($section, $term, "Reopening #{$reopening->id}");
                $changes = $this->revisions->diff($before, $this->revisions->snapshot($section, $term));
                $done[$section->id] = [$section, $result, $this->withPending($changes, $pending, $section)];
            }
            foreach ($done as [$section, $result, $changes]) {
                if ($result) {
                    $this->freezes->logRefreeze($principal, $term, $section, "Reopening #{$reopening->id}", $result, ['reopening' => $reopening->id]);
                }
                $counts = $this->revisions->record($term, $section, $changes, $principal, $reopening);
                foreach ($counts as $k => $v) {
                    $totals[$k] += $v;
                }
            }
            [$totals['comments_published'], $totals['ratings_published']] = $this->publishPending($pending, $principal, $reopening);

            $reopening->update(['status' => TermReopening::CLOSED, 'closed_by' => $principal->id, 'closed_at' => now(), 'close_summary' => $totals]);
            $this->audit->log($principal, 'Closed reopening', 'TermReopening', $reopening->id, ['term' => $term->name] + $totals);

            return $totals;
        });
    }

    /** @return Collection<int, Section> */
    private function sections(TermReopening $reopening): Collection
    {
        return Section::whereIn('id', $reopening->sections()->pluck('section_id'))->orderBy('name')->get();
    }

    /** Pending comments and ratings of the classes' students for the term. */
    private function pending(Term $term, Collection $sections): array
    {
        $students = \App\Models\Enrollment::whereIn('section_id', $sections->pluck('id'))->where('status', '!=', 'Withdrawn')
            ->get(['student_id', 'section_id']);
        $sectionOf = $students->pluck('section_id', 'student_id');

        return [
            'sectionOf' => $sectionOf,
            // Whose card can change: someone who joined after the lock has none in this term.
            'listed' => $sections->mapWithKeys(fn (Section $s) => [$s->id => $this->freezes->listedIn($term, $s)])->all(),
            'comments' => ReportCardComment::where('term_id', $term->id)->whereIn('student_id', $sectionOf->keys())->whereNotNull('pending_comment')->get(),
            'ratings' => PersonalityRating::where('term_id', $term->id)->whereIn('student_id', $sectionOf->keys())->whereNotNull('pending_rating')->get(),
        ];
    }

    /** Adds the pending comment and rating edits of a class's students to its changes. */
    private function withPending(array $changes, array $pending, Section $section): array
    {
        $listed = $pending['listed'][$section->id];
        $hasCard = fn ($studentId) => $listed === null || in_array((int) $studentId, $listed, true);
        foreach ($pending['comments'] as $c) {
            if ((int) $pending['sectionOf'][$c->student_id] === $section->id && $hasCard($c->student_id) && $c->pending_comment !== $c->comment) {
                $changes[$c->student_id][] = ['label' => 'Comment', 'from' => $c->comment, 'to' => $c->pending_comment];
            }
        }
        foreach ($pending['ratings'] as $r) {
            if ((int) $pending['sectionOf'][$r->student_id] === $section->id && $hasCard($r->student_id) && $r->pending_rating !== $r->rating) {
                $changes[$r->student_id][] = ['label' => 'Personality: '.(PersonalityRating::TRAITS[$r->trait] ?? $r->trait), 'from' => $r->rating, 'to' => $r->pending_rating];
            }
        }

        return $changes;
    }

    /** @return array{0: int, 1: int} comments and ratings published */
    private function publishPending(array $pending, User $actor, TermReopening $reopening): array
    {
        $comments = 0;
        foreach ($pending['comments'] as $c) {
            $changed = $c->pending_comment !== $c->comment;
            $c->update(['comment' => $c->pending_comment, 'pending_comment' => null]);
            if ($changed) {
                $comments++;
                $this->audit->log($actor, 'Published report-card comment after a reopening', 'ReportCardComment', $c->id, ['reopening' => $reopening->id]);
            }
        }
        $ratings = [];
        foreach ($pending['ratings'] as $r) {
            if ($r->pending_rating !== $r->rating) {
                $ratings[] = ['student_id' => $r->student_id, 'trait' => $r->trait, 'from' => $r->rating, 'to' => $r->pending_rating];
            }
            $r->update(['rating' => $r->pending_rating, 'pending_rating' => null]);
        }
        if ($ratings) {
            $this->audit->log($actor, 'Published personality ratings after a reopening', 'TermReopening', $reopening->id, ['changes' => $ratings]);
        }

        return [$comments, count($ratings)];
    }

    /** Refuses an action (confirming, reviewing, promoting, a document) while a reopen of the class is open. */
    public static function refuseIfOpen(?TermReopening $open, string $what): void
    {
        if ($open) {
            throw new ActionRefused("{$what} waits until the reopen of {$open->term->name} (#{$open->id}) is locked again.");
        }
    }
}
