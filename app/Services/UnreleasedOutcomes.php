<?php

namespace App\Services;

use App\Models\DocumentRequest;
use Illuminate\Support\Facades\DB;

/**
 * Keeps a school year's outcome out of the Admin's data export until every term of that year is
 * released (owner's rule, 23 December 2026). An applied promotion shows in more than the promotion
 * tables: the old enrolment becomes Completed, next year's class is added, a leaver becomes
 * Graduated, and certificates are drafted. Years are ordered by their label ("2026-2027").
 */
class UnreleasedOutcomes
{
    /** Documents drafted because a student finished, or that need the year's result. */
    private const DOCUMENTS = ['Completion Certificate', 'Transcript', DocumentRequest::STATEMENT_OF_MARKS];

    /** @var array<int, string> class id => its year's label */
    private array $labels;

    /** @var array<int, true> classes of a year that isn't fully released */
    private array $openSections;

    /** @var array<int, string> student id => the label of their first year that isn't fully released */
    private array $firstOpenYear = [];

    /** @var array<int, true> of those classes, the ones where a student already has an outcome */
    private array $decidedSections;

    /** @var array<int, true> students of the decided classes */
    private array $decidedStudents = [];

    /** @var array<int, int> gradebook item id => class id */
    private array $itemSections;

    /** @var array<int, int> promotion batch id => class id */
    private array $batchSections;

    public function __construct()
    {
        $sections = DB::table('sections')->join('academic_years', 'academic_years.id', '=', 'sections.academic_year_id');
        $this->labels = (clone $sections)->pluck('academic_years.year_label', 'sections.id')->all();
        $this->openSections = (clone $sections)->whereIn('sections.academic_year_id', DB::table('terms')->select('academic_year_id')->where('results_released', false))
            ->pluck('sections.id')->flip()->map(fn () => true)->all();
        $this->itemSections = DB::table('assessments')->join('assessment_categories', 'assessment_categories.id', '=', 'assessments.category_id')
            ->pluck('assessment_categories.section_id', 'assessments.id')->all();
        $this->batchSections = DB::table('promotion_batches')->pluck('from_section_id', 'id')->all();

        $enrollments = DB::table('enrollments')->join('students', 'students.id', '=', 'enrollments.student_id')->where('enrollments.status', '!=', 'Withdrawn')
            ->get(['enrollments.student_id', 'enrollments.section_id', 'enrollments.status', 'students.enrollment_status'])
            ->filter(fn ($e) => isset($this->openSections[$e->section_id]));
        $this->decidedSections = $enrollments->filter(fn ($e) => $e->status === 'Completed' || $e->enrollment_status === 'Graduated')->pluck('section_id')
            ->merge(DB::table('promotion_batches')->where('status', 'Applied')->pluck('from_section_id'))
            ->filter(fn ($id) => isset($this->openSections[$id]))->flip()->map(fn () => true)->all();
        foreach ($enrollments as $e) {
            $label = $this->labels[$e->section_id];
            $this->firstOpenYear[$e->student_id] = min($label, $this->firstOpenYear[$e->student_id] ?? $label);
            if (isset($this->decidedSections[$e->section_id])) {
                $this->decidedStudents[$e->student_id] = true;
            }
        }
    }

    /** The row as the export may hold it, or null to leave it out. */
    public function clean(string $table, object $row): ?object
    {
        $leaveOut = match ($table) {
            'promotion_batches' => isset($this->openSections[$row->from_section_id]),
            'promotion_batch_items' => isset($this->openSections[$this->batchSections[$row->promotion_batch_id] ?? 0]),
            'enrollments' => $this->isLaterClass($row->student_id, $row->section_id),
            'grades' => $this->isLaterClass($row->student_id, $this->itemSections[$row->assessment_id] ?? 0),
            'document_requests' => isset($this->firstOpenYear[$row->student_id]) && in_array($row->type, self::DOCUMENTS, true),
            'audit_logs' => $row->entity_type === 'Student' && $row->action === 'Processed graduation/exit' && isset($this->firstOpenYear[$row->entity_id]),
            default => false,
        };
        if ($leaveOut) {
            return null;
        }

        // Blank for the whole class, not only for those promoted: a blank must not tell them apart.
        if ($table === 'enrollments' && isset($this->decidedSections[$row->section_id]) && $row->status !== 'Withdrawn') {
            $row->status = null;
        }
        if ($table === 'students' && isset($this->decidedStudents[$row->id]) && in_array($row->enrollment_status, ['Enrolled', 'Graduated'], true)) {
            $row->enrollment_status = null;
        }
        if ($table === 'attendance_records' && $this->isLaterClass($row->student_id, $row->section_id)) {
            $row->section_id = null;
        }

        return $row;
    }

    /** A class of a later year than one of the student's years that isn't fully released: its grade shows the outcome. */
    private function isLaterClass(int $studentId, ?int $sectionId): bool
    {
        return isset($this->firstOpenYear[$studentId]) && ($this->labels[$sectionId] ?? '') > $this->firstOpenYear[$studentId];
    }
}
