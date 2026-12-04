<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Assessment;
use App\Models\AssessmentCategory;
use App\Models\AttendanceRecord;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Enrollment;
use App\Models\Grade;
use App\Models\GradeLevel;
use App\Models\LessonPlan;
use App\Models\PromotionBatch;
use App\Models\Section;
use App\Models\StaffProfile;
use App\Models\Student;
use App\Models\Subject;
use App\Models\SubjectStatus;
use App\Models\TeachingAssignment;
use App\Models\Term;
use App\Services\TeachingAssignmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * Phase 11a: the Registrar manages classes (a grade level and a letter per school year, the name
 * built from them) and teacher assignments (the class's curriculum only, one teacher per class and
 * subject, a change of teacher ends one row and opens another, remove deletes or ends). Admin,
 * Principal and VP read them on Classes & Teachers. Invented names only.
 */
class RegistrarClassManagementTest extends TestCase
{
    use RefreshDatabase, SeedsCoreData;

    private StaffProfile $registrar;

    private StaffProfile $teacherA;

    private StaffProfile $teacherB;

    private Department $department;

    private Term $term;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->department = $this->seedDepartment();
        $this->term = $this->seedAcademicCalendar();
        $this->registrar = $this->makeStaff('registrar', 'Registrar');
        $this->teacherA = $this->makeStaff('teacher', 'Teacher', 'teacher.a@test.local');
        $this->teacherB = $this->makeStaff('teacher', 'Teacher', 'teacher.b@test.local');
    }

    // --- Fixtures -------------------------------------------------------------------------------------

    private function section(string $code = '9', string $letter = 'A', array $extra = []): Section
    {
        $level = GradeLevel::where('code', $code)->firstOrFail();

        return Section::create(array_merge([
            'academic_year_id' => $this->term->academic_year_id, 'department_id' => $this->department->id,
            'grade_level_id' => $level->id, 'letter' => $letter, 'name' => Section::buildName($level->name, $letter), 'capacity' => 35,
        ], $extra));
    }

    private function level(string $code): int
    {
        return GradeLevel::where('code', $code)->value('id');
    }

    /** A subject in Grade 9's curriculum (seeded by migration). */
    private function subject(string $code): Subject
    {
        return Subject::where('code', $code)->firstOrFail();
    }

    private function student(): Student
    {
        return Student::create([
            'student_id_number' => 'S-'.fake()->unique()->numberBetween(1000, 99999), 'name' => 'Invented Pupil',
            'date_of_birth' => now()->subYears(14), 'gender' => 'M', 'department_id' => $this->department->id,
            'enrollment_status' => 'Enrolled', 'admission_date' => now()->subYear(),
        ]);
    }

    private function assignment(Section $section, string $code, ?StaffProfile $teacher = null): TeachingAssignment
    {
        return TeachingAssignment::create(['section_id' => $section->id, 'subject_id' => $this->subject($code)->id, 'teacher_id' => ($teacher ?? $this->teacherA)->id]);
    }

    /** A gradebook item and one grade entered by $by in the class and subject. */
    private function gradeFor(Section $section, Subject $subject, ?StaffProfile $by = null): Grade
    {
        $category = AssessmentCategory::create(['section_id' => $section->id, 'subject_id' => $subject->id, 'term_id' => $this->term->id, 'name' => 'Quiz', 'weight_pct' => 100]);
        $assessment = Assessment::create(['category_id' => $category->id, 'name' => 'Quiz 1', 'max_score' => 100]);

        return Grade::create(['assessment_id' => $assessment->id, 'student_id' => $this->student()->id, 'score' => 80, 'entered_by' => ($by ?? $this->teacherA)->id]);
    }

    private function asRegistrar()
    {
        return $this->actingAs($this->registrar->user);
    }

    private function create(array $values)
    {
        return $this->asRegistrar()->post('/registrar/sections', $values + ['department_id' => $this->department->id, 'capacity' => 30]);
    }

    // --- Classes --------------------------------------------------------------------------------------

    public function test_a_class_is_a_grade_level_and_a_letter_and_its_name_is_built_and_audited(): void
    {
        $this->create(['grade_level_id' => $this->level('10'), 'letter' => 'b', 'homeroom_teacher_id' => $this->teacherA->id])->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Section Grade 10-B created.');
        $this->create(['grade_level_id' => $this->level('KG1'), 'letter' => 'A'])->assertSessionHasNoErrors();
        // A typed name is ignored: the name always comes from the level and letter.
        $this->create(['grade_level_id' => $this->level('12'), 'letter' => 'C', 'name' => 'Typed by hand'])->assertSessionHasNoErrors();

        $section = Section::where('name', 'Grade 10-B')->firstOrFail();
        $this->assertSame(['B', $this->term->academic_year_id, $this->teacherA->id], [$section->letter, $section->academic_year_id, $section->homeroom_teacher_id]);
        $this->assertTrue(Section::where('name', 'Kindergarten 1-A')->exists());
        $this->assertTrue(Section::where('name', 'Grade 12-C')->exists());
        $log = AuditLog::where('action', 'Created section')->where('entity_id', $section->id)->sole();
        $this->assertSame(['registrar', 'Grade 10-B', '10'], [$log->role, $log->details['name'], $log->details['grade_level']]);

        // Level and letter are required; the letter is letters and digits only.
        $this->create(['letter' => 'A'])->assertSessionHasErrors('grade_level_id');
        $this->create(['grade_level_id' => $this->level('9')])->assertSessionHasErrors('letter');
        $this->create(['grade_level_id' => $this->level('9'), 'letter' => 'A B'])->assertSessionHasErrors('letter');
    }

    public function test_a_class_can_be_created_in_another_school_year(): void
    {
        $next = AcademicYear::create(['year_label' => '2099-2100', 'is_active' => false]);

        $this->create(['grade_level_id' => $this->level('9'), 'letter' => 'A', 'academic_year_id' => $next->id])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('sections', ['name' => 'Grade 9-A', 'academic_year_id' => $next->id]);
    }

    public function test_the_same_grade_level_and_letter_twice_in_a_year_is_refused_archived_ones_included(): void
    {
        $existing = $this->section('9', 'A');
        $year = $this->term->academicYear->year_label;

        $this->create(['grade_level_id' => $this->level('9'), 'letter' => 'a'])->assertSessionHasErrors(['letter' => "Grade 9-A already exists in {$year}."]);
        $existing->update(['archived_at' => now()]);
        $this->create(['grade_level_id' => $this->level('9'), 'letter' => 'A'])
            ->assertSessionHasErrors(['letter' => "Grade 9-A already exists in {$year}, archived. Restore it instead of creating it again."]);
        // Another letter, another level, or another year is fine.
        $this->create(['grade_level_id' => $this->level('9'), 'letter' => 'B'])->assertSessionHasNoErrors();
        $this->create(['grade_level_id' => $this->level('10'), 'letter' => 'A'])->assertSessionHasNoErrors();
        $next = AcademicYear::create(['year_label' => '2099-2100', 'is_active' => false]);
        $this->create(['grade_level_id' => $this->level('9'), 'letter' => 'A', 'academic_year_id' => $next->id])->assertSessionHasNoErrors();
        $this->assertSame(1, Section::where('academic_year_id', $this->term->academic_year_id)->where('name', 'Grade 9-A')->count());

        // Editing into an existing level and letter is refused too.
        $b = Section::where('name', 'Grade 9-B')->firstOrFail();
        $this->asRegistrar()->put("/registrar/sections/{$b->id}", ['letter' => 'A'])->assertSessionHasErrors('letter');
        $this->assertSame('Grade 9-B', $b->fresh()->name);
    }

    public function test_homeroom_teacher_already_used_elsewhere_warns_but_saves(): void
    {
        $this->section('9', 'A', ['homeroom_teacher_id' => $this->teacherA->id]);

        $this->create(['grade_level_id' => $this->level('9'), 'letter' => 'B', 'homeroom_teacher_id' => $this->teacherA->id])
            ->assertSessionHasNoErrors()->assertSessionHas('warning', fn ($w) => str_contains($w, 'Grade 9-A'));
        $this->assertSame($this->teacherA->id, Section::where('name', 'Grade 9-B')->value('homeroom_teacher_id'));
    }

    public function test_editing_the_letter_department_homeroom_and_capacity_rebuilds_the_name_and_is_audited(): void
    {
        $section = $this->section();
        $middle = $this->seedDepartment('Middle School');

        $this->asRegistrar()->put("/registrar/sections/{$section->id}", [
            'letter' => 'C', 'department_id' => $middle->id, 'homeroom_teacher_id' => $this->teacherB->id, 'capacity' => 28,
        ])->assertSessionHasNoErrors();

        $section->refresh();
        $this->assertSame(['Grade 9-C', 'C', $middle->id, $this->teacherB->id, 28], [$section->name, $section->letter, $section->department_id, $section->homeroom_teacher_id, $section->capacity]);
        $log = AuditLog::where('action', 'Updated section')->where('entity_id', $section->id)->sole();
        $this->assertSame(['from' => 'Grade 9-A', 'to' => 'Grade 9-C'], $log->details['changes']['name']);
        $this->assertSame('registrar', $log->role);
    }

    public function test_the_grade_level_changes_only_while_no_student_has_been_enrolled(): void
    {
        $section = $this->section();
        $this->asRegistrar()->put("/registrar/sections/{$section->id}", ['grade_level_id' => $this->level('10')])->assertSessionHasNoErrors();
        $this->assertSame(['Grade 10-A', $this->level('10')], [$section->fresh()->name, $section->fresh()->grade_level_id]);
        $this->assertSame(['from' => '9', 'to' => '10'], AuditLog::where('action', 'Updated section')->sole()->details['changes']['grade_level']);

        // Any enrolment, even a withdrawn one: curriculum, grading and fees follow the level.
        Enrollment::create(['student_id' => $this->student()->id, 'section_id' => $section->id, 'status' => 'Withdrawn']);
        $this->asRegistrar()->put("/registrar/sections/{$section->id}", ['grade_level_id' => $this->level('11')])
            ->assertSessionHasErrors(['grade_level_id' => "Grade 10-A has students enrolled, so its grade level can't be changed: curriculum, grading and fees all follow it. Create a class at the other level instead."]);
        $this->assertSame($this->level('10'), $section->fresh()->grade_level_id);
        // The rest of the class can still be edited.
        $this->asRegistrar()->put("/registrar/sections/{$section->id}", ['grade_level_id' => $this->level('10'), 'capacity' => 20])->assertSessionHasNoErrors();
        $this->assertSame(20, $section->fresh()->capacity);
    }

    public function test_homeroom_can_be_cleared_and_must_be_a_teacher(): void
    {
        $section = $this->section('9', 'A', ['homeroom_teacher_id' => $this->teacherA->id]);

        $this->asRegistrar()->put("/registrar/sections/{$section->id}", ['homeroom_teacher_id' => $this->registrar->id])->assertSessionHasErrors('homeroom_teacher_id');
        $this->assertSame($this->teacherA->id, $section->fresh()->homeroom_teacher_id);

        $this->asRegistrar()->put("/registrar/sections/{$section->id}", ['homeroom_teacher_id' => ''])->assertSessionHasNoErrors();
        $this->assertNull($section->fresh()->homeroom_teacher_id);
    }

    public function test_a_class_with_nothing_depending_on_it_is_deleted(): void
    {
        $section = $this->section();

        $this->asRegistrar()->delete("/registrar/sections/{$section->id}")->assertSessionHasNoErrors()
            ->assertRedirect("/registrar/sections?academic_year={$section->academic_year_id}");
        $this->assertDatabaseMissing('sections', ['id' => $section->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'Deleted section', 'entity_id' => $section->id, 'role' => 'registrar']);
    }

    public function test_anything_depending_on_a_class_blocks_its_delete_and_archive_is_offered(): void
    {
        $blockers = [
            '1 student enrolment' => fn (Section $s) => Enrollment::create(['student_id' => $this->student()->id, 'section_id' => $s->id, 'status' => 'Completed']),
            '1 teaching assignment' => fn (Section $s) => $this->assignment($s, 'MATH')->update(['ended_on' => today()]),
            '1 gradebook item' => fn (Section $s) => Assessment::create(['category_id' => AssessmentCategory::create(['section_id' => $s->id, 'subject_id' => $this->subject('MATH')->id, 'term_id' => $this->term->id, 'name' => 'Quiz', 'weight_pct' => 100])->id, 'name' => 'Quiz 1', 'max_score' => 10]),
            '1 attendance record' => fn (Section $s) => AttendanceRecord::create(['student_id' => $this->student()->id, 'section_id' => $s->id, 'term_id' => $this->term->id, 'attendance_date' => today()->toDateString(), 'status' => 'Present', 'recorded_by' => $this->teacherA->id]),
            '1 SUPW word' => fn (Section $s) => SubjectStatus::create(['student_id' => $this->student()->id, 'section_id' => $s->id, 'subject_id' => $this->subject('SUPW')->id, 'term_id' => $this->term->id, 'status' => 'Complete', 'recorded_by' => $this->teacherA->id]),
            '1 lesson plan' => fn (Section $s) => LessonPlan::create(['teacher_id' => $this->teacherA->id, 'section_id' => $s->id, 'subject_id' => $this->subject('MATH')->id, 'term_id' => $this->term->id, 'title' => 'Fractions', 'status' => 'Submitted', 'current_version' => 1, 'submitted_at' => now()]),
            '1 promotion batch' => fn (Section $s) => PromotionBatch::create(['from_section_id' => $s->id, 'prepared_by' => $this->registrar->id, 'status' => 'Pending']),
        ];
        $letter = 'A';
        foreach ($blockers as $reason => $make) {
            $section = $this->section('9', $letter++);
            $make($section);
            $this->asRegistrar()->delete("/registrar/sections/{$section->id}")
                ->assertSessionHasErrors(['section' => "{$section->name} can't be deleted because it has {$reason}. Archive it instead to keep its history."])
                ->assertSessionHas('archiveOffer', $section->id);
            $this->assertDatabaseHas('sections', ['id' => $section->id]);
        }
        $this->assertDatabaseMissing('audit_logs', ['action' => 'Deleted section']);
        $this->assertSame(1, TeachingAssignment::count(), 'assignments no longer go with a deleted class');
    }

    public function test_archive_is_refused_while_students_are_actively_enrolled_and_restore_brings_it_back(): void
    {
        $section = $this->section();
        $active = Enrollment::create(['student_id' => $this->student()->id, 'section_id' => $section->id, 'status' => 'Active']);

        $this->asRegistrar()->post("/registrar/sections/{$section->id}/archive")
            ->assertSessionHasErrors(['section' => 'Grade 9-A has 1 student actively enrolled. Move or withdraw them before archiving it.']);
        $this->assertNull($section->fresh()->archived_at);

        $active->update(['status' => 'Completed']);
        $this->asRegistrar()->post("/registrar/sections/{$section->id}/archive")->assertSessionHasNoErrors();
        $this->assertNotNull($section->fresh()->archived_at);
        $this->assertSame(1, Enrollment::count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'Archived section', 'entity_id' => $section->id, 'role' => 'registrar']);

        $this->asRegistrar()->get('/registrar/sections')->assertOk()->assertDontSee('Grade 9-A</a>', false);
        // Archived classes take no new students or teachers.
        $this->asRegistrar()->post("/registrar/sections/{$section->id}/enroll", ['student_ids' => [$this->student()->id]])->assertSessionHasErrors('student_ids');
        $this->asRegistrar()->post('/registrar/teaching-assignments', ['section_id' => $section->id, 'subject_id' => $this->subject('MATH')->id, 'teacher_id' => $this->teacherA->id])
            ->assertSessionHasErrors('section_id');

        $this->asRegistrar()->post("/registrar/sections/{$section->id}/restore")->assertSessionHasNoErrors();
        $this->assertNull($section->fresh()->archived_at);
    }

    public function test_copying_last_years_classes_refuses_when_there_is_no_year_before(): void
    {
        $previous = AcademicYear::create(['year_label' => '2001-2002', 'is_active' => false]);
        $this->asRegistrar()->post('/registrar/sections/copy-previous-year', ['academic_year_id' => $previous->id])
            ->assertSessionHasErrors(['copy' => 'There is no school year before 2001-2002 to copy classes from.']);
        $this->asRegistrar()->post('/registrar/sections/copy-previous-year', ['academic_year_id' => $this->term->academic_year_id])
            ->assertSessionHasErrors(['copy' => '2001-2002 has no classes to copy.']);
    }

    public function test_copying_last_years_classes_skips_and_lists_what_it_cannot_copy(): void
    {
        $previous = AcademicYear::create(['year_label' => '2001-2002', 'is_active' => false]);
        $current = $this->term->academicYear;
        $make = fn (string $code, string $letter, array $extra = []) => Section::create(array_merge([
            'academic_year_id' => $previous->id, 'department_id' => $this->department->id, 'grade_level_id' => $this->level($code), 'letter' => $letter,
            'name' => Section::buildName(GradeLevel::find($this->level($code))->name, $letter), 'capacity' => 33,
        ], $extra));
        $old9A = $make('9', 'A', ['homeroom_teacher_id' => $this->teacherA->id]);
        $this->assignment($old9A, 'MATH');
        Enrollment::create(['student_id' => $this->student()->id, 'section_id' => $old9A->id, 'status' => 'Completed']);
        $make('9', 'B', ['archived_at' => now()]);
        $make('10', 'A');
        Section::create(['academic_year_id' => $previous->id, 'department_id' => $this->department->id, 'name' => 'Nursery', 'capacity' => 20]);
        $this->section('10', 'A'); // already exists this year

        $this->asRegistrar()->post('/registrar/sections/copy-previous-year', ['academic_year_id' => $current->id])
            ->assertSessionHas('status', "Copied 1 class from 2001-2002 into {$current->year_label}, without students or teachers.")
            ->assertSessionHas('warning', 'Skipped: Grade 9-B (archived), Grade 10-A (already exists), Nursery (no grade level and letter).');

        $copy = Section::where('academic_year_id', $current->id)->where('name', 'Grade 9-A')->sole();
        $this->assertSame(['A', $this->department->id, 33, null], [$copy->letter, $copy->department_id, $copy->capacity, $copy->homeroom_teacher_id]);
        $this->assertSame(0, $copy->enrollments()->count());
        $this->assertSame(0, $copy->teachingAssignments()->count());
        $this->assertSame(1, AuditLog::where('action', 'Created section')->where('entity_id', $copy->id)->where('role', 'registrar')->count());

        // Copying again creates nothing new.
        $this->asRegistrar()->post('/registrar/sections/copy-previous-year', ['academic_year_id' => $current->id])
            ->assertSessionHas('status', 'No classes copied from 2001-2002.');
    }

    // --- Teacher assignments -------------------------------------------------------------------------

    public function test_only_the_class_grade_level_curriculum_can_be_assigned(): void
    {
        $section = $this->section();
        $biology = $this->subject('BIO'); // Grade 10's curriculum, not Grade 9's

        $this->asRegistrar()->post('/registrar/teaching-assignments', ['section_id' => $section->id, 'subject_id' => $biology->id, 'teacher_id' => $this->teacherA->id])
            ->assertSessionHasErrors(['subject_id' => "That subject isn't in Grade 9's curriculum, so it can't be assigned in Grade 9-A."]);
        $this->asRegistrar()->put("/registrar/sections/{$section->id}/assignments", ['teachers' => [$biology->id => $this->teacherA->id]])
            ->assertSessionHasErrors('teachers');
        try {
            app(TeachingAssignmentService::class)->assign($section->id, $biology->id, $this->teacherA->id, $this->registrar->user);
            $this->fail('The service should refuse a subject outside the curriculum.');
        } catch (ValidationException $e) {
            $this->assertSame("Biology isn't in Grade 9's curriculum, so it can't be assigned in Grade 9-A.", $e->errors()['subject_id'][0]);
        }
        $this->assertSame(0, TeachingAssignment::count());

        $this->asRegistrar()->post('/registrar/teaching-assignments', ['section_id' => $section->id, 'subject_id' => $this->subject('MATH')->id, 'teacher_id' => $this->teacherA->id])
            ->assertSessionHasNoErrors();
        $row = TeachingAssignment::sole();
        $this->assertSame($this->term->academicYear->terms()->min('start_date'), $row->starts_on->toDateString(), 'the first teacher starts with the school year');
        $log = AuditLog::where('action', 'Assigned teacher to section/subject')->sole();
        $this->assertSame(['registrar', 'Grade 9-A', 'Mathematics'], [$log->role, $log->details['section'], $log->details['subject']]);
    }

    public function test_one_teacher_per_class_and_subject(): void
    {
        $section = $this->section();
        $math = $this->subject('MATH');

        $this->asRegistrar()->post('/registrar/teaching-assignments', ['section_id' => $section->id, 'subject_id' => $math->id, 'teacher_id' => $this->registrar->id])
            ->assertSessionHasErrors(['teacher_id' => 'Only active staff with the Teacher role can be assigned to teach a subject.']);
        $this->asRegistrar()->post('/registrar/teaching-assignments', ['section_id' => $section->id, 'subject_id' => $math->id, 'teacher_id' => $this->teacherA->id])->assertSessionHasNoErrors();
        $this->asRegistrar()->post('/registrar/teaching-assignments', ['section_id' => $section->id, 'subject_id' => $math->id, 'teacher_id' => $this->teacherB->id])
            ->assertSessionHasErrors(['subject_id' => "Mathematics in Grade 9-A is already taught by {$this->teacherA->user->name}. Change the teacher on that assignment instead."]);
        // The same teacher again is a no-op.
        $this->asRegistrar()->post('/registrar/teaching-assignments', ['section_id' => $section->id, 'subject_id' => $math->id, 'teacher_id' => $this->teacherA->id])->assertSessionHasNoErrors();
        $this->assertSame(1, TeachingAssignment::count());

        // The database refuses a second open row too.
        $this->expectException(\Illuminate\Database\QueryException::class);
        TeachingAssignment::create(['section_id' => $section->id, 'subject_id' => $math->id, 'teacher_id' => $this->teacherB->id]);
    }

    public function test_a_change_of_teacher_ends_the_old_assignment_today_and_opens_one_for_the_new_teacher(): void
    {
        $section = $this->section();
        $old = $this->assignment($section, 'MATH');
        $this->gradeFor($section, $this->subject('MATH'));

        $this->asRegistrar()->put("/registrar/teaching-assignments/{$old->id}", ['teacher_id' => $this->teacherB->id])
            ->assertSessionHasNoErrors()->assertSessionHas('status', 'Teacher changed for Mathematics in Grade 9-A, from today.');

        $old->refresh();
        $new = TeachingAssignment::current()->sole();
        $this->assertSame(today()->toDateString(), $old->ended_on->toDateString());
        $this->assertSame([$this->teacherB->id, today()->toDateString()], [$new->teacher_id, $new->starts_on->toDateString()]);
        $this->assertSame(1, Grade::count(), 'the gradebook stays with the class and subject');
        $log = AuditLog::where('action', 'Changed teacher for section/subject')->sole();
        $this->assertSame(['registrar', $new->id, $old->id], [$log->role, $log->entity_id, $log->details['ended_assignment']]);
        $this->assertSame(['from' => $this->teacherA->user->name, 'to' => $this->teacherB->user->name], $log->details['teacher']);

        // The class page lists the ended one; an ended assignment can't be changed again.
        $this->asRegistrar()->get("/registrar/sections/{$section->id}")->assertOk()->assertSee('Ended assignments');
        $this->asRegistrar()->put("/registrar/teaching-assignments/{$old->id}", ['teacher_id' => $this->teacherA->id])->assertSessionHasErrors('teacher_id');
        $this->assertSame(2, TeachingAssignment::count());
    }

    public function test_a_change_before_the_school_year_starts_just_changes_the_teacher(): void
    {
        $next = AcademicYear::create(['year_label' => '2099-2100', 'is_active' => false]);
        Term::create(['academic_year_id' => $next->id, 'sequence' => 1, 'name' => 'Term 1', 'start_date' => '2099-06-01', 'end_date' => '2099-08-31']);
        $section = $this->section('9', 'A', ['academic_year_id' => $next->id]);
        $assignment = app(TeachingAssignmentService::class)->assign($section->id, $this->subject('MATH')->id, $this->teacherA->id, $this->registrar->user);
        $this->assertSame('2099-06-01', $assignment->starts_on->toDateString());

        $this->asRegistrar()->put("/registrar/teaching-assignments/{$assignment->id}", ['teacher_id' => $this->teacherB->id])->assertSessionHasNoErrors();
        $this->assertSame([$this->teacherB->id, null], [$assignment->fresh()->teacher_id, $assignment->fresh()->ended_on]);
        $this->assertSame(1, TeachingAssignment::count());
    }

    public function test_removing_deletes_an_assignment_with_nothing_entered_and_otherwise_ends_it(): void
    {
        $section = $this->section();
        $math = $this->subject('MATH');

        $empty = $this->assignment($section, 'ENG');
        $this->asRegistrar()->delete("/registrar/teaching-assignments/{$empty->id}")->assertSessionHas('status', 'Teaching assignment removed (English in Grade 9-A): it was never used.');
        $this->assertDatabaseMissing('teaching_assignments', ['id' => $empty->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'Removed teaching assignment', 'entity_id' => $empty->id, 'role' => 'registrar']);

        $graded = $this->assignment($section, 'MATH');
        $this->gradeFor($section, $math);
        $this->asRegistrar()->delete("/registrar/teaching-assignments/{$graded->id}")
            ->assertSessionHas('status', 'Teaching assignment ended today (Mathematics in Grade 9-A). It is kept for the record.');
        $this->assertSame(today()->toDateString(), $graded->fresh()->ended_on->toDateString());
        $this->assertSame(['1 grade', '1 gradebook item'], AuditLog::where('action', 'Ended teaching assignment')->sole()->details['kept_because']);
        $this->asRegistrar()->delete("/registrar/teaching-assignments/{$graded->id}")->assertSessionHasErrors('assignment');

        // The next teacher, who entered nothing (the earlier work is the old teacher's, from before
        // the change), is deleted.
        Assessment::query()->update(['created_at' => now()->subDay()]);
        $next = app(TeachingAssignmentService::class)->assign($section->id, $math->id, $this->teacherB->id, $this->registrar->user);
        $this->assertSame(today()->toDateString(), $next->starts_on->toDateString());
        $this->asRegistrar()->delete("/registrar/teaching-assignments/{$next->id}")->assertSessionHas('status', 'Teaching assignment removed (Mathematics in Grade 9-A): it was never used.');

        // Advisor review, point 4: made before today and in effect, with nothing entered: still history,
        // so it is ended, never deleted.
        $older = $this->assignment($section, 'MORAL', $this->teacherB);
        $older->forceFill(['created_at' => now()->subDays(3)])->save();
        $this->assertFalse(app(TeachingAssignmentService::class)->neverUsed($older));
        $this->asRegistrar()->delete("/registrar/teaching-assignments/{$older->id}")->assertSessionHas('status', fn ($m) => str_ends_with($m, 'It is kept for the record.'));
        $this->assertNotNull($older->fresh()->ended_on);

        // SUPW words and lesson plans count as entered work too.
        $supw = $this->assignment($section, 'SUPW', $this->teacherB);
        SubjectStatus::create(['student_id' => $this->student()->id, 'section_id' => $section->id, 'subject_id' => $supw->subject_id, 'term_id' => $this->term->id, 'status' => 'Complete', 'recorded_by' => $this->teacherB->id]);
        $this->assertSame('ended', app(TeachingAssignmentService::class)->remove($supw, $this->registrar->user));
        $sci = $this->assignment($section, 'SCI', $this->teacherB);
        LessonPlan::create(['teacher_id' => $this->teacherB->id, 'section_id' => $section->id, 'subject_id' => $sci->subject_id, 'term_id' => $this->term->id, 'title' => 'Cells', 'status' => 'Submitted', 'current_version' => 1, 'submitted_at' => now()]);
        $this->assertSame('ended', app(TeachingAssignmentService::class)->remove($sci, $this->registrar->user));
    }

    public function test_bulk_save_assigns_changes_and_removes_all_or_nothing(): void
    {
        $section = $this->section();
        [$math, $eng, $music] = [$this->subject('MATH'), $this->subject('ENG'), $this->subject('MUSIC')];
        $this->assignment($section, 'ENG');
        $this->assignment($section, 'MUSIC');
        $this->gradeFor($section, $music);

        $this->asRegistrar()->put("/registrar/sections/{$section->id}/assignments", ['teachers' => [
            $math->id => $this->teacherA->id,   // new
            $eng->id => $this->teacherB->id,    // change: ends A's, opens B's
            $music->id => '',                   // remove: ended, since a grade was entered
        ]])->assertSessionHasNoErrors()->assertSessionHas('status', 'Saved: 1 assigned, 1 changed, 1 removed or ended.');

        $this->assertSame($this->teacherA->id, TeachingAssignment::current()->where('subject_id', $math->id)->value('teacher_id'));
        $this->assertSame($this->teacherB->id, TeachingAssignment::current()->where('subject_id', $eng->id)->value('teacher_id'));
        $this->assertSame(1, TeachingAssignment::ended()->where('subject_id', $eng->id)->count());
        $this->assertFalse(TeachingAssignment::current()->where('subject_id', $music->id)->exists());
        $this->assertTrue(TeachingAssignment::ended()->where('subject_id', $music->id)->exists());

        // One refused change (a non-teacher) saves nothing.
        $before = TeachingAssignment::count();
        $this->asRegistrar()->put("/registrar/sections/{$section->id}/assignments", ['teachers' => [
            $this->subject('SCI')->id => $this->teacherA->id, $math->id => $this->registrar->id,
        ]])->assertSessionHasErrors();
        $this->assertSame($before, TeachingAssignment::count());
    }

    public function test_teacher_pages_read_only_open_assignments(): void
    {
        $section = $this->section();
        $assignment = $this->assignment($section, 'MATH');
        $this->actingAs($this->teacherA->user)->get('/teacher/classes')->assertOk()->assertSee('Grade 9-A');

        app(TeachingAssignmentService::class)->changeTeacher($assignment, $this->teacherB->id, $this->registrar->user);
        $this->actingAs($this->teacherA->user)->get('/teacher/classes')->assertOk()->assertDontSee('Grade 9-A');
        $this->actingAs($this->teacherB->user)->get('/teacher/classes')->assertOk()->assertSee('Grade 9-A');
    }

    // --- Pages and roles -----------------------------------------------------------------------------

    public function test_the_registrar_sees_every_curriculum_subject_by_class_and_each_teachers_classes(): void
    {
        $section = $this->section('9', 'A', ['homeroom_teacher_id' => $this->teacherB->id]);
        $this->assignment($section, 'MATH');

        $this->asRegistrar()->get('/registrar/teaching-assignments')->assertOk()
            ->assertSee('1 of 10 subjects assigned')->assertSee('data-unassigned', false)
            ->assertSee('9 curriculum subjects without a teacher this year')
            ->assertSee('Change teacher')
            ->assertSeeInOrder([$this->teacherA->user->name, 'Grade 9-A · Mathematics'])
            ->assertSee('Homeroom: Grade 9-A');
        $this->asRegistrar()->get('/registrar/sections')->assertOk()->assertSee('1 / 10');
    }

    public function test_admin_principal_and_vp_read_classes_and_teachers_and_cannot_change_them(): void
    {
        $section = $this->section();
        $assignment = $this->assignment($section, 'MATH');
        $viewers = [
            'admin' => $this->makeStaff('admin', 'Admin', 'admin@test.local'),
            'principal' => $this->makeStaff('principal', 'Principal', 'principal@test.local'),
            'vp_academic' => $this->makeStaff('vp_academic', 'VP_Academic', 'vp@test.local'),
        ];

        foreach ($viewers as $portal => $staff) {
            $this->actingAs($staff->user)->get("/{$portal}/classes")->assertOk()
                ->assertSee('Classes &amp; Teachers', false)->assertSee('Grade 9-A')->assertSee('Mathematics')
                ->assertSee('data-unassigned', false)->assertDontSee('Change teacher')->assertDontSee('/registrar/', false);
            // None of the Registrar's routes.
            $this->actingAs($staff->user)->post('/registrar/teaching-assignments', ['section_id' => $section->id, 'subject_id' => $this->subject('ENG')->id, 'teacher_id' => $this->teacherA->id])->assertForbidden();
            $this->actingAs($staff->user)->delete("/registrar/teaching-assignments/{$assignment->id}")->assertForbidden();
            $this->actingAs($staff->user)->post('/registrar/sections', ['grade_level_id' => $this->level('9'), 'letter' => 'B'])->assertForbidden();
        }

        // The Admin's override and the VP's assignment form are gone.
        $this->actingAs($viewers['admin']->user)->get('/admin/teacher-assignments')->assertRedirect('/admin/classes');
        $this->actingAs($viewers['admin']->user)->post('/admin/teacher-assignments/set', [])->assertNotFound();
        $this->actingAs($viewers['vp_academic']->user)->post('/vp_academic/assignments', [])->assertNotFound();
        $this->actingAs($viewers['vp_academic']->user)->get('/vp_academic/subjects')->assertOk()->assertDontSee('vp_academic/assignments');
        $this->assertSame(1, TeachingAssignment::count());

        $this->actingAs($this->teacherA->user)->get('/admin/classes')->assertForbidden();
    }

    public function test_other_roles_cannot_use_the_registrar_class_management_routes(): void
    {
        $section = $this->section();

        foreach ([
            ['get', "/registrar/sections/{$section->id}"],
            ['delete', "/registrar/sections/{$section->id}"],
            ['post', "/registrar/sections/{$section->id}/archive"],
            ['put', "/registrar/sections/{$section->id}/assignments"],
            ['post', '/registrar/sections/copy-previous-year'],
            ['get', '/registrar/teaching-assignments'],
        ] as [$method, $url]) {
            $this->actingAs($this->teacherA->user)->{$method}($url)->assertForbidden();
        }

        $this->assertDatabaseHas('sections', ['id' => $section->id, 'archived_at' => null]);
    }

    public function test_the_assignments_migration_refuses_to_roll_back_once_an_assignment_has_ended(): void
    {
        $assignment = $this->assignment($this->section(), 'MATH');
        $assignment->update(['ended_on' => today()]);
        $migration = require database_path('migrations/2027_01_05_090100_add_dates_to_teaching_assignments.php');

        try {
            $migration->down();
            $this->fail('The rollback should have been refused.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Not rolled back: 1 ended teaching assignment(s) would be lost', $e->getMessage());
        }
        $this->assertSame(1, TeachingAssignment::count());
    }
}
