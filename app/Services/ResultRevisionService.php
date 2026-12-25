<?php

namespace App\Services;

use App\Models\Enrollment;
use App\Models\GradeChangeRequest;
use App\Models\PromotionBatchItem;
use App\Models\ReportAcknowledgement;
use App\Models\ReportCardRevision;
use App\Models\ResultFreeze;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentResult;
use App\Models\Term;
use App\Models\TermReopening;
use App\Models\User;
use App\Notifications\ResultsNotice;
use App\Support\TimeAway;
use Illuminate\Support\Collection;

/**
 * What a correction after a lock changed, and what follows (defence follow-up, PR B). Used when a
 * reopened class is frozen again and when a one-mark grade change is applied:
 *  - the class teacher's confirmation of each changed card is withdrawn (kept), to be given again;
 *  - once released, each changed card (the term's own, and the later ones that print its column or
 *    the year's figures) gets a revision ("Revised on …"), the family's
 *    acknowledgement is withdrawn (kept) and the family is notified. While a release is withdrawn,
 *    the corrections wait, and the next release does this for the cards that then differ;
 *  - a changed pass or fail, outcome or promotion recommendation of a student whose class already
 *    has an approved or applied promotion batch is listed for the Registrar and the VP to review.
 *    The promotion itself is never changed here.
 */
class ResultRevisionService
{
    /** Term figures compared, with the label shown. */
    private const TERM_FIELDS = [
        'status' => 'Status', 'result_value' => 'Result', 'class_label' => 'Class', 'passed' => 'Pass or fail',
        'position' => 'Position', 'days_absent' => 'Days absent', 'attendance_pct' => 'Attendance %', 'class_total' => 'Total number in class',
    ];

    /** Year figures compared (when the year is frozen). */
    private const YEAR_FIELDS = [
        'result_value' => 'Year result', 'class_label' => 'Year class', 'passed' => 'Year pass or fail',
        'outcome' => 'Year outcome', 'recommendation' => 'Promotion recommendation', 'position' => 'Year position', 'class_total' => 'Year total number in class',
    ];

    /** Besides the subjects, what a card's column of an earlier term prints (a fail shows in the position row). */
    private const COLUMN_LABELS = ['Result', 'Pass or fail', 'Position', 'Days absent', 'Total number in class'];

    /** Changes that can affect a promotion decision. */
    private const PROMOTION_LABELS = ['Pass or fail', 'Year pass or fail', 'Year outcome', 'Promotion recommendation'];

    public function __construct(private AuditService $audit) {}

    /**
     * The stored figures of a class for a term (and for the year, if the year is frozen): student
     * id => ['term' => fields + subjects, 'year' => fields + subjects]. A student without a stored
     * result has only the total number in class, which their card prints too.
     */
    public function snapshot(Section $section, Term $term): array
    {
        $out = [];
        $freeze = ResultFreeze::active()->where('term_id', $term->id)->latest('id')->first();
        $year = ResultFreeze::active()->whereNull('term_id')->where('academic_year_id', $term->academic_year_id)->latest('id')->first();
        $last = Term::where('academic_year_id', $term->academic_year_id)->orderByDesc('sequence')->first();
        foreach ([['term', $freeze, self::TERM_FIELDS, $term], ['year', $year, self::YEAR_FIELDS, $last]] as [$key, $f, $fields, $end]) {
            if (! $f) {
                continue;
            }
            $rows = StudentResult::with('subjects')->where('result_freeze_id', $f->id)->where('section_id', $section->id)->current()->get();
            $away = TimeAway::forFreeze($f, [$section->id]);
            $total = (string) $rows->filter(fn ($row) => $away->leftBeforeEnd($row->student_id, $end) === null)->count();
            foreach ($this->withoutResult($section, $term, $last, $rows->pluck('student_id')->all()) as $studentId) {
                $out[$studentId][$key] = ['class_total' => $total];
            }
            foreach ($rows as $row) {
                $data = ['class_total' => $total];
                foreach (array_diff(array_keys($fields), ['class_total']) as $field) {
                    $data[$field] = $this->value($row->{$field});
                }
                foreach ($row->subjects as $s) {
                    $data['subjects'][$s->subject_id] = [
                        'label' => $s->report_label,
                        'mark' => $this->value($s->rounded_mark ?? $s->mark),
                        'band' => $s->band_label,
                    ];
                }
                $out[$row->student_id][$key] = $data;
            }
        }

        return $out;
    }

    /**
     * Students of the class with no stored result (they joined after the lock) who have a card from this
     * term on: it prints the class's total number. @param  list<int>  $listed
     *
     * @return Collection<int, int>
     */
    private function withoutResult(Section $section, Term $term, Term $last, array $listed): Collection
    {
        $ids = Enrollment::where('section_id', $section->id)->where('status', '!=', 'Withdrawn')->whereNotIn('student_id', $listed)->distinct()->pluck('student_id');
        $away = TimeAway::forStudents($ids);

        return $ids->reject(fn ($id) => $away->throughout((int) $id, $term->start_date, $last->end_date))->values();
    }

    /**
     * Student id => list of ['label', 'from', 'to'] for every figure that differs. A year figure also
     * has 'year' => true (the last term's card prints it), a subject its 'subject' id.
     *
     * @return array<int, list<array{label: string, from: ?string, to: ?string, subject?: int, year?: bool}>>
     */
    public function diff(array $before, array $after): array
    {
        $changes = [];
        foreach (array_unique(array_merge(array_keys($before), array_keys($after))) as $studentId) {
            $list = [];
            $b = $before[$studentId] ?? [];
            $a = $after[$studentId] ?? [];
            foreach ([['term', self::TERM_FIELDS], ['year', self::YEAR_FIELDS]] as [$key, $fields]) {
                $extra = $key === 'year' ? ['year' => true] : [];
                foreach (($b[$key]['subjects'] ?? []) + ($a[$key]['subjects'] ?? []) as $subjectId => $s) {
                    $from = $b[$key]['subjects'][$subjectId] ?? null;
                    $to = $a[$key]['subjects'][$subjectId] ?? null;
                    $fromText = $from ? trim(($from['mark'] ?? '').' '.($from['band'] ?? '')) : null;
                    $toText = $to ? trim(($to['mark'] ?? '').' '.($to['band'] ?? '')) : null;
                    if ($fromText !== $toText) {
                        $list[] = ['label' => ($key === 'year' ? 'Year: ' : '').$s['label'], 'from' => $fromText ?: null, 'to' => $toText ?: null, 'subject' => (int) $subjectId] + $extra;
                    }
                }
                foreach ($fields as $field => $label) {
                    $from = $b[$key][$field] ?? null;
                    $to = $a[$key][$field] ?? null;
                    if ($from !== $to) {
                        $list[] = ['label' => $label, 'from' => $this->shown($field, $from), 'to' => $this->shown($field, $to)] + $extra;
                    }
                }
            }
            if ($list) {
                $changes[(int) $studentId] = $list;
            }
        }

        return $changes;
    }

    /**
     * Students whose pass or fail, outcome or promotion recommendation changes, in a class with an
     * approved or applied promotion batch: student id => the batch's decision.
     *
     * @return array<int, array{action: string, batch_status: string}>
     */
    public function promotionFlags(Section $section, array $changes): array
    {
        $ids = collect($changes)->filter(fn ($list) => collect($list)->contains(fn ($c) => in_array($c['label'], self::PROMOTION_LABELS, true)))->keys();
        if ($ids->isEmpty()) {
            return [];
        }

        return PromotionBatchItem::with('batch')->notSkipped()->whereIn('student_id', $ids)
            ->whereHas('batch', fn ($q) => $q->where('from_section_id', $section->id)->whereIn('status', ['VP_Approved', 'Applied']))
            ->orderBy('id')->get()->keyBy('student_id')
            ->map(fn ($item) => ['action' => $item->action, 'batch_status' => $item->batch->status])->all();
    }

    /**
     * Follow up a class frozen again: confirmations, revisions, family notices, promotion notices.
     * Returns counts for the summary and the audit log.
     *
     * @return array{changed: int, confirmations_withdrawn: int, revised: int, families_notified: int, promotion_review: int}
     */
    public function record(Term $term, Section $section, array $changes, User $actor, ?TermReopening $reopening = null, ?GradeChangeRequest $gradeChange = null): array
    {
        $counts = ['changed' => count($changes), 'confirmations_withdrawn' => 0, 'revised' => 0, 'families_notified' => 0, 'promotion_review' => 0];
        if ($changes === []) {
            return $counts;
        }
        $source = $reopening ? ['reopening' => $reopening->id] : ['grade_change' => $gradeChange?->id];
        $audits = [];
        // The class teacher confirms the corrected term's card again; a classmate whose year position alone moved keeps theirs.
        $own = array_keys(array_filter($changes, fn ($list) => collect($list)->contains(fn ($c) => empty($c['year']))));
        $confirmations = ReportAcknowledgement::current()->where('term_id', $term->id)->where('role', ReportAcknowledgement::CLASS_TEACHER)
            ->whereIn('student_id', $own)->get();
        if ($confirmations->isNotEmpty()) {
            ReportAcknowledgement::whereIn('id', $confirmations->pluck('id'))->update(['withdrawn_at' => now(), 'withdrawn_by' => $actor->id]);
            $audits[] = ['Withdrew report confirmations after a correction', 'Section', $section->id,
                ['term' => $term->name, 'students' => $confirmations->pluck('student_id')->all(), 'acknowledgements' => $confirmations->pluck('id')->all()] + $source];
            $counts['confirmations_withdrawn'] = $confirmations->count();
        }

        [$seen, $waiting] = $this->byCard($term, $section, $changes);
        foreach ($seen as $studentId => $cards) {
            [$notified, $rows] = $this->revise((int) $studentId, $cards, $section->id, $actor, $reopening?->id, $gradeChange?->id);
            $audits = array_merge($audits, $rows);
            $counts['revised'] += count($cards);
            $counts['families_notified'] += $notified;
        }
        if ($waiting) {
            $audits[] = $this->wait($term, $waiting, $section, $actor, $reopening?->id, $gradeChange?->id);
        }
        $this->write($actor, $audits);

        $flags = $this->promotionFlags($section, $changes);
        if ($flags) {
            $names = Student::whereIn('id', array_keys($flags))->orderBy('name')->pluck('name')->implode(', ');
            $body = count($flags)." student(s) in {$section->name} ({$term->name}): {$names}. Their promotion decision was not changed.";
            foreach (User::role(['registrar', 'vp_academic'])->where('status', 'Active')->get() as $user) {
                $user->notify(new ResultsNotice('promotion_review', 'A correction changed promotion outcomes: please review', $body,
                    route('results-review.index', ['section' => $section->id, 'term' => $term->id]), array_keys($flags)));
            }
            $this->audit->log($actor, 'Promotion outcomes to review after a correction', 'Section', $section->id,
                ['term' => $term->name, 'students' => array_keys($flags), 'count' => count($flags)] + $source);
            $counts['promotion_review'] = count($flags);
        }

        return $counts;
    }

    /**
     * How many report cards these changes mark "Revised": now, and at the next release.
     *
     * @return array{now: int, waiting: int}
     */
    public function cardCounts(Term $term, Section $section, array $changes): array
    {
        [$seen, $waiting] = $this->byCard($term, $section, $changes);

        return ['now' => array_sum(array_map('count', $seen)), 'waiting' => array_sum(array_map('count', $waiting))];
    }

    /**
     * The cards that don't exist: a student who was away for a whole term, with no result in it, has
     * none for that term (the same rule as ReportCardService::build).
     *
     * @param  list<int>  $studentIds
     * @param  Collection<int, Term>  $terms
     * @return array<int, list<int>> student id => term ids
     */
    private function noCard(array $studentIds, Collection $terms): array
    {
        $away = TimeAway::forStudents($studentIds);
        $none = [];
        foreach ($away->studentIds() as $id) {
            foreach ($terms as $t) {
                if ($away->throughout($id, $t->start_date, $t->end_date) && ! StudentResult::where('student_id', $id)->current()
                    ->whereIn('result_freeze_id', ResultFreeze::active()->where('term_id', $t->id)->select('id'))->exists()) {
                    $none[$id][] = $t->id;
                }
            }
        }

        return $none;
    }

    /**
     * Which report cards a correction changes, by what each prints: the term's own card; every later
     * card, for its column of this term; and the year's last card, for its Final column (not Grade
     * 10's, which is MYUM's result, but its total number and days absent). Split into what families can
     * see now and what waits for a release. A change in a column families never saw on that card is in neither.
     *
     * @return array{0: array<int, array<int, list<array>>>, 1: array<int, array<int, list<array>>>} student id => card's term id => changes
     */
    private function byCard(Term $term, Section $section, array $changes): array
    {
        $terms = Term::where('academic_year_id', $term->academic_year_id)->orderBy('sequence')->get()->keyBy('id');
        $term = $terms[$term->id];
        $last = $terms->last();
        // Which cards showed this term's column, and whether the Final column was ever shown.
        $shown = $terms->map(fn (Term $t) => Term::everReleasedTogether(collect([$term, $t])));
        $finalShown = Term::everReleasedTogether($terms->values());
        $printsYear = $section->gradeLevel?->gradingScheme?->result_basis !== 'point_total';
        $released = $terms->where('results_released', true)->modelKeys();
        $noCard = $this->noCard(array_keys($changes), $terms);

        $seen = [];
        $waiting = [];
        foreach ($changes as $studentId => $list) {
            foreach ($list as $change) {
                $change['term'] = $term->id;
                // The last card has no column of its own term: its Final column has the year's figures and total days absent.
                $ofLast = $term->is($last) && (isset($change['subject']) || in_array($change['label'], self::TERM_FIELDS, true));
                if ($ofLast && empty($change['year'])) {
                    if ($change['label'] !== self::TERM_FIELDS['days_absent']) {
                        continue;
                    }
                    $change['year'] = true;
                }
                foreach ($terms as $card) {
                    if (in_array($card->id, $noCard[$studentId] ?? [], true)) {
                        continue;
                    }
                    if (! empty($change['year'])) {
                        $prints = $card->is($last) && ($printsYear || in_array($change['label'], [self::TERM_FIELDS['days_absent'], self::YEAR_FIELDS['class_total']], true));
                        $hadIt = $finalShown;
                    } else {
                        $prints = $card->id === $term->id
                            || ($card->sequence > $term->sequence && (isset($change['subject']) || in_array($change['label'], self::COLUMN_LABELS, true)));
                        $hadIt = $shown[$card->id];
                    }
                    if (! $prints) {
                        continue;
                    }
                    if ($this->visible($change, $card->id, $released, $terms->count())) {
                        $seen[$studentId][$card->id][] = $change;
                    } elseif ($hadIt) {
                        $waiting[$studentId][$card->id][] = $change;
                    }
                }
            }
        }

        return [$seen, $waiting];
    }

    /**
     * Whether families see this change on this card: the card and the corrected term are released, and
     * for a year figure every term is, since the Final column is empty until then.
     *
     * @param  list<int>  $released  the ids of the year's released terms
     */
    private function visible(array $change, int $cardId, array $released, int $termCount): bool
    {
        return in_array($cardId, $released, true)
            && (empty($change['year']) ? in_array($change['term'], $released, true) : count($released) === $termCount);
    }

    /**
     * Keeps corrections families can't see yet until the release that shows them (publish). A waiting
     * row has no freeze and appears on no page. Returns the audit row for write().
     */
    private function wait(Term $term, array $waiting, Section $section, User $actor, ?int $reopeningId = null, ?int $gradeChangeId = null, ?string $source = null): array
    {
        foreach ($waiting as $studentId => $cards) {
            foreach ($cards as $cardId => $list) {
                ReportCardRevision::create([
                    'term_id' => $cardId, 'student_id' => $studentId, 'section_id' => $section->id, 'result_freeze_id' => null,
                    'term_reopening_id' => $reopeningId, 'grade_change_request_id' => $gradeChangeId,
                    'changes' => $list, 'revised_by' => $actor->id, 'revised_at' => now(),
                ]);
            }
        }

        return ['Corrected results while a release was withdrawn', 'Section', $section->id,
            ['term' => $term->name, 'students' => array_keys($waiting)] + array_filter(['reopening' => $reopeningId, 'grade_change' => $gradeChangeId, 'source' => $source])];
    }

    /**
     * A late SUPW Complete (Q5) changes a locked term without a reopen. What families can't see yet
     * waits like any correction, so the next release marks the card; what is released they see at
     * once, so each card that prints the word is marked "Revised", the family's acknowledgement is
     * withdrawn and the family told (Carolyn's review, 24 December 2026). It needs no VP approval,
     * and the class teacher's confirmation stays: only the word changed. $before: the class's
     * snapshot. Returns the number of cards marked now.
     */
    public function recordLateComplete(Term $term, Section $section, array $before, User $actor): int
    {
        [$seen, $waiting] = $this->byCard($term, $section, $this->diff($before, $this->snapshot($section, $term)));
        $audits = [];
        $marked = 0;
        foreach ($seen as $studentId => $cards) {
            [, $rows] = $this->revise((int) $studentId, $cards, $section->id, $actor, null, null, 'Late SUPW Complete');
            $audits = array_merge($audits, $rows);
            $marked += count($cards);
        }
        if ($waiting) {
            $audits[] = $this->wait($term, $waiting, $section, $actor, source: 'Late SUPW Complete');
        }
        $this->write($actor, $audits);

        return $marked;
    }

    /**
     * Whether families now have a card that prints this class's SUPW word of the term: the term's own
     * card, or for the year's last term its Final column, which is empty until every term is released
     * and isn't printed for Grade 10 (MYUM's result). For the teacher's page.
     */
    public function lateCompleteShows(Term $term, Section $section): bool
    {
        $terms = Term::where('academic_year_id', $term->academic_year_id)->orderBy('sequence')->get();
        if (! $term->is($terms->last())) {
            return (bool) $term->results_released;
        }

        return $terms->every('results_released', true) && $section->gradeLevel?->gradingScheme?->result_basis !== 'point_total';
    }

    /**
     * The term is being released again: every card that differs from what families last saw is marked
     * "Revised" and its family is told. The waiting corrections this release shows are added up per
     * student and card, so a mark changed and changed back marks nothing; the others go on waiting.
     * Returns the number of cards marked.
     */
    public function publish(Term $term, User $actor): int
    {
        $terms = Term::where('academic_year_id', $term->academic_year_id)->orderBy('sequence')->get();
        $released = $terms->filter(fn (Term $t) => $t->results_released || $t->id === $term->id)->modelKeys();
        $rows = ReportCardRevision::waiting()->whereIn('term_id', $released)->orderBy('id')->get();
        $audits = [];
        $marked = 0;
        foreach ($rows->groupBy('student_id') as $studentId => $steps) {
            $cards = [];
            foreach ($steps as $step) {
                [$now, $later] = collect($step->changes)->partition(fn ($c) => $this->visible($c, $step->term_id, $released, $terms->count()));
                foreach ($now as $change) {
                    // Two subjects can have the same label, so a subject goes by its id.
                    $key = (empty($change['year']) ? 'term '.$change['term'] : 'year').' '.(isset($change['subject']) ? 'subject '.$change['subject'] : $change['label']);
                    $cards[$step->term_id][$key] = ['from' => isset($cards[$step->term_id][$key]) ? $cards[$step->term_id][$key]['from'] : $change['from']] + $change;
                }
                // The step was never shown to anyone: one revision takes its place, or none.
                $later->isEmpty() ? $step->delete() : $step->update(['changes' => $later->values()->all()]);
            }
            $cards = array_filter(array_map(fn ($net) => array_values(array_filter($net, fn ($c) => $c['from'] !== $c['to'])), $cards));
            if ($cards) {
                $step = $steps->last();
                [, $audit] = $this->revise((int) $studentId, $cards, $step->section_id, $actor, $step->term_reopening_id, $step->grade_change_request_id);
                $audits = array_merge($audits, $audit);
                $marked += count($cards);
            }
        }
        $this->write($actor, $audits);

        return $marked;
    }

    /**
     * Marks a student's cards "Revised", withdraws the family's acknowledgement of each and tells the
     * family once, whatever the number of cards.
     *
     * @param  array<int, list<array>>  $cards  the card's term id => changes
     * @return array{0: int, 1: list<array>} the accounts notified, and the audit rows for write()
     */
    private function revise(int $studentId, array $cards, int $sectionId, User $actor, ?int $reopeningId, ?int $gradeChangeId, ?string $source = null): array
    {
        $terms = Term::whereIn('id', array_keys($cards))->orderBy('sequence')->get();
        $student = Student::with('guardians.user')->find($studentId);
        $users = collect($student?->guardians)->map->user->filter();
        $audits = [];
        foreach ($terms as $card) {
            $changes = array_map(fn ($c) => [
                'label' => (empty($c['year']) && ($c['term'] ?? $card->id) !== $card->id ? Term::whereKey($c['term'])->value('name').': ' : '').$c['label'],
                'from' => $c['from'], 'to' => $c['to'],
            ], $cards[$card->id]);
            $revision = ReportCardRevision::create([
                'term_id' => $card->id, 'student_id' => $studentId, 'section_id' => $sectionId,
                'result_freeze_id' => ResultFreeze::active()->where('term_id', $card->id)->latest('id')->value('id'),
                'term_reopening_id' => $reopeningId, 'grade_change_request_id' => $gradeChangeId,
                'changes' => $changes, 'revised_by' => $actor->id, 'revised_at' => now(),
            ]);
            $acks = ReportAcknowledgement::current()->where('term_id', $card->id)->where('role', ReportAcknowledgement::GUARDIAN)
                ->where('student_id', $studentId)->pluck('id');
            if ($acks->isNotEmpty()) {
                ReportAcknowledgement::whereIn('id', $acks)->update(['withdrawn_at' => now(), 'withdrawn_by' => $actor->id]);
            }
            $audits[] = ['Report card revised', 'Student', $studentId, [
                'term' => $card->name, 'revision' => $revision->id, 'changes' => count($changes),
                'guardian_acknowledgements_withdrawn' => $acks->all(), 'families_notified' => $users->count(),
            ] + array_filter(['reopening' => $reopeningId, 'grade_change' => $gradeChangeId, 'source' => $source])];
        }
        $many = $terms->count() > 1;
        foreach ($users as $user) {
            $user->notify(new ResultsNotice('report_revised', "{$student->name}'s ".$terms->pluck('name')->join(', ', ' and ').' report '.($many ? 'cards were' : 'card was').' revised',
                $many ? 'Please read them again and acknowledge each one. They replace the reports you were given.'
                    : 'Please read it again and acknowledge it. It replaces the report you were given.',
                route('guardian.report-cards.show', ['term' => $terms->first()->id, 'child' => $studentId])));
        }

        return [$users->count(), $audits];
    }

    /** The audit rows together, last: the audit chain is held from the first one until commit. */
    private function write(User $actor, array $audits): void
    {
        foreach ($audits as [$action, $type, $id, $details]) {
            $this->audit->log($actor, $action, $type, $id, $details);
        }
    }

    private function value($v): ?string
    {
        if ($v === null || $v === '') {
            return null;
        }
        if (is_bool($v)) {
            return $v ? '1' : '0';
        }
        if (is_numeric($v)) {
            $s = (string) $v;

            return str_contains($s, '.') ? rtrim(rtrim($s, '0'), '.') : $s;
        }

        return (string) $v;
    }

    private function shown(string $field, ?string $v): ?string
    {
        if ($v === null) {
            return null;
        }

        return $field === 'passed' ? ($v === '1' ? 'Pass' : 'Fail') : $v;
    }
}
