<?php

namespace App\Support;

use App\Models\AcademicYear;
use App\Models\Term;
use Illuminate\Support\Carbon;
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

    /**
     * The four terms a year is given by default: back-to-back nine-week terms from its start date,
     * the way a new year is created. When the year has an end date, Term 4 ends on it instead of after
     * nine weeks (owner, 17 December 2026). No start date, no suggestion.
     *
     * @return list<array{name: string, sequence: int, start_date: Carbon, end_date: Carbon}>
     */
    public static function suggest(?Carbon $start, ?Carbon $end = null): array
    {
        if (! $start) {
            return [];
        }
        $terms = [];
        for ($i = 1; $i <= 4; $i++) {
            $termStart = $start->copy()->startOfDay()->addWeeks(($i - 1) * 9);
            $termEnd = $i === 4 && $end ? $end->copy()->startOfDay() : $termStart->copy()->addWeeks(9)->subDay();
            $terms[] = ['name' => "Term {$i}", 'sequence' => $i, 'start_date' => $termStart, 'end_date' => $termEnd];
        }

        return $terms;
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
