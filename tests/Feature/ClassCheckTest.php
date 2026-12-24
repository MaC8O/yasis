<?php

namespace Tests\Feature;

use App\Mail\AbsenceAlertMail;
use App\Models\AbsenceNotice;
use App\Models\AcademicYear;
use App\Models\Assessment;
use App\Models\AssessmentCategory;
use App\Models\AttendanceRecord;
use App\Models\AuditLog;
use App\Models\BehaviorCategory;
use App\Models\BehaviorReport;
use App\Models\Enrollment;
use App\Models\Grade;
use App\Models\GradeChangeRequest;
use App\Models\GradeLevel;
use App\Models\Guardian;
use App\Models\PersonalityRating;
use App\Models\ReportAcknowledgement;
use App\Models\ReportCardComment;
use App\Models\Section;
use App\Models\StaffProfile;
use App\Models\Student;
use App\Models\Subject;
use App\Models\SubjectStatus;
use App\Models\TeachingAssignment;
use App\Models\Term;
use App\Models\TermReopening;
use App\Models\User;
use App\Services\ClassCheck;
use App\Services\ClassPlacementService;
use App\Services\StudentLeavingService;
use App\Services\TeachingAssignmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * Every teacher action on a student checks on the server that the student is in a class the teacher
 * teaches or is homeroom teacher of, and records a refused attempt. A student who left (or moved)
 * while the page was open is named, the page keeps what was typed, and the rest can be saved.
 * Lesson attendance has its test in LessonAttendanceTest. Invented names only.
 */
class ClassCheckTest extends TestCase
{
    use RefreshDatabase, SeedsCoreData;

    private const REGISTER = '/teacher/attendance';

    private const GRADEBOOK = '/teacher/gradebook';

    private StaffProfile $teacher;    // Maths and SUPW in 9-A, and its homeroom teacher

    private StaffProfile $other;      // the same in 9-B

    private StaffProfile $registrar;

    private Term $term;

    private Section $nineA;

    private Section $nineB;

    private Student $stays;

    private Student $leaves;

    private Student $stranger;        // in 9-B, never in 9-A

    private Assessment $item;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->seedRoles();
        $department = $this->seedDepartment();
        $year = AcademicYear::create(['year_label' => '2026-2027', 'is_active' => true]);
        $this->term = Term::create(['academic_year_id' => $year->id, 'name' => 'Term 1', 'sequence' => 1, 'start_date' => today()->subWeeks(2), 'end_date' => today()->addWeeks(7)]);
        $this->teacher = $this->makeStaff('teacher', 'Teacher', 'a@test.local');
        $this->other = $this->makeStaff('teacher', 'Teacher', 'b@test.local');
        $this->registrar = $this->makeStaff('registrar', 'Registrar', 'registrar@test.local');
        foreach (['A' => $this->teacher, 'B' => $this->other] as $letter => $staff) {
            $section = Section::create(['academic_year_id' => $year->id, 'department_id' => $department->id, 'grade_level_id' => GradeLevel::where('code', '9')->value('id'),
                'letter' => $letter, 'name' => "Grade 9-{$letter}", 'capacity' => 30, 'homeroom_teacher_id' => $staff->id]);
            $this->{"nine{$letter}"} = $section;
            foreach (['MATH', 'SUPW'] as $code) {
                TeachingAssignment::create(['section_id' => $section->id, 'subject_id' => $this->subject($code), 'teacher_id' => $staff->id]);
            }
        }
        $this->stays = $this->pupil('Stays Pupil', $this->nineA);
        $this->leaves = $this->pupil('Leaves Pupil', $this->nineA);
        $this->stranger = $this->pupil('Stranger Pupil', $this->nineB);
        $category = AssessmentCategory::create(['section_id' => $this->nineA->id, 'subject_id' => $this->subject('MATH'), 'term_id' => $this->term->id, 'name' => 'Quiz', 'weight_pct' => 100]);
        $this->item = Assessment::create(['category_id' => $category->id, 'name' => 'Quiz 1', 'max_score' => 20]);
    }

    // --- Fixtures -------------------------------------------------------------------------------

    private function subject(string $code): int
    {
        return (int) Subject::where('code', $code)->value('id');
    }

    private function pupil(string $name, Section $section): Student
    {
        $student = Student::create(['student_id_number' => 'S-'.fake()->unique()->numberBetween(1000, 99999), 'name' => $name, 'date_of_birth' => now()->subYears(14),
            'gender' => 'F', 'department_id' => $section->department_id, 'enrollment_status' => 'Enrolled', 'admission_date' => now()->subYears(2)]);
        Enrollment::create(['student_id' => $student->id, 'section_id' => $section->id, 'status' => 'Active']);
        $user = User::create(['name' => "Parent of {$name}", 'email' => str($name)->slug().'@family.test', 'password' => Hash::make('password'), 'status' => 'Active']);
        $user->assignRole('guardian');
        $guardian = Guardian::create(['user_id' => $user->id, 'name' => $user->name, 'relationship' => 'Mother']);
        $student->guardians()->attach($guardian->id, ['is_primary' => true]);

        return $student;
    }

    /** The student leaves with yesterday as their last school day, while the teacher's page is open. */
    private function leave(Student $student): void
    {
        app(StudentLeavingService::class)->leave($this->registrar->user, $student->fresh(), 'Transferred', today()->subDay());
        DB::table('notifications')->delete();   // the teachers' own notice about the leaving
    }

    private function as(StaffProfile $staff, string $from = self::GRADEBOOK)
    {
        return $this->actingAs($staff->user)->from($from);
    }

    /** Exactly one refused attempt in the audit log since the last call, with ids and never a name. */
    private function assertRefusalRecorded(string $action, string $tried, array $students, ?StaffProfile $by = null): void
    {
        $log = AuditLog::where('action', 'like', 'Refused: %')->get();
        $this->assertCount(1, $log, "{$tried}: one entry");
        $entry = $log->first();
        $this->assertSame([$action, $tried, ($by ?? $this->teacher)->id], [$entry->action, $entry->details['tried'], $entry->user_id]);
        $this->assertEqualsCanonicalizing(collect($students)->pluck('id')->all(), $entry->details['student_ids'] ?? []);
        $this->assertStringNotContainsString('Pupil', json_encode($entry->details));
        AuditLog::where('id', $entry->id)->update(['action' => 'seen']);   // test data only
    }

    private function register(StaffProfile $by, array $rows, ?Section $section = null)
    {
        return $this->as($by, self::REGISTER)->post(self::REGISTER, ['section_id' => ($section ?? $this->nineA)->id, 'attendance_date' => today()->toDateString(), 'term_id' => $this->term->id,
            'statuses' => collect($rows)->map(fn ($r) => ['student_id' => $r[0]->id, 'status' => $r[1], 'remark' => $r[2] ?? null])->all()]);
    }

    // --- The daily register -----------------------------------------------------------------------

    public function test_a_refused_register_saves_nothing_and_tells_no_family(): void
    {
        $rows = [[$this->stays, 'Absent', 'No call yet'], [$this->stranger, 'Absent']];
        $this->register($this->teacher, $rows)->assertRedirect(self::REGISTER)
            ->assertSessionHas('warning', fn ($w) => str_starts_with($w, "1 student in this save isn't in Grade 9-A. Nothing was saved.") && ! str_contains($w, 'Stranger'));
        $this->assertRefusalRecorded(ClassCheck::NOT_IN_CLASS, 'Daily register', [$this->stranger]);

        // Another teacher's class, with that class's own students.
        $this->register($this->teacher, [[$this->stranger, 'Absent']], $this->nineB)->assertForbidden();
        $this->assertRefusalRecorded(ClassCheck::NOT_THEIR_CLASS, 'Daily register', [$this->stranger]);

        // The student left while the page was open.
        $this->leave($this->leaves);
        $this->register($this->teacher, [[$this->stays, 'Absent', 'No call yet'], [$this->leaves, 'Absent']])->assertSessionHas('warning');
        $this->assertRefusalRecorded(ClassCheck::NOT_IN_CLASS, 'Daily register', [$this->leaves]);

        $this->assertSame(0, AttendanceRecord::count());
        Mail::assertNothingOutgoing();
        $this->assertSame(0, DB::table('notifications')->count());

        // The same save without them: now, and only now, the one family is told.
        $this->register($this->teacher, [[$this->stays, 'Absent', 'No call yet']])->assertSessionHas('status');
        Mail::assertOutgoingCount(1);
        Mail::assertSent(AbsenceAlertMail::class, fn ($mail) => $mail->hasTo('stays-pupil@family.test'));
    }

    public function test_the_register_keeps_what_was_typed_names_the_student_and_saves_the_rest(): void
    {
        $third = $this->pupil('Third Pupil', $this->nineA);
        $this->leave($this->leaves);
        $page = $this->followingRedirects()->register($this->teacher, [[$this->leaves, 'Absent', 'Phoned at 8'], [$this->stays, 'Tardy', 'Bus was late'], [$third, 'Excused', 'Clinic']])->assertOk()
            ->assertSee('Leaves Pupil left the school. Their last school day was '.today()->subDay()->format('j M Y').'. Nothing was saved. Everything else you entered is still on the page: check it and save again.')
            ->assertSeeInOrder(['data-not-saved', 'Leaves Pupil:', 'Absent · Phoned at 8'], false)
            ->assertSee('Bus was late')->assertSee('Clinic')->getContent();
        $this->assertMatchesRegularExpression('/value="Tardy"\s+checked/', $page);
        $this->assertStringNotContainsString('name="statuses[2]', $page, 'only the two who are on the list');

        $this->register($this->teacher, [[$this->stays, 'Tardy', 'Bus was late'], [$third, 'Excused', 'Clinic']])->assertSessionHas('status');
        $this->assertSame(['Bus was late', 'Clinic'], AttendanceRecord::orderBy('student_id')->pluck('remark')->all());
        // A plain visit afterwards shows what is saved, and another day nothing of it.
        $this->get(self::REGISTER.'?date='.today()->subDay()->toDateString())->assertOk()->assertDontSee('Bus was late');
        // On their last school day they are still on the list.
        $this->as($this->teacher, self::REGISTER)->post(self::REGISTER, ['section_id' => $this->nineA->id, 'attendance_date' => today()->subDay()->toDateString(), 'term_id' => $this->term->id,
            'statuses' => [['student_id' => $this->leaves->id, 'status' => 'Present']]])->assertSessionHas('status');
    }

    public function test_a_student_moved_to_another_class_is_named_too(): void
    {
        app(ClassPlacementService::class)->move($this->registrar->user, [$this->leaves->id], $this->nineB);
        $this->register($this->teacher, [[$this->leaves, 'Present']])->assertSessionHas('warning', fn ($w) => str_starts_with($w, 'Leaves Pupil is no longer in Grade 9-A. Nothing was saved.'));
        $this->assertRefusalRecorded(ClassCheck::NOT_IN_CLASS, 'Daily register', [$this->leaves]);
        // Left later, from the new class: the old class's teacher isn't told when.
        $this->leave($this->leaves);
        $this->register($this->teacher, [[$this->leaves, 'Present']])->assertSessionHas('warning', fn ($w) => str_starts_with($w, 'Leaves Pupil is no longer in Grade 9-A.'));
    }

    public function test_a_wrong_row_never_names_a_student_of_another_class(): void
    {
        $this->register($this->teacher, [[$this->stranger, 'Nonsense'], [$this->stays, 'Nonsense']])
            ->assertSessionHasErrors(['statuses.0.status' => 'Choose Present, Absent, Late or Excused for one student.', 'statuses.1.status' => 'Choose Present, Absent, Late or Excused for Stays Pupil.']);
    }

    // --- Absence notices ----------------------------------------------------------------------------

    public function test_absence_notices(): void
    {
        $notice = AbsenceNotice::create(['student_id' => $this->stranger->id, 'guardian_id' => $this->stranger->guardians()->value('guardians.id'), 'from_date' => today(), 'to_date' => today(), 'reason' => 'Invented', 'status' => 'Submitted']);
        foreach (['acknowledge' => 'Acknowledge an absence notice', 'excuse' => 'Excuse days from an absence notice'] as $url => $tried) {
            $this->as($this->teacher)->post("/teacher/attendance/notices/{$notice->id}/{$url}")->assertForbidden();
            $this->assertRefusalRecorded(ClassCheck::NOT_IN_CLASS, $tried, [$this->stranger]);
        }
        $this->assertSame('Submitted', $notice->fresh()->status);

        // An old place in the class doesn't count, and the page doesn't offer the notice.
        Enrollment::create(['student_id' => $this->stranger->id, 'section_id' => $this->nineA->id, 'status' => 'Withdrawn']);
        $this->as($this->teacher)->post("/teacher/attendance/notices/{$notice->id}/acknowledge")->assertForbidden();
        $this->assertRefusalRecorded(ClassCheck::NOT_IN_CLASS, 'Acknowledge an absence notice', [$this->stranger]);
        $this->get(self::REGISTER)->assertOk()->assertDontSee('Stranger Pupil');
        $this->as($this->other)->get(self::REGISTER)->assertOk()->assertSee('Stranger Pupil');
        $this->post("/teacher/attendance/notices/{$notice->id}/acknowledge")->assertSessionHas('status');

        // A subject teacher of the class isn't offered what only its homeroom teacher can do.
        $notice->update(['status' => 'Submitted']);
        TeachingAssignment::create(['section_id' => $this->nineB->id, 'subject_id' => $this->subject('ENG'), 'teacher_id' => $this->teacher->id]);
        $this->as($this->teacher)->get(self::REGISTER."?section={$this->nineB->id}")->assertOk()->assertSee('Stranger Pupil')->assertDontSee('Acknowledge below');
    }

    // --- Marks ---------------------------------------------------------------------------------------

    public function test_the_score_grid(): void
    {
        $save = fn (array $scores, ?StaffProfile $by = null) => $this->as($by ?? $this->teacher, self::GRADEBOOK."?section={$this->nineA->id}&subject={$this->subject('MATH')}")->post('/teacher/gradebook/scores',
            ['section_id' => $this->nineA->id, 'subject_id' => $this->subject('MATH'), 'term_id' => $this->term->id, 'scores' => [$this->item->id => $scores]]);

        $save([$this->stays->id => 15, $this->stranger->id => 15])->assertSessionHas('warning', fn ($w) => ! str_contains($w, 'Stranger'));
        $this->assertRefusalRecorded(ClassCheck::NOT_IN_CLASS, 'Scores', [$this->stranger]);
        $save([$this->stays->id => 15], $this->other)->assertForbidden();
        $this->assertRefusalRecorded(ClassCheck::NOT_THEIR_CLASS, 'Scores', [$this->stays], $this->other);

        $this->leave($this->leaves);
        $this->followingRedirects();
        $save([$this->stays->id => 13.5, $this->leaves->id => 12])->assertOk()->assertSee('Leaves Pupil left the school.')->assertSee('Quiz 1: 12')
            ->assertSee('\u0022'.$this->stays->id.'\u0022:13.5', false);
        $this->assertRefusalRecorded(ClassCheck::NOT_IN_CLASS, 'Scores', [$this->leaves]);
        $this->assertSame(0, Grade::count());
        $this->followingRedirects();
        $save([$this->stays->id => 13.5])->assertOk()->assertSee('Gradebook saved.');
        $this->assertSame([$this->stays->id], Grade::pluck('student_id')->all());
    }

    public function test_an_item_of_another_class_is_refused_and_recorded(): void
    {
        $category = AssessmentCategory::create(['section_id' => $this->nineB->id, 'subject_id' => $this->subject('MATH'), 'term_id' => $this->term->id, 'name' => 'Quiz', 'weight_pct' => 100]);
        $theirs = Assessment::create(['category_id' => $category->id, 'name' => 'Quiz B', 'max_score' => 20]);
        $this->as($this->teacher)->post('/teacher/gradebook/scores', ['section_id' => $this->nineA->id, 'subject_id' => $this->subject('MATH'), 'term_id' => $this->term->id,
            'scores' => [$theirs->id => [$this->stays->id => 5]]])->assertForbidden();
        $this->assertRefusalRecorded(ClassCheck::NOT_THEIR_CLASS, 'Scores', [$this->stays]);
        $this->assertSame(0, Grade::count());
    }

    public function test_a_locked_terms_mark_cant_be_changed_by_posting_an_open_term(): void
    {
        Grade::create(['assessment_id' => $this->item->id, 'student_id' => $this->stays->id, 'score' => 8, 'entered_by' => $this->teacher->id]);
        $this->term->update(['is_locked' => true]);
        $open = Term::create(['academic_year_id' => $this->term->academic_year_id, 'name' => 'Term 2', 'sequence' => 2, 'start_date' => today()->addWeeks(8), 'end_date' => today()->addWeeks(16)]);
        $this->as($this->teacher)->post('/teacher/gradebook/scores', ['section_id' => $this->nineA->id, 'subject_id' => $this->subject('MATH'), 'term_id' => $open->id,
            'scores' => [$this->item->id => [$this->stays->id => 20]]])->assertForbidden();
        $this->assertSame(8.0, (float) Grade::sole()->score);
        $this->assertRefusalRecorded(ClassCheck::NOT_THEIR_CLASS, 'Scores', [$this->stays]);
    }

    public function test_a_refusal_for_a_locked_term_doesnt_show_typed_scores_as_the_saved_ones(): void
    {
        Grade::create(['assessment_id' => $this->item->id, 'student_id' => $this->stays->id, 'score' => 8, 'entered_by' => $this->teacher->id]);
        $this->term->update(['is_locked' => true]);   // while the page was open
        $this->followingRedirects()->as($this->teacher, self::GRADEBOOK."?section={$this->nineA->id}&subject={$this->subject('MATH')}")->post('/teacher/gradebook/scores',
            ['section_id' => $this->nineA->id, 'subject_id' => $this->subject('MATH'), 'term_id' => $this->term->id, 'scores' => [$this->item->id => [$this->stays->id => 18.25]]])
            ->assertOk()->assertDontSee('18.25')->assertSee('\u0022'.$this->stays->id.'\u0022:8', false);
    }

    public function test_one_items_scores(): void
    {
        $url = "/teacher/gradebook/assessments/{$this->item->id}/scores";
        $save = fn (array $scores, ?StaffProfile $by = null) => $this->as($by ?? $this->teacher, $url)->put($url, ['item' => $this->item->id, 'scores' => $scores]);

        $save([$this->stranger->id => 15])->assertSessionHas('warning', fn ($w) => ! str_contains($w, 'Stranger'));
        $this->assertRefusalRecorded(ClassCheck::NOT_IN_CLASS, 'Scores for one item', [$this->stranger]);
        $save([$this->stays->id => 15], $this->other)->assertForbidden();
        $this->assertRefusalRecorded(ClassCheck::NOT_THEIR_CLASS, 'Scores for one item', [$this->stays], $this->other);

        $this->leave($this->leaves);
        $this->followingRedirects();
        $save([$this->stays->id => 13.5, $this->leaves->id => 12])->assertOk()->assertSee('Leaves Pupil left the school.')->assertSee('value="13.5"', false);
        $this->assertRefusalRecorded(ClassCheck::NOT_IN_CLASS, 'Scores for one item', [$this->leaves]);
        $this->assertSame(0, Grade::count());
        $this->followingRedirects();
        $save([$this->stays->id => 13.5])->assertOk()->assertSee('Saved 1 score');
    }

    public function test_a_score_file_skips_other_classes_rows_and_records_it_once(): void
    {
        $second = $this->pupil('Second Stranger Pupil', $this->nineB);
        $file = fn () => UploadedFile::fake()->createWithContent('scores.csv', "student_id_number,name,score\n{$this->stays->student_id_number},x,15\n{$this->stranger->student_id_number},x,15\n{$second->student_id_number},x,9\nS-0,typo,9\n");
        $url = "/teacher/gradebook/assessments/{$this->item->id}/scores-import";

        $this->as($this->other)->post($url, ['file' => $file()])->assertForbidden();
        $this->assertRefusalRecorded(ClassCheck::NOT_THEIR_CLASS, 'Score file', [], $this->other);
        $this->as($this->teacher)->post($url, ['file' => $file()])->assertSessionHas('status', '1 score(s) imported, 0 skipped, 3 error(s).');
        $this->assertRefusalRecorded(ClassCheck::NOT_IN_CLASS, 'Score file', [$this->stranger, $second]);
        $this->assertSame([$this->stays->id], Grade::pluck('student_id')->all());
    }

    public function test_grade_change_requests(): void
    {
        $this->term->update(['is_locked' => true]);
        $ask = fn (Student $s, ?StaffProfile $by = null) => $this->as($by ?? $this->teacher, self::GRADEBOOK."?section={$this->nineA->id}&subject={$this->subject('MATH')}")
            ->post('/teacher/gradebook/change-requests', ['assessment_id' => $this->item->id, 'student_id' => $s->id, 'new_score' => 12, 'reason' => 'Invented reason']);

        $ask($this->stranger)->assertSessionHas('warning', fn ($w) => $w === "1 student in this save isn't in Grade 9-A. Nothing was saved.");
        $this->assertRefusalRecorded(ClassCheck::NOT_IN_CLASS, 'Grade change request', [$this->stranger]);
        $ask($this->stays, $this->other)->assertForbidden();
        $this->assertRefusalRecorded(ClassCheck::NOT_THEIR_CLASS, 'Grade change request', [$this->stays], $this->other);
        $this->assertSame(0, GradeChangeRequest::count());

        // Moved while the page was open: named, and no other student is picked for the typed score.
        $moved = $this->pupil('Moved Pupil', $this->nineA);
        app(ClassPlacementService::class)->move($this->registrar->user, [$moved->id], $this->nineB);
        $this->followingRedirects();
        $ask($moved)->assertOk()->assertSee('Moved Pupil is no longer in Grade 9-A. Nothing was saved. What you typed is shown below.')
            ->assertSee('Quiz 1: corrected score 12. Reason: Invented reason')->assertSee('<option value="" selected>Choose a student</option>', false)->assertSee('value="Invented reason"', false);
        $this->assertRefusalRecorded(ClassCheck::NOT_IN_CLASS, 'Grade change request', [$moved]);

        // One who left keeps their place in the locked term, so their mark can still be corrected.
        $this->leave($this->leaves);
        $this->followingRedirects();
        $ask($this->leaves)->assertOk()->assertSee('Grade-change request submitted');
        $request = GradeChangeRequest::sole();
        $this->as($this->other)->post("/teacher/gradebook/change-requests/{$request->id}/cancel")->assertForbidden();
        $this->assertRefusalRecorded(ClassCheck::NOT_THEIR_OWN, 'Cancel a grade change request', [$this->leaves], $this->other);
        $this->assertSame('Pending', $request->fresh()->status);
    }

    public function test_supw_words(): void
    {
        $save = fn (array $words, ?StaffProfile $by = null) => $this->as($by ?? $this->teacher, self::GRADEBOOK."?section={$this->nineA->id}&subject={$this->subject('SUPW')}")
            ->put('/teacher/gradebook/words', ['section_id' => $this->nineA->id, 'subject_id' => $this->subject('SUPW'), 'term_id' => $this->term->id, 'words' => $words]);

        $save([$this->stays->id => 'Pass', $this->stranger->id => 'Pass'])->assertSessionHas('warning', fn ($w) => ! str_contains($w, 'Stranger'));
        $this->assertRefusalRecorded(ClassCheck::NOT_IN_CLASS, 'SUPW words', [$this->stranger]);
        $save([$this->stays->id => 'Pass'], $this->other)->assertForbidden();
        $this->assertRefusalRecorded(ClassCheck::NOT_THEIR_CLASS, 'SUPW words', [$this->stays], $this->other);

        $this->leave($this->leaves);
        $this->followingRedirects();
        $save([$this->stays->id => 'Incomplete', $this->leaves->id => 'Pass'])->assertOk()->assertSee('Leaves Pupil left the school.')
            ->assertSeeInOrder(['data-not-saved', 'Leaves Pupil:', 'Pass'], false)->assertSee('<option value="Incomplete" selected>', false);
        $this->assertRefusalRecorded(ClassCheck::NOT_IN_CLASS, 'SUPW words', [$this->leaves]);
        $this->assertSame(0, SubjectStatus::count());
        // A blank line for them is nothing to refuse.
        $this->followingRedirects();
        $save([$this->stays->id => 'Incomplete', $this->leaves->id => ''])->assertOk()->assertSee('Saved 1 word');
    }

    // --- The homeroom teacher's comments, ratings and confirmation ------------------------------------

    public function test_comments(): void
    {
        $all = fn (array $comments, ?StaffProfile $by = null) => $this->as($by ?? $this->teacher, self::GRADEBOOK."?section={$this->nineA->id}&subject={$this->subject('MATH')}")
            ->post('/teacher/gradebook/comments/all', ['term_id' => $this->term->id, 'comments' => $comments]);
        $one = fn (Student $s, ?StaffProfile $by = null) => $this->as($by ?? $this->teacher)->post('/teacher/gradebook/comments', ['student_id' => $s->id, 'term_id' => $this->term->id, 'comment' => 'Invented comment.']);

        $all([$this->stays->id => 'Good term.', $this->stranger->id => 'x'])->assertSessionHas('warning', fn ($w) => ! str_contains($w, 'Stranger'));
        $this->assertRefusalRecorded(ClassCheck::NOT_IN_CLASS, 'Report-card comments', [$this->stranger]);
        $one($this->stranger)->assertSessionHas('warning', fn ($w) => ! str_contains($w, 'Stranger'));
        $this->assertRefusalRecorded(ClassCheck::NOT_IN_CLASS, 'Report-card comment', [$this->stranger]);
        $subjectOnly = $this->makeStaff('teacher', 'Teacher', 'subject@test.local');
        $all([$this->stays->id => 'x'], $subjectOnly)->assertForbidden();
        $this->assertRefusalRecorded(ClassCheck::NOT_THEIR_CLASS, 'Report-card comments', [$this->stays], $subjectOnly);

        $this->leave($this->leaves);
        $this->followingRedirects();
        $all([$this->stays->id => 'Good term.', $this->leaves->id => 'A long comment I wrote.'])->assertOk()->assertSee('Leaves Pupil left the school.')
            ->assertSee('A long comment I wrote.')->assertSee('value="Good term."', false);
        $this->assertRefusalRecorded(ClassCheck::NOT_IN_CLASS, 'Report-card comments', [$this->leaves]);
        $this->assertSame(0, ReportCardComment::count());
        $this->followingRedirects();
        $all([$this->stays->id => 'Good term.'])->assertOk()->assertSee('1 comment saved.');
    }

    public function test_personality_ratings(): void
    {
        $page = "/report-cards?section={$this->nineA->id}&term={$this->term->id}";
        $rate = fn (array $ratings, ?StaffProfile $by = null) => $this->as($by ?? $this->teacher, $page)->put("/report-cards/{$this->nineA->id}/{$this->term->id}/personality", ['for' => "{$this->nineA->id}-{$this->term->id}", 'ratings' => $ratings]);

        $rate([$this->stays->id => ['creative_thinking' => 'A'], $this->stranger->id => ['creative_thinking' => 'A']])->assertSessionHas('warning', fn ($w) => ! str_contains($w, 'Stranger'));
        $this->assertRefusalRecorded(ClassCheck::NOT_IN_CLASS, 'Personality ratings', [$this->stranger]);
        $rate([$this->stays->id => ['creative_thinking' => 'A']], $this->other)->assertForbidden();
        $this->assertRefusalRecorded(ClassCheck::NOT_THEIR_CLASS, 'Personality ratings', [$this->stays], $this->other);

        $this->leave($this->leaves);
        $this->followingRedirects();
        $html = $rate([$this->stays->id => ['creative_thinking' => 'B'], $this->leaves->id => ['creative_thinking' => 'C']])->assertOk()
            ->assertSee('Leaves Pupil left the school.')->assertSee('Creative thinking: C')->getContent();
        $this->assertMatchesRegularExpression('/id="r-'.$this->stays->id.'-creative_thinking".*?<option value="B" selected>/s', $html);
        $this->assertRefusalRecorded(ClassCheck::NOT_IN_CLASS, 'Personality ratings', [$this->leaves]);
        $this->assertSame(0, PersonalityRating::count());
        $this->followingRedirects();
        $rate([$this->stays->id => ['creative_thinking' => 'B']])->assertOk()->assertSee('Saved 1 rating.');
    }

    public function test_confirming_reports_and_marking_corrections_done(): void
    {
        $this->term->update(['is_locked' => true]);
        $this->as($this->other)->post("/report-cards/{$this->nineA->id}/{$this->term->id}/confirm")->assertForbidden();
        $this->assertRefusalRecorded(ClassCheck::NOT_THEIR_CLASS, 'Confirm reports', [], $this->other);
        $this->assertSame(0, ReportAcknowledgement::count());

        $reopening = TermReopening::create(['term_id' => $this->term->id, 'reason' => 'Invented', 'status' => TermReopening::APPROVED, 'requested_by' => $this->registrar->id, 'requested_at' => now()]);
        $this->as($this->other)->post("/teacher/gradebook/reopenings/{$reopening->id}/done", ['section_id' => $this->nineA->id, 'subject_id' => $this->subject('MATH')])->assertForbidden();
        $this->assertRefusalRecorded(ClassCheck::NOT_THEIR_CLASS, 'Mark corrections as done', [], $this->other);
    }

    // --- Behaviour ------------------------------------------------------------------------------------

    public function test_behaviour_reports(): void
    {
        $data = ['incident_date' => today()->toDateString(), 'behavior_category_id' => BehaviorCategory::value('id'), 'description' => 'Invented incident in the corridor.'];
        $report = fn (Student $s, ?StaffProfile $by = null) => $this->as($by ?? $this->teacher)->post("/behavior/students/{$s->id}/reports", $data);

        $report($this->stranger)->assertForbidden();
        $this->assertRefusalRecorded(ClassCheck::NOT_IN_CLASS, 'Behaviour report', [$this->stranger]);
        $report($this->stays)->assertSessionHas('status');
        $written = BehaviorReport::sole();
        foreach (['Edit a behaviour report' => fn () => $this->as($this->other)->put("/behavior/reports/{$written->id}", $data),
            'Withdraw a behaviour report' => fn () => $this->as($this->other)->post("/behavior/reports/{$written->id}/void", ['reason' => 'Invented reason.'])] as $tried => $send) {
            $send()->assertForbidden();
            $this->assertRefusalRecorded(ClassCheck::NOT_THEIR_OWN, $tried, [$this->stays], $this->other);
        }
        $this->assertSame([1, BehaviorReport::SUBMITTED], [$written->fresh()->version, $written->fresh()->status]);

        // Left while the teacher was writing: the text isn't lost.
        $this->leave($this->leaves);
        $this->followingRedirects();
        $report($this->leaves)->assertOk()->assertSee('Leaves Pupil left the school.')->assertSee('What you typed is shown below.')->assertSee('Invented incident in the corridor.');
        $this->assertRefusalRecorded(ClassCheck::NOT_IN_CLASS, 'Behaviour report', [$this->leaves]);
        $this->assertSame(1, BehaviorReport::count());
    }

    public function test_a_teacher_whose_assignment_ended_no_longer_sees_or_reports_the_class(): void
    {
        $data = ['incident_date' => today()->toDateString(), 'behavior_category_id' => BehaviorCategory::value('id'), 'description' => 'Invented incident in the corridor.'];
        $this->nineA->update(['homeroom_teacher_id' => null]);
        $this->as($this->teacher)->post("/behavior/students/{$this->stays->id}/reports", $data)->assertSessionHas('status');
        $this->get("/behavior/students/{$this->stays->id}")->assertOk();
        foreach (TeachingAssignment::current()->where('section_id', $this->nineA->id)->get() as $assignment) {
            app(TeachingAssignmentService::class)->changeTeacher($assignment, $this->other->id, $this->registrar->user);
        }
        $this->as($this->teacher)->get("/behavior/students/{$this->stays->id}")->assertForbidden();
        $this->get('/behavior')->assertOk()->assertDontSee("/behavior/students/{$this->stays->id}\"", false);
        $this->get('/behavior/reports/'.BehaviorReport::value('id'))->assertOk();   // their own report stays open
        $this->post("/behavior/students/{$this->stays->id}/reports", $data)->assertForbidden();
        $this->assertRefusalRecorded(ClassCheck::NOT_IN_CLASS, 'Behaviour report', [$this->stays]);
        $this->as($this->other)->get("/behavior/students/{$this->stays->id}")->assertOk();
    }

    public function test_the_audit_chain_still_verifies_and_admin_can_read_the_entry(): void
    {
        $this->register($this->teacher, [[$this->stranger, 'Absent']])->assertSessionHas('warning');
        $this->artisan('audit:verify')->assertSuccessful();
        $this->actingAs($this->makeStaff('admin', 'Admin', 'admin@test.local')->user)->get('/admin/audit-logs')->assertOk()->assertSee(ClassCheck::NOT_IN_CLASS)->assertDontSee('Stranger Pupil');
    }
}
