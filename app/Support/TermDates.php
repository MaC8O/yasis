<?php

namespace App\Support;

use App\Models\AcademicYear;
use App\Models\Term;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * The terms of one school year, in order (defence finding, 17 December 2026):
 *
 * - each term ends after it starts;
 * - each term starts after every earlier term (by sequence: Term 1, Term 2...) ends, so terms
 *   neither overlap nor come out of order;
 * - each term falls within the school year's own start and end dates, where they are set.
 *
 * Every problem is listed at once, naming the term and its dates and the term it clashes with, so
 * the Admin can fix all of them in one save. Order and overlap problems go under `terms`; a term
 * outside the year's dates under `starts_on` or `ends_on`. Existing data isn't changed: the check
 * runs when a year is created and when it (or its terms) is edited.
 */
class TermDates
{
    /**
     * @param  Collection<int, Term>  $terms
     * @return array<string, list<string>> field => messages (empty when the terms are fine)
     */
    public static function problems(AcademicYear $year, Collection $terms): array
    {
        $d = fn ($date) => $date->format('j M Y');
        $span = fn (Term $t) => "{$t->name} ({$d($t->start_date)} to {$d($t->end_date)})";
        $terms = $terms->sortBy('sequence')->values();
        $problems = [];

        foreach ($terms as $i => $term) {
            if (! $term->end_date->gt($term->start_date)) {
                $problems['terms'][] = "{$span($term)} ends before it starts. Its end date must be after {$d($term->start_date)}.";
            }
            foreach ($terms->take($i) as $earlier) {
                if ($term->start_date->gt($earlier->end_date)) {
                    continue;
                }
                $overlaps = $term->start_date->lte($earlier->end_date) && $term->end_date->gte($earlier->start_date);
                $problems['terms'][] = $span($term).($overlaps ? ' overlaps ' : ' comes before ').$span($earlier)
                    .". {$term->name} must start after {$d($earlier->end_date)}.";
            }
            if ($year->starts_on && $term->start_date->lt($year->starts_on)) {
                $problems['starts_on'][] = "{$span($term)} starts before the school year ({$d($year->starts_on)}). Move the term, or the school year's start date.";
            }
            if ($year->ends_on && $term->end_date->gt($year->ends_on)) {
                $problems['ends_on'][] = "{$span($term)} ends after the school year ({$d($year->ends_on)}). Move the term, or the school year's end date.";
            }
        }

        return $problems;
    }

    /** Refuses the save (rolling back what the transaction changed) when the year's terms have any problem. */
    public static function check(AcademicYear $year): void
    {
        $problems = self::problems($year, $year->terms()->get());
        if ($problems) {
            throw ValidationException::withMessages($problems);
        }
    }
}
