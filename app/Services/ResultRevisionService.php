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
        'outcome' => 'Year outcome', 'recommendation' => 'Promotion recommendation',
    ];

    /** Changes that can affect a promotion decision. */
    private const PROMOTION_LABELS = ['Pass or fail', 'Year pass or fail', 'Year outcome', 'Promotion recommendation'];

    public function __construct(private AuditService $audit) {}

    /**
     * The stored figures of a class for a term (and for the year, if the year is frozen): student
     * id => ['term' => fields + subjects, 'year' => fields].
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
                if ($key === 'term') {
                    foreach ($row->subjects as $s) {
                        $data['subjects'][$s->subject_id] = [
                            'label' => $s->report_label,
                            'mark' => $this->value($s->rounded_mark ?? $s->mark),
                            'band' => $s->band_label,
                        ];
                    }
                }
                $out[$row->student_id][$key] = $data;
            }
        }

        return $out;
    }

    /**
     * Student id => list of ['label', 'from', 'to'] for every figure that differs.
     *
     * @return array<int, list<array{label: string, from: ?string, to: ?string}>>
     */
    public function diff(array $before, array $after): array
    {
        $changes = [];
        foreach (array_unique(array_merge(array_keys($before), array_keys($after))) as $studentId) {
            $list = [];
            $b = $before[$studentId] ?? [];
            $a = $after[$studentId] ?? [];
            $subjects = ($b['term']['subjects'] ?? []) + ($a['term']['subjects'] ?? []);
            foreach ($subjects as $subjectId => $s) {
                $from = $b['term']['subjects'][$subjectId] ?? null;
                $to = $a['term']['subjects'][$subjectId] ?? null;
                $fromText = $from ? trim(($from['mark'] ?? '').' '.($from['band'] ?? '')) : null;
                $toText = $to ? trim(($to['mark'] ?? '').' '.($to['band'] ?? '')) : null;
                if ($fromText !== $toText) {
                    $list[] = ['label' => $s['label'], 'from' => $fromText ?: null, 'to' => $toText ?: null];
                }
            }
            foreach ([['term', self::TERM_FIELDS], ['year', self::YEAR_FIELDS]] as [$key, $fields]) {
                foreach ($fields as $field => $label) {
                    $from = $b[$key][$field] ?? null;
                    $to = $a[$key][$field] ?? null;
                    if ($from !== $to) {
                        $list[] = ['label' => $label, 'from' => $this->shown($field, $from), 'to' => $this->shown($field, $to)];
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
        $ids = array_keys($changes);
        $source = $reopening ? ['reopening' => $reopening->id] : ['grade_change' => $gradeChange?->id];

        $confirmations = ReportAcknowledgement::current()->where('term_id', $term->id)->where('role', ReportAcknowledgement::CLASS_TEACHER)
            ->whereIn('student_id', $ids)->get();
        if ($confirmations->isNotEmpty()) {
            ReportAcknowledgement::whereIn('id', $confirmations->pluck('id'))->update(['withdrawn_at' => now(), 'withdrawn_by' => $actor->id]);
            $this->audit->log($actor, 'Withdrew report confirmations after a correction', 'Section', $section->id,
                ['term' => $term->name, 'students' => $confirmations->pluck('student_id')->all(), 'acknowledgements' => $confirmations->pluck('id')->all()] + $source);
            $counts['confirmations_withdrawn'] = $confirmations->count();
        }

        $term->refresh();
        if ($term->results_released) {
            foreach ($changes as $studentId => $list) {
                $counts['families_notified'] += $this->revise($term, $section->id, $studentId, $list, $actor, $reopening?->id, $gradeChange?->id);
                $counts['revised']++;
            }
        } elseif ($term->everReleased()) {
            // The release is withdrawn: kept until the next release, which marks the cards that then differ (publishWithdrawn).
            foreach ($changes as $studentId => $list) {
                $this->revision($term, $section->id, $studentId, $list, $actor, $reopening?->id, $gradeChange?->id);
            }
            $this->audit->log($actor, 'Corrected results while the release was withdrawn', 'Section', $section->id,
                ['term' => $term->name, 'students' => $ids] + $source);
        }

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
     * The results are released again after a withdrawal: every card that differs from what families
     * last saw is marked "Revised" and its family is told. The corrections made since the withdrawal
     * are added up per student, so a mark changed and changed back marks nothing. Returns the number of
     * cards marked.
     */
    public function publishWithdrawn(Term $term, User $actor): int
    {
        $since = ReportAcknowledgement::where('term_id', $term->id)->where('role', ReportAcknowledgement::PRINCIPAL)->whereNull('student_id')->max('withdrawn_at');
        if (! $since) {
            return 0;
        }
        $marked = 0;
        $waiting = ReportCardRevision::where('term_id', $term->id)->where('revised_at', '>=', $since)->orderBy('id')->get();
        foreach ($waiting->groupBy('student_id') as $studentId => $steps) {
            $net = [];
            foreach ($steps as $step) {
                foreach ($step->changes as $change) {
                    $net[$change['label']] = ['label' => $change['label'], 'from' => array_key_exists($change['label'], $net) ? $net[$change['label']]['from'] : $change['from'], 'to' => $change['to']];
                }
            }
            $net = array_values(array_filter($net, fn ($c) => $c['from'] !== $c['to']));
            // The steps were never shown to anyone: one revision takes their place, or none.
            ReportCardRevision::whereIn('id', $steps->pluck('id'))->delete();
            if ($net) {
                $last = $steps->last();
                $this->revise($term, $last->section_id, (int) $studentId, $net, $actor, $last->term_reopening_id, $last->grade_change_request_id);
                $marked++;
            }
        }

        return $marked;
    }

    private function revision(Term $term, int $sectionId, int $studentId, array $changes, User $actor, ?int $reopeningId, ?int $gradeChangeId): ReportCardRevision
    {
        return ReportCardRevision::create([
            'term_id' => $term->id, 'student_id' => $studentId, 'section_id' => $sectionId,
            'result_freeze_id' => ResultFreeze::active()->where('term_id', $term->id)->latest('id')->value('id'),
            'term_reopening_id' => $reopeningId, 'grade_change_request_id' => $gradeChangeId,
            'changes' => $changes, 'revised_by' => $actor->id, 'revised_at' => now(),
        ]);
    }

    /** Marks a released card "Revised", withdraws the family's acknowledgement and tells them. Returns the accounts notified. */
    private function revise(Term $term, int $sectionId, int $studentId, array $changes, User $actor, ?int $reopeningId, ?int $gradeChangeId): int
    {
        $revision = $this->revision($term, $sectionId, $studentId, $changes, $actor, $reopeningId, $gradeChangeId);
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
        $this->audit->log($actor, 'Report card revised', 'Student', $studentId, [
            'term' => $term->name, 'revision' => $revision->id, 'changes' => count($changes),
            'guardian_acknowledgements_withdrawn' => $acks->all(), 'families_notified' => $notified,
        ] + ($reopeningId ? ['reopening' => $reopeningId] : ['grade_change' => $gradeChangeId]));

        return $notified;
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
