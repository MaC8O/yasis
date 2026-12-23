<?php

namespace App\Services;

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

/**
 * What a correction after a lock changed, and what follows (defence follow-up, PR B). Used when a
 * reopened class is frozen again and when a one-mark grade change is applied:
 *  - the class teacher's confirmation of each changed card is withdrawn (kept), to be given again;
 *  - once the term is released, each changed card gets a revision ("Revised on …"), the family's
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
        'position' => 'Position', 'days_absent' => 'Days absent', 'attendance_pct' => 'Attendance %',
    ];

    /** Year figures compared (when the year is frozen). */
    private const YEAR_FIELDS = [
        'result_value' => 'Year result', 'class_label' => 'Year class', 'passed' => 'Year pass or fail',
        'outcome' => 'Year outcome', 'recommendation' => 'Promotion recommendation', 'position' => 'Year position',
    ];

    /** Changes that can affect a promotion decision. */
    private const PROMOTION_LABELS = ['Pass or fail', 'Year pass or fail', 'Year outcome', 'Promotion recommendation'];

    public function __construct(private AuditService $audit) {}

    /**
     * The stored figures of a class for a term (and for the year, if the year is frozen): student
     * id => ['term' => fields + subjects, 'year' => fields + subjects].
     */
    public function snapshot(Section $section, Term $term): array
    {
        $out = [];
        $freeze = ResultFreeze::active()->where('term_id', $term->id)->latest('id')->first();
        $year = ResultFreeze::active()->whereNull('term_id')->where('academic_year_id', $term->academic_year_id)->latest('id')->first();
        foreach ([['term', $freeze, self::TERM_FIELDS], ['year', $year, self::YEAR_FIELDS]] as [$key, $f, $fields]) {
            if (! $f) {
                continue;
            }
            $rows = StudentResult::with('subjects')->where('result_freeze_id', $f->id)->where('section_id', $section->id)->current()->get();
            foreach ($rows as $row) {
                $data = [];
                foreach (array_keys($fields) as $field) {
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

        return PromotionBatchItem::with('batch')->whereIn('student_id', $ids)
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
        foreach ($this->byCard($term, $section, $changes) as [$card, $cardChanges, $visible]) {
            $ids = array_keys($cardChanges);
            $confirmations = ReportAcknowledgement::current()->where('term_id', $card->id)->where('role', ReportAcknowledgement::CLASS_TEACHER)
                ->whereIn('student_id', $ids)->get();
            if ($confirmations->isNotEmpty()) {
                ReportAcknowledgement::whereIn('id', $confirmations->pluck('id'))->update(['withdrawn_at' => now(), 'withdrawn_by' => $actor->id]);
                $audits[] = ['Withdrew report confirmations after a correction', 'Section', $section->id,
                    ['term' => $card->name, 'students' => $confirmations->pluck('student_id')->all(), 'acknowledgements' => $confirmations->pluck('id')->all()] + $source];
                $counts['confirmations_withdrawn'] += $confirmations->count();
            }
            if ($visible) {
                foreach ($cardChanges as $studentId => $list) {
                    [$notified, $audits[]] = $this->revise($card, $section->id, $studentId, $list, $actor, $reopening?->id, $gradeChange?->id);
                    $counts['revised']++;
                    $counts['families_notified'] += $notified;
                }
            } elseif ($card->everReleased()) {
                $audits[] = $this->wait($card, $section, $cardChanges, $actor, $reopening?->id, $gradeChange?->id);
            }
        }
        $this->write($actor, $audits);

        $flags = $this->promotionFlags($section, $changes);
        if ($flags) {
            $names = Student::whereIn('id', array_keys($flags))->orderBy('name')->pluck('name')->implode(', ');
            $body = count($flags)." student(s) in {$section->name} ({$term->name}): {$names}. Their promotion decision was not changed.";
            foreach (User::role(['registrar', 'vp_academic'])->where('status', 'Active')->get() as $user) {
                $user->notify(new ResultsNotice('promotion_review', 'A correction changed promotion outcomes: please review', $body,
                    route('results-review.index', ['section' => $section->id, 'term' => $term->id])));
            }
            $this->audit->log($actor, 'Promotion outcomes to review after a correction', 'Section', $section->id,
                ['term' => $term->name, 'students' => array_keys($flags), 'count' => count($flags)] + $source);
            $counts['promotion_review'] = count($flags);
        }

        return $counts;
    }

    /**
     * The cards a correction changes: the term's own, and the year's last one when year figures moved
     * (its Final column prints them, not Grade 10's, which is MYUM's result). Each with its changes per
     * student, and whether families see that card's figures now.
     *
     * @return list<array{0: Term, 1: array<int, list<array>>, 2: bool}>
     */
    private function byCard(Term $term, Section $section, array $changes): array
    {
        $terms = Term::where('academic_year_id', $term->academic_year_id)->orderBy('sequence')->get();
        $term = $terms->firstWhere('id', $term->id);
        $last = $terms->last();
        if ($term->is($last)) {
            return [[$term, $changes, (bool) $term->results_released]];
        }
        // A classmate whose year position alone moved: their card of this term is as it was.
        $own = array_filter($changes, fn ($list) => collect($list)->contains(fn ($c) => empty($c['year'])));
        $cards = $own ? [[$term, $own, (bool) $term->results_released]] : [];
        if ($section->gradeLevel?->gradingScheme?->result_basis !== 'point_total') {
            $final = array_filter(array_map(fn ($list) => array_values(array_filter($list, fn ($c) => ! empty($c['year']))), $changes));
            if ($final) {
                // The Final column shows only while every term is released.
                $cards[] = [$last, $final, $terms->every(fn (Term $t) => (bool) $t->results_released)];
            }
        }

        return $cards;
    }

    /**
     * Corrections families can't see yet, on a card they were given before: kept until the release
     * that shows them (publish). A waiting row has no freeze and appears on no page.
     */
    private function wait(Term $term, Section $section, array $changes, User $actor, ?int $reopeningId = null, ?int $gradeChangeId = null): array
    {
        foreach ($changes as $studentId => $list) {
            ReportCardRevision::create([
                'term_id' => $term->id, 'student_id' => $studentId, 'section_id' => $section->id, 'result_freeze_id' => null,
                'term_reopening_id' => $reopeningId, 'grade_change_request_id' => $gradeChangeId,
                'changes' => $list, 'revised_by' => $actor->id, 'revised_at' => now(),
            ]);
        }

        return ['Corrected results while the release was withdrawn', 'Section', $section->id,
            ['term' => $term->name, 'students' => array_keys($changes)] + array_filter(['reopening' => $reopeningId, 'grade_change' => $gradeChangeId])];
    }

    /**
     * A late SUPW Complete (Q5) changes a locked term without a reopen. While the release is withdrawn
     * it waits like any correction, so the next release marks the card. $before: the class's snapshot.
     */
    public function recordLateComplete(Term $term, Section $section, array $before, User $actor): void
    {
        $audits = [];
        foreach ($this->byCard($term, $section, $this->diff($before, $this->snapshot($section, $term))) as [$card, $changes, $visible]) {
            if ($changes && ! $visible && $card->everReleased()) {
                $audits[] = $this->wait($card, $section, $changes, $actor);
            }
        }
        $this->write($actor, $audits);
    }

    /**
     * The term is being released again: every card that differs from what families last saw is marked
     * "Revised" and its family is told. The waiting corrections are added up per student, so a mark
     * changed and changed back marks nothing. The year's last card follows once every term is released.
     * Returns the number of cards marked.
     */
    public function publish(Term $term, User $actor): int
    {
        $terms = Term::where('academic_year_id', $term->academic_year_id)->orderBy('sequence')->get();
        $cards = collect([$terms->firstWhere('id', $term->id)]);
        if ($terms->every(fn (Term $t) => $t->results_released || $t->id === $term->id)) {
            $cards->push($terms->last());
        }
        $audits = [];
        foreach ($cards->unique('id') as $card) {
            $waiting = ReportCardRevision::waiting()->where('term_id', $card->id)->orderBy('id')->get();
            foreach ($waiting->groupBy('student_id') as $studentId => $steps) {
                $net = [];
                foreach ($steps->flatMap->changes as $change) {
                    // Two subjects can have the same label, so a subject goes by its id.
                    $key = (empty($change['year']) ? '' : 'year ').(isset($change['subject']) ? 'subject '.$change['subject'] : $change['label']);
                    $net[$key] = ['from' => isset($net[$key]) ? $net[$key]['from'] : $change['from']] + $change;
                }
                $net = array_values(array_filter($net, fn ($c) => $c['from'] !== $c['to']));
                // The steps were never shown to anyone: one revision takes their place, or none.
                ReportCardRevision::whereIn('id', $steps->pluck('id'))->delete();
                if ($net) {
                    $step = $steps->last();
                    [, $audits[]] = $this->revise($card, $step->section_id, (int) $studentId, $net, $actor, $step->term_reopening_id, $step->grade_change_request_id);
                }
            }
        }
        $this->write($actor, $audits);

        return count($audits);
    }

    /**
     * Marks a card families can see "Revised", withdraws the family's acknowledgement and tells them.
     *
     * @return array{0: int, 1: array} the accounts notified, and the audit row for write()
     */
    private function revise(Term $term, int $sectionId, int $studentId, array $changes, User $actor, ?int $reopeningId, ?int $gradeChangeId): array
    {
        $revision = ReportCardRevision::create([
            'term_id' => $term->id, 'student_id' => $studentId, 'section_id' => $sectionId,
            'result_freeze_id' => ResultFreeze::active()->where('term_id', $term->id)->latest('id')->value('id'),
            'term_reopening_id' => $reopeningId, 'grade_change_request_id' => $gradeChangeId,
            'changes' => array_map(fn ($c) => ['label' => $c['label'], 'from' => $c['from'], 'to' => $c['to']], $changes),
            'revised_by' => $actor->id, 'revised_at' => now(),
        ]);
        $acks = ReportAcknowledgement::current()->where('term_id', $term->id)->where('role', ReportAcknowledgement::GUARDIAN)
            ->where('student_id', $studentId)->pluck('id');
        if ($acks->isNotEmpty()) {
            ReportAcknowledgement::whereIn('id', $acks)->update(['withdrawn_at' => now(), 'withdrawn_by' => $actor->id]);
        }
        $student = Student::with('guardians.user')->find($studentId);
        $notified = 0;
        foreach ($student?->guardians ?? [] as $guardian) {
            if ($guardian->user) {
                $guardian->user->notify(new ResultsNotice('report_revised', "{$student->name}'s {$term->name} report card was revised",
                    'Please read it again and acknowledge it. It replaces the report you were given.',
                    route('guardian.report-cards.show', ['term' => $term->id, 'child' => $studentId])));
                $notified++;
            }
        }

        return [$notified, ['Report card revised', 'Student', $studentId, [
            'term' => $term->name, 'revision' => $revision->id, 'changes' => count($changes),
            'guardian_acknowledgements_withdrawn' => $acks->all(), 'families_notified' => $notified,
        ] + array_filter(['reopening' => $reopeningId, 'grade_change' => $gradeChangeId])]];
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
