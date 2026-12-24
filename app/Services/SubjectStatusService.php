<?php

namespace App\Services;

use App\Exceptions\ActionRefused;
use App\Models\Enrollment;
use App\Models\GradeLevel;
use App\Models\ResultFreeze;
use App\Models\Section;
use App\Models\StudentResult;
use App\Models\StudentSubjectResult;
use App\Models\Subject;
use App\Models\SubjectStatus;
use App\Models\Term;
use App\Models\TermReopening;
use App\Models\User;
use App\Services\Results\StudentResultData;
use Illuminate\Support\Facades\DB;

/**
 * SUPW's words (the `completion` grading mode, Grades 5-12; the school's answer to Q5): Pass,
 * Incomplete or Complete per student and term, entered by the subject's teacher, audited.
 *
 * While the term is open any word can be set. Once it is locked, only Incomplete can become
 * Complete: the school gives Complete when the work is finished later. The frozen word changes
 * in place, and, for the year's last term, the year's frozen word and the issued Statements of
 * Marks too. SUPW counts in no average or GPA, so nothing else is recalculated. A year held by
 * SUPW Incomplete (L3) becomes a pass: its outcome, its recommendation (Promote or Graduate) and
 * the statements' RESULT. A card families already see is marked "Revised" and they are told.
 */
class SubjectStatusService
{
    /** Report cards the last save() marked "Revised", for the teacher's message. */
    public int $cardsRevised = 0;

    public function __construct(private AuditService $audit, private StatementOfMarksService $statements, private ResultRevisionService $revisions) {}

    /** student id => word, for the section's active roster in a term, or a reopened class's own list. */
    public function words(Section $section, int $subjectId, Term $term, ?TermReopening $reopening = null): array
    {
        return SubjectStatus::where('term_id', $term->id)->where('subject_id', $subjectId)
            ->whereIn('student_id', $this->roster($section, $reopening))->pluck('status', 'student_id')->all();
    }

    /**
     * Save the submitted words (student id => Pass|Incomplete|Complete; blanks are skipped).
     * Returns how many changed.
     *
     * @param  array<int|string, ?string>  $words
     */
    public function save(Section $section, Subject $subject, Term $term, array $words, User $actor): int
    {
        $this->cardsRevised = 0;

        return DB::transaction(function () use ($section, $subject, $term, $words, $actor) {
            // Held to the end, so the lock and the release can't change while the words are saved.
            $term = $term->is_locked ? $term->lockYear() : Term::sharedLock()->findOrFail($term->id);
            // PR B: while the class is reopened, words change as in an open term; freezing again stores them.
            $reopening = $term->is_locked ? \App\Models\TermReopening::approvedFor($section->id, $term->id) : null;
            $locked = $term->is_locked && ! $reopening;
            $roster = $this->roster($section, $reopening)->all();
            $existing = SubjectStatus::where('term_id', $term->id)->where('subject_id', $subject->id)
                ->whereIn('student_id', $roster)->lockForUpdate()->get()->keyBy('student_id');
            $changes = [];
            $completedLate = [];

            foreach ($words as $studentId => $word) {
                $studentId = (int) $studentId;
                if ($word === null || $word === '' || ! in_array($studentId, $roster, true)) {
                    continue;
                }
                if (! in_array($word, SubjectStatus::STATUSES, true)) {
                    throw new ActionRefused('SUPW is Pass, Incomplete or Complete.');
                }
                $row = $existing->get($studentId);
                if ($row?->status === $word) {
                    continue;
                }
                if ($locked && ! ($row?->status === 'Incomplete' && $word === 'Complete')) {
                    throw new ActionRefused("{$term->name} is locked: only Incomplete can still change, to Complete.");
                }

                $changes[] = ['student_id' => $studentId, 'from' => $row?->status, 'to' => $word];
                $row ??= new SubjectStatus(['student_id' => $studentId, 'subject_id' => $subject->id, 'term_id' => $term->id]);
                $row->fill(['section_id' => $section->id, 'status' => $word, 'recorded_by' => $actor->id])->save();
                if ($locked) {
                    $completedLate[] = $studentId;
                }
            }

            if ($changes === []) {
                return 0;
            }

            $before = $completedLate ? $this->revisions->snapshot($section, $term) : [];
            $frozen = [];
            foreach ($completedLate as $studentId) {
                $frozen[$studentId] = $this->completeFrozen($section, $subject, $term, $studentId);
            }

            // Before this entry: the audit chain is held from its first write until commit, so it comes last.
            if ($completedLate) {
                $this->cardsRevised = $this->revisions->recordLateComplete($term, $section, $before, $actor);
            }

            $this->audit->log($actor, $locked ? 'Completed SUPW after the term was locked' : 'Recorded SUPW words', 'Section', $section->id, [
                'subject' => $subject->code, 'term' => $term->name, 'changes' => $changes,
            ] + ($frozen ? ['frozen_rows_updated' => $frozen] : []) + ($reopening ? ['reopening' => $reopening->id] : []));

            return count($changes);
        });
    }

    /**
     * A late Complete on a locked term: the term's frozen word, and for the year's last term the
     * year's frozen word, the outcome and recommendation of a year held by it (L3) and the issued statements.
     *
     * @return array{term: int, year: int, statements: int, outcome?: array}
     */
    private function completeFrozen(Section $section, Subject $subject, Term $term, int $studentId): array
    {
        $done = ['term' => 0, 'year' => 0, 'statements' => 0];
        $termFreeze = ResultFreeze::active()->where('term_id', $term->id)->latest('id')->first();
        if ($termFreeze) {
            $done['term'] = $this->setFrozenWord($termFreeze, $section, $subject, $studentId);
        }

        $last = Term::where('academic_year_id', $term->academic_year_id)->orderByDesc('sequence')->value('id');
        $yearFreeze = ResultFreeze::active()->whereNull('term_id')->where('academic_year_id', $term->academic_year_id)->latest('id')->first();
        if ($last === $term->id && $yearFreeze) {
            $done['year'] = $this->setFrozenWord($yearFreeze, $section, $subject, $studentId);
            $result = StudentResult::where('result_freeze_id', $yearFreeze->id)->where('student_id', $studentId)
                ->where('section_id', $section->id)->current()->first();
            // L3 (`hold`), or a freeze made under the old `yes` rule (Retain).
            $held = $result?->outcome === StudentResultData::INCOMPLETE
                || ($result?->passed && $result->recommendation === 'Retain' && ($yearFreeze->result_rules['supw_incomplete'] ?? 'no') === 'yes');
            if ($held) {
                $level = GradeLevel::find($result->grade_level_id);
                $top = $level && ! GradeLevel::active()->where('sort_order', '>', $level->sort_order)->exists();
                $done['outcome'] = ['from' => $result->outcome ?? $result->recommendation, 'to' => StudentResultData::PASS];
                $result->update(['outcome' => $result->outcome === null ? null : StudentResultData::PASS, 'recommendation' => $top ? 'Graduate' : 'Promote']);
            }
            $done['statements'] = $this->statements->completeSupw($studentId, $term->academic_year_id);
        }

        return $done;
    }

    private function setFrozenWord(ResultFreeze $freeze, Section $section, Subject $subject, int $studentId): int
    {
        $resultIds = StudentResult::where('result_freeze_id', $freeze->id)->where('student_id', $studentId)
            ->where('section_id', $section->id)->current()->pluck('id');

        return StudentSubjectResult::whereIn('student_result_id', $resultIds)->where('subject_id', $subject->id)
            ->where('grading_mode', 'completion')->where('band_label', 'INCOMPLETE')
            ->update(['band_label' => 'COMPLETE', 'updated_at' => now()]);
    }

    /** A student who left keeps the words they have; new ones can't be entered, unless the class is reopened. */
    private function roster(Section $section, ?TermReopening $reopening = null)
    {
        if ($reopening) {
            return app(TermReopeningService::class)->correctable($reopening, $section);
        }

        return Enrollment::where('section_id', $section->id)->whereNotIn('status', ['Withdrawn', 'Left'])->pluck('student_id')->map(fn ($id) => (int) $id);
    }
}
