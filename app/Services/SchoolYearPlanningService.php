<?php

namespace App\Services;

use App\Exceptions\ActionRefused;
use App\Models\AcademicYear;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * "Create the next school year" (R4b, section 11.4): the Registrar or the Admin creates the coming
 * year ahead, as a planned year: not active, no terms. Its name follows the latest year's
 * ("2026-2027" suggests "2027-2028"). Activating it, and adding its terms, stay the Admin's job.
 *
 * QA finding 4 (4 December 2026): the name must be the year after the latest year (no skipped year),
 * its first year must be the year its dates start in, and its dates must not overlap another year's.
 * The form suggests the latest year's dates moved on by one year.
 */
class SchoolYearPlanningService
{
    public function __construct(private AuditService $audit) {}

    /** The name the form suggests: one year after the latest year's. */
    public function suggestedLabel(): string
    {
        $latest = AcademicYear::orderByDesc('year_label')->value('year_label');
        if ($latest && preg_match('/^(\d{4})\s*-\s*(\d{4})$/', $latest, $m)) {
            return ((int) $m[1] + 1).'-'.((int) $m[2] + 1);
        }

        return now()->year.'-'.(now()->year + 1);
    }

    /** @return array{0: ?string, 1: ?string} the dates the form suggests: the latest year's, one year on */
    public function suggestedDates(): array
    {
        $latest = AcademicYear::orderByDesc('year_label')->first();
        [$starts, $ends] = $latest ? self::range($latest) : [null, null];

        return $starts && $ends ? [$starts->copy()->addYear()->toDateString(), $ends->copy()->addYear()->toDateString()] : [null, null];
    }

    /**
     * A year's first and last day: its own dates, or else its terms' (older years have no dates).
     *
     * @return array{0: ?Carbon, 1: ?Carbon}
     */
    public static function range(AcademicYear $year): array
    {
        if ($year->starts_on && $year->ends_on) {
            return [$year->starts_on->copy(), $year->ends_on->copy()];
        }
        $terms = $year->terms()->get(['start_date', 'end_date']);

        return $terms->isEmpty() ? [null, null] : [$terms->min('start_date')->copy(), $terms->max('end_date')->copy()];
    }

    public function createPlanned(string $label, string $startsOn, string $endsOn, User $actor): AcademicYear
    {
        $label = trim($label);
        if (! preg_match('/^(\d{4})-(\d{4})$/', $label, $m) || (int) $m[2] !== (int) $m[1] + 1) {
            throw new ActionRefused('Write the school year as two years in a row, for example 2027-2028.');
        }
        if (AcademicYear::where('year_label', $label)->exists()) {
            throw new ActionRefused("{$label} already exists.");
        }
        $next = $this->suggestedLabel();
        if ($label !== $next) {
            throw new ActionRefused("The next school year is {$next}: a planned year follows the latest year, without skipping one.");
        }
        $starts = Carbon::parse($startsOn)->startOfDay();
        $ends = Carbon::parse($endsOn)->startOfDay();
        if ($ends->lte($starts)) {
            throw new ActionRefused('The school year must end after it starts.');
        }
        if (! $starts->isFuture()) {
            throw new ActionRefused('A planned school year starts in the future.');
        }
        if ($starts->year !== (int) $m[1]) {
            throw new ActionRefused("{$label} must start in {$m[1]}. A year that starts in {$starts->year} is {$starts->year}-".($starts->year + 1).'.');
        }
        foreach (AcademicYear::orderBy('year_label')->get() as $other) {
            [$from, $to] = self::range($other);
            if ($from && $to && $starts->lte($to) && $ends->gte($from)) {
                throw new ActionRefused("These dates overlap {$other->year_label} ({$from->format('j M Y')} to {$to->format('j M Y')}). Start {$label} after {$other->year_label} ends.");
            }
        }

        // C3: a planned year's start date starts a leave year (school leave year), so it goes through the leave guard.
        $year = app(LeaveYearSwitch::class)->guard(fn () => AcademicYear::create(['year_label' => $label, 'is_active' => false, 'starts_on' => $starts, 'ends_on' => $ends]));
        $this->audit->log($actor, 'Created planned school year', 'AcademicYear', $year->id,
            ['year' => $label, 'starts_on' => $starts->toDateString(), 'ends_on' => $ends->toDateString()]);

        return $year;
    }
}
