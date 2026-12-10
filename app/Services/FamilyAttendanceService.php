<?php

namespace App\Services;

use App\Http\Controllers\Principal\GovernanceController;
use App\Models\AcademicYear;
use App\Models\AttendanceRecord;
use App\Models\ReportRule;
use App\Models\Section;
use App\Models\Student;
use App\Models\Term;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * A student's attendance for the current school year, as the student and guardian pages show it
 * (advisor review, 4 December 2026). Only the active year's classes count, never last year's, and
 * the school's rules apply as on the report card: an Excused day counts as an absence and every
 * three lates are one (AttendanceScoreService). "Days absent" is the report card's own figure for
 * each term so far, added up, so the dashboard, the Attendance page and the report card agree.
 */
class FamilyAttendanceService
{
    public function __construct(private AttendanceScoreService $scores, private ReportCardService $cards) {}

    /**
     * @return array{year: ?AcademicYear, present: int, late: int, absent: int, excused: int, recorded: int, counted: int, days_absent: int, late_absences: int, rate: ?int}
     */
    public function forStudent(Student $student): array
    {
        $year = AcademicYear::where('is_active', true)->first();
        if (! $year) {
            return self::emptyFigures(null);
        }
        $terms = $year->terms()->where('start_date', '<=', today())->orderBy('sequence')->get();

        return self::sum($year, $terms->map(fn (Term $term) => $this->forStudentTerm($student, $term))->all());
    }

    /**
     * One term's figures, worked out as on the report card: the stored figure for a locked term,
     * otherwise the daily records with the school's rules. The year's figures are these added up.
     */
    public function forStudentTerm(Student $student, Term $term): array
    {
        $figures = self::emptyFigures($term->academicYear);
        foreach (Section::whereIn('id', $student->currentSectionIds(activeOnly: false))->get() as $section) {
            $row = $this->scores->forSectionTerm($section, $term)['students'][$student->id] ?? null;
            if (! $row) {
                continue;
            }
            $figures['present'] += $row['present'];
            $figures['late'] += $row['tardy'];
            $figures['absent'] += $row['absent'];
            $figures['excused'] += $row['excused'];
            $figures['counted'] += $row['counted'];
            $figures['late_absences'] += $row['late_absences'];
            // A locked term reads the stored figure; otherwise the row above is used, not worked out again.
            $figures['days_absent'] += $this->cards->termDaysAbsent($student, $section, $term, $row) ?? AttendanceScoreService::daysAbsent($row);
        }

        return self::sum($term->academicYear, [$figures]);
    }

    private static function emptyFigures(?AcademicYear $year): array
    {
        return ['year' => $year, 'present' => 0, 'late' => 0, 'absent' => 0, 'excused' => 0, 'recorded' => 0,
            'counted' => 0, 'days_absent' => 0, 'late_absences' => 0, 'rate' => null];
    }

    /** Terms' figures added up, with the recorded days and the rate. */
    private static function sum(?AcademicYear $year, array $parts): array
    {
        $figures = self::emptyFigures($year);
        foreach ($parts as $part) {
            foreach (['present', 'late', 'absent', 'excused', 'counted', 'days_absent', 'late_absences'] as $k) {
                $figures[$k] += $part[$k];
            }
        }
        $figures['recorded'] = $figures['present'] + $figures['late'] + $figures['absent'] + $figures['excused'];
        if ($figures['counted'] > 0) {
            $figures['rate'] = (int) round(max(0, $figures['counted'] - $figures['days_absent']) / $figures['counted'] * 100);
        }

        return $figures;
    }

    /**
     * The minimum-attendance rule (80% by default) for the student, as the VP and the Principal
     * see it: "flagged" is exactly whether ReportCardActionsService::belowMinimumAttendance() lists
     * the student for $term. Checked over the school year to date (or the term, by the rule);
     * with the whole-period basis, flagged once the minimum can no longer be reached.
     *
     * @return array{minimum: int, yearly: bool, whole_period: bool, flagged: bool, absences: int, allowed: ?int, period_days: ?int, pct: ?string}
     */
    public function minimumRule(Student $student, Term $term): array
    {
        $actions = app(ReportCardActionsService::class);
        $sections = Section::whereIn('id', $student->currentSectionIds(activeOnly: false))->get();
        $minimum = ReportRule::minAttendancePct();
        $yearly = ReportCardActionsService::checksYear();
        $whole = ReportCardActionsService::wholePeriod();
        $flag = collect($sections->isEmpty() ? [] : $actions->belowMinimumAttendance($term, $sections))->firstWhere('student_id', $student->id);

        $absences = 0;
        $counted = 0;
        $attended = 0;
        foreach ($sections as $section) {
            $row = ($yearly ? $this->scores->forSectionYearTo($section, $term) : $this->scores->forSectionTerm($section, $term))['students'][$student->id] ?? null;
            if ($row) {
                $absences += $row['counted'] - $row['attended'];
                $counted += $row['counted'];
                $attended += $row['attended'];
            }
        }
        $periodDays = $whole ? ($yearly ? app(SchoolDays::class)->inYear($term->academic_year_id) : app(SchoolDays::class)->inTerm($term)) : null;

        return [
            'minimum' => $minimum, 'yearly' => $yearly, 'whole_period' => $whole, 'flagged' => $flag !== null,
            'absences' => $absences,
            // The most absences allowed in the whole year (or term) without going below the minimum.
            'allowed' => $periodDays !== null ? intdiv($periodDays * (100 - $minimum), 100) : null,
            'period_days' => $periodDays,
            'pct' => $counted > 0 ? (string) round($attended / $counted * 100, 1) : null,
        ];
    }

    /**
     * Everything the Attendance page shows for one tab: the whole year (null) or a term that has
     * started. The figures, the minimum rule, the month calendars and the recorded days.
     */
    public function page(Student $student, ?int $termId): array
    {
        $year = AcademicYear::where('is_active', true)->first();
        $terms = $year ? $year->terms()->where('start_date', '<=', today())->orderBy('sequence')->get() : collect();
        $term = $termId ? $terms->firstWhere('id', $termId) : null;
        $allTerms = $year ? $year->terms()->orderBy('sequence')->get() : collect();

        $figures = $term ? $this->forStudentTerm($student, $term) : $this->forStudent($student);
        $ruleTerm = $term ?? GovernanceController::currentTermFor();
        $rule = $ruleTerm && $year && $ruleTerm->academic_year_id === $year->id ? $this->minimumRule($student, $ruleTerm) : null;

        $records = $this->records($student);
        if ($term) {
            $records = $records->filter(fn ($r) => $r->attendance_date->between($term->start_date, $term->end_date))->values();
        }
        $from = $term?->start_date ?? $allTerms->min('start_date');
        $to = $term?->end_date ?? $allTerms->max('end_date');

        return [
            'year' => $year, 'terms' => $terms, 'term' => $term, 'figures' => $figures, 'rule' => $rule, 'records' => $records,
            'months' => $from && $to ? $this->months(Carbon::parse($from), Carbon::parse($to), $records) : [],
        ];
    }

    /**
     * Month grids from $from to $to (weeks starting Monday): each day with its status (the
     * student's record), whether the school meets that day, and whether it is outside the period.
     *
     * @return list<array{key: string, label: string, weeks: list<list<?array{date: string, day: int, status: ?string, school_day: bool, in_period: bool, today: bool}>>}>
     */
    public function months(Carbon $from, Carbon $to, Collection $records): array
    {
        $byDate = [];
        foreach ($records as $r) {
            // One status a day; with two classes the less good one shows (Absent, Excused, Late, Present).
            $date = $r->attendance_date->toDateString();
            $rank = ['Absent' => 4, 'Excused' => 3, 'Tardy' => 2, 'Present' => 1];
            if (! isset($byDate[$date]) || ($rank[$r->status] ?? 0) > ($rank[$byDate[$date]] ?? 0)) {
                $byDate[$date] = $r->status;
            }
        }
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

    /** This year's daily records, newest first. */
    public function records(Student $student, ?int $limit = null): Collection
    {
        $yearId = AcademicYear::where('is_active', true)->value('id');
        if (! $yearId) {
            return collect();
        }

        return AttendanceRecord::where('student_id', $student->id)
            ->whereHas('section', fn ($q) => $q->where('academic_year_id', $yearId))
            ->with('section')->orderByDesc('attendance_date')
            ->when($limit, fn ($q) => $q->take($limit))->get();
    }

    /** The donut chart's segments, with Late (stored as Tardy) as the label. */
    public static function segments(array $f): array
    {
        return [
            ['label' => 'Present', 'value' => $f['present'], 'color' => '#2E8B57'],
            ['label' => 'Late', 'value' => $f['late'], 'color' => '#A8841B'],
            ['label' => 'Excused', 'value' => $f['excused'], 'color' => '#2E5AAC'],
            ['label' => 'Absent', 'value' => $f['absent'], 'color' => '#B0392B'],
        ];
    }
}
