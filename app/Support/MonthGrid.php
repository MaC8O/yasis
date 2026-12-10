<?php

namespace App\Support;

use App\Services\SchoolDays;
use Illuminate\Support\Carbon;

/**
 * Month grids for the attendance calendars (PR C students and guardians, PR D staff): weeks from
 * Monday, each day with its status, whether the school meets that day, and whether it is inside
 * the period. Shown by the attendance-calendar component.
 */
final class MonthGrid
{
    /**
     * @param  array<string, string>  $byDate  Y-m-d => stored status
     * @return list<array{key: string, label: string, weeks: list<list<?array{date: string, day: int, status: ?string, school_day: bool, in_period: bool, today: bool}>>}>
     */
    public static function build(Carbon $from, Carbon $to, array $byDate): array
    {
        $schoolDays = array_flip(app(SchoolDays::class)->between($from, $to));
        $months = [];
        for ($m = $from->copy()->startOfMonth(); $m->lte($to); $m->addMonth()) {
            $weeks = [];
            $week = array_fill(0, $m->dayOfWeekIso - 1, null);
            for ($d = $m->copy(); $d->month === $m->month; $d->addDay()) {
                $date = $d->toDateString();
                $week[] = ['date' => $date, 'day' => $d->day, 'status' => $byDate[$date] ?? null,
                    'school_day' => isset($schoolDays[$date]), 'in_period' => $d->between($from, $to), 'today' => $d->isToday()];
                if (count($week) === 7) {
                    $weeks[] = $week;
                    $week = [];
                }
            }
            if ($week !== []) {
                $weeks[] = array_pad($week, 7, null);
            }
            $months[] = ['key' => $m->format('Y-m'), 'label' => $m->format('F Y'), 'weeks' => $weeks];
        }

        return $months;
    }
}
