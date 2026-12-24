<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Enrollment;
use App\Models\Section;
use App\Models\Student;
use App\Models\Term;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * §7.5 Registrar Sections: the Registrar creates sections, assigns the
 * homeroom teacher (must hold the Teacher role), and places students.
 */
class SectionPlacementTest extends TestCase
{
    use RefreshDatabase, SeedsCoreData;

    private function makeStudent(int $departmentId, string $first = 'Aye', string $last = 'Min'): Student
    {
        return Student::create([
            'student_id_number' => 'S-'.fake()->unique()->numberBetween(1000, 99999),
            'name' => $first.' '.$last,
            'date_of_birth' => now()->subYears(14),
            'gender' => 'M',
            'department_id' => $departmentId,
            'enrollment_status' => 'Enrolled',
            'admission_date' => now()->subYear(),
        ]);
    }

    public function test_registrar_can_place_students_into_a_section(): void
    {
        $this->seedRoles();
        $department = $this->seedDepartment();
        $term = $this->seedAcademicCalendar();
        $registrar = $this->makeStaff('registrar', 'Registrar');
        $section = Section::create(['academic_year_id' => $term->academic_year_id, 'department_id' => $department->id, 'name' => 'Grade 9-A', 'capacity' => 35]);
        $studentA = $this->makeStudent($department->id, 'Aye', 'Min');
        $studentB = $this->makeStudent($department->id, 'Htoo', 'Paw');

        $this->actingAs($registrar->user)
            ->post("/registrar/sections/{$section->id}/enroll", ['student_ids' => [$studentA->id, $studentB->id]])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('enrollments', ['student_id' => $studentA->id, 'section_id' => $section->id, 'status' => 'Active']);
        $this->assertDatabaseHas('enrollments', ['student_id' => $studentB->id, 'section_id' => $section->id, 'status' => 'Active']);
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'Enrollment', 'user_id' => $registrar->user->id]);
    }

    public function test_a_student_already_placed_this_year_is_refused(): void
    {
        $this->seedRoles();
        $department = $this->seedDepartment();
        $term = $this->seedAcademicCalendar();
        $registrar = $this->makeStaff('registrar', 'Registrar');
        $sectionA = Section::create(['academic_year_id' => $term->academic_year_id, 'department_id' => $department->id, 'name' => 'Grade 9-A', 'capacity' => 35]);
        $sectionB = Section::create(['academic_year_id' => $term->academic_year_id, 'department_id' => $department->id, 'name' => 'Grade 9-B', 'capacity' => 35]);
        $student = $this->makeStudent($department->id);
        Enrollment::create(['student_id' => $student->id, 'section_id' => $sectionA->id, 'status' => 'Active']);

        $this->actingAs($registrar->user)
            ->post("/registrar/sections/{$sectionB->id}/enroll", ['student_ids' => [$student->id]])
            ->assertSessionHasErrors('student_ids');

        $this->assertDatabaseMissing('enrollments', ['student_id' => $student->id, 'section_id' => $sectionB->id]);
    }

    public function test_a_promoted_student_isnt_placed_again_in_the_year_they_finished(): void
    {
        $this->seedRoles();
        $department = $this->seedDepartment();
        $term = $this->seedAcademicCalendar();
        $registrar = $this->makeStaff('registrar', 'Registrar')->user;
        $class = fn (int $yearId, string $name) => Section::create(['academic_year_id' => $yearId, 'department_id' => $department->id, 'name' => $name, 'capacity' => 35]);
        // The next year has begun and isn't activated yet.
        $start = (int) substr($term->academicYear->year_label, 0, 4) + 1;
        $next = AcademicYear::create(['year_label' => $start.'-'.($start + 1), 'is_active' => false, 'starts_on' => today()->subDays(2)]);
        Term::create(['academic_year_id' => $next->id, 'name' => 'First', 'sequence' => 1, 'start_date' => today()->subDay(), 'end_date' => today()->addMonths(2)]);
        $nextClass = $class($next->id, 'Grade 10-A');
        $promoted = $this->makeStudent($department->id, 'Aye', 'Min');
        Enrollment::create(['student_id' => $promoted->id, 'section_id' => $class($term->academic_year_id, 'Grade 9-A')->id, 'status' => 'Completed']);
        Enrollment::create(['student_id' => $promoted->id, 'section_id' => $nextClass->id, 'status' => 'Active']);
        $new = $this->makeStudent($department->id, 'Htoo', 'Paw'); // joins next year
        Enrollment::create(['student_id' => $new->id, 'section_id' => $nextClass->id, 'status' => 'Active']);
        $other = $class($term->academic_year_id, 'Grade 9-B');

        foreach (['/registrar/placement/place' => ['section_id' => $other->id], "/registrar/sections/{$other->id}/enroll" => []] as $url => $data) {
            $this->actingAs($registrar)->post($url, $data + ['student_ids' => [$promoted->id]])
                ->assertSessionHasErrors(['student_ids' => "Aye Min can't be placed: the student finished Grade 9-A in {$term->academicYear->year_label}, and a finished class isn't opened again."]);
            $this->actingAs($registrar)->post($url, $data + ['student_ids' => [$new->id]])
                ->assertSessionHasErrors(['student_ids' => "Htoo Paw has a place in Grade 10-A ({$next->year_label}), so can't be given a second one."]);
        }
        $this->assertSame(3, Enrollment::count());

        // The class they finished: one reason, not two. A good student in the same choice isn't placed either.
        $good = $this->makeStudent($department->id, 'Naw', 'Paw');
        $finished = Section::where('name', 'Grade 9-A')->sole();
        $this->actingAs($registrar)->post('/registrar/placement/place', ['section_id' => $finished->id, 'student_ids' => [$promoted->id, $good->id]])->assertSessionHasErrors('student_ids');
        $this->assertCount(1, session('errors')->get('student_ids'));
        $this->assertSame(3, Enrollment::count());

        // A place given up (Withdrawn) in another class doesn't stop a placement; one that was left does.
        Enrollment::create(['student_id' => $good->id, 'section_id' => $finished->id, 'status' => 'Withdrawn']);
        $this->actingAs($registrar)->post('/registrar/placement/place', ['section_id' => $other->id, 'student_ids' => [$good->id]])->assertSessionHasNoErrors();
        $back = $this->makeStudent($department->id, 'Saw', 'Eh');
        Enrollment::create(['student_id' => $back->id, 'section_id' => $finished->id, 'status' => 'Left']);
        $this->actingAs($registrar)->post('/registrar/placement/place', ['section_id' => $other->id, 'student_ids' => [$back->id]])
            ->assertSessionHasErrors(['student_ids' => "Saw Eh can't be placed: the student left Grade 9-A in {$term->academicYear->year_label}, and a class place that has ended isn't opened again."]);
    }

    public function test_placement_beyond_capacity_is_refused_and_nothing_is_written(): void
    {
        $this->seedRoles();
        $department = $this->seedDepartment();
        $term = $this->seedAcademicCalendar();
        $registrar = $this->makeStaff('registrar', 'Registrar');
        $section = Section::create(['academic_year_id' => $term->academic_year_id, 'department_id' => $department->id, 'name' => 'Grade 9-A', 'capacity' => 1]);
        $studentA = $this->makeStudent($department->id, 'Aye', 'Min');
        $studentB = $this->makeStudent($department->id, 'Htoo', 'Paw');

        $this->actingAs($registrar->user)
            ->post("/registrar/sections/{$section->id}/enroll", ['student_ids' => [$studentA->id, $studentB->id]])
            ->assertSessionHasErrors('student_ids');

        $this->assertSame(0, Enrollment::where('section_id', $section->id)->count());
    }

    public function test_a_non_active_student_cannot_be_placed(): void
    {
        $this->seedRoles();
        $department = $this->seedDepartment();
        $term = $this->seedAcademicCalendar();
        $registrar = $this->makeStaff('registrar', 'Registrar');
        $section = Section::create(['academic_year_id' => $term->academic_year_id, 'department_id' => $department->id, 'name' => 'Grade 9-A', 'capacity' => 35]);
        $student = $this->makeStudent($department->id);
        $student->update(['enrollment_status' => 'Transferred']);

        $this->actingAs($registrar->user)
            ->post("/registrar/sections/{$section->id}/enroll", ['student_ids' => [$student->id]])
            ->assertSessionHasErrors('student_ids');

        $this->assertSame(0, Enrollment::where('section_id', $section->id)->count());
    }

    public function test_homeroom_teacher_must_hold_the_teacher_role(): void
    {
        $this->seedRoles();
        $department = $this->seedDepartment();
        $term = $this->seedAcademicCalendar();
        $registrar = $this->makeStaff('registrar', 'Registrar');
        $hr = $this->makeStaff('hr_office', 'HR_Office', 'hr@test.local');

        $this->actingAs($registrar->user)->post('/registrar/sections', [
            'name' => 'Grade 9-A',
            'department_id' => $department->id,
            'grade_level_id' => \App\Models\GradeLevel::where('code', '9')->value('id'),
            'homeroom_teacher_id' => $hr->id,
            'capacity' => 35,
        ])->assertSessionHasErrors('homeroom_teacher_id');

        $this->assertDatabaseMissing('sections', ['name' => 'Grade 9-A']);

        $section = Section::create(['academic_year_id' => $term->academic_year_id, 'department_id' => $department->id, 'name' => 'Grade 9-B', 'capacity' => 35]);

        $this->actingAs($registrar->user)->put("/registrar/sections/{$section->id}", [
            'homeroom_teacher_id' => $hr->id,
            'capacity' => 35,
        ])->assertSessionHasErrors('homeroom_teacher_id');

        $this->assertNull($section->fresh()->homeroom_teacher_id);
    }

    public function test_a_grade_level_and_letter_are_unique_per_year(): void
    {
        $this->seedRoles();
        $department = $this->seedDepartment();
        $term = $this->seedAcademicCalendar();
        $registrar = $this->makeStaff('registrar', 'Registrar');
        $level = \App\Models\GradeLevel::where('code', '9')->value('id');
        Section::create(['academic_year_id' => $term->academic_year_id, 'department_id' => $department->id, 'grade_level_id' => $level, 'letter' => 'A', 'name' => 'Grade 9-A', 'capacity' => 35]);

        $this->actingAs($registrar->user)->post('/registrar/sections', [
            'letter' => 'A', 'department_id' => $department->id, 'grade_level_id' => $level, 'capacity' => 35,
        ])->assertSessionHasErrors('letter');

        $this->assertSame(1, Section::where('name', 'Grade 9-A')->count());
    }

    public function test_sections_page_lists_unplaced_students(): void
    {
        $this->seedRoles();
        $department = $this->seedDepartment();
        $term = $this->seedAcademicCalendar();
        $registrar = $this->makeStaff('registrar', 'Registrar');
        $section = Section::create(['academic_year_id' => $term->academic_year_id, 'department_id' => $department->id, 'name' => 'Grade 9-A', 'capacity' => 35]);
        $placed = $this->makeStudent($department->id, 'Aye', 'Min');
        Enrollment::create(['student_id' => $placed->id, 'section_id' => $section->id, 'status' => 'Active']);
        $this->makeStudent($department->id, 'Htoo', 'Paw');

        // Usability review REG-2: the count and a link here; the list itself is on Class Placement.
        $this->actingAs($registrar->user)->get('/registrar/sections')
            ->assertOk()
            ->assertSee('Place students')
            ->assertSee('1 active student not yet placed', false)
            ->assertSee(route('registrar.placement.index'));
    }

    public function test_only_the_registrar_can_place_students(): void
    {
        $this->seedRoles();
        $department = $this->seedDepartment();
        $term = $this->seedAcademicCalendar();
        $teacher = $this->makeStaff('teacher', 'Teacher');
        $section = Section::create(['academic_year_id' => $term->academic_year_id, 'department_id' => $department->id, 'name' => 'Grade 9-A', 'capacity' => 35]);
        $student = $this->makeStudent($department->id);

        $this->actingAs($teacher->user)
            ->post("/registrar/sections/{$section->id}/enroll", ['student_ids' => [$student->id]])
            ->assertForbidden();
    }
}
