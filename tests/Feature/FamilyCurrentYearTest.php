<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\AttendanceRecord;
use App\Models\Enrollment;
use App\Models\GradeLevel;
use App\Models\Guardian;
use App\Models\ReportRule;
use App\Models\Section;
use App\Models\StaffProfile;
use App\Models\Student;
use App\Models\Subject;
use App\Models\TeachingAssignment;
use App\Models\Term;
use App\Models\User;
use App\Services\FamilyAttendanceService;
use App\Services\ReportCardActionsService;
use App\Services\ReportCardService;
use App\Services\ResultFreezeService;
use App\Services\SchoolDays;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Feature\Concerns\BuildsResults;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * Advisor review, 4 December 2026, point 1: student and guardian pages use only the current school
 * year's class. The student dashboard showed 96% and 11 absences from last year's Grade 8-A while
 * the Attendance page showed 100% and 0, and the schedule listed both years. Now the dashboard, the
 * Attendance page and the report card give the same figures, with the school's rules (an Excused day
 * is an absence, 3 lates are one). All names are invented.
 */
class FamilyCurrentYearTest extends TestCase
{
    use BuildsResults, RefreshDatabase, SeedsCoreData;

    private Student $student;

    private Section $now;

    private Section $lastYear;

    private User $studentUser;

    private User $guardianUser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->seedYearWithTerms();
        $principal = $this->makeStaff('principal', 'Principal');
        $teacher = $this->makeStaff('teacher', 'Teacher', 'teacher@test.local');

        $this->now = $this->levelSection('Grade 9-A', '9');
        $this->student = $this->pupil('Invented Moe Thu', $this->now);

        // Last year: Grade 8-A, finished, with 11 absences.
        $past = AcademicYear::create(['year_label' => '2025-2026', 'is_active' => false]);
        $pastTerm = Term::create(['academic_year_id' => $past->id, 'name' => 'Term 1', 'sequence' => 1,
            'start_date' => today()->subYear(), 'end_date' => today()->subYear()->addWeeks(9)]);
        $this->lastYear = Section::create(['academic_year_id' => $past->id, 'department_id' => $this->resultsDepartment->id,
            'grade_level_id' => GradeLevel::where('code', '8')->value('id'), 'name' => 'Grade 8-A', 'capacity' => 30]);
        Enrollment::create(['student_id' => $this->student->id, 'section_id' => $this->lastYear->id, 'status' => 'Completed']);
        for ($i = 0; $i < 11; $i++) {
            AttendanceRecord::create(['student_id' => $this->student->id, 'section_id' => $this->lastYear->id, 'term_id' => $pastTerm->id,
                'attendance_date' => $pastTerm->start_date->copy()->addDays($i)->toDateString(), 'status' => 'Absent', 'recorded_by' => $teacher->id]);
        }

        // This year, the first term: 3 present, 3 late (one absence), 1 excused (an absence), 1 absent: 3 days absent of 8.
        $first = ['Present', 'Present', 'Present', 'Tardy', 'Tardy', 'Tardy', 'Excused', 'Absent'];
        foreach ($first as $i => $status) {
            $this->mark($this->terms[0], $i, $status, $teacher->id);
        }
        // The second term so far: 2 present, 1 absent: 1 day absent of 3.
        $this->travelTo($this->terms[1]->start_date->copy()->addWeek());
        foreach (['Present', 'Present', 'Absent'] as $i => $status) {
            $this->mark($this->terms[1], $i, $status, $teacher->id);
        }
        // The first term is locked: the card prints its frozen figure.
        app(ResultFreezeService::class)->lock($this->terms[0], $principal->user);

        // A subject in each year's class: the schedule shows only this year's.
        TeachingAssignment::create(['section_id' => $this->now->id, 'subject_id' => Subject::where('code', 'MATH')->whereNull('department_id')->value('id'), 'teacher_id' => $teacher->id]);
        TeachingAssignment::create(['section_id' => $this->lastYear->id, 'subject_id' => Subject::where('code', 'SCI')->whereNull('department_id')->value('id'), 'teacher_id' => $teacher->id]);

        $this->studentUser = User::create(['name' => 'Invented Moe Thu', 'email' => 'moe@test.local', 'password' => Hash::make('password'), 'status' => 'Active']);
        $this->studentUser->assignRole('student');
        $this->student->update(['user_id' => $this->studentUser->id]);
        $this->guardianUser = User::create(['name' => 'Invented Parent', 'email' => 'parent@test.local', 'password' => Hash::make('password'), 'status' => 'Active']);
        $this->guardianUser->assignRole('guardian');
        Guardian::create(['user_id' => $this->guardianUser->id, 'relationship' => 'Mother', 'phone' => '0912'])->students()->attach($this->student->id, ['is_primary' => true]);
    }

    private function mark(Term $term, int $day, string $status, int $teacherId): void
    {
        AttendanceRecord::create(['student_id' => $this->student->id, 'section_id' => $this->now->id, 'term_id' => $term->id,
            'attendance_date' => $term->start_date->copy()->addDays($day)->toDateString(), 'status' => $status, 'recorded_by' => $teacherId]);
    }

    public function test_dashboard_attendance_page_and_report_card_agree_on_this_year_only(): void
    {
        // The report card: the days absent of each term shown so far.
        $card = app(ReportCardService::class)->build($this->student->fresh(), $this->terms[1]);
        $cardDays = collect($card['columns'])->where('shown', true)->sum('daysAbsent');
        $this->assertSame(4, $cardDays);

        // 11 counted days, 4 absent: 64%.
        foreach ([[$this->studentUser, '/student/dashboard', '/student/attendance'], [$this->guardianUser, '/guardian/dashboard', '/guardian/attendance']] as [$user, $dashboard, $attendance]) {
            $this->actingAs($user)->get($dashboard)->assertOk()
                ->assertSee('64%')->assertDontSee('96%')
                ->assertSee('4 days absent so far, counted as on the report card', false)
                ->assertSee('2026-2027');

            $page = $this->actingAs($user)->get($attendance)->assertOk();
            $page->assertSee('<span data-days-absent>4</span>', false)->assertSee('64%')
                ->assertSee('Grade 9-A')->assertDontSee('Grade 8-A')
                ->assertSee('every 3 late arrivals count as one absence');
            $html = $page->getContent();
            $this->assertMatchesRegularExpression('/Late\s+3\s/', preg_replace('/\s+/', ' ', strip_tags($html)), 'Late tile shows 3');
            $this->assertStringNotContainsString('Tardy', strip_tags($html));
        }
    }

    public function test_staff_pages_say_late_and_the_stored_value_stays_tardy(): void
    {
        // Point 2: labels only; the stored value is still Tardy, so nothing is migrated.
        $this->assertSame(3, AttendanceRecord::where('status', 'Tardy')->count());
        $teacher = StaffProfile::whereHas('user', fn ($q) => $q->where('email', 'teacher@test.local'))->first();
        $this->now->update(['homeroom_teacher_id' => $teacher->id]);
        $registrar = $this->makeStaff('registrar', 'Registrar');

        $visible = fn ($response) => preg_replace('/\s+/', ' ', strip_tags(preg_replace('/<(script|style).*?<\/>/s', '', $response->getContent())));
        $sheet = $this->actingAs($teacher->user)->get('/teacher/attendance?section='.$this->now->id.'&date='.$this->terms[1]->start_date->toDateString())->assertOk();
        $this->assertStringContainsString('Late', $visible($sheet));
        $this->assertStringNotContainsString('Tardy', $visible($sheet));
        $sheet->assertSee('value="Tardy"', false);

        $corrections = $this->actingAs($registrar->user)->get('/registrar/attendance-corrections?from='.$this->terms[0]->start_date->toDateString().'&to='.today()->toDateString())->assertOk();
        $this->assertStringContainsString('Late', $visible($corrections));
        $this->assertStringNotContainsString('Tardy', $visible($corrections));
    }

    public function test_the_schedule_shows_only_this_years_class(): void
    {
        $this->actingAs($this->studentUser)->get('/student/schedule')->assertOk()
            ->assertSee('Grade 9-A')->assertDontSee('Grade 8-A');
    }

    public function test_behaviour_shows_this_year_and_earlier_years_apart(): void
    {
        $this->actingAs($this->studentUser)->get('/student/behavior')->assertOk()
            ->assertSee('Reports, 2026-2027')->assertSee('No behavior reports this school year.');
    }

    // PR C (portal walkthrough, 10 December 2026): term tabs, the 80% rule, the calendar, the filter.

    public function test_term_tabs_add_up_to_the_year_and_match_the_report_card(): void
    {
        $family = app(FamilyAttendanceService::class);
        $card = app(ReportCardService::class);
        $student = $this->student->fresh();

        // Each term's days absent is the report card's figure for that term (the first one frozen).
        foreach ([[0, 3, 8, 63], [1, 1, 3, 67]] as [$i, $days, $counted, $rate]) {
            $term = $this->terms[$i];
            $figures = $family->forStudentTerm($student, $term);
            $this->assertSame($card->termDaysAbsent($student, $this->now, $term), $figures['days_absent']);
            $this->assertSame([$days, $counted, $rate], [$figures['days_absent'], $figures['counted'], $figures['rate']]);
        }
        // The year is the terms added up: 4 of 11, 64%.
        $year = $family->forStudent($student);
        $this->assertSame([4, 11, 64], [$year['days_absent'], $year['counted'], $year['rate']]);

        foreach ([[$this->studentUser, '/student/attendance?term='], [$this->guardianUser, '/guardian/attendance?child='.$this->student->id.'&term=']] as [$user, $url]) {
            $first = $this->actingAs($user)->get($url.$this->terms[0]->id)->assertOk();
            $first->assertSee('<span data-days-absent>3</span>', false)->assertSee('63%')->assertSee('Recorded days, First');
            $this->assertSame(8, substr_count($first->getContent(), 'data-kind="'), 'the first term\'s 8 recorded days only');
            $this->actingAs($user)->get($url.$this->terms[1]->id)->assertOk()
                ->assertSee('<span data-days-absent>1</span>', false)->assertSee('67%');

            // Tabs for the year and the two terms that have started; not the ones still to come.
            $year = $this->actingAs($user)->get($url)->assertOk();
            $tabs = $this->tabs($year->getContent());
            $this->assertSame(['This year', 'First', 'Second'], $tabs);
            // A term that hasn't started, or last year's, shows the year.
            $pastTerm = Term::where('academic_year_id', $this->lastYear->academic_year_id)->value('id');
            foreach ([$this->terms[3]->id, $pastTerm] as $other) {
                $this->actingAs($user)->get($url.$other)->assertOk()->assertSee('<span data-days-absent>4</span>', false)->assertDontSee('Grade 8-A');
            }
        }
    }

    public function test_the_80_percent_status_is_the_vp_and_principal_list(): void
    {
        $family = app(FamilyAttendanceService::class);
        $term = $this->terms[1];
        $listed = collect(app(ReportCardActionsService::class)->belowMinimumAttendance($term))->pluck('student_id');
        $rule = $family->minimumRule($this->student->fresh(), $term);

        // The default basis (whole period): 4 absences so far, well inside the year's allowance, so
        // not listed and the page says 80% can still be reached.
        $this->assertFalse($listed->contains($this->student->id));
        $this->assertFalse($rule['flagged']);
        $this->assertSame([80, 4, '63.6'], [$rule['minimum'], $rule['absences'], $rule['pct']]);
        $this->assertSame(intdiv(app(SchoolDays::class)->inYear($this->year->id) * 20, 100), $rule['allowed']);
        $this->actingAs($this->studentUser)->get('/student/attendance')->assertOk()
            ->assertSee('data-minimum-rule="ok"', false)->assertSee('Can still meet the 80% attendance rule this school year.');

        // On the days so far: 63.6% is below 80%, listed for the VP and the Principal, and the page agrees.
        ReportRule::where('key', 'flag_basis')->update(['value' => 'so_far']);
        $listed = collect(app(ReportCardActionsService::class)->belowMinimumAttendance($term))->pluck('student_id');
        $this->assertTrue($listed->contains($this->student->id));
        $this->assertTrue($family->minimumRule($this->student->fresh(), $term)['flagged']);
        $this->actingAs($this->studentUser)->get('/student/attendance')->assertOk()
            ->assertSee('data-minimum-rule="below"', false)->assertSee('Below the 80% attendance rule so far.');

        // A classmate with every day present: not listed, and the page says so.
        $classmate = $this->pupil('Invented Hla Hla', $this->now);
        foreach ([0, 1, 2] as $day) {
            AttendanceRecord::create(['student_id' => $classmate->id, 'section_id' => $this->now->id, 'term_id' => $term->id,
                'attendance_date' => $term->start_date->copy()->addDays($day)->toDateString(), 'status' => 'Present', 'recorded_by' => StaffProfile::value('id')]);
        }
        $listed = collect(app(ReportCardActionsService::class)->belowMinimumAttendance($term))->pluck('student_id');
        $this->assertFalse($listed->contains($classmate->id));
        $this->assertFalse($family->minimumRule($classmate, $term)['flagged']);
    }

    public function test_calendar_colours_the_recorded_days_and_the_filter_marks_each_row(): void
    {
        $html = $this->actingAs($this->guardianUser)->get('/guardian/attendance?term='.$this->terms[1]->id)->assertOk()
            ->assertSee('data-attendance-calendar', false)->assertSee('data-filter="absent"', false)->assertSee('data-filter="late"', false)
            ->getContent();
        $absent = $this->terms[1]->start_date->copy()->addDays(2)->toDateString();
        $this->assertMatchesRegularExpression('/data-day="'.$absent.'" data-status="Absent"/', $html);
        $this->assertSame(1, substr_count($html, 'data-kind="absent"'));
        $this->assertSame(2, substr_count($html, 'data-kind="present"'));

        // Late days in the first term, under their own filter; the status still stored as Tardy.
        $first = $this->actingAs($this->guardianUser)->get('/guardian/attendance?term='.$this->terms[0]->id)->getContent();
        $this->assertSame(3, substr_count($first, 'data-kind="late"'));
        $this->assertSame(2, substr_count($first, 'data-kind="absent"'), 'excused and absent together');
    }

    /** @return list<string> the tab labels, in order */
    private function tabs(string $html): array
    {
        preg_match('/<nav aria-label="Attendance period".*?<\/nav>/s', $html, $nav);
        preg_match_all('/<a [^>]*>\s*(.*?)\s*<\/a>/s', $nav[0], $m);

        return $m[1];
    }
}
