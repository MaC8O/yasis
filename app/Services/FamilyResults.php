<?php

namespace App\Services;

use App\Models\ReportCardComment;
use App\Models\ReportRule;
use App\Models\Student;
use App\Models\Term;
use App\Models\TermReopening;
use App\Services\Results\FamilyTermView;
use App\Support\TimeAway;
use Illuminate\Support\Collection;

/**
 * What a guardian or a student may see of a term's marks (privacy PR, December 2026). The Grades
 * pages and the dashboards read this, never ResultService, so an unreleased result never reaches
 * a family page, whatever term is typed in the address:
 *
 * - released by the Principal: the official results (every release needs a locked term, L41);
 * - ended or locked, but not released: nothing;
 * - during the term: item marks and each subject's running mark, or nothing when the setting
 *   "Families see marks during the term" (L40) is off;
 * - a student who left: released results only, never the running marks.
 *
 * Report cards: ReportCardService::build(family: true).
 */
class FamilyResults
{
    public const RELEASED = 'released';

    public const CHECKING = 'checking';

    public const DURING = 'during';

    public const HIDDEN = 'hidden';

    /** During the term, for a student who left. */
    public const LEFT = 'left';

    public function __construct(private ResultService $results, private GradeService $grades) {}

    public static function stage(Term $term): string
    {
        return match (true) {
            $term->results_released => self::RELEASED,
            $term->is_locked || $term->end_date->lt(today()) => self::CHECKING,
            ReportRule::familiesSeeMarksDuringTerm() => self::DURING,
            default => self::HIDDEN,
        };
    }

    /**
     * The terms a family can choose: without those the student was away from the school for, start to
     * end, unless they have a result there (the same rule as the report card).
     *
     * @param  Collection<int, Term>  $terms
     * @return Collection<int, Term>
     */
    public function termsFor(Student $student, Collection $terms): Collection
    {
        $away = TimeAway::forStudents([$student->id]);

        return $terms->reject(fn (Term $t) => $away->throughout($student->id, $t->start_date, $t->end_date) && ! $this->results->studentTerm($student, $t)->result)->values();
    }

    public function for(Student $student, ?Term $term): ?FamilyTermView
    {
        if (! $term) {
            return null;
        }
        $stage = self::stage($term);
        if ($stage === self::DURING && $student->hasLeft()) {
            $stage = self::LEFT;
        }
        $section = $this->results->sectionFor($student, $term);

        return match ($stage) {
            self::RELEASED => new FamilyTermView($term, $stage, $section !== null,
                report: $this->results->studentTerm($student, $term),
                // While a released class is reopened, its gradebook holds corrections that aren't published yet.
                breakdown: $section && ! TermReopening::approvedFor($section->id, $term->id) ? $this->grades->categoryBreakdown($section, $term, $student) : [],
                comment: ReportCardComment::where('student_id', $student->id)->where('term_id', $term->id)->whereNotNull('comment')->value('comment')),
            self::DURING => new FamilyTermView($term, $stage, $section !== null, running: $section ? $this->running($student, $term) : []),
            default => new FamilyTermView($term, $stage, $section !== null),
        };
    }

    /**
     * The running marks: only the number per subject and the item marks behind it. No letter, no pass
     * or fail (so no SUPW word), no average, class of pass or position.
     *
     * @return list<array{code: string, label: string, mark: ?string, categories: list<array>}>
     */
    private function running(Student $student, Term $term): array
    {
        $report = $this->results->studentTerm($student, $term);
        $breakdown = $this->grades->categoryBreakdown($report->section, $term, $student, items: true);

        return collect($report->subjects())->reject(fn ($s) => $s->usesCompletion())
            ->map(fn ($s) => ['code' => $s->code, 'label' => $s->label, 'mark' => $s->roundedMark, 'categories' => $breakdown[$s->subjectId] ?? []])
            ->values()->all();
    }
}
