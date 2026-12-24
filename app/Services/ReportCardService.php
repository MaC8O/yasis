<?php

namespace App\Services;

use App\Models\DhscResult;
use App\Models\GradeLevel;
use App\Models\PersonalityRating;
use App\Models\PromotionBatchItem;
use App\Models\ReportAcknowledgement;
use App\Models\ReportRule;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentResult;
use App\Models\SubjectOffering;
use App\Models\Term;
use App\Services\Results\StudentResultData;
use App\Support\TimeAway;
use Illuminate\Support\Carbon;

/**
 * The student's progress report (sdp_doc/YASIS_Academic_and_Fee_Rules.md §7.1) for a term, as
 * the school's four cards lay it out. Every figure comes from ResultService: frozen for a locked
 * term, live and provisional for an open one. Columns First, Second and Third are those terms; the
 * Final column is the whole year (the school's answer to Q3): each subject's year mark, the year's
 * result, position and class size, and the days absent of the four terms together. It is filled on
 * the last term's report only, from the year's freeze when every term is locked. Terms after the
 * report's term are blank.
 *
 * Grade 10 (a `point_total` level; L6, answered 9 December 2026): the Final column is MYUM's DHSC
 * result instead, as the Registrar entered it on DHSC Results: the mark per subject, the DHSC
 * total and its class in the G.P.A row, and no position. Until it is entered the column is blank,
 * with a note. The school's four-term averages stay on DHSC Results (eligibility, L6).
 *
 * A family's card (build(family: true)) leaves the column, signatures and notes of an unreleased term
 * empty, and fills the Final column, the promotion note and the placement only when every term of the
 * year is released. Grade 10 keeps its DHSC marks, total and class, without the class size and days
 * absent. Staff see every term, because they check the card before it is released.
 */
class ReportCardService
{
    public function __construct(private ResultService $results, private AttendanceScoreService $attendance) {}

    /**
     * The class teacher printed on a card: the teacher who confirmed this term's report, so a later
     * homeroom change doesn't rewrite past cards; until it is confirmed, the homeroom teacher today.
     */
    private function classTeacher(Student $student, Term $term, Section $section): ?string
    {
        $confirmedBy = ReportAcknowledgement::current()->where('term_id', $term->id)->where('student_id', $student->id)
            ->where('role', ReportAcknowledgement::CLASS_TEACHER)->latest('id')->first()?->user;

        return $confirmedBy?->name ?? $section->homeroomTeacher?->user?->name;
    }

    /** The card's data for a student and term, or null when the student has no class that school year. $family: for a guardian or the student. */
    public function build(Student $student, Term $term, bool $family = false): ?array
    {
        $report = $this->results->studentTerm($student, $term);
        $section = $report->section;
        // No card for a term a student who left was never in.
        if (! $section || (! $report->result && TimeAway::forStudents([$student->id])->throughout($student->id, $term->start_date, $term->end_date))) {
            return null;
        }
        $section->loadMissing(['gradeLevel.gradingScheme', 'homeroomTeacher.user', 'academicYear']);
        $level = $section->gradeLevel;
        $layout = $level?->report_card_layout ?? 'g5_9';
        [$layoutTitle, $accent] = GradeLevel::REPORT_CARD_LAYOUTS[$layout] ?? GradeLevel::REPORT_CARD_LAYOUTS['g5_9'];
        $terms = Term::where('academic_year_id', $term->academic_year_id)->orderBy('sequence')->get();

        // One column per term up to the report's term; the last is the year (Final).
        $columns = [];
        $lastSequence = $terms->max('sequence');
        $allReleased = $terms->every(fn (Term $t) => $t->results_released);
        $mayShow = fn (Term $t) => ! $family || ($t->sequence === $lastSequence ? $allReleased : $t->results_released);
        $isFinal = $term->sequence === $lastSequence;
        foreach ($terms as $t) {
            if ($t->sequence > $term->sequence || ! $mayShow($t)) {
                $columns[$t->sequence] = ['term' => $t, 'shown' => false, 'frozen' => false, 'result' => null, 'total' => null, 'daysAbsent' => null, 'year' => false];

                continue;
            }
            if ($t->sequence === $lastSequence) {
                $year = $this->results->sectionYear($section);
                $days = collect($columns)->pluck('daysAbsent')->push($this->daysAbsent($student, $section, $t,
                    $this->results->sectionTerm($section, $t)->freeze?->id));
                $columns[$t->sequence] = [
                    'term' => $t, 'shown' => true, 'frozen' => $year->frozen, 'result' => $year->for($student),
                    'total' => $year->classTotal(), 'year' => true,
                    'daysAbsent' => $days->containsStrict(null) ? null : (int) $days->sum(),
                ];

                continue;
            }
            $sectionResults = $this->results->sectionTerm($section, $t);
            $result = $sectionResults->for($student);
            $columns[$t->sequence] = [
                'term' => $t,
                'shown' => true,
                'frozen' => $sectionResults->frozen,
                'result' => $result,
                'total' => $sectionResults->classTotal(),
                'daysAbsent' => $this->daysAbsent($student, $section, $t, $sectionResults->freeze?->id),
                'year' => false,
            ];
        }

        $offerings = $level
            ? SubjectOffering::with('subject')->where('grade_level_id', $level->id)->active()->ordered()->get()
            : collect();
        $hasHours = $layout === 'g11_12';
        $hours = fn ($h) => $hasHours && $h !== null ? rtrim(rtrim((string) $h, '0'), '.') : '';
        $rows = $offerings->map(fn (SubjectOffering $o) => ['code' => $o->subject->code, 'label' => $o->report_label, 'hours' => $hours($o->credit_hours), 'sort' => $o->sort_order]);
        // A frozen term keeps the curriculum it was frozen with: a row retired since (Grade 10
        // Computer, L4) stays on the card while a frozen term shown on it has it.
        foreach ($columns as $c) {
            if (! $c['shown'] || ! $c['frozen'] || ! $c['result']) {
                continue;
            }
            foreach ($c['result']->subjects as $sr) {
                if ($sr->inCurriculum && ! $rows->contains('code', $sr->code)) {
                    $rows->push(['code' => $sr->code, 'label' => $sr->label, 'hours' => $hours($sr->creditHours), 'sort' => $sr->sortOrder]);
                }
            }
        }
        $subjects = $rows->sortBy('sort')->values()->map(fn ($r) => [
            'code' => $r['code'],
            'label' => $r['label'],
            'hours' => $r['hours'],
            'cells' => collect($columns)->map(fn ($c) => $c['shown'] ? $this->cell($c['result'], $r['code']) : '')->all(),
        ])->all();

        $basis = $level?->gradingScheme?->result_basis;

        // L6: Grade 10's Final column is MYUM's DHSC result, not the school's year.
        $dhscColumn = null;
        $dhsc = null;
        if ($basis === 'point_total') {
            $dhscColumn = $isFinal ? $lastSequence : null;
            if ($dhscColumn !== null) {
                // The column stays provisional until the year is frozen: its class size and days absent can change.
                $dhsc = DhscResult::with('subjects.subject')->where('student_id', $student->id)
                    ->where('academic_year_id', $section->academic_year_id)->first();
            }
        }
        $dhscMarks = $dhsc ? $dhsc->subjects->mapWithKeys(fn ($s) => [$s->subject?->code => $this->trimMark($s->mark)]) : collect();
        if ($dhscColumn !== null) {
            // Only which subjects the student takes is read here, so it is the same on a family's card.
            $year = $columns[$dhscColumn]['result'] ?? $this->results->sectionYear($section)->for($student);
            $subjects = array_map(function (array $row) use ($dhscColumn, $dhscMarks, $year) {
                $code = $row['code'];
                $own = $year?->subject($code);
                // Another track's subject keeps "-"; a DHSC subject shows MYUM's mark; anything else is blank.
                $row['cells'][$dhscColumn] = $own && $own->inCurriculum && ! $own->taken ? '-' : (string) ($dhscMarks[$code] ?? '');

                return $row;
            }, $subjects);
        }

        return [
            'student' => $student,
            'section' => $section,
            'term' => $term,
            'layout' => $layout,
            'layoutTitle' => $layoutTitle,
            'accent' => $accent,
            'gradeName' => $level?->name ?? $section->name,
            'schoolYear' => $section->academicYear?->year_label,
            'classTeacher' => $this->classTeacher($student, $term, $section),
            'columns' => $columns,
            'hasHours' => $hasHours,
            'subjects' => $subjects,
            // Q12: the card's "G.P.A" row holds the average for KG1-10 (Grade 10's average of its counted
            // subjects; its class comes from MYUM's DHSC result, L5) and the GPA for 11-12. Grade 10's
            // card keeps its printed label "G.P.A". Grade 10's Final column is MYUM's DHSC result (L6, below).
            'gpaLabel' => ['average' => 'G.P.A (AVERAGE %)', 'point_total' => 'G.P.A', 'gpa' => 'G.P.A'][$basis] ?? 'G.P.A',
            'gpaRow' => collect($columns)->map(fn ($c, $seq) => $seq === $dhscColumn
                ? ($dhsc ? $dhsc->total().' ('.($dhsc->class_label ?? '—').')' : '')
                : ($c['shown'] && $c['result']?->isComplete()
                    ? ($basis === 'point_total' ? (string) $c['result']->average : $c['result']->value) : ''))->all(),
            // L7: a student who fails isn't ranked; the row reads "Fail". Grade 10's Final (DHSC) has no position.
            'positionRow' => collect($columns)->map(fn ($c, $seq) => $seq !== $dhscColumn && $c['shown'] ? ($c['result']?->positionText() ?? '') : '')->all(),
            'totalRow' => collect($columns)->map(fn ($c) => $c['shown'] ? (string) $c['total'] : '')->all(),
            'daysAbsentRow' => collect($columns)->map(fn ($c) => $c['shown'] && $c['daysAbsent'] !== null ? (string) $c['daysAbsent'] : '')->all(),
            'notes' => $this->notes($columns, $dhscColumn, $dhsc),
            // On screen, so a blank column isn't taken for missing marks.
            'unreleased' => $family && $terms->contains(fn (Term $t) => $t->sequence <= $term->sequence && ! $mayShow($t)),
            'provisional' => collect($columns)->contains(fn ($c) => $c['shown'] && ! $c['frozen']),
            'personality' => $this->personality($student, $term, $family ? $terms->where('results_released', true) : $terms, $isFinal),
            'acknowledgements' => $this->acknowledgements($student, $terms, $term, $family),
            'revision' => $this->revision($student, $term),
            'placement' => $isFinal && $mayShow($term) ? $this->placement($student, $section->id) : null,
            // L3: the year passed with SUPW still Incomplete, so promotion is held. Not for a student the
            // class's batch skipped: the card says nothing about promoting them.
            'promotionHeld' => $isFinal && (bool) $columns[$lastSequence]['result']?->isHeld()
                && ! PromotionBatchItem::where('student_id', $student->id)->whereHas('batch', fn ($q) => $q->where('from_section_id', $section->id)->where('status', 'Applied'))
                    ->latest('id')->first()?->isSkipped(),
        ];
    }

    /** A subject's cell: the mark as printed, PASS/FAIL or SUPW's word, "-" for another track's subject. */
    private function cell(?StudentResultData $result, string $code): string
    {
        $subject = $result?->subject($code);
        // Marks for a subject outside that result's curriculum aren't printed (a row retired since a frozen term).
        if (! $subject || ! $subject->inCurriculum) {
            return '';
        }
        if (! $subject->taken) {
            return '-';
        }
        if (in_array($subject->gradingMode, ['pass_fail', 'completion'], true)) {
            return $subject->bandLabel ?? '';
        }

        return $subject->roundedMark ?? '';
    }

    /**
     * A term's "Days absent" exactly as the report card prints it: the frozen figure once the term
     * is locked, otherwise worked out from the records. Used by the family pages so they agree.
     */
    public function termDaysAbsent(Student $student, Section $section, Term $term, ?array $attendanceRow = null): ?int
    {
        return $this->daysAbsent($student, $section, $term, \App\Models\ResultFreeze::active()->where('term_id', $term->id)->latest('id')->value('id'), $attendanceRow);
    }

    /** @param  array|null  $attendanceRow  the student's row from AttendanceScoreService, when the caller has it already */
    private function daysAbsent(Student $student, $section, Term $term, ?int $freezeId, ?array $attendanceRow = null): ?int
    {
        if ($freezeId) {
            $stored = StudentResult::where('result_freeze_id', $freezeId)->where('student_id', $student->id)
                ->where('section_id', $section->id)->current()->value('days_absent');
            if ($stored !== null) {
                return (int) $stored;
            }
        }
        $row = $attendanceRow ?? $this->attendance->forSectionTerm($section, $term)['students'][$student->id] ?? null;

        return $row ? AttendanceScoreService::daysAbsent($row) : null;
    }

    /** "56.00" → "56", "56.50" → "56.5", "100.00" → "100": MYUM's marks as printed. */
    private function trimMark($mark): string
    {
        $text = (string) $mark;

        return str_contains($text, '.') ? rtrim(rtrim($text, '0'), '.') : $text;
    }

    /** Why a shown column has no G.P.A, for the screen version (e.g. Grade 10 waiting on Q6). */
    private function notes(array $columns, int|string|null $dhscColumn = null, ?DhscResult $dhsc = null): array
    {
        $notes = [];
        foreach ($columns as $seq => $c) {
            if ($seq === $dhscColumn) {
                // L6: Grade 10's Final is MYUM's DHSC result.
                $notes[] = $dhsc
                    ? 'Final: the DHSC result from MYUM, '.$dhsc->summary().'.'.($dhsc->failNote() ? ' '.$dhsc->failNote() : '')
                    : "Final: the DHSC result from MYUM isn't entered yet. The school's four-term averages are on DHSC Results.";

                continue;
            }
            $name = $c['year'] ? 'Final (the year)' : $c['term']->name;
            if ($c['shown'] && $c['result'] && ! $c['result']->isComplete()) {
                $notes[] = $name.': '.implode(' ', $c['result']->reasons);
            } elseif ($c['shown'] && $c['result']?->classPending) {
                $notes[] = $name.': '.$c['result']->resultLabel.' '.$c['result']->value.', '.$c['result']->classText().'.';
            }
            if ($c['shown'] && $c['result']?->leftOn) {
                $notes[] = $name.': left the school before the last day (last school day '.Carbon::parse($c['result']->leftOn)->format('j M Y').'), so no position.';
            }
        }

        return array_values(array_unique($notes));
    }

    /**
     * The ratings printed. Traits are rated once a year, on the last term, and printed on the final
     * report only (the school's answer to Q14); earlier cards leave the block blank. The rule can
     * still be set to the latest rated term or the report's own term.
     */
    private function personality(Student $student, Term $term, $terms, bool $isFinal): array
    {
        $candidates = match (ReportRule::value('personality_shown', 'final_report')) {
            'final_report' => $isFinal ? collect([$term]) : collect(),
            'report_term' => collect([$term]),
            default => $terms->filter(fn ($t) => $t->sequence <= $term->sequence)->sortByDesc('sequence'),
        };

        foreach ($candidates as $t) {
            $ratings = PersonalityRating::where('student_id', $student->id)->where('term_id', $t->id)->whereNotNull('rating')->pluck('rating', 'trait');
            if ($ratings->isNotEmpty()) {
                return ['term' => $t, 'ratings' => $ratings->all()];
            }
        }

        return ['term' => null, 'ratings' => []];
    }

    /**
     * PR B: the card's latest revision after release (a reopen frozen again or a grade change), with
     * the date the report was first issued (the Principal's release). Null when it never changed.
     *
     * @return ?array{revised: string, issued: ?string}
     */
    private function revision(Student $student, Term $term): ?array
    {
        $latest = \App\Models\ReportCardRevision::whereNotNull('result_freeze_id')->where('term_id', $term->id)->where('student_id', $student->id)->latest('revised_at')->latest('id')->first();
        if (! $latest || ! $term->results_released) {
            return null;
        }
        $issued = ReportAcknowledgement::where('term_id', $term->id)->where('role', ReportAcknowledgement::PRINCIPAL)->whereNull('student_id')
            ->oldest('acknowledged_at')->first();
        // A release from before sign-offs were kept: its date isn't known.
        $issued = $issued?->note === ReportAcknowledgement::NO_SIGN_OFF ? null : $issued?->acknowledged_at;

        return ['revised' => $latest->revised_at->format('j M Y'), 'issued' => $issued?->format('j M Y')];
    }

    /** For each term up to the report's (a family: released ones only): the guardian, class teacher and Principal signatures (name and date). */
    private function acknowledgements(Student $student, $terms, Term $term, bool $family): array
    {
        $rows = ReportAcknowledgement::with('user')->current()
            ->whereIn('term_id', $terms->pluck('id'))
            ->where(fn ($q) => $q->where('student_id', $student->id)->orWhere(fn ($q2) => $q2->whereNull('student_id')->where('role', ReportAcknowledgement::PRINCIPAL)))
            ->orderBy('acknowledged_at')->get();

        $signatures = [];
        foreach ($terms as $t) {
            foreach ([ReportAcknowledgement::GUARDIAN, ReportAcknowledgement::CLASS_TEACHER, ReportAcknowledgement::PRINCIPAL] as $role) {
                $row = $t->sequence <= $term->sequence && (! $family || $t->results_released) ? $rows->where('term_id', $t->id)->where('role', $role)->last() : null;
                $signatures[$t->sequence][$role] = $row ? ['name' => $row->user?->name, 'date' => $row->acknowledged_at->format('j M Y')] : null;
            }
        }

        return $signatures;
    }

    /**
     * The Final report's class placement, from the applied promotion batch for the student's section:
     * nothing for a skipped student, and the class they are really in when that one was kept.
     */
    private function placement(Student $student, int $sectionId): ?array
    {
        $item = PromotionBatchItem::with(['toSection.gradeLevel', 'toSection.academicYear', 'keptSection.gradeLevel', 'keptSection.academicYear'])
            ->where('student_id', $student->id)->where('action', 'Promote')->notSkipped()
            ->where(fn ($q) => $q->whereNotNull('to_section_id')->orWhere('outcome', PromotionBatchItem::KEPT))
            ->whereHas('batch', fn ($q) => $q->where('from_section_id', $sectionId)->where('status', 'Applied'))
            ->latest('id')->first();
        // A kept class deleted since: say nothing rather than name the class the batch chose.
        $class = $item?->outcome === PromotionBatchItem::KEPT ? $item->keptSection : $item?->toSection;
        if (! $class) {
            return null;
        }
        $first = Term::where('academic_year_id', $class->academic_year_id)->orderBy('sequence')->first();

        return [
            'grade' => $class->gradeLevel?->name ?? $class->name,
            'year' => $class->academicYear?->year_label,
            'beginning' => $first?->start_date?->format('j M Y'),
        ];
    }
}
