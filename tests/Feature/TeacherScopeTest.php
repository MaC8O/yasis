<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Announcement;
use App\Models\Assessment;
use App\Models\AssessmentCategory;
use App\Models\AttendanceRecord;
use App\Models\Department;
use App\Models\Enrollment;
use App\Models\Grade;
use App\Models\GradeChangeRequest;
use App\Models\GradeLevel;
use App\Models\LessonPlan;
use App\Models\PersonalityRating;
use App\Models\ReportAcknowledgement;
use App\Models\Section;
use App\Models\StaffProfile;
use App\Models\Student;
use App\Models\Subject;
use App\Models\SubjectStatus;
use App\Models\TeachingAssignment;
use App\Models\Term;
use App\Services\TeachingAssignmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * Phase 11b: one place (TeacherScope) decides a teacher's classes: this school year's open
 * assignments and homeroom classes. Every save is checked for the four cases: the assigned teacher
 * (allowed), a teacher of another class (QA #4), the same teacher in the class they had last year,
 * and the teacher after their assignment ended (the new teacher is allowed). Small fixtures with a
 * rolled-over year. Invented names only.
 */
class TeacherScopeTest extends TestCase
{
    use RefreshDatabase, SeedsCoreData;

    private StaffProfile $a;          // teaches Maths and SUPW in 9-A this year; had 8-A (homeroom, Maths, SUPW) last year

    private StaffProfile $b;          // teaches Maths and SUPW in 9-B: another class

    private StaffProfile $homeroom;   // homeroom teacher of 9-A

    private StaffProfile $next;       // takes over from A, or from the homeroom teacher

    private StaffProfile $registrar;

    private Term $term;

    private Term $lastTerm;

    private Section $nineA;

    private Section $nineB;

    private Section $lastEightA;

    private Student $pupil;

    private Student $pupilB;

    private TeachingAssignment $aMaths;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        Storage::fake('lesson_plans');
        $department = Department::create(['name' => 'High School', 'level' => 'Secondary']);
        $current = AcademicYear::create(['year_label' => '2026-2027', 'is_active' => true]);
        $last = AcademicYear::create(['year_label' => '2025-2026', 'is_active' => false]);
        // One term a year, so it is also the year's last (personality ratings).
        $this->term = Term::create(['academic_year_id' => $current->id, 'name' => 'Term 1', 'sequence' => 1, 'start_date' => today()->subWeeks(2), 'end_date' => today()->addWeeks(7)]);
        // Last year's term is left unlocked: the refusals below come from the scope, not from a lock.
        $this->lastTerm = Term::create(['academic_year_id' => $last->id, 'name' => 'Term 1', 'sequence' => 1, 'start_date' => today()->subYear()->subWeeks(2), 'end_date' => today()->subYear()->addWeeks(7)]);

        $this->a = $this->makeStaff('teacher', 'Teacher', 'a@test.local');
        $this->b = $this->makeStaff('teacher', 'Teacher', 'b@test.local');
        $this->homeroom = $this->makeStaff('teacher', 'Teacher', 'homeroom@test.local');
        $this->next = $this->makeStaff('teacher', 'Teacher', 'next@test.local');
        $this->registrar = $this->makeStaff('registrar', 'Registrar', 'registrar@test.local');

        $class = fn (AcademicYear $year, string $code, string $letter, ?StaffProfile $homeroom) => Section::create([
            'academic_year_id' => $year->id, 'department_id' => $department->id, 'grade_level_id' => GradeLevel::where('code', $code)->value('id'),
            'letter' => $letter, 'name' => "Grade {$code}-{$letter}", 'capacity' => 30, 'homeroom_teacher_id' => $homeroom?->id,
        ]);
        $this->nineA = $class($current, '9', 'A', $this->homeroom);
        $this->nineB = $class($current, '9', 'B', $this->b);
        $this->lastEightA = $class($last, '8', 'A', $this->a);

        $teach = fn (Section $s, string $code, StaffProfile $t) => TeachingAssignment::create(['section_id' => $s->id, 'subject_id' => $this->subject($code)->id, 'teacher_id' => $t->id]);
        $this->aMaths = $teach($this->nineA, 'MATH', $this->a);
        $teach($this->nineA, 'SUPW', $this->a);
        $teach($this->nineB, 'MATH', $this->b);
        $teach($this->nineB, 'SUPW', $this->b);
        $teach($this->lastEightA, 'MATH', $this->a);
        $teach($this->lastEightA, 'SUPW', $this->a);

        $this->pupil = $this->student('Invented Pupil');
        $this->pupilB = $this->student('Invented Other Pupil');
        Enrollment::create(['student_id' => $this->pupil->id, 'section_id' => $this->lastEightA->id, 'status' => 'Active']);
        Enrollment::create(['student_id' => $this->pupil->id, 'section_id' => $this->nineA->id, 'status' => 'Active']);
        Enrollment::create(['student_id' => $this->pupilB->id, 'section_id' => $this->nineB->id, 'status' => 'Active']);
    }

    // --- Fixtures -------------------------------------------------------------------------------------

    private function subject(string $code): Subject
    {
        return Subject::where('code', $code)->firstOrFail();
    }

    private function student(string $name): Student
    {
        return Student::create([
            'student_id_number' => 'S-'.fake()->unique()->numberBetween(1000, 99999), 'name' => $name, 'date_of_birth' => now()->subYears(14),
            'gender' => 'F', 'department_id' => Department::value('id'), 'enrollment_status' => 'Enrolled', 'admission_date' => now()->subYears(2),
        ]);
    }

    private function as(StaffProfile $teacher)
    {
        return $this->actingAs($teacher->user);
    }

    /** The Registrar hands 9-A Maths from A to the next teacher today (11a). */
    private function handOver(): TeachingAssignment
    {
        return app(TeachingAssignmentService::class)->changeTeacher($this->aMaths, $this->next->id, $this->registrar->user);
    }

    /** Both of A's subjects in 9-A go to the next teacher: A has nothing left in the class. */
    private function handOverAll(): void
    {
        if (! $this->aMaths->fresh()->isEnded()) {
            $this->handOver();
        }
        app(TeachingAssignmentService::class)->changeTeacher(
            TeachingAssignment::current()->where('section_id', $this->nineA->id)->where('subject_id', $this->subject('SUPW')->id)->sole(), $this->next->id, $this->registrar->user);
    }

    private function category(Section $section, Term $term, string $code = 'MATH'): AssessmentCategory
    {
        return AssessmentCategory::create(['section_id' => $section->id, 'subject_id' => $this->subject($code)->id, 'term_id' => $term->id, 'name' => 'Quiz', 'weight_pct' => 100]);
    }

    private function item(Section $section, Term $term): Assessment
    {
        return Assessment::create(['category_id' => $this->category($section, $term)->id, 'name' => 'Quiz 1', 'max_score' => 20]);
    }

    // --- Saves ----------------------------------------------------------------------------------------

    public function test_gradebook_items(): void
    {
        [$here, $other, $lastYear] = [$this->category($this->nineA, $this->term), $this->category($this->nineB, $this->term), $this->category($this->lastEightA, $this->lastTerm)];
        $add = fn (StaffProfile $t, AssessmentCategory $c) => $this->as($t)->post('/teacher/gradebook/assessments', ['category_id' => $c->id, 'name' => 'Quiz 2', 'max_score' => 10]);

        $add($this->a, $here)->assertSessionHasNoErrors()->assertRedirect();
        $add($this->a, $other)->assertForbidden();
        $add($this->a, $lastYear)->assertForbidden();
        $this->assertSame(1, Assessment::count());

        $this->handOver();
        $add($this->a, $here)->assertForbidden();
        $add($this->next, $here)->assertRedirect();
        $this->assertSame(2, Assessment::count());
    }

    public function test_marks(): void
    {
        [$here, $other, $lastYear] = [$this->item($this->nineA, $this->term), $this->item($this->nineB, $this->term), $this->item($this->lastEightA, $this->lastTerm)];
        $save = fn (StaffProfile $t, Section $s, Term $term, Assessment $i, Student $st, int $score) => $this->as($t)->post('/teacher/gradebook/scores', [
            'section_id' => $s->id, 'subject_id' => $this->subject('MATH')->id, 'term_id' => $term->id, 'scores' => [$i->id => [$st->id => $score]],
        ]);

        $save($this->a, $this->nineA, $this->term, $here, $this->pupil, 15)->assertSessionHas('status', 'Gradebook saved.');
        $save($this->a, $this->nineB, $this->term, $other, $this->pupilB, 15)->assertForbidden();   // QA #4: another teacher's class
        $save($this->a, $this->lastEightA, $this->lastTerm, $lastYear, $this->pupil, 15)->assertForbidden();
        $this->assertSame(1, Grade::count());

        $this->handOver();
        $save($this->a, $this->nineA, $this->term, $here, $this->pupil, 18)->assertForbidden();
        $this->assertSame('15.00', (string) Grade::sole()->score);
        $save($this->next, $this->nineA, $this->term, $here, $this->pupil, 18)->assertSessionHas('status');
        $this->assertSame('18.00', (string) Grade::sole()->score, 'the new teacher edits the class and subject\'s marks');
    }

    public function test_supw_words(): void
    {
        $save = fn (StaffProfile $t, Section $s, Term $term, Student $st) => $this->as($t)->put('/teacher/gradebook/words', [
            'section_id' => $s->id, 'subject_id' => $this->subject('SUPW')->id, 'term_id' => $term->id, 'words' => [$st->id => 'Pass'],
        ]);

        $save($this->a, $this->nineA, $this->term, $this->pupil)->assertSessionHas('status');
        $save($this->a, $this->nineB, $this->term, $this->pupilB)->assertForbidden();
        $save($this->a, $this->lastEightA, $this->lastTerm, $this->pupil)->assertForbidden();
        $this->assertSame(1, SubjectStatus::count());

        app(TeachingAssignmentService::class)->changeTeacher(TeachingAssignment::current()->where('section_id', $this->nineA->id)->where('subject_id', $this->subject('SUPW')->id)->sole(), $this->next->id, $this->registrar->user);
        $save($this->a, $this->nineA, $this->term, $this->pupil)->assertForbidden();
        $save($this->next, $this->nineA, $this->term, $this->pupil)->assertSessionHas('status');
    }

    public function test_personality_ratings(): void
    {
        $rate = fn (StaffProfile $t, Section $s, Term $term) => $this->as($t)->put("/report-cards/{$s->id}/{$term->id}/personality", [
            'ratings' => [$this->pupil->id => ['creative_thinking' => 'A']],
        ]);

        $rate($this->homeroom, $this->nineA, $this->term)->assertSessionHas('status');
        $rate($this->b, $this->nineA, $this->term)->assertForbidden();
        $rate($this->a, $this->lastEightA, $this->lastTerm)->assertForbidden();   // A's homeroom class last year
        $this->assertSame(1, PersonalityRating::count());

        // A homeroom change (in place, decision H): the old homeroom teacher is out at once.
        $this->nineA->update(['homeroom_teacher_id' => $this->next->id]);
        $rate($this->homeroom, $this->nineA, $this->term)->assertForbidden();
        $rate($this->next, $this->nineA, $this->term)->assertSessionHas('status');
    }

    public function test_attendance(): void
    {
        $take = fn (StaffProfile $t, Section $s, Term $term, Student $st, ?string $date = null) => $this->as($t)->post('/teacher/attendance', [
            'section_id' => $s->id, 'attendance_date' => $date ?? today()->toDateString(), 'term_id' => $term->id,
            'statuses' => [['student_id' => $st->id, 'status' => 'Present']],
        ]);

        $take($this->a, $this->nineA, $this->term, $this->pupil)->assertSessionHas('status');            // a subject teacher of the class
        $take($this->homeroom, $this->nineA, $this->term, $this->pupil)->assertSessionHas('status');     // its homeroom teacher
        $take($this->a, $this->nineB, $this->term, $this->pupilB)->assertForbidden();
        $take($this->a, $this->lastEightA, $this->lastTerm, $this->pupil, $this->lastTerm->start_date->toDateString())->assertForbidden();
        $take($this->a, $this->nineA, $this->lastTerm, $this->pupil)->assertForbidden();                 // a term of another year
        $this->assertSame(1, AttendanceRecord::count());

        $this->handOver();
        $take($this->a, $this->nineA, $this->term, $this->pupil)->assertSessionHas('status');   // still teaches SUPW there after Maths is handed over…
        $this->handOverAll();   // …and nothing once both are
        $take($this->a, $this->nineA, $this->term, $this->pupil)->assertForbidden();
        $take($this->next, $this->nineA, $this->term, $this->pupil)->assertSessionHas('status');
    }

    public function test_lesson_plans(): void
    {
        $pdf = function (): UploadedFile {
            $path = tempnam(sys_get_temp_dir(), 'lp');
            file_put_contents($path, "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n");

            return new UploadedFile($path, 'plan.pdf', null, null, true);
        };
        $upload = fn (StaffProfile $t, TeachingAssignment $as, Term $term) => $this->as($t)->post(route('lesson-plans.store'), [
            'teaching_assignment_id' => $as->id, 'term_id' => $term->id, 'title' => 'Week 1', 'note' => 'Invented.', 'file' => $pdf(),
        ]);
        $bMaths = TeachingAssignment::where('teacher_id', $this->b->id)->where('section_id', $this->nineB->id)->where('subject_id', $this->subject('MATH')->id)->sole();
        $lastYear = TeachingAssignment::where('section_id', $this->lastEightA->id)->where('subject_id', $this->subject('MATH')->id)->sole();

        $upload($this->a, $this->aMaths, $this->term)->assertRedirect();
        $this->assertSame(1, LessonPlan::count());
        $upload($this->a, $bMaths, $this->term)->assertForbidden();
        $upload($this->a, $lastYear, $this->lastTerm)->assertForbidden();
        $this->assertSame(1, LessonPlan::count());

        $new = $this->handOver();
        $upload($this->a, $this->aMaths->fresh(), $this->term)->assertForbidden();
        $upload($this->next, $new, $this->term)->assertRedirect();
        $this->assertSame(2, LessonPlan::count());
    }

    public function test_announcements(): void
    {
        $post = fn (StaffProfile $t, Section $s) => $this->as($t)->post('/teacher/announcements', ['section_id' => $s->id, 'title' => 'Invented notice', 'body' => 'Invented.']);

        $post($this->a, $this->nineA)->assertSessionHas('status');
        $post($this->a, $this->nineB)->assertForbidden();
        $post($this->a, $this->lastEightA)->assertForbidden();
        $this->assertSame(1, Announcement::count());

        $this->handOverAll();
        $post($this->a, $this->nineA)->assertForbidden();
        $post($this->next, $this->nineA)->assertSessionHas('status');
    }

    public function test_report_comments_notices_and_confirmation_are_this_years_homeroom_only(): void
    {
        $comment = fn (StaffProfile $t, Term $term) => $this->as($t)->post('/teacher/gradebook/comments', ['student_id' => $this->pupil->id, 'term_id' => $term->id, 'comment' => 'Invented comment.']);
        $comment($this->homeroom, $this->term)->assertSessionHas('status');
        $comment($this->a, $this->lastTerm)->assertForbidden();   // the pupil's homeroom teacher last year
        $comment($this->b, $this->term)->assertSessionHas('warning')->assertSessionMissing('status');   // homeroom of 9-B only
        $this->assertSame(1, \App\Models\ReportCardComment::count());

        // Confirmation, once the terms are locked: last year's cards can't be confirmed after the rollover.
        Term::query()->update(['is_locked' => true]);
        $confirm = fn (StaffProfile $t, Section $s, Term $term) => $this->as($t)->post("/report-cards/{$s->id}/{$term->id}/confirm");
        $confirm($this->a, $this->lastEightA, $this->lastTerm)->assertForbidden();
        $confirm($this->b, $this->nineA, $this->term)->assertForbidden();
        $confirm($this->homeroom, $this->nineA, $this->term)->assertSessionHas('status');
        $this->assertSame(1, ReportAcknowledgement::where('role', ReportAcknowledgement::CLASS_TEACHER)->count());
    }

    public function test_grade_change_requests(): void
    {
        $item = $this->item($this->nineA, $this->term);
        $lastItem = $this->item($this->lastEightA, $this->lastTerm);
        Term::query()->update(['is_locked' => true]);
        $ask = fn (StaffProfile $t, Assessment $i) => $this->as($t)->post('/teacher/gradebook/change-requests', ['assessment_id' => $i->id, 'student_id' => $this->pupil->id, 'new_score' => 12, 'reason' => 'Invented.']);

        $ask($this->b, $item)->assertForbidden();
        $ask($this->a, $lastItem)->assertForbidden();
        $ask($this->a, $item)->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(1, GradeChangeRequest::count());

        GradeChangeRequest::query()->update(['status' => 'Rejected']);   // out of the queue, so a new request is possible
        $this->handOver();
        $ask($this->a, $item)->assertForbidden();
        $ask($this->next, $item)->assertSessionHasNoErrors()->assertRedirect();
    }

    // --- Lists and the read-only gradebook ------------------------------------------------------------

    public function test_last_years_homeroom_class_is_on_no_teacher_list(): void
    {
        foreach (['/teacher/dashboard', '/teacher/classes', '/teacher/attendance', '/teacher/gradebook', '/teacher/announcements'] as $page) {
            $this->as($this->a)->get($page)->assertOk()->assertSee('Grade 9-A')->assertDontSee('Grade 8-A');
        }
        $this->as($this->a)->get("/teacher/attendance?section={$this->lastEightA->id}")->assertOk()->assertDontSee('Grade 8-A');
    }

    public function test_after_a_change_the_old_teacher_reads_the_gradebook_and_cannot_save(): void
    {
        $item = $this->item($this->nineA, $this->term);
        Grade::create(['assessment_id' => $item->id, 'student_id' => $this->pupil->id, 'score' => 14, 'entered_by' => $this->a->id]);
        $new = $this->handOver();

        // A still teaches SUPW in 9-A; Maths is under "Earlier this year (read-only)".
        $this->as($this->a)->get("/teacher/gradebook?assignment={$this->aMaths->id}")->assertOk()
            ->assertSee('Earlier this year (read-only)')->assertSee('data-read-only', false)
            ->assertSee('Another teacher has it now')->assertDontSee('Save scores')->assertDontSee('Bulk import scores');
        $this->as($this->a)->get("/teacher/gradebook/assessments/{$item->id}/scores")->assertForbidden();

        $this->as($this->next)->get("/teacher/gradebook?assignment={$new->id}")->assertOk()
            ->assertSee('Save scores')->assertDontSee('data-read-only', false);
        // A teacher who never taught it gets nothing.
        $this->as($this->b)->get("/teacher/gradebook?assignment={$this->aMaths->id}")->assertOk()->assertDontSee('Grade 9-A');
    }

    // --- The Principal --------------------------------------------------------------------------------

    public function test_the_principal_is_shown_last_years_unconfirmed_classes_when_releasing(): void
    {
        \App\Models\ReportRule::where('key', 'registrar_review')->update(['value' => 'warn']); // the Registrar's check is RegistrarReviewTest's
        $principal = $this->makeStaff('principal', 'Principal', 'principal@test.local');
        $this->lastTerm->update(['is_locked' => true]);
        Enrollment::where('section_id', $this->lastEightA->id)->update(['status' => 'Completed']);   // promoted: not on the "active" roster any more

        $this->actingAs($principal->user)->get('/principal/governance')->assertOk()
            ->assertSee('data-unconfirmed-last-year', false)->assertSee('Grade 8-A, Term 1: 1 of 1 unconfirmed');
        $this->term->update(['is_locked' => true]);
        $this->actingAs($principal->user)->post("/principal/governance/terms/{$this->term->id}/release")
            ->assertSessionHas('warning', fn ($w) => str_contains(implode(' ', (array) $w), 'From 2025-2026, these classes still have report cards their class teacher never confirmed, and they can no longer be confirmed: Grade 8-A, Term 1 (1 of 1).'));
    }
}
