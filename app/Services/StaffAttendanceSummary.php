<?php

namespace App\Services;

use App\Models\AcademicYear;
use App\Models\StaffAttendance;
use App\Models\StaffProfile;
use App\Support\MonthGrid;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * A staff member's attendance (portal walkthrough PR D, 10 December 2026), for HR (any person)
 * and for the staff member ("My attendance"). The same layout as the student and guardian page:
 * a tab for the school year and one per term that has started, a summary, a month calendar and
 * the recorded days with a filter.
 *
 * The rate is present and late over the days recorded, leave left out (owner, 10 December):
 * (present + late) / (present + late + absent). Late is also shown as its own figure. A day on
 * approved leave is shown but counts neither way.
 */
class StaffAttendanceSummary
{
    public const STATUSES = ['Present', 'Tardy', 'Absent', 'On-Leave'];

    /**
     * @param  Collection<int, StaffAttendance>  $records
     * @return array{present: int, late: int, absent: int, on_leave: int, recorded: int, counted: int, rate: ?int}
     */
    public static function figures(Collection $records): array
    {
        $by = $records->countBy('status');
        $present = (int) ($by['Present'] ?? 0);
        $late = (int) ($by['Tardy'] ?? 0);
        $absent = (int) ($by['Absent'] ?? 0);
        $counted = $present + $late + $absent;

        return [
            'present' => $present, 'late' => $late, 'absent' => $absent, 'on_leave' => (int) ($by['On-Leave'] ?? 0),
            'recorded' => $records->count(), 'counted' => $counted,
            'rate' => $counted > 0 ? (int) round(($present + $late) / $counted * 100) : null,
        ];
    }

    /** The active school year's first and last day: its own dates, or its terms'. */
    public static function yearRange(?AcademicYear $year): ?array
    {
        if (! $year) {
            return null;
        }
        $terms = $year->terms()->orderBy('sequence')->get();
        $from = $year->starts_on ?? $terms->min('start_date');
        $to = $year->ends_on ?? $terms->max('end_date');

        return $from && $to ? [Carbon::parse($from)->startOfDay(), Carbon::parse($to)->startOfDay()] : null;
    }

    /**
     * Everything the page shows for one tab: the school year (null) or a term of it that has
     * started; a term of another year, or one still to come, shows the year.
     */
    public function page(StaffProfile $staff, ?int $termId): array
    {
        $year = AcademicYear::where('is_active', true)->first();
        $terms = $year ? $year->terms()->where('start_date', '<=', today())->orderBy('sequence')->get() : collect();
        $term = $termId ? $terms->firstWhere('id', $termId) : null;
        $range = $term ? [$term->start_date->copy()->startOfDay(), $term->end_date->copy()->startOfDay()] : self::yearRange($year);

        $records = $range
            ? StaffAttendance::where('staff_id', $staff->id)
                ->whereDate('attendance_date', '>=', $range[0])->whereDate('attendance_date', '<=', $range[1])
                ->orderByDesc('attendance_date')->get()
            : collect();

        return [
            'year' => $year, 'terms' => $terms, 'term' => $term, 'range' => $range,
            'figures' => self::figures($records), 'records' => $records,
            'months' => $range ? MonthGrid::build($range[0], $range[1], $records->mapWithKeys(fn (StaffAttendance $r) => [$r->attendance_date->toDateString() => $r->status])->all()) : [],
        ];
    }
}
