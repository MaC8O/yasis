<?php

namespace App\Services;

use App\Exceptions\ActionRefused;
use App\Models\Enrollment;
use App\Models\GradeChangeRequest;
use App\Models\PersonalityRating;
use App\Models\ReportCardComment;
use App\Models\ResultFreeze;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentLeaving;
use App\Models\StudentResult;
use App\Models\Subject;
use App\Models\TeachingAssignment;
use App\Models\Term;
use App\Models\TermReopening;
use App\Models\TermReopeningSection;
use App\Models\User;
use App\Notifications\ReopenNotice;
use App\Support\TimeAway;
use Illuminate\Database\Eloquent\Collection as Students;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Controlled reopen of a locked term (defence follow-up, PR B). The term stays locked: only the
 * reopened classes' marks, SUPW words, comments and ratings can be corrected, comments and ratings
 * as pending edits; items, categories and rules stay as they were. Locking again recalculates the
 * classes with the rules they were frozen with, publishes the pending edits and records what
 * changed (ResultRevisionService). Every step is in the audit log.
 *
 * A reopen keeps the class list as it was locked. "Count this student again" is the only exception: for
 * a student whose leaving was undone after the lock, chosen by the Principal and approved by the VP,
 * who sees what it moves first (countAgainPreview).
 */
class TermReopeningService
{
    public function __construct(private AuditService $audit, private ResultFreezeService $freezes, private ResultRevisionService $revisions) {}

    /**
     * The Principal asks to reopen classes of a locked term (null: every class of its year).
     *
     * @param  ?list<int>  $sectionIds
     * @param  array<int|string, list<int|string>>  $countAgain  section id => the students to count again in it
     */
    public function request(Term $term, ?array $sectionIds, string $reason, User $principal, array $countAgain = []): TermReopening
    {
        return DB::transaction(function () use ($term, $sectionIds, $reason, $principal, $countAgain) {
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

            $ticks = $this->ticks($term, $sections, $countAgain);
            $reopening = TermReopening::create([
                'term_id' => $term->id, 'reason' => $reason, 'status' => TermReopening::REQUESTED,
                'requested_by' => $principal->id, 'requested_at' => now(),
            ]);
            foreach ($sections as $section) {
                TermReopeningSection::create(['term_reopening_id' => $reopening->id, 'section_id' => $section->id, 'counted_students' => $ticks[$section->id] ?? null]);
            }
            $this->audit->log($principal, 'Requested reopening', 'TermReopening', $reopening->id, [
                'term' => $term->name, 'whole_term' => $sectionIds === null, 'sections' => $sections->pluck('name')->all(), 'reason' => $reason,
            ] + $this->countedForAudit($reopening));
            $classes = $sectionIds === null ? 'every class' : $sections->pluck('name')->implode(', ');
            $this->notify(User::role('vp_academic')->where('status', 'Active')->get(), new ReopenNotice(ReopenNotice::REQUESTED, $reopening->id,
                "Reopen of {$term->name} waiting for your approval",
                "{$principal->name} asks to reopen {$term->name} for {$classes}: {$reason}"
                    .(($n = collect($ticks)->sum(fn ($t) => count($t))) ? " They also ask to count {$n} ".str('student')->plural($n).' again.' : ''), route('vp_academic.approvals.index')));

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
            if ($approve && ($gone = $this->noLongerCountable($reopening))->isNotEmpty()) {
                throw new ActionRefused("{$gone->pluck('name')->implode(', ')} can't be counted again in {$reopening->term->name} any more. Reject the request with a note, and the Principal can ask again.");
            }
            $reopening->update([
                'status' => $approve ? TermReopening::APPROVED : TermReopening::REJECTED,
                'decided_by' => $vp->id, 'decided_at' => now(), 'decision_note' => $note,
            ]);
            $this->audit->log($vp, $approve ? 'Approved reopening' : 'Rejected reopening', 'TermReopening', $reopening->id,
                ['term' => $reopening->term->name, 'note' => $note] + ($approve ? $this->countedForAudit($reopening) : []));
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

    // --- Count this student again ----------------------------------------------------------------

    /**
     * Who can be counted again in a locked term, by class: students marked as left when it was locked,
     * whose leaving was undone since, and who have no position in it. Not someone who left again before
     * the term's end, and not someone who only joined after the lock.
     *
     * @param  Collection<int, Section>  $sections  classes of the term's school year
     * @return array<int, array<int, array{student: Student, last_day: string, leavings: list<int>}>> section id => student id => row
     */
    public function countable(Term $term, Collection $sections): array
    {
        $freeze = ResultFreeze::active()->where('term_id', $term->id)->latest('id')->first();
        $undone = $freeze ? StudentLeaving::where('undone_at', '>=', $freeze->created_at)->where('created_at', '<', $freeze->created_at)->with('student')->orderBy('id')->get() : collect();
        if ($undone->isEmpty()) {
            return [];
        }
        $places = Enrollment::whereIn('id', $undone->flatMap->places)->whereIn('section_id', $sections->pluck('id'))->where('status', '!=', 'Withdrawn')->orderBy('id')->get();
        $positions = StudentResult::where('result_freeze_id', $freeze->id)->current()->whereNotNull('position')->whereIn('student_id', $places->pluck('student_id'))->pluck('student_id');
        $now = TimeAway::forStudents($places->pluck('student_id'));
        $end = $freeze->result_rules['counted_to'] ?? $term->end_date;
        $out = [];
        foreach ($places->whereNotIn('student_id', $positions)->groupBy('section_id') as $sectionId => $inClass) {
            $away = TimeAway::forFreeze($freeze, [$sectionId]);
            $without = TimeAway::forFreeze($freeze, [$sectionId], $undone->modelKeys());
            foreach ($inClass as $place) {
                $id = $place->student_id;
                $own = $undone->filter(fn (StudentLeaving $l) => $l->student_id === $id && in_array($place->id, $l->places));
                $last = $away->leftBeforeEnd($id, $term);
                if ($last !== null && $without->leftBeforeEnd($id, $term) === null && $now->leftBefore($id, $end) === null && $student = $own->last()?->student) {
                    $out[(int) $sectionId][$id] = ['student' => $student, 'last_day' => $last, 'leavings' => $own->modelKeys()];
                }
            }
        }

        return $out;
    }

    /**
     * The chosen students, checked on the server: each can be counted again, in a class being reopened.
     *
     * @return array<int, array<int, list<int>>> section id => student id => leaving ids
     */
    private function ticks(Term $term, Collection $sections, array $countAgain): array
    {
        $countAgain = array_filter(array_map(fn ($ids) => array_unique(array_map('intval', (array) $ids)), $countAgain));
        if (! $countAgain) {
            return [];
        }
        $countable = $this->countable($term, $sections);
        $ticks = [];
        foreach ($countAgain as $sectionId => $ids) {
            if (! $sections->contains('id', (int) $sectionId)) {
                $name = Section::whereKey($sectionId)->value('name') ?? 'that class';
                throw new ActionRefused("Choose {$name} too: a student is counted again only in a class you reopen.");
            }
            foreach ($ids as $id) {
                if (! isset($countable[$sectionId][$id])) {
                    $name = Student::whereKey($id)->value('name') ?? 'That student';
                    throw new ActionRefused("{$name} can't be counted again in {$term->name}. It is only for a student who was marked as left when the term was locked, whose leaving was undone since, and who has no position in it.");
                }
                $ticks[(int) $sectionId][$id] = $countable[$sectionId][$id]['leavings'];
            }
        }

        return $ticks;
    }

    /** @return array<int, list<int>> section id => the students the reopen counts again */
    public function counted(TermReopening $reopening): array
    {
        return $reopening->sections->filter->counted_students->mapWithKeys(fn ($row) => [$row->section_id => array_keys($row->counted_students)])->all();
    }

    /** The chosen students for the pages, by class: [section name => names]. @return Collection<string, Collection<int, string>> */
    public function countedNames(TermReopening $reopening): Collection
    {
        $counted = $this->counted($reopening);
        $names = $counted ? Student::whereIn('id', collect($counted)->flatten())->orderBy('name')->pluck('name', 'id') : collect();

        return collect($counted)->mapWithKeys(fn ($ids, $sectionId) => [Section::whereKey($sectionId)->value('name') => $names->only($ids)]);
    }

    /** @return array<string, list<int>> */
    private function countedForAudit(TermReopening $reopening): array
    {
        $ids = collect($this->counted($reopening))->flatten()->values()->all();

        return $ids ? ['counted_again' => $ids] : [];
    }

    /** The chosen students who can't be counted again any more (they left again since). */
    private function noLongerCountable(TermReopening $reopening): Students
    {
        $counted = $this->counted($reopening);
        $countable = $counted ? $this->countable($reopening->term, $this->sections($reopening)) : [];
        $gone = collect($counted)->flatMap(fn ($ids, $sectionId) => array_diff($ids, array_keys($countable[$sectionId] ?? [])));

        return $gone->isEmpty() ? new Students : Student::whereIn('id', $gone)->orderBy('name')->get(Student::BASIC);
    }

    /**
     * From here the chosen students count: the reopen is closed, and TimeAway and the freeze read it so.
     * Someone who can't be counted any more is left out. Run after the classes' "before" is read.
     *
     * @return list<int> the ids left out
     */
    private function startCounting(TermReopening $reopening, ?User $principal = null): array
    {
        if ($gone = $this->noLongerCountable($reopening)->modelKeys()) {
            foreach ($reopening->sections()->whereNotNull('counted_students')->get() as $row) {
                $row->update(['counted_students' => array_diff_key($row->counted_students, array_flip($gone)) ?: null]);
            }
        }
        TermReopening::whereKey($reopening->id)->update(['status' => TermReopening::CLOSED, 'closed_by' => $principal?->id, 'closed_at' => now()]);

        return $gone;
    }

    /**
     * What counting the chosen students again does, for the VP before they decide. Worked out as if the
     * classes were locked again now, and rolled back. Null when nobody is chosen.
     *
     * @return ?list<array{section: Section, students: Collection, unranked: Collection, gone: Collection, positions: list<array>, total: array, year_total: ?array, cards: array{now: int, waiting: int}}>
     */
    public function countAgainPreview(TermReopening $reopening): ?array
    {
        $counted = $this->counted($reopening);
        if (! $counted) {
            return null;
        }
        $term = $reopening->term;
        $gone = $this->noLongerCountable($reopening);
        $sections = $this->sections($reopening)->whereIn('id', array_keys($counted))->values();
        $previews = $this->freezes->preview($sections, $term, fn (Section $s, Term $t) => $this->revisions->snapshot($s, $t), fn () => $this->startCounting($reopening));
        $out = [];
        foreach ($sections as $section) {
            ['before' => $before, 'after' => $after] = $previews[$section->id];
            $changes = $this->revisions->diff($before, $after);
            $names = Student::whereIn('id', array_merge(array_keys($changes), $counted[$section->id]))->orderBy('name')->pluck('name', 'id');
            $total = fn (string $key) => array_map(fn ($rows) => collect($rows)->pluck("{$key}.class_total")->whereNotNull()->first(), ['from' => $before, 'to' => $after]);
            $positions = [];
            foreach ($names as $id => $name) {
                foreach ($changes[$id] ?? [] as $c) {
                    if (in_array($c['label'], ['Position', 'Year position'], true)) {
                        $positions[] = ['name' => $name, 'year' => ! empty($c['year']), 'from' => $c['from'], 'to' => $c['to']];
                    }
                }
            }
            $students = $names->only($counted[$section->id])->except($gone->modelKeys());
            $out[] = [
                'section' => $section,
                'students' => $students,
                // Counted in the class, but with no place in the order: marks are missing, or the result is a fail.
                'unranked' => $students->reject(fn ($name, $id) => ($after[$id]['term']['position'] ?? null) !== null),
                'gone' => $gone->whereIn('id', $counted[$section->id])->pluck('name'),
                'positions' => $positions,
                'total' => $total('term'),
                'year_total' => ($year = $total('year')) && $year['from'] !== $year['to'] ? $year : null,
                'cards' => $this->revisions->cardCounts($term, $section, $changes),
            ];
        }

        return $out;
    }

    /**
     * Whose marks can be corrected while the class is reopened: everyone with a stored result in the
     * term, those who left since included, and the students the VP approved counting again.
     *
     * @return Collection<int, int> student ids
     */
    public function correctable(TermReopening $reopening, Section $section): Collection
    {
        $ids = array_merge($this->freezes->listedIn($reopening->term, $section) ?? [], $this->counted($reopening)[$section->id] ?? []);

        return Enrollment::where('section_id', $section->id)->where('status', '!=', 'Withdrawn')->whereIn('student_id', $ids)
            ->orderBy('id')->pluck('student_id')->map(fn ($id) => (int) $id)->unique()->values();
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
        $previews = $this->freezes->preview($sections, $term, $snapshot, $this->counted($reopening) ? fn () => $this->startCounting($reopening) : null);
        $pending = $this->pending($term, $sections, $reopening);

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
            'no_longer_counted' => $this->noLongerCountable($reopening)->pluck('name'),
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
            $pending = $this->pending($term, $sections, $reopening);
            $totals = ['changed' => 0, 'confirmations_withdrawn' => 0, 'revised' => 0, 'families_notified' => 0, 'promotion_review' => 0,
                'comments_published' => 0, 'ratings_published' => 0];

            // Every class is recalculated first; the audit rows (which take the chain's turn until
            // commit) are written afterwards, so a whole-term freeze doesn't hold it during the work.
            $done = [];
            $before = $sections->mapWithKeys(fn (Section $s) => [$s->id => $this->revisions->snapshot($s, $term)]);
            $leftOut = $this->startCounting($reopening, $principal);
            $reopening = $reopening->fresh();
            foreach ($sections as $section) {
                $result = $this->freezes->recalculateSection($section, $term, "Reopening #{$reopening->id}");
                $changes = $this->revisions->diff($before[$section->id], $this->revisions->snapshot($section, $term));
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

            $reopening->update(['close_summary' => $totals]);
            $this->audit->log($principal, 'Closed reopening', 'TermReopening', $reopening->id, ['term' => $term->name] + $totals + $this->countedForAudit($reopening) + ($leftOut ? ['not_counted' => $leftOut] : []));

            return $totals;
        });
    }

    /** @return Collection<int, Section> */
    private function sections(TermReopening $reopening): Collection
    {
        return Section::whereIn('id', $reopening->sections()->pluck('section_id'))->orderBy('name')->get();
    }

    /** Pending comments and ratings of the classes' students for the term. */
    private function pending(Term $term, Collection $sections, TermReopening $reopening): array
    {
        $counted = $this->counted($reopening);
        $students = Enrollment::whereIn('section_id', $sections->pluck('id'))->where('status', '!=', 'Withdrawn')
            ->get(['student_id', 'section_id']);
        $sectionOf = $students->pluck('section_id', 'student_id');

        return [
            'sectionOf' => $sectionOf,
            // Whose card can change: someone who joined after the lock has none in this term, unless they are counted again.
            'listed' => $sections->mapWithKeys(fn (Section $s) => [$s->id => ($listed = $this->freezes->listedIn($term, $s)) === null ? null : array_merge($listed, $counted[$s->id] ?? [])])->all(),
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
