<?php

namespace App\Support;

use App\Models\AcademicYear;
use App\Models\Term;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * One school year against its name and the other school years (C3, and the Admin review of December
 * 2026): it starts in the year its name starts with, ends after it starts, and shares no day with
 * another year. A date the year doesn't have is taken from its terms, so a year is checked the same
 * way whether or not its own dates are set. Before, these checks waited until a date was set: a year
 * saved without a complaint was refused later, when its start date was filled in.
 *
 * TermDates checks the terms among themselves. problems() reads nothing from the database.
 */
class YearDates
{
    /**
     * @param  Collection<int, Term>  $terms  the year's terms
     * @param  iterable<AcademicYear>  $others  the other years, with their terms loaded
     * @return array<string, list<string>> field => messages (empty when the year is fine)
     */
    public static function problems(AcademicYear $year, Collection $terms, iterable $others): array
    {
        $problems = [];
        [$from, $to] = self::span($year, $terms);
        if ($from && preg_match('/^(\d{4})-(\d{4})$/', $year->year_label, $m) && $from->year !== (int) $m[1]) {
            $first = $terms->sortBy('start_date')->first();
            $problems['starts_on'][] = $year->starts_on
                ? "{$year->year_label} must start in {$m[1]}."
                : "{$year->year_label} must start in {$m[1]}, but {$first->name} starts on {$from->format('j M Y')}.";
        }
        if ($year->ends_on && $from && $year->ends_on->lte($from)) {
            $problems['ends_on'][] = 'The school year must end after it starts.';
        }
        foreach ($others as $other) {
            [$oFrom, $oTo] = self::span($other, $other->terms);
            if ($from && $to && $oFrom && $oTo && $from->lte($oTo) && $to->gte($oFrom)) {
                $problems[$year->ends_on && ! $year->starts_on ? 'ends_on' : 'starts_on'][] = $year->starts_on || $year->ends_on
                    ? "These dates overlap {$other->year_label} ({$oFrom->format('j M Y')} to {$oTo->format('j M Y')})."
                    : "{$year->year_label} ({$from->format('j M Y')} to {$to->format('j M Y')}, from its terms) overlaps {$other->year_label} ({$oFrom->format('j M Y')} to {$oTo->format('j M Y')}).";
            }
        }

        return $problems;
    }

    /** @return array{0: ?Carbon, 1: ?Carbon} the year's first and last day: its own dates, else its terms' */
    public static function span(AcademicYear $year, Collection $terms): array
    {
        $first = $terms->min('start_date');
        $last = $terms->max('end_date');

        return [$year->starts_on ?? ($first ? Carbon::parse($first) : null), $year->ends_on ?? ($last ? Carbon::parse($last) : null)];
    }

    /** Refuses the save, listing every problem of the year and of its terms at once. */
    public static function check(AcademicYear $year): void
    {
        $terms = $year->terms()->get();
        $problems = array_merge_recursive(
            TermDates::problems($year, $terms),
            self::problems($year, $terms, AcademicYear::with('terms')->whereKeyNot($year->id)->orderBy('year_label')->get()),
        );
        if ($problems) {
            throw ValidationException::withMessages($problems);
        }
    }
}
