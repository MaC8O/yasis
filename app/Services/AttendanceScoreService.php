<?php

namespace App\Services;

use App\Models\AttendanceRecord;
use App\Models\Enrollment;
use App\Models\ReportRule;
use App\Models\Section;
use App\Models\Term;
use App\Support\TimeAway;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Attendance worked out from the section's daily records (sdp_doc/YASIS_Academic_and_Fee_Rules.md
 * §4.1 and §8), with the school's rules (Q8, Q16) as report rules the Admin edits:
 * - Present and Tardy count as attended; Absent counts against.
 * - `excused_absences`: an Excused day counts as an absence (the default, FQ1) or is left out of
 *   both the attended and the counted days. The one rule covers the 10% mark, Days absent and the
 *   80% check, so they can't disagree.
 * - `lates_per_absence`: every N late arrivals (default 3) count as one absent day: only whole
 *   multiples, so 5 lates are one absence. 0 turns it off. Lates are converted per term for the
 *   term's figures, and on the year's total for the year's 80% check.
 * - Only the days on which the student has their own record count (owner's decision, phase 5); a
 *   section school day with no record for the student is reported so the teacher can fill it.
 * - A student who left counts up to and including their last school day (TimeAway): records after it
 *   stay in the database but count nowhere, and the days after it aren't missing.
 *
 * Per-subject attendance comes from the section's daily attendance (`subject_attendance_source` =
 * daily, FQ2), so a student's subject absence is the same in every subject.
 *
 * A freeze stores the rules it used (`result_freezes.attendance_rules`); pass them as $rules to
 * work a frozen term out the same way.
 */
class AttendanceScoreService
{
    private const SCALE = 10;

    /**
     * Counts loaded for many classes at once (preload()), used by the per-class calls until
     * forgetPreloaded(): term ids key => section id => ['rows' => counts, 'enrolled' => student ids, 'away' => TimeAway].
     *
     * @var array<string, array<int, array{rows: \Illuminate\Support\Collection, enrolled: \Illuminate\Support\Collection, away: TimeAway}>>
     */
    private array $preloaded = [];

    /**
     * The rules in force now.
     *
     * @return array{excused: string, lates_per_absence: int, excused_in_days_absent: bool}
     */
    public static function rules(): array
    {
        $excused = ReportRule::value('excused_absences', 'count_as_absent');

        return [
            'excused' => $excused,
            'lates_per_absence' => max(0, (int) ReportRule::value('lates_per_absence', '3')),
            'excused_in_days_absent' => $excused === 'count_as_absent',
        ];
    }

    /**
     * @return array{school_days: int, rules: array, students: array<int, array{present: int, tardy: int, absent: int, excused: int, late_absences: int, counted: int, attended: int, days_absent: int, pct: ?string, missing: int}>}
     */
    public function forSectionTerm(Section $section, Term $term, ?array $rules = null, ?TimeAway $away = null): array
    {
        return $this->forSectionTerms($section, [$term->id], $rules, $away);
    }

    /**
     * The school year to date up to and including $term, with lates converted on the year's total:
     * for the year's 80% check (Q16).
     */
    public function forSectionYearTo(Section $section, Term $term, ?array $rules = null): array
    {
        return $this->forSectionTerms($section, self::yearToDateTermIds($term), $rules);
    }

    /** The term ids up to and including $term in its school year: the year-to-date period. */
    public static function yearToDateTermIds(Term $term): array
    {
        return Term::where('academic_year_id', $term->academic_year_id)->where('sequence', '<=', $term->sequence)->pluck('id')->all();
    }

    /**
     * Count the attendance of many classes in one query, for the per-class calls that follow (the
     * Principal's and VP's flag counts ask for every class: 80 queries took about 1.5 s on 1,100
     * students, load test 10 December). The figures are the same; only the reading is shared.
     * Call forgetPreloaded() when done, so nothing is kept past the work that needed it.
     *
     * @param  \Illuminate\Support\Collection<int, Section>  $sections
     * @param  list<int>  $termIds
     */
    public function preload(\Illuminate\Support\Collection $sections, array $termIds): void
    {
        $sectionIds = $sections->pluck('id')->all();
        $away = TimeAway::forSections($sectionIds);
        $rows = $away->exclude(AttendanceRecord::whereIn('section_id', $sectionIds)->whereIn('term_id', $termIds)->toBase(), 'attendance_date')
            ->select('section_id', 'student_id')
            ->selectRaw(self::COUNTS)
            ->groupByRaw('section_id, student_id WITH ROLLUP')->get()
            ->whereNotNull('section_id')->groupBy('section_id');
        $enrolled = Enrollment::whereIn('section_id', $sectionIds)->where('status', '!=', 'Withdrawn')->orderBy('id')
            ->toBase()->get(['section_id', 'student_id'])->groupBy('section_id');

        foreach ($sectionIds as $id) {
            $this->preloaded[self::termKey($termIds)][$id] = [
                'rows' => $rows->get($id, collect())->values(),
                'enrolled' => $enrolled->get($id, collect())->pluck('student_id')->values(),
                'away' => $away,
            ];
        }
    }

    public function forgetPreloaded(): void
    {
        $this->preloaded = [];
    }

    private static function termKey(array $termIds): string
    {
        sort($termIds);

        return implode(',', $termIds);
    }

    /** Each student's days by status and the dates they have a record on (see forSectionTerms). */
    private const COUNTS = "SUM(status = 'Present') AS present, SUM(status = 'Tardy') AS tardy, SUM(status = 'Absent') AS absent, SUM(status = 'Excused') AS excused, COUNT(DISTINCT attendance_date) AS days";

    /** @param  list<int>  $termIds */
    private function forSectionTerms(Section $section, array $termIds, ?array $rules, ?TimeAway $away = null): array
    {
        $rules = ($rules ?? []) + self::rules();
        $countExcused = $rules['excused'] === 'count_as_absent';
        $per = (int) $rules['lates_per_absence'];

        // The database counts each student's days by status, and the dates they have a record on;
        // only those counts come back. Sending every record to PHP made the Principal's and VP's
        // flag counts (80 class calculations) take about 2 s on 1,100 students (load test, 10 December).
        // One query: WITH ROLLUP adds a total row (student_id NULL) whose distinct dates are the
        // class's school days.
        $preloaded = $away ? null : $this->preloaded[self::termKey($termIds)][$section->id] ?? null;
        $away ??= $preloaded['away'] ?? TimeAway::forSections([$section->id]);
        $rows = $preloaded['rows'] ?? $away->exclude(AttendanceRecord::where('section_id', $section->id)->whereIn('term_id', $termIds)->toBase(), 'attendance_date')
            ->select('student_id')
            ->selectRaw(self::COUNTS)
            ->groupByRaw('student_id WITH ROLLUP')->get();
        $schoolDays = (int) ($rows->firstWhere('student_id', null)->days ?? 0);
        $byStudent = $rows->whereNotNull('student_id')->keyBy('student_id')->sortKeys();

        // The class list first, then anyone else with a record here (a pupil who has left), by id.
        $roster = ($preloaded['enrolled'] ?? Enrollment::where('section_id', $section->id)->where('status', '!=', 'Withdrawn')->pluck('student_id'))
            ->merge($byStudent->keys())->unique();
        // Only for a student with time away: the class's school days they were at school for.
        $dates = $roster->intersect($away->studentIds())->isEmpty() ? collect()
            : AttendanceRecord::where('section_id', $section->id)->whereIn('term_id', $termIds)->toBase()->distinct()->pluck('attendance_date');
        $leavers = array_flip($away->studentIds());

        $students = [];
        foreach ($roster as $studentId) {
            $own = $byStudent->get($studentId);
            $counts = ['present' => (int) ($own->present ?? 0), 'tardy' => (int) ($own->tardy ?? 0), 'absent' => (int) ($own->absent ?? 0), 'excused' => (int) ($own->excused ?? 0)];
            $lateAbsences = $per > 0 ? intdiv($counts['tardy'], $per) : 0;
            $excusedAbsent = $countExcused ? $counts['excused'] : 0;
            $attended = $counts['present'] + $counts['tardy'] - $lateAbsences;
            $counted = $counts['present'] + $counts['tardy'] + $counts['absent'] + $excusedAbsent;
            $students[$studentId] = $counts + [
                'late_absences' => $lateAbsences,
                'counted' => $counted,
                'attended' => $attended,
                'days_absent' => $counts['absent'] + $lateAbsences + (($rules['excused_in_days_absent'] ?? $countExcused) ? $counts['excused'] : 0),
                'pct' => $counted > 0 ? (string) BigDecimal::of($attended)->multipliedBy(100)->dividedBy($counted, self::SCALE, RoundingMode::HALF_UP) : null,
                'missing' => max(0, (isset($leavers[$studentId]) ? $away->present((int) $studentId, $dates)->count() : $schoolDays) - (int) ($own->days ?? 0)),
            ];
        }

        return ['school_days' => $schoolDays, 'rules' => $rules, 'students' => $students];
    }

    /**
     * A pooled share of days attended (a day's school-wide figure, a class over two weeks), in %:
     * Present and Late attended; an Excused day an absence or left out by the school's rule. The
     * 3-lates rule works per student over a term, so it can't apply to a pooled share.
     */
    public static function pooledShare(\Illuminate\Support\Collection $records, int $precision = 1): ?float
    {
        return self::pooledShareOfCounts($records->countBy('status')->all(), $precision);
    }

    /**
     * The same share from counts already made by the database.
     *
     * @param  array<string, int>  $byStatus  status => number of records
     */
    public static function pooledShareOfCounts(array $byStatus, int $precision = 1): ?float
    {
        $attended = (int) ($byStatus['Present'] ?? 0) + (int) ($byStatus['Tardy'] ?? 0);
        $counted = $attended + (int) ($byStatus['Absent'] ?? 0) + (self::rules()['excused'] === 'count_as_absent' ? (int) ($byStatus['Excused'] ?? 0) : 0);

        return $counted > 0 ? round($attended / $counted * 100, $precision) : null;
    }

    /** "Days absent" on the report card (§7.1): absent days, Excused days by the rule, and absences from late arrivals. */
    public static function daysAbsent(?array $row): int
    {
        return $row ? (int) $row['days_absent'] : 0;
    }

    /** "17 of 20 days · 4 late = 1 absence · 2 excused counted as absent", or a note that nothing is recorded. */
    public static function describe(?array $row, ?array $rules = null): string
    {
        $rules ??= self::rules();
        if (! $row || $row['counted'] === 0) {
            return $row && $row['excused'] > 0 ? "No counted days ({$row['excused']} excused)" : 'No attendance recorded';
        }

        $parts = ["{$row['attended']} of {$row['counted']} days"];
        if ($row['late_absences'] > 0) {
            $parts[] = "{$row['tardy']} late = {$row['late_absences']} ".($row['late_absences'] === 1 ? 'absence' : 'absences');
        }
        if ($row['excused'] > 0) {
            $parts[] = $row['excused'].' excused '.($rules['excused'] === 'count_as_absent' ? 'counted as absent' : 'not counted');
        }

        return implode(' · ', $parts);
    }
}
