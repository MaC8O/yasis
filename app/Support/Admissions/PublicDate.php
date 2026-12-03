<?php

namespace App\Support\Admissions;

use Carbon\CarbonInterface;

/**
 * Dates on the public registration pages, in the page's language: day first and the month as a
 * word ("3 December 2026", "3 ဒီဇင်ဘာ 2026"), in Yangon time. The words come from lang/<locale>/apply.php.
 */
final class PublicDate
{
    public static function date(?CarbonInterface $date): string
    {
        if (! $date) {
            return '';
        }
        $d = $date->copy()->setTimezone(config('app.timezone'));

        return __('apply.formats.date', ['day' => $d->day, 'month' => self::month($d->month), 'year' => $d->year]);
    }

    public static function dateTime(?CarbonInterface $date): string
    {
        if (! $date) {
            return '';
        }
        $d = $date->copy()->setTimezone(config('app.timezone'));
        $time = __('apply.formats.time', ['hour' => $d->format('g'), 'minute' => $d->format('i'), 'ampm' => __('apply.formats.'.($d->hour < 12 ? 'am' : 'pm'))]);

        return __('apply.formats.date_time', ['day' => $d->day, 'month' => self::month($d->month), 'year' => $d->year, 'time' => $time]);
    }

    public static function month(int $month): string
    {
        return __('apply.months')[$month - 1] ?? (string) $month;
    }
}
