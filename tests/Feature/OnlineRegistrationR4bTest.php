<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\AdmissionApplication;
use App\Models\AdmissionApplicationDocument;
use App\Models\AdmissionPeriod;
use App\Models\AuditLog;
use App\Models\Enrollment;
use App\Models\GradeLevel;
use App\Models\Section;
use App\Models\Student;
use App\Models\Subject;
use App\Models\SystemSetting;
use App\Models\TeachingAssignment;
use App\Models\Term;
use App\Models\User;
use App\Services\Admissions\AdmissionPeriodService;
use App\Services\Admissions\ApplicationSubmissionService;
use App\Services\SchoolYearPlanningService;
use App\Services\TeacherScope;
use App\Services\YearStartAccounts;
use App\Support\OnlineRegistration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\BuildsResults;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * Online registration R4b (section 11): open now, extend and reopen a period in Yangon time, the
 * Registrar's dashboard card, a planned school year created ahead (in the lists where staff prepare
 * the coming year, not in results or documents), and the two guards for it: teachers get no access
 * to a planned year's classes, and a student placed in one stays out of current-year lists.
 * Invented names and data only.
 */
class OnlineRegistrationR4bTest extends TestCase
{
    use BuildsResults, RefreshDatabase, SeedsCoreData;

    private User $registrar;

    protected function setUp(): void
    {
        parent::setUp();
        SystemSetting::set(OnlineRegistration::SETTING, '1'); // PR C2: online registration is off by default
        Storage::fake(AdmissionApplicationDocument::DISK);
        Notification::fake();
        $this->seedRoles();
        // The year labels below are fixed (2026-2027, 2027-2028), so the dates are too (QA finding 4:
        // a year's dates must match its name and not overlap another year's).
        $this->travelTo('2026-12-04 10:00:00');
        $this->seedYearWithTerms();
        $this->registrar = $this->makeStaff('registrar', 'Registrar', 'registrar@test.local')->user;
    }

    private function period(string $opens, string $closes, ?AcademicYear $year = null): AdmissionPeriod
    {
        return app(AdmissionPeriodService::class)->create([
            'academic_year_id' => ($year ?? $this->year)->id, 'opens_at' => $opens, 'closes_at' => $closes, 'note' => null,
            'grade_level_ids' => GradeLevel::whereIn('code', ['3', '5'])->pluck('id')->all(), 'agreement_texts' => null,
        ], $this->registrar);
    }

    /** The dates the form suggests: this year's, one year on (2027-11-20 to 2028-07-29). */
    private function nextStarts(): string
    {
        return app(SchoolYearPlanningService::class)->suggestedDates()[0];
    }

    private function nextEnds(): string
    {
        return app(SchoolYearPlanningService::class)->suggestedDates()[1];
    }

    private function plannedYear(): AcademicYear
    {
        $this->actingAs($this->registrar)->post('/admissions/periods/school-years', [
            'year_label' => '2027-2028', 'starts_on' => $this->nextStarts(), 'ends_on' => $this->nextEnds(),
        ])->assertRedirect()->assertSessionHas('status');
        $year = AcademicYear::where('year_label', '2027-2028')->sole();
        // Follow the redirect, so its flash message doesn't show on the next page under test.
        $this->actingAs($this->registrar)->get("/admissions/periods/create?year={$year->id}")->assertOk();

        return $year;
    }

    public function test_a_planned_period_opens_now_and_an_open_one_extends_audited(): void
    {
        $p = $this->period(now()->addDays(2)->toDateTimeString(), now()->addDays(10)->toDateTimeString());
        $page = $this->actingAs($this->registrar)->get('/admissions/periods')->assertOk();
        $page->assertSee('Opens in 2 days')->assertSee('data-open-now', false)->assertSee('data-edit-dates', false)->assertDontSee('data-extend-form', false);

        $this->actingAs($this->registrar)->post("/admissions/periods/{$p->id}/open-now")->assertSessionHas('status');
        $this->assertTrue($p->fresh()->isOpen());
        $this->actingAs($this->registrar)->get("/admissions/periods/{$p->id}/edit")->assertOk()
            ->assertSee('Open, closes in')->assertSee('data-close-now', false)->assertSee('data-confirm="Close registration for 2026-2027 now? The public form closes at once', false)->assertSee('data-extend-form', false)->assertSee('(Asia/Yangon)');

        // Extend: later than now, and later than the current closing time.
        $this->actingAs($this->registrar)->post("/admissions/periods/{$p->id}/extend", ['closes_at' => now()->addDays(5)->format('Y-m-d\TH:i')])
            ->assertSessionHas('warning', fn ($w) => str_starts_with($w, 'The new closing time must be later than the current one'));
        $this->actingAs($this->registrar)->post("/admissions/periods/{$p->id}/extend", ['closes_at' => now()->addDays(20)->format('Y-m-d\TH:i')])->assertSessionHas('status');
        $this->assertTrue($p->fresh()->closes_at->isSameDay(now()->addDays(20)));

        // A planned period can't be "extended"; an open one can't be "opened now".
        $this->actingAs($this->registrar)->post("/admissions/periods/{$p->id}/open-now")->assertSessionHas('warning');
        $this->assertSame(['Opened registration period now', 'Extended registration period'],
            AuditLog::whereIn('action', ['Opened registration period now', 'Extended registration period'])->orderBy('id')->pluck('action')->all());
    }

    public function test_a_closed_period_reopens_until_a_new_date_and_only_one_is_open_at_a_time(): void
    {
        $p = $this->period(now()->subDays(5)->toDateTimeString(), now()->addDays(5)->toDateTimeString());
        $this->actingAs($this->registrar)->post("/admissions/periods/{$p->id}/close");
        $this->actingAs($this->registrar)->get('/admissions/periods')->assertSee('Closed early on')->assertSee('data-reopen-form', false);

        $this->actingAs($this->registrar)->post("/admissions/periods/{$p->id}/reopen", ['closes_at' => now()->subHour()->format('Y-m-d\TH:i')])
            ->assertSessionHas('warning', 'The new closing time must be in the future.');
        $this->actingAs($this->registrar)->post("/admissions/periods/{$p->id}/reopen", ['closes_at' => now()->addDays(3)->format('Y-m-d\TH:i')])->assertSessionHas('status');
        $this->assertTrue($p->fresh()->isOpen());
        $this->assertTrue(AuditLog::where('action', 'Reopened registration period')->exists());

        // Another period planned from day 4: opening it now would overlap the open one.
        $q = $this->period(now()->addDays(4)->toDateTimeString(), now()->addDays(12)->toDateTimeString());
        $this->actingAs($this->registrar)->post("/admissions/periods/{$q->id}/open-now")->assertSessionHas('warning', fn ($w) => str_contains($w, 'Only one period can be open at a time.'));
        $this->assertSame(AdmissionPeriod::PLANNED, $q->fresh()->status());
        // Extending the open one into the planned one is refused too.
        $this->actingAs($this->registrar)->post("/admissions/periods/{$p->id}/extend", ['closes_at' => now()->addDays(6)->format('Y-m-d\TH:i')])
            ->assertSessionHas('warning', fn ($w) => str_contains($w, 'overlap'));

        // Close the open one, and the planned one can open straight away (found in the browser check).
        $this->travel(30)->seconds();
        $this->actingAs($this->registrar)->post("/admissions/periods/{$p->id}/close")->assertSessionHas('status');
        $this->actingAs($this->registrar)->post("/admissions/periods/{$q->id}/open-now")->assertSessionHas('status');
        $this->assertSame([AdmissionPeriod::CLOSED, AdmissionPeriod::OPEN], [$p->fresh()->status(), $q->fresh()->status()]);
    }

    public function test_the_registrar_dashboard_shows_the_open_period_and_the_applications_waiting(): void
    {
        $this->actingAs($this->registrar)->get('/registrar/dashboard')->assertOk()->assertSee('No period open or planned.');
        $p = $this->period(now()->subDay()->toDateTimeString(), now()->addDays(4)->toDateTimeString());
        app(ApplicationSubmissionService::class)->submit($p->fresh(['academicYear', 'gradeLevels']), $this->application(), [], null);

        $this->actingAs($this->registrar)->get('/registrar/dashboard')->assertOk()
            ->assertSee('data-registration-card', false)->assertSee('Open, closes in 4 days')
            ->assertSeeInOrder(['data-applications-waiting', '>1<', 'application for 2026-2027 waiting'], false)
            ->assertDontSee('data-applications-waiting-elsewhere', false)
            ->assertSee('/admissions/applications?period='.$p->id, false);

        // QA finding 5: this year's period closes and next year's opens with nothing waiting yet.
        $p->forceFill(['closes_at' => now()->subMinute()])->save();
        $next = $this->period(now()->subMinute()->toDateTimeString(), now()->addDays(10)->toDateTimeString(), $this->plannedYear());
        $this->actingAs($this->registrar)->get('/registrar/dashboard')->assertOk()
            ->assertSeeInOrder(['data-applications-waiting', '>0<', 'applications for 2027-2028 waiting'], false)
            ->assertSeeInOrder(['data-applications-waiting-elsewhere', '>1<', 'application in other periods waiting for review'], false)
            ->assertSee('/admissions/applications?period='.$next->id, false);
    }

    public function test_the_next_year_follows_the_latest_matches_its_dates_and_does_not_overlap(): void
    {
        // QA finding 4. This year (2026-2027) has no dates of its own: its terms give 2026-11-20 to 2027-07-29.
        $page = $this->actingAs($this->registrar)->get('/admissions/periods/create')->assertOk()
            ->assertSee('value="2027-2028"', false)
            ->assertSee('id="ny-starts" name="starts_on" type="date" required value="'.$this->nextStarts().'"', false)
            ->assertSee('id="ny-ends" name="ends_on" type="date" required value="'.$this->nextEnds().'"', false)
            ->assertSee('The next school year is 2027-2028');
        $this->assertSame(['2027-11-20', '2028-07-29'], [$this->nextStarts(), $this->nextEnds()]);

        $post = fn (string $label, string $starts, string $ends) => $this->actingAs($this->registrar)
            ->post('/admissions/periods/school-years', ['year_label' => $label, 'starts_on' => $starts, 'ends_on' => $ends]);

        // A skipped year.
        $post('2029-2030', '2029-06-01', '2030-03-31')->assertSessionHas('warning', 'The next school year is 2027-2028: a planned year follows the latest year, without skipping one.');
        // A name that doesn't match the dates.
        $post('2027-2028', '2028-06-01', '2029-03-31')->assertSessionHas('warning', '2027-2028 must start in 2027. A year that starts in 2028 is 2028-2029.');
        // Dates overlapping this year (its terms run to 29 July 2027).
        $post('2027-2028', '2027-06-01', '2028-03-31')->assertSessionHas('warning', 'These dates overlap 2026-2027 (20 Nov 2026 to 29 Jul 2027). Start 2027-2028 after 2026-2027 ends.');
        $this->assertSame(0, AcademicYear::where('is_active', false)->count());

        // The suggestion is accepted; the next suggestion follows it, one year on.
        $post('2027-2028', $this->nextStarts(), $this->nextEnds())->assertSessionHas('status');
        $this->assertSame('2028-2029', app(SchoolYearPlanningService::class)->suggestedLabel());
        $this->assertSame(['2028-11-20', '2029-07-29'], app(SchoolYearPlanningService::class)->suggestedDates());
        $post('2028-2029', '2028-07-01', '2029-03-31')->assertSessionHas('warning', 'These dates overlap 2027-2028 (20 Nov 2027 to 29 Jul 2028). Start 2028-2029 after 2027-2028 ends.');
    }

    public function test_the_next_school_year_is_created_ahead_as_a_planned_year(): void
    {
        $this->actingAs($this->registrar)->get('/admissions/periods/create')->assertOk()->assertSee('data-next-year-form', false)->assertSee('value="2027-2028"', false);
        $this->actingAs($this->registrar)->post('/admissions/periods/school-years', ['year_label' => '2027-2029', 'starts_on' => $this->nextStarts(), 'ends_on' => $this->nextEnds()])
            ->assertSessionHas('warning', 'Write the school year as two years in a row, for example 2027-2028.');
        $year = $this->plannedYear();

        $this->assertFalse($year->is_active);
        $this->assertSame(0, $year->terms()->count());
        $this->assertTrue($year->isPlanned());
        $this->assertFalse($this->year->isPlanned());
        $this->assertSame($this->year->id, AcademicYear::where('is_active', true)->value('id'));
        $this->assertSame(['year' => '2027-2028', 'starts_on' => $year->starts_on->toDateString(), 'ends_on' => $year->ends_on->toDateString()],
            AuditLog::where('action', 'Created planned school year')->sole()->details);
        $this->actingAs($this->registrar)->post('/admissions/periods/school-years', ['year_label' => '2027-2028', 'starts_on' => $this->nextStarts(), 'ends_on' => $this->nextEnds()])
            ->assertSessionHas('warning', '2027-2028 already exists.');

        // Registration for it can be planned straight away.
        $this->actingAs($this->registrar)->get("/admissions/periods/create?year={$year->id}")->assertSee('2027-2028 (planned)');
        $p = $this->period(now()->addMonth()->toDateTimeString(), now()->addMonths(2)->toDateTimeString(), $year);
        $this->actingAs($this->registrar)->get('/admissions/periods')->assertSee('2027-2028 (planned year)');
        $this->assertSame('2028', $p->referenceYear());
    }

    public function test_a_planned_year_shows_where_staff_prepare_the_coming_year(): void
    {
        $year = $this->plannedYear();
        $treasurer = $this->makeStaff('treasurer', 'Treasurer', 'treasurer@test.local')->user;
        $admin = $this->makeStaff('admin', 'Admin', 'admin@test.local')->user;

        $this->actingAs($treasurer)->get('/treasurer/fee-schedule')->assertOk()->assertSee('2027-2028 (planned)')
            ->assertDontSee('data-planned-publish-note', false);
        // QA suggestion: beside Publish, a planned year says families see it once it becomes current.
        $this->actingAs($treasurer)->post("/treasurer/fee-schedule/start/{$year->id}")->assertSessionHasNoErrors();
        $this->actingAs($treasurer)->get("/treasurer/fee-schedule?year={$year->id}")->assertOk()
            ->assertSee('data-planned-publish-note', false)
            ->assertSee('2027-2028 is a planned year: families see its schedule once it becomes the current school year, not before.');
        $this->actingAs($admin)->get('/admin/calendar')->assertOk()->assertSee('2027-2028 (planned)');
        $this->actingAs($this->registrar)->get('/registrar/calendar')->assertOk()->assertSee('2027-2028 (planned)');
        $this->actingAs($this->registrar)->get('/admissions/periods/create')->assertOk()->assertSee('2027-2028 (planned)');
        $this->actingAs($this->registrar)->get('/registrar/sections')->assertOk()->assertSee('2027-2028 (planned)');

        // Classes for it, copied from the current year's.
        $five = GradeLevel::where('code', '5')->value('id');
        Section::create(['academic_year_id' => $this->year->id, 'department_id' => $this->resultsDepartment->id, 'grade_level_id' => $five, 'letter' => 'A', 'name' => 'Grade 5-A', 'capacity' => 30]);
        $this->actingAs($this->registrar)->post('/registrar/sections/copy-previous-year', ['academic_year_id' => $year->id])->assertSessionHasNoErrors();
        $this->assertSame([[$five, 'A']], Section::where('academic_year_id', $year->id)->get()->map(fn ($s) => [$s->grade_level_id, $s->letter])->all());
    }

    public function test_a_planned_year_stays_out_of_results_statements_and_documents(): void
    {
        $year = $this->plannedYear();
        $student = $this->pupil('Invented Pupil', $this->levelSection('Grade 5 A', '5'));

        // Documents page (Statement of Marks year list) leaves it out; the current year is listed.
        $this->actingAs($this->registrar)->get('/registrar/documents')->assertOk()->assertSee('2026-2027')->assertDontSee('2027-2028');
        // A posted planned-year id is refused, not just hidden.
        $this->actingAs($this->registrar)->post('/registrar/statements-of-marks', [
            'student_id_number' => $student->student_id_number, 'academic_year_id' => $year->id, 'examination_date' => 'MARCH 2-5, 2028', 'issue_date' => today()->toDateString(),
        ])->assertSessionHasErrors(['academic_year_id' => 'That school year is planned and has no results yet.']);
        // Results: the review page is the active year's.
        $vp = $this->makeStaff('vp_academic', 'VP_Academic', 'vp@test.local')->user;
        $this->actingAs($vp)->get('/results-review')->assertOk()->assertDontSee('2027-2028');
        // A past year is not planned: it stays in the statement list.
        $past = AcademicYear::create(['year_label' => '2025-2026', 'is_active' => false]);
        Term::create(['academic_year_id' => $past->id, 'name' => 'Term 1', 'sequence' => 1, 'start_date' => today()->subYear(), 'end_date' => today()->subYear()->addWeeks(9)]);
        $this->actingAs($this->registrar)->get('/registrar/documents')->assertSee('2025-2026');
    }

    public function test_the_documents_page_forms_have_their_own_field_names(): void
    {
        $student = $this->pupil('Invented Pupil', $this->levelSection('Grade 5 A', '5'));
        $page = $this->actingAs($this->registrar)->get('/registrar/documents')->assertOk();
        $page->assertSee('name="document_student_id"', false)->assertSee('name="document_type"', false)->assertSee('name="student_id_number"', false);
        $this->assertSame(1, substr_count($page->getContent(), 'name="student_id_number"'));

        $this->actingAs($this->registrar)->post('/registrar/documents', ['document_student_id' => $student->student_id_number, 'document_type' => 'Transcript'])->assertSessionHas('status');
        $this->actingAs($this->registrar)->post('/registrar/documents', ['document_student_id' => 'NOPE-1', 'document_type' => 'Transcript'])
            ->assertSessionHasErrors(['document_student_id' => 'No student has that ID.']);
    }

    public function test_a_teacher_assigned_to_a_planned_year_class_gets_no_access_until_it_is_active(): void
    {
        $year = $this->plannedYear();
        $teacher = $this->makeStaff('teacher', 'Teacher', 'teacher@test.local');
        $subject = Subject::firstOrCreate(['code' => 'MATH'], ['name' => 'Mathematics']);
        $next = Section::create(['academic_year_id' => $year->id, 'department_id' => $this->resultsDepartment->id, 'grade_level_id' => GradeLevel::where('code', '5')->value('id'),
            'name' => 'Grade 5 Next', 'capacity' => 30, 'homeroom_teacher_id' => $teacher->id]);
        TeachingAssignment::create(['section_id' => $next->id, 'subject_id' => $subject->id, 'teacher_id' => $teacher->id]);

        $scope = fn () => new TeacherScope;
        $this->assertTrue($scope()->sections($teacher)->isEmpty());
        $this->assertFalse($scope()->canTeach($teacher, $next->id, $subject->id));
        $this->assertFalse($scope()->isHomeroom($teacher, $next->id));
        $this->assertFalse($scope()->canTakeAttendance($teacher, $next->id));
        $this->actingAs($teacher->user)->get('/teacher/dashboard')->assertOk()->assertDontSee('Grade 5 Next');
        // No class this year: the attendance page refuses, as for any teacher without a class.
        $this->actingAs($teacher->user)->get('/teacher/attendance')->assertForbidden();

        // The Admin activates it: the assignment now counts.
        Term::create(['academic_year_id' => $year->id, 'name' => 'Term 1', 'sequence' => 1, 'start_date' => today(), 'end_date' => today()->addWeeks(9)]);
        $this->actingAs($this->makeStaff('admin', 'Admin', 'admin@test.local')->user)->post("/admin/academic-year/{$year->id}/activate", $this->activation($year))->assertSessionHas('status');
        $this->assertTrue($scope()->canTeach($teacher, $next->id, $subject->id));
        $this->assertTrue($scope()->isHomeroom($teacher, $next->id));
    }

    public function test_a_student_converted_into_a_planned_year_class_stays_out_of_current_year_lists(): void
    {
        $year = $this->plannedYear();
        $p = $this->period(now()->subDay()->toDateTimeString(), now()->addDays(10)->toDateTimeString(), $year);
        $a = app(ApplicationSubmissionService::class)->submit($p->fresh(['academicYear', 'gradeLevels']), $this->application(), [], null);
        $principal = $this->makeStaff('principal', 'Principal', 'principal@test.local')->user;
        $url = "/admissions/applications/{$a->id}";
        $this->actingAs($this->registrar)->post("{$url}/review");
        $this->actingAs($this->registrar)->post("{$url}/signoffs", ['box' => 'registrar']);
        $this->actingAs($principal)->post("{$url}/decision", ['decision' => 'Granted']);
        $this->assertSame(AdmissionApplication::GRANTED, $a->fresh()->status);

        $current = $this->levelSection('Grade 5 A', '5');
        $this->pupil('Invented Current Pupil', $current);
        $next = Section::create(['academic_year_id' => $year->id, 'department_id' => $this->resultsDepartment->id, 'grade_level_id' => GradeLevel::where('code', '5')->value('id'), 'name' => 'Grade 5 Next', 'capacity' => 30]);

        // QA suggestion: the admission date defaults to the planned year's first day, not today.
        $this->actingAs($this->registrar)->get("{$url}/convert")->assertOk()
            ->assertSee('name="admission_date" value="'.$year->starts_on->toDateString().'"', false);

        // A current-year class is refused for a 2027-2028 application; its own year's class is taken.
        $payload = ['mode' => 'new', 'student_id_number' => 'YAS-2028-0001', 'department_id' => $this->resultsDepartment->id, 'admission_date' => now()->toDateString(),
            'guardians' => ['father' => ['action' => 'new'], 'mother' => ['action' => 'new']]];
        $this->actingAs($this->registrar)->post("{$url}/convert", $payload + ['section_id' => $current->id])->assertSessionHas('warning');
        $this->actingAs($this->registrar)->post("{$url}/convert", $payload + ['section_id' => $next->id])->assertSessionHas('status');
        $student = Student::where('student_id_number', 'YAS-2028-0001')->sole();
        $this->assertSame('Enrolled', $student->enrollment_status);
        $this->assertTrue(Enrollment::where(['student_id' => $student->id, 'section_id' => $next->id, 'status' => 'Active'])->exists());

        // Waiting for 2027-2028: not counted or listed as a current student.
        $this->assertSame([$student->id], Student::startingInPlannedYear()->pluck('id')->all());
        $this->assertSame(1, Student::currentlyEnrolled()->count());
        $this->actingAs($this->registrar)->get('/registrar/dashboard')->assertOk()->assertSee('Active students');
        $this->assertSame(1, $this->actingAs($this->registrar)->get('/registrar/dashboard')->viewData('activeStudents'));
        $this->actingAs($this->registrar)->get('/registrar/sections')->assertOk()->assertDontSee('Invented Pupil');
        $this->assertSame(1, $this->actingAs($principal)->get('/principal/dashboard')->assertOk()->viewData('totalEnrollment'));

        // Teachers of the current class don't see the student on attendance or the gradebook.
        $teacher = $this->makeStaff('teacher', 'Teacher', 'teacher@test.local');
        $current->update(['homeroom_teacher_id' => $teacher->id]);
        TeachingAssignment::create(['section_id' => $current->id, 'subject_id' => Subject::firstOrCreate(['code' => 'MATH'], ['name' => 'Mathematics'])->id, 'teacher_id' => $teacher->id]);
        $this->actingAs($teacher->user)->get("/teacher/attendance?section={$current->id}")->assertOk()->assertSee('Invented Current Pupil')->assertDontSee('Invented Pupil<', false);
        $this->actingAs($teacher->user)->get('/teacher/gradebook')->assertOk()->assertDontSee('Invented Pupil<', false);

        // Meanwhile the mother (once she has set her password) sees her child with nothing recorded yet:
        // no class this year, so no attendance, grades or fee records. The student has no login yet.
        $mother = $student->guardians()->where('name', 'Invented Mother')->sole()->user;
        $mother->forceFill(['status' => 'Active', 'password_set_at' => now()])->save();
        $this->actingAs($mother)->get('/guardian/dashboard')->assertOk()->assertSee('Invented Pupil');
        $this->actingAs($mother)->get('/guardian/attendance')->assertOk()->assertSee('No attendance recorded this school year yet.');
        $this->actingAs($mother)->get('/guardian/grades')->assertOk()->assertSee('Invented Pupil');
        $this->actingAs($mother)->get('/guardian/fees')->assertOk()->assertSee('No fee records have been published yet.');
        $this->assertNull($student->user_id);

        // The student record is still findable by the Registrar.
        $this->actingAs($this->registrar)->get('/registrar/students?search=Invented+Pupil')->assertOk()->assertSee('YAS-2028-0001');

        // Once the Admin activates 2027-2028 the student is a current student.
        Term::create(['academic_year_id' => $year->id, 'name' => 'Term 1', 'sequence' => 1, 'start_date' => today(), 'end_date' => today()->addWeeks(9)]);
        $this->actingAs($this->makeStaff('admin', 'Admin', 'admin@test.local')->user)->post("/admin/academic-year/{$year->id}/activate", $this->activation($year));
        $this->assertTrue(Student::startingInPlannedYear()->doesntExist());
        $this->assertTrue(Student::currentlyEnrolled()->whereKey($student->id)->exists());
    }

    public function test_rolling_back_the_dates_migration_is_refused_while_a_planned_year_has_no_terms(): void
    {
        $this->plannedYear();
        $migration = require database_path('migrations/2027_03_01_090000_add_dates_to_academic_years.php');
        $this->expectExceptionMessage('Refused: 2027-2028 has dates but no terms.');
        $migration->down();
    }

    private function application(): array
    {
        return [
            'grade_level_id' => GradeLevel::where('code', '5')->value('id'),
            'student_name' => 'Invented Pupil', 'student_name_my' => 'စမ်းသပ်', 'date_of_birth' => '2016-05-01',
            'nationality' => 'Myanmar', 'ethnicity' => 'Sampletribe', 'gender' => 'Female', 'applicant_type' => 'new',
            'last_school' => 'Sample Primary School', 'last_attended_yas' => null, 'blood_type' => 'O', 'religion' => 'Samplefaith',
            'denomination' => null, 'baptism_date' => null, 'nrc_number' => null,
            'checklist' => ['2.1', '2.8'], 'main_contact' => 'mother',
            'student_signature_name' => 'Invented Pupil', 'parent_signature_name' => 'Invented Mother',
            'contacts' => [
                'father' => ['name' => 'Invented Father', 'relationship' => 'Father', 'occupation' => 'Farmer', 'address' => 'No. 9, Sample Lane', 'same_address_as_father' => false, 'phone' => '09 400 111 222', 'viber' => null, 'email' => null],
                'mother' => ['name' => 'Invented Mother', 'relationship' => 'Mother', 'occupation' => 'Trader', 'address' => 'No. 9, Sample Lane', 'same_address_as_father' => true, 'phone' => '09 400 111 333', 'viber' => null, 'email' => 'invented.mother@example.com'],
            ],
        ];
    }

    /** PR E: activating a year posts the number of accounts its preview shows, and the low-enrolment tick. */
    private function activation(AcademicYear $year): array
    {
        return ['expected' => app(YearStartAccounts::class)->plan($year)['archive']->count(), 'confirm_low_enrolment' => 1];
    }
}
