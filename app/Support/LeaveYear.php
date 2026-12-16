<?php

namespace App\Support;

use App\Models\AcademicYear;
use App\Models\SystemSetting;
use App\Models\Term;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Phase 10c, C3: which leave year a date belongs to, stored as a number in leave_balances.year.
 *
 * - `calendar` (before L18 was answered): the date's calendar year.
 * - `school` (L18, answered 9 December 2026): the school year. Each school year starts on its
 *   `academic_years.starts_on`, or its first term's start when that is empty, and runs to the day
 *   before the next school year starts. Stored as the calendar year it starts in ("2026" is
 *   2026-2027). A date before every school year falls back to its calendar year.
 *
 * A leave request counts in the leave year of its start date, even when it crosses into the next
 * year (owner, 2026-12-03). The 2027_01_20 migration calls current() and label(): keep their
 * signatures.
 */
class LeaveYear
{
    public const SETTING = 'leave_year';

    public const MODES = ['calendar' => 'The calendar year (January to December)', 'school' => 'The school year (from its start date, or its first term, to the day before the next school year)'];

    public static function mode(): string
    {
        $mode = SystemSetting::get(self::SETTING, 'calendar');

        return array_key_exists($mode, self::MODES) ? $mode : 'calendar';
    }

    public static function of(CarbonInterface|string|null $date = null): int
    {
        $date = $date === null ? today() : Carbon::parse($date)->startOfDay();
        if (self::mode() === 'calendar') {
            return $date->year;
        }

        return self::schoolYearOf($date) ?? $date->year;
    }

    /** The school-year key of a date (the year its school year starts in), or null before every school year. */
    public static function schoolYearOf(CarbonInterface $date): ?int
    {
        $start = self::schoolYearStarts()->filter(fn (array $y) => $y['start']->lte($date))->last();

        return $start ? $start['start']->year : null;
    }

    public static function current(): int
    {
        return self::of(today());
    }

    /**
     * The leave year before this one (for carry-over): the calendar year before, or the school
     * year that starts before this one. Null when there is none (the earliest school year).
     */
    public static function previous(int $year): ?int
    {
        if (self::mode() === 'calendar') {
            return $year - 1;
        }
        $earlier = self::schoolYearStarts()->map(fn (array $y) => $y['start']->year)->filter(fn (int $key) => $key < $year);

        return $earlier->isEmpty() ? null : $earlier->max();
    }

    /** "2026" for a calendar year, "2026-2027" for a school year. */
    public static function label(int $year): string
    {
        return self::mode() === 'school' ? $year.'-'.($year + 1) : (string) $year;
    }

    /**
     * The first and last day of a leave year, for the pages. A school year's last day is the day
     * before the next school year starts; for the latest school year it is its own `ends_on`, or
     * null while it is open.
     *
     * @return array{start: ?Carbon, end: ?Carbon}
     */
    public static function range(int $year): array
    {
        if (self::mode() === 'calendar') {
            return ['start' => Carbon::create($year, 1, 1)->startOfDay(), 'end' => Carbon::create($year, 12, 31)->startOfDay()];
        }
        $starts = self::schoolYearStarts()->values();
        $index = $starts->search(fn (array $y) => $y['start']->year === $year);
        if ($index === false) {
            return ['start' => null, 'end' => null];
        }
        $next = $starts->get($index + 1);

        return ['start' => $starts[$index]['start'], 'end' => $next ? $next['start']->copy()->subDay() : $starts[$index]['ends_on']];
    }

    /** "1 June 2026 to 31 May 2027", or "from 1 June 2026" while the year is open. */
    public static function rangeText(int $year): ?string
    {
        ['start' => $start, 'end' => $end] = self::range($year);
        if (! $start) {
            return null;
        }

        return $end ? $start->format('j M Y').' to '.$end->format('j M Y') : 'from '.$start->format('j M Y');
    }

    /** For the leave pages: "2026-2027 (1 June 2026 to 31 May 2027)" in the school leave year, "2026" in the calendar one. */
    public static function describe(int $year): string
    {
        $range = self::mode() === 'school' ? self::rangeText($year) : null;

        return self::label($year).($range ? " ({$range})" : '');
    }

    /**
     * Every school year with a start, oldest first: `starts_on`, or its first term's start.
     *
     * @return Collection<int, array{id: int, label: string, start: Carbon, ends_on: ?Carbon, source: string}>
     */
    public static function schoolYearStarts(): Collection
    {
        $firstTerms = Term::query()->selectRaw('academic_year_id, MIN(start_date) as first_day')->groupBy('academic_year_id')->pluck('first_day', 'academic_year_id');

        return AcademicYear::query()->get(['id', 'year_label', 'starts_on', 'ends_on'])
            ->map(fn (AcademicYear $y) => [
                'id' => $y->id,
                'label' => $y->year_label,
                'start' => $y->starts_on?->copy()->startOfDay() ?? (isset($firstTerms[$y->id]) ? Carbon::parse($firstTerms[$y->id])->startOfDay() : null),
                'ends_on' => $y->ends_on?->copy()->startOfDay(),
                'source' => $y->starts_on ? 'start date' : 'first term',
            ])
            ->filter(fn (array $y) => $y['start'] !== null)
            ->sortBy(fn (array $y) => $y['start']->timestamp)
            ->values();
    }
}
