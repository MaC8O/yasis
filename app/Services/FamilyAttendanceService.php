<?php

namespace App\Services;

use App\Models\AcademicYear;
use App\Models\AttendanceRecord;
use App\Models\Section;
use App\Models\Student;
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
        $figures = ['year' => $year, 'present' => 0, 'late' => 0, 'absent' => 0, 'excused' => 0, 'recorded' => 0,
            'counted' => 0, 'days_absent' => 0, 'late_absences' => 0, 'rate' => null];
        if (! $year) {
            return $figures;
        }

        $terms = $year->terms()->where('start_date', '<=', today())->orderBy('sequence')->get();
        foreach (Section::whereIn('id', $student->currentSectionIds(activeOnly: false))->get() as $section) {
            foreach ($terms as $term) {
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
        }
        $figures['recorded'] = $figures['present'] + $figures['late'] + $figures['absent'] + $figures['excused'];
        if ($figures['counted'] > 0) {
            $figures['rate'] = (int) round(max(0, $figures['counted'] - $figures['days_absent']) / $figures['counted'] * 100);
        }

        return $figures;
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
