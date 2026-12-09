<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Assessment;
use App\Models\AssessmentCategory;
use App\Models\AttendanceRecord;
use App\Models\AuditLog;
use App\Models\Enrollment;
use App\Models\GradeLevel;
use App\Models\Section;
use App\Models\StaffProfile;
use App\Models\Student;
use App\Models\Subject;
use App\Models\SubjectStatus;
use App\Models\Term;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * C6 class placement: moves between classes of the same grade and year, only while the student has
 * no attendance, marks (or results) or SUPW in their class that year; all or nothing; roster
 * queries unchanged (the enrolment row changes class). All names are invented.
 */
class ClassPlacementTest extends TestCase
{
    use RefreshDatabase;
    use SeedsCoreData;

    private StaffProfile $registrar;

    private Term $term;

    private GradeLevel $nine;

    private Section $nineA;

    private Section $nineB;

    private Section $tenA;

    private int $departmentId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->departmentId = $this->seedDepartment()->id;
        $this->term = $this->seedAcademicCalendar();
        $this->registrar = $this->makeStaff('registrar', 'Registrar');
        $this->nine = GradeLevel::where('code', '9')->sole();
        $ten = GradeLevel::where('code', '10')->sole();
        $this->nineA = $this->section('Grade 9-A', $this->nine, 'A');
        $this->nineB = $this->section('Grade 9-B', $this->nine, 'B');
        $this->tenA = $this->section('Grade 10-A', $ten, 'A');
    }

    private function section(string $name, GradeLevel $level, string $letter, int $capacity = 35, ?int $yearId = null): Section
    {
        return Section::create(['academic_year_id' => $yearId ?? $this->term->academic_year_id, 'department_id' => $this->departmentId,
            'grade_level_id' => $level->id, 'letter' => $letter, 'name' => $name, 'capacity' => $capacity]);
    }

    private function student(string $name, Section $in, string $status = 'Active'): Student
    {
        $student = Student::create(['student_id_number' => 'A'.fake()->unique()->numberBetween(100, 999), 'name' => $name,
            'date_of_birth' => now()->subYears(14), 'gender' => 'F', 'department_id' => $this->departmentId,
            'enrollment_status' => 'Enrolled', 'admission_date' => now()->subYear()]);
        Enrollment::create(['student_id' => $student->id, 'section_id' => $in->id, 'status' => $status]);

        return $student;
    }

    private function move(array $students, Section $to)
    {
        return $this->actingAs($this->registrar->user)->from('/registrar/placement')->post('/registrar/placement/move', [
            'student_ids' => array_map(fn ($s) => $s->id, $students),
            'target_section_id' => $to->id,
        ]);
    }

    private function sectionOf(Student $student): int
    {
        return Enrollment::where('student_id', $student->id)->where('status', 'Active')->sole()->section_id;
    }

    private function subject(): Subject
    {
        return Subject::create(['code' => 'MATH'.fake()->unique()->numberBetween(1, 999), 'name' => 'Mathematics']);
    }

    private function giveAttendance(Student $student, Section $section): void
    {
        AttendanceRecord::create(['student_id' => $student->id, 'section_id' => $section->id, 'term_id' => $this->term->id,
            'attendance_date' => today(), 'status' => 'Present', 'recorded_by' => $this->registrar->id]);
    }

    private function giveMark(Student $student, Section $section): void
    {
        $category = AssessmentCategory::create(['section_id' => $section->id, 'subject_id' => $this->subject()->id, 'term_id' => $this->term->id, 'name' => 'Quiz', 'weight_pct' => 100]);
        $assessment = Assessment::create(['category_id' => $category->id, 'name' => 'Quiz 1', 'max_score' => 10]);
        DB::table('grades')->insert(['assessment_id' => $assessment->id, 'student_id' => $student->id, 'score' => 8, 'entered_by' => $this->registrar->id, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function giveSupw(Student $student, Section $section): void
    {
        SubjectStatus::create(['student_id' => $student->id, 'section_id' => $section->id, 'subject_id' => $this->subject()->id, 'term_id' => $this->term->id, 'status' => 'Pass']);
    }

    // ── Moves ───────────────────────────────────────────────────────────────────────────────

    public function test_students_without_records_move_to_another_class_of_the_grade(): void
    {
        $a = $this->student('Ma Invented One', $this->nineA);
        $b = $this->student('Ma Invented Two', $this->nineA);
        $enrollmentId = Enrollment::where('student_id', $a->id)->value('id');

        $this->move([$a, $b], $this->nineB)->assertSessionHasNoErrors()->assertSessionHas('status', '2 student(s) moved to Grade 9-B.');

        $this->assertSame($this->nineB->id, $this->sectionOf($a));
        $this->assertSame($this->nineB->id, $this->sectionOf($b));
        // The same enrolment row changed class: one Active enrolment, nothing new, nothing left behind.
        $this->assertSame($enrollmentId, Enrollment::where('student_id', $a->id)->sole()->id);
        $this->assertSame(0, Enrollment::where('section_id', $this->nineA->id)->count());
        $entry = AuditLog::where('action', 'Moved student to another class')->where('entity_id', $enrollmentId)->sole();
        $this->assertSame(['student_id' => $a->id, 'from' => 'Grade 9-A', 'to' => 'Grade 9-B'], $entry->details);
        $this->assertSame($this->registrar->user->id, $entry->user_id);
    }

    public function test_roster_queries_see_the_student_in_the_new_class(): void
    {
        $a = $this->student('Ma Invented Roster', $this->nineA);
        $this->move([$a], $this->nineB)->assertSessionHasNoErrors();

        // The same queries the registers, gradebooks and results use (section_id + status).
        $this->assertSame([$a->id], Enrollment::where('section_id', $this->nineB->id)->where('status', 'Active')->pluck('student_id')->all());
        $this->assertSame([], Enrollment::where('section_id', $this->nineA->id)->where('status', '!=', 'Withdrawn')->pluck('student_id')->all());
    }

    public function test_a_move_with_attendance_marks_or_supw_is_refused_naming_the_reason(): void
    {
        $withAttendance = $this->student('Ma Invented Present', $this->nineA);
        $withMarks = $this->student('Ma Invented Marked', $this->nineA);
        $withSupw = $this->student('Ma Invented Supw', $this->nineA);
        $withAll = $this->student('Ma Invented Everything', $this->nineA);
        $this->giveAttendance($withAttendance, $this->nineA);
        $this->giveMark($withMarks, $this->nineA);
        $this->giveSupw($withSupw, $this->nineA);
        $this->giveAttendance($withAll, $this->nineA);
        $this->giveMark($withAll, $this->nineA);
        $this->giveSupw($withAll, $this->nineA);

        $cases = [
            [$withAttendance, 'Ma Invented Present has attendance in Grade 9-A this year'],
            [$withMarks, 'Ma Invented Marked has marks in Grade 9-A this year'],
            [$withSupw, 'Ma Invented Supw has SUPW status in Grade 9-A this year'],
            [$withAll, 'Ma Invented Everything has attendance, marks and SUPW status in Grade 9-A this year'],
        ];
        foreach ($cases as [$student, $message]) {
            $this->move([$student], $this->nineB)->assertSessionHasErrors('student_ids');
            $this->assertStringContainsString($message, implode(' ', session('errors')->get('student_ids')));
            $this->assertSame($this->nineA->id, $this->sectionOf($student));
        }
        $this->assertSame(0, AuditLog::where('action', 'Moved student to another class')->count());
    }

    public function test_term_results_and_dhsc_results_also_count_as_marks(): void
    {
        $withResult = $this->student('Ma Invented Result', $this->nineA);
        $withDhsc = $this->student('Ma Invented Dhsc', $this->nineA);
        // The two tables need a frozen term and a grading scheme; only the class link matters here.
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        DB::table('student_results')->insert(['result_freeze_id' => 999, 'student_id' => $withResult->id, 'section_id' => $this->nineA->id, 'status' => 'Pass']);
        DB::table('dhsc_results')->insert(['student_id' => $withDhsc->id, 'academic_year_id' => $this->term->academic_year_id, 'section_id' => $this->nineA->id,
            'grading_scheme_id' => 999, 'total_points' => 0, 'passed' => 0, 'entered_by' => $this->registrar->user->id]);
        DB::statement('SET FOREIGN_KEY_CHECKS=1');

        $this->move([$withResult], $this->nineB)->assertSessionHasErrors('student_ids');
        $this->assertStringContainsString('has term results in Grade 9-A', implode(' ', session('errors')->get('student_ids')));
        $this->move([$withDhsc], $this->nineB)->assertSessionHasErrors('student_ids');
        $this->assertStringContainsString('has DHSC results in Grade 9-A', implode(' ', session('errors')->get('student_ids')));
    }

    public function test_records_in_another_class_or_year_do_not_block(): void
    {
        $student = $this->student('Ma Invented Lastyear', $this->nineA);
        $lastYear = AcademicYear::create(['year_label' => '2001-2002', 'is_active' => false]);
        $old = $this->section('Grade 8-A', GradeLevel::where('code', '8')->sole(), 'A', 35, $lastYear->id);
        Enrollment::create(['student_id' => $student->id, 'section_id' => $old->id, 'status' => 'Completed']);
        $this->giveAttendance($student, $old);
        $this->giveMark($student, $old);

        $this->move([$student], $this->nineB)->assertSessionHasNoErrors();
        $this->assertSame($this->nineB->id, $this->sectionOf($student));
    }

    public function test_a_batch_is_all_or_nothing(): void
    {
        $free = $this->student('Ma Invented Free', $this->nineA);
        $held = $this->student('Ma Invented Held', $this->nineA);
        $this->giveAttendance($held, $this->nineA);

        $this->move([$free, $held], $this->nineB)->assertSessionHasErrors('student_ids');
        $this->assertSame($this->nineA->id, $this->sectionOf($free));
        $this->assertSame($this->nineA->id, $this->sectionOf($held));
    }

    public function test_a_move_to_another_grade_or_the_same_class_is_refused(): void
    {
        $student = $this->student('Ma Invented Grade', $this->nineA);

        $this->move([$student], $this->tenA)->assertSessionHasErrors('student_ids');
        $this->assertStringContainsString('another grade', implode(' ', session('errors')->get('student_ids')));
        $this->move([$student], $this->nineA)->assertSessionHasErrors('student_ids');
        $this->assertStringContainsString('already in Grade 9-A', implode(' ', session('errors')->get('student_ids')));
        $this->assertSame($this->nineA->id, $this->sectionOf($student));
    }

    public function test_a_class_in_another_year_is_not_a_target(): void
    {
        $student = $this->student('Ma Invented Year', $this->nineA);
        $next = AcademicYear::create(['year_label' => '2098-2099', 'is_active' => false]);
        $nextNineA = $this->section('Grade 9-A', $this->nine, 'A', 35, $next->id);

        $this->move([$student], $nextNineA)->assertSessionHasErrors('student_ids');
        $this->assertStringContainsString('no class this school year', implode(' ', session('errors')->get('student_ids')));
        $this->assertSame($this->nineA->id, $this->sectionOf($student));
    }

    public function test_capacity_is_respected(): void
    {
        $small = $this->section('Grade 9-C', $this->nine, 'C', 1);
        $a = $this->student('Ma Invented Seat', $this->nineA);
        $b = $this->student('Ma Invented Seat Two', $this->nineA);

        $this->move([$a, $b], $small)->assertSessionHasErrors('student_ids');
        $this->assertStringContainsString('only 1 open seat', implode(' ', session('errors')->get('student_ids')));
        $this->move([$a], $small)->assertSessionHasNoErrors();
        $this->assertSame($small->id, $this->sectionOf($a));
    }

    public function test_an_archived_target_and_a_student_without_a_class_are_refused(): void
    {
        $student = $this->student('Ma Invented Archive', $this->nineA);
        $this->nineB->update(['archived_at' => now()]);
        $this->move([$student], $this->nineB)->assertSessionHas('warning', fn ($w) => str_contains($w, 'archived'));
        $this->assertSame($this->nineA->id, $this->sectionOf($student));

        $this->nineB->update(['archived_at' => null]);
        $withdrawn = $this->student('Ma Invented Withdrawn', $this->nineA, 'Withdrawn');
        $this->move([$withdrawn], $this->nineB)->assertSessionHasErrors('student_ids');
        $this->assertSame(0, Enrollment::where('section_id', $this->nineB->id)->count());
    }

    public function test_only_the_registrar_moves_students(): void
    {
        $student = $this->student('Ma Invented Teacher', $this->nineA);
        $teacher = $this->makeStaff('teacher', 'Teacher', 'teacher@test.local');

        $this->actingAs($teacher->user)->get('/registrar/placement')->assertForbidden();
        $this->actingAs($teacher->user)->post('/registrar/placement/move', ['student_ids' => [$student->id], 'target_section_id' => $this->nineB->id])->assertForbidden();
        $this->assertSame($this->nineA->id, $this->sectionOf($student));
    }

    // ── The page ────────────────────────────────────────────────────────────────────────────

    public function test_the_page_lists_the_grade_with_counts_filters_and_reasons(): void
    {
        $free = $this->student('Ma Invented Free', $this->nineA);
        $held = $this->student('Ma Invented Held', $this->nineA);
        $other = $this->student('Ma Invented Bee', $this->nineB);
        $this->student('Ma Invented Tenth', $this->tenA);
        $this->giveMark($held, $this->nineA);

        $page = $this->actingAs($this->registrar->user)->get('/registrar/placement?grade='.$this->nine->id)->assertOk()
            ->assertSee('Grade 9-A')->assertSee('Grade 9-B')
            ->assertSee('Ma Invented Free')->assertSee('Ma Invented Held')->assertSee('Ma Invented Bee')
            ->assertDontSee('Ma Invented Tenth')
            ->assertSee('No: has marks in Grade 9-A')
            ->assertSee('3 student(s) shown · 2 can move', false);
        $html = $page->getContent();
        $this->assertMatchesRegularExpression('/data-class-count="'.$this->nineA->id.'"[^>]*>\s*<span[^>]*>Grade 9-A<\/span>\s*<span[^>]*>2 \/ 35<\/span>/', $html);
        $this->assertMatchesRegularExpression('/value="'.$held->id.'"[^>]*data-student disabled/', $html);
        $this->assertDoesNotMatchRegularExpression('/value="'.$free->id.'"[^>]*data-student disabled/', $html);

        // Filter by class and by search.
        $this->get('/registrar/placement?grade='.$this->nine->id.'&class='.$this->nineB->id)->assertOk()
            ->assertSee('Ma Invented Bee')->assertDontSee('Ma Invented Free');
        $this->get('/registrar/placement?grade='.$this->nine->id.'&search='.urlencode($other->student_id_number))->assertOk()
            ->assertSee('Ma Invented Bee')->assertDontSee('Ma Invented Held');
        $this->get('/registrar/placement?grade='.$this->nine->id.'&search=Free')->assertOk()
            ->assertSee('Ma Invented Free')->assertDontSee('Ma Invented Bee');
    }

    public function test_a_grade_with_one_class_says_there_is_nowhere_to_move(): void
    {
        $this->student('Ma Invented Only', $this->tenA);
        $this->actingAs($this->registrar->user)->get('/registrar/placement?grade='.$this->tenA->grade_level_id)->assertOk()
            ->assertSee('has one class this year', false)->assertDontSee('data-placement-form', false);
    }

    public function test_the_menu_links_the_page(): void
    {
        $this->actingAs($this->registrar->user)->get('/registrar/placement')->assertOk()->assertSee(route('registrar.placement.index'));
    }
}
