<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\Enrollment;
use App\Models\ReportRule;
use App\Models\Section;
use App\Models\StaffProfile;
use App\Models\Term;
use App\Services\AttendanceScoreService;
use App\Services\AuditService;
use App\Services\ReportCardActionsService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuildsResults;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * The attendance figures are worked out in one pass over a class's records (load test, 10 December:
 * filtering the whole list again for each student took about 340 ms per class and term). The one-pass
 * calculation must give exactly what the previous one gave, kept below as PreviousAttendanceScores:
 * per term and year to date, under each rule setting, and in the flags built on them. Invented names only.
 */
class AttendanceOnePassTest extends TestCase
{
    use BuildsResults, RefreshDatabase, SeedsCoreData;

    private StaffProfile $homeroom;

    private Section $section;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->seedYearWithTerms();
        $this->homeroom = $this->makeStaff('teacher', 'Teacher', 'homeroom@test.local');
        $this->section = $this->levelSection('Grade 6-A', '6');
        $other = $this->levelSection('Grade 6-B', '6');

        // Six pupils with mixed Present, Late, Absent and Excused days and some days not recorded; one
        // mostly absent; one withdrawn who still has records; one with no records at all; and records
        // in another class that must not count.
        $pupils = [];
        foreach (range(1, 6) as $k) {
            $pupils[$k] = $this->pupil("Invented Pupil {$k}", $this->section);
        }
        $withdrawn = $this->pupil('Invented Withdrawn', $this->section, 'Withdrawn');
        $this->pupil('Invented Unrecorded', $this->section);
        $elsewhere = $this->pupil('Invented Elsewhere', $other);

        foreach ([0, 1] as $t) {
            foreach (range(0, 19) as $i) {
                $date = $this->terms[$t]->start_date->copy()->addDays($i)->toDateString();
                foreach ($pupils + [7 => $withdrawn] as $k => $pupil) {
                    if (($i + $k) % 9 === 0 || ($k === 7 && $i > 10)) {
                        continue; // not recorded that day
                    }
                    $this->record($pupil->id, $this->section->id, $t, $date, $k === 6 && $i % 4 !== 0 ? 'Absent' : $this->dayStatus($k, $i + 20 * $t));
                }
                $this->record($elsewhere->id, $other->id, $t, $date, 'Absent');
            }
        }
    }

    private function dayStatus(int $k, int $i): string
    {
        $v = ($k * 7 + $i * 3) % 11;

        return match (true) {
            $v <= 4 => 'Present',
            $v <= 7 => 'Tardy',
            $v <= 9 => 'Absent',
            default => 'Excused',
        };
    }

    private function record(int $studentId, int $sectionId, int $t, string $date, string $status): void
    {
        AttendanceRecord::create(['student_id' => $studentId, 'section_id' => $sectionId, 'term_id' => $this->terms[$t]->id,
            'attendance_date' => $date, 'status' => $status, 'recorded_by' => $this->homeroom->id]);
    }

    private function rule(string $key, string $value): void
    {
        ReportRule::updateOrCreate(['key' => $key], ['value' => $value]);
    }

    /** Every combination of the school's rules, as stored and as a freeze passes them in. */
    private function ruleSettings(): array
    {
        return [
            'defaults' => [[], null],
            'excused left out' => [['excused_absences' => 'leave_out'], null],
            'lates never count' => [['lates_per_absence' => '0'], null],
            'five lates to an absence' => [['lates_per_absence' => '5'], null],
            'one late to an absence, excused left out' => [['lates_per_absence' => '1', 'excused_absences' => 'leave_out'], null],
            'frozen rules: excused not in days absent' => [[], ['excused' => 'count_as_absent', 'lates_per_absence' => 3, 'excused_in_days_absent' => false]],
            'frozen rules: only the late rule given' => [['excused_absences' => 'leave_out'], ['lates_per_absence' => 2]],
        ];
    }

    public function test_the_one_pass_figures_equal_the_previous_calculation_under_every_rule_setting(): void
    {
        $now = app(AttendanceScoreService::class);
        $previous = new PreviousAttendanceScores;
        $checked = 0;
        foreach ($this->ruleSettings() as $label => [$stored, $passed]) {
            $this->rule('excused_absences', 'count_as_absent');
            $this->rule('lates_per_absence', '3');
            foreach ($stored as $key => $value) {
                $this->rule($key, $value);
            }
            foreach ([0, 1, 2] as $t) {
                $term = $this->terms[$t];
                $this->assertSame($previous->forSectionTerm($this->section, $term, $passed), $now->forSectionTerm($this->section, $term, $passed), "{$label}, term ".($t + 1));
                $this->assertSame($previous->forSectionYearTo($this->section, $term, $passed), $now->forSectionYearTo($this->section, $term, $passed), "{$label}, year to term ".($t + 1));
                $checked += 2;
            }
        }
        $this->assertSame(42, $checked);

        // The fixture covers what it should: late absences, excused days, missing days, the withdrawn pupil.
        $year = $now->forSectionYearTo($this->section, $this->terms[1]);
        $this->assertGreaterThan(0, array_sum(array_column($year['students'], 'late_absences')));
        $this->assertGreaterThan(0, array_sum(array_column($year['students'], 'excused')));
        $this->assertGreaterThan(0, array_sum(array_column($year['students'], 'missing')));
        $this->assertCount(8, $year['students']); // six pupils, the withdrawn one (records) and the unrecorded one
    }

    public function test_the_attendance_flags_are_the_same_with_the_one_pass_figures(): void
    {
        $audit = app(AuditService::class);
        $now = new ReportCardActionsService($audit, app(AttendanceScoreService::class));
        $previous = new ReportCardActionsService($audit, new PreviousAttendanceScores);
        $sections = collect([$this->section]);
        $flagged = 0;
        foreach (['whole_period', 'so_far'] as $basis) {
            foreach (['year', 'term'] as $period) {
                foreach (['3', '0'] as $lates) {
                    $this->rule('flag_basis', $basis);
                    $this->rule('attendance_check_period', $period);
                    $this->rule('lates_per_absence', $lates);
                    foreach ([0, 1] as $t) {
                        $below = $now->belowMinimumAttendance($this->terms[$t], $sections);
                        $above = $now->aboveSubjectAbsence($this->terms[$t], $sections);
                        $this->assertSame($previous->belowMinimumAttendance($this->terms[$t], $sections), $below, "{$basis}, {$period}, {$lates} lates, term ".($t + 1));
                        $this->assertSame($previous->aboveSubjectAbsence($this->terms[$t], $sections), $above, "{$basis}, {$period}, {$lates} lates, term ".($t + 1));
                        $flagged += count($below) + count($above);
                    }
                }
            }
        }
        $this->assertGreaterThan(0, $flagged, 'the fixture should flag someone, or the comparison proves little');
    }
}

/** The calculation before the one-pass change, kept unchanged as the reference for the test above. */
class PreviousAttendanceScores extends AttendanceScoreService
{
    public function forSectionTerm(Section $section, Term $term, ?array $rules = null, ?\App\Support\TimeAway $away = null): array
    {
        return $this->previous($section, [$term->id], $rules);
    }

    public function forSectionYearTo(Section $section, Term $term, ?array $rules = null): array
    {
        $termIds = Term::where('academic_year_id', $term->academic_year_id)->where('sequence', '<=', $term->sequence)->pluck('id')->all();

        return $this->previous($section, $termIds, $rules);
    }

    private function previous(Section $section, array $termIds, ?array $rules): array
    {
        $rules = ($rules ?? []) + self::rules();
        $countExcused = $rules['excused'] === 'count_as_absent';
        $per = (int) $rules['lates_per_absence'];

        $records = AttendanceRecord::where('section_id', $section->id)->whereIn('term_id', $termIds)
            ->get(['student_id', 'attendance_date', 'status']);
        $date = fn ($r) => substr((string) $r->getRawOriginal('attendance_date'), 0, 10);
        $schoolDays = $records->map($date)->unique()->count();

        $roster = Enrollment::where('section_id', $section->id)->where('status', '!=', 'Withdrawn')->pluck('student_id')
            ->merge($records->pluck('student_id'))->unique();

        $students = [];
        foreach ($roster as $studentId) {
            $own = $records->where('student_id', $studentId);
            $counts = ['present' => 0, 'tardy' => 0, 'absent' => 0, 'excused' => 0];
            foreach ($own as $record) {
                $counts[strtolower($record->status)]++;
            }
            $lateAbsences = $per > 0 ? intdiv($counts['tardy'], $per) : 0;
            $excusedAbsent = $countExcused ? $counts['excused'] : 0;
            $attended = $counts['present'] + $counts['tardy'] - $lateAbsences;
            $counted = $counts['present'] + $counts['tardy'] + $counts['absent'] + $excusedAbsent;
            $students[$studentId] = $counts + [
                'late_absences' => $lateAbsences,
                'counted' => $counted,
                'attended' => $attended,
                'days_absent' => $counts['absent'] + $lateAbsences + (($rules['excused_in_days_absent'] ?? $countExcused) ? $counts['excused'] : 0),
                'pct' => $counted > 0 ? (string) BigDecimal::of($attended)->multipliedBy(100)->dividedBy($counted, 10, RoundingMode::HALF_UP) : null,
                'missing' => max(0, $schoolDays - $own->map($date)->unique()->count()),
            ];
        }

        return ['school_days' => $schoolDays, 'rules' => $rules, 'students' => $students];
    }
}
