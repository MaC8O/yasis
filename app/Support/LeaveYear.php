<?php

namespace App\Support;

use App\Models\SystemSetting;
use App\Models\Term;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Phase 10c: which leave year a date belongs to, stored as a number in leave_balances.year.
 *
 * - `calendar` (the default, as before 10c): the date's calendar year.
 * - `school`: the school year whose first term starts on or before the date, until the next school
 *   year's first term starts; stored as the calendar year that school year starts in. A date before
 *   any school year falls back to its calendar year.
 *
 * The setting `leave_year` waits on the school (L18). A leave request counts in the leave year of
 * its start date, even when it crosses into the next year (owner, 2026-12-03).
 */
class LeaveYear
{
    public const SETTING = 'leave_year';

    public const MODES = ['calendar' => 'The calendar year (January to December)', 'school' => 'The school year (from the first day of its first term)'];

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

        // The first day of each school year: its first term's start.
        $start = Term::query()->selectRaw('MIN(start_date) as first_day')->groupBy('academic_year_id')
            ->havingRaw('MIN(start_date) <= ?', [$date->toDateString()])->orderByDesc('first_day')->value('first_day');

        return $start ? Carbon::parse($start)->year : $date->year;
    }

    public static function current(): int
    {
        return self::of(today());
    }

    /** "2026" for a calendar year, "2026-2027" for a school year. */
    public static function label(int $year): string
    {
        return self::mode() === 'school' ? $year.'-'.($year + 1) : (string) $year;
    }
}
