<?php

namespace App\Services;

use App\Models\DocumentRequest;
use Illuminate\Support\Facades\DB;

/**
 * Keeps a school year's outcome out of the Admin's data export until every term of that year is
 * released (owner's rule, 23 December 2026). A promotion shows in more than the promotion tables, so
 * for a student with a year that isn't fully released (an "open" year):
 *
 * - promotion batches, the class promoted into, graduation papers and everything of a later year
 *   are left out;
 * - once anyone in the class has an outcome or a later class, the statuses, the division and the
 *   student's id in the audit log are blank for the whole class, so a blank tells no one apart.
 *
 * Years are ordered by their label ("2026-2027"). Create it inside the export's transaction.
 */
class UnreleasedOutcomes
{
    /** Documents without a year of their own: held back if made since the open year began. */
    private const GRADUATION_DOCUMENTS = ['Completion Certificate', 'Transcript', DocumentRequest::STATEMENT_OF_MARKS];

    /** @var array<int, string> year id => label */
    private array $yearLabels;

    /** @var array<int, string> class id => its year's label */
    private array $sectionLabels;

    /** @var array<int, string> term id => its year's label */
    private array $termLabels;

    /** @var array<string, array{start: string, end: string}> open years: label => first and last day of its terms */
    private array $openYears;

    /** @var array<int, string> student id => the label of their first open year */
    private array $firstOpenYear = [];

    /** @var array<int, true> classes of an open year where a student already has an outcome or a later class */
    private array $decidedSections = [];

    /** @var array<int, true> students whose statuses, division and audit entries are blank */
    private array $blankStudents = [];

    /** @var array<int, true> those students' accounts and their guardians', except staff who are also parents (a year switch never changes theirs) */
    private array $blankUsers;

    /** @var array<string, true> "student-class" of applied promotions out of an open year */
    private array $promotedInto;

    /** @var array<int, int> gradebook item id => class id */
    private array $itemSections;

    /** @var array<int, int> promotion batch id => class id */
    private array $batchSections;

    /** @var array<int, string> document request id => the label of its Statement of Marks' year */
    private array $statementYears;

    /** @var array<string, array<int, true>> behaviour rows left out, for the rows that belong to them */
    private array $dropped = ['behavior_reports' => [], 'behavior_cases' => []];

    public function __construct()
    {
        $this->yearLabels = DB::table('academic_years')->pluck('year_label', 'id')->all();
        $labels = fn (string $table) => DB::table($table)->pluck('academic_year_id', 'id')->map(fn ($year) => $this->yearLabels[$year])->all();
        $this->sectionLabels = $labels('sections');
        $this->termLabels = $labels('terms');
        $this->openYears = DB::table('terms')->groupBy('academic_year_id')->havingRaw('min(results_released) = 0')
            ->selectRaw('academic_year_id, min(start_date) as start, max(end_date) as end')->get()
            ->mapWithKeys(fn ($y) => [$this->yearLabels[$y->academic_year_id] => ['start' => substr($y->start, 0, 10), 'end' => substr($y->end, 0, 10)]])->all();
        $this->itemSections = DB::table('assessments')->join('assessment_categories', 'assessment_categories.id', '=', 'assessments.category_id')
            ->pluck('assessment_categories.section_id', 'assessments.id')->all();
        $this->batchSections = DB::table('promotion_batches')->pluck('from_section_id', 'id')->all();
        $this->statementYears = DB::table('statements_of_marks')->pluck('academic_year_id', 'document_request_id')->map(fn ($year) => $this->yearLabels[$year])->all();
        $this->promotedInto = DB::table('promotion_batch_items')->join('promotion_batches', 'promotion_batches.id', '=', 'promotion_batch_items.promotion_batch_id')
            ->where('promotion_batches.status', 'Applied')->where(fn ($q) => $q->whereNull('outcome')->orWhere('outcome', '!=', 'Skipped'))
            ->selectRaw('student_id, coalesce(kept_section_id, to_section_id) as to_section_id, from_section_id')->get()->whereNotNull('to_section_id')
            ->filter(fn ($i) => $this->isOpen($i->from_section_id))->mapWithKeys(fn ($i) => ["{$i->student_id}-{$i->to_section_id}" => true])->all();

        $enrollments = DB::table('enrollments')->join('students', 'students.id', '=', 'enrollments.student_id')->where('enrollments.status', '!=', 'Withdrawn')
            ->get(['enrollments.student_id', 'enrollments.section_id', 'enrollments.status', 'students.enrollment_status']);
        $open = $enrollments->filter(fn ($e) => $this->isOpen($e->section_id));
        foreach ($open as $e) {
            $label = $this->sectionLabels[$e->section_id];
            $this->firstOpenYear[$e->student_id] = min($label, $this->firstOpenYear[$e->student_id] ?? $label);
        }
        $placed = $enrollments->filter(fn ($e) => $this->isLaterClass($e->student_id, $e->section_id))->pluck('student_id')->flip();
        $applied = DB::table('promotion_batches')->where('status', 'Applied')->pluck('from_section_id')->flip();
        $active = DB::table('academic_years')->where('is_active', true)->value('year_label');
        foreach ($open as $e) {
            if ($applied->has($e->section_id) || $e->status === 'Completed' || $e->enrollment_status === 'Graduated'
                || ($placed->has($e->student_id) && $this->sectionLabels[$e->section_id] === $this->firstOpenYear[$e->student_id])) {
                $this->decidedSections[$e->section_id] = true;
            }
        }
        foreach ($open as $e) {
            // Once a later year is active, accounts without a class in it are deactivated.
            if (isset($this->decidedSections[$e->section_id]) || $this->sectionLabels[$e->section_id] < (string) $active) {
                $this->blankStudents[$e->student_id] = true;
            }
        }
        $this->blankUsers = DB::table('students')->whereNotNull('user_id')->pluck('user_id', 'id')->intersectByKeys($this->blankStudents)
            ->merge(DB::table('student_guardian')->join('guardians', 'guardians.id', '=', 'student_guardian.guardian_id')->whereNotNull('guardians.user_id')
                ->get(['student_guardian.student_id', 'guardians.user_id'])->filter(fn ($g) => isset($this->blankStudents[$g->student_id]))->pluck('user_id'))
            ->diff(DB::table('staff_profiles')->pluck('id'))->flip()->map(fn () => true)->all();
    }

    /** The row as the export may hold it, or null to leave it out. Reports and cases come before the rows that belong to them. */
    public function clean(string $table, object $row): ?object
    {
        $leaveOut = match ($table) {
            'promotion_batches' => $this->isOpen($row->from_section_id),
            'promotion_batch_items' => $this->isOpen($this->batchSections[$row->promotion_batch_id] ?? 0),
            'enrollments', 'attendance_records' => $this->isLaterClass($row->student_id, $row->section_id),
            'grades' => $this->isLaterClass($row->student_id, $this->itemSections[$row->assessment_id] ?? 0),
            'report_card_comments' => $this->isLaterYear($row->student_id, $this->termLabels[$row->term_id] ?? ''),
            'absence_notices' => isset($this->firstOpenYear[$row->student_id]) && substr($row->from_date, 0, 10) > $this->openYears[$this->firstOpenYear[$row->student_id]]['end'],
            'behavior_reports', 'behavior_ledger_entries', 'behavior_flags', 'behavior_cases' => $this->isLaterYear($row->student_id, $this->yearLabels[$row->academic_year_id] ?? ''),
            'behavior_report_versions' => isset($this->dropped['behavior_reports'][$row->behavior_report_id]),
            'behavior_case_decisions' => isset($this->dropped['behavior_cases'][$row->behavior_case_id]),
            'student_exit_requests' => $row->source_type === 'BehaviorCase' && isset($this->dropped['behavior_cases'][$row->source_id]),
            'document_requests' => $this->isOutcomeDocument($row),
            default => false,
        };
        if ($leaveOut) {
            if (isset($this->dropped[$table])) {
                $this->dropped[$table][$row->id] = true;
            }

            return null;
        }

        if ($table === 'enrollments' && isset($this->decidedSections[$row->section_id]) && $row->status !== 'Withdrawn') {
            $row->status = null;
        } elseif ($table === 'students' && isset($this->blankStudents[$row->id])) {
            $row->department_id = null;
            $row->enrollment_status = $row->enrollment_status === 'Transferred' ? 'Transferred' : null;
        } elseif ($table === 'users' && isset($this->blankUsers[$row->id])) {
            // Someone who signs in after a year switch has a class in the new year.
            $row->status = $row->last_login_at = null;
        } elseif ($table === 'audit_logs') {
            // The entry stays: a missing id beside "Viewed student record" would point at the student.
            if (isset(['Student' => $this->blankStudents, 'User' => $this->blankUsers][$row->entity_type][$row->entity_id])) {
                $row->entity_id = null;
            }
            if (isset($this->blankUsers[$row->user_id])) {
                $row->user_id = null;
            }
        }

        return $row;
    }

    private function isOpen(int $sectionId): bool
    {
        return isset($this->openYears[$this->sectionLabels[$sectionId] ?? '']);
    }

    private function isLaterYear(int $studentId, string $label): bool
    {
        return isset($this->firstOpenYear[$studentId]) && $label > $this->firstOpenYear[$studentId];
    }

    /** A class of a later year than the student's first open one, or the one an applied promotion put them in. */
    private function isLaterClass(int $studentId, int $sectionId): bool
    {
        return $this->isLaterYear($studentId, $this->sectionLabels[$sectionId] ?? '') || isset($this->promotedInto["{$studentId}-{$sectionId}"]);
    }

    private function isOutcomeDocument(object $row): bool
    {
        if (isset($this->statementYears[$row->id])) {
            return isset($this->openYears[$this->statementYears[$row->id]]) || $this->isLaterYear($row->student_id, $this->statementYears[$row->id]);
        }

        return in_array($row->type, self::GRADUATION_DOCUMENTS, true) && isset($this->firstOpenYear[$row->student_id])
            && substr((string) $row->created_at, 0, 10) >= $this->openYears[$this->firstOpenYear[$row->student_id]]['start'];
    }
}
