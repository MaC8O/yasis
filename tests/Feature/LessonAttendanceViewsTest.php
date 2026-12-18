<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\AttendanceRecord;
use App\Models\Department;
use App\Models\Enrollment;
use App\Models\GradeLevel;
use App\Models\Guardian;
use App\Models\LessonAttendance;
use App\Models\Section;
use App\Models\StaffProfile;
use App\Models\Student;
use App\Models\StudentTrack;
use App\Models\SubjectOffering;
use App\Models\TeachingAssignment;
use App\Models\Term;
use App\Models\TimetableEntry;
use App\Models\User;
use App\Services\LessonAttendanceSummary;
use App\Services\TimetableSettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * Lesson attendance, PR 2: the views and flags. The homeroom teacher's class by subject with
 * "present but missed a lesson"; the subject teacher's lessons still to take; the VP's and the
 * Principal's view by class, subject and teacher; the families' summary by subject; the Registrar's
 * link to set tracks. Every figure is labelled as lesson attendance, apart from the report card's.
 * 9-A on Mondays: maths as a double in periods 1 and 2 (09:00), English in period 4 (11:45).
 */
class LessonAttendanceViewsTest extends TestCase
{
    use RefreshDatabase, SeedsCoreData;

    private const MONDAY = '2027-03-01';

    private const NOTE = 'Not used for the report card, the 10% attendance mark or the 80% rule';

    private StaffProfile $registrar;

    private StaffProfile $thida;

    private StaffProfile $aung;

    private StaffProfile $kyaw;

    private AcademicYear $year;

    private Term $term;

    private Department $department;

    private Section $nineA;

    private int $maths;

    private int $english;

    protected function setUp(): void
    {
        parent::setUp();
        $this->at('08:00');
        $this->seedRoles();
        $this->department = $this->seedDepartment();
        $this->term = $this->seedAcademicCalendar();
        $this->year = $this->term->academicYear;
        $this->registrar = $this->makeStaff('registrar', 'Registrar', 'registrar@test.local');
        foreach (['thida' => 'Daw Thida', 'aung' => 'U Aung', 'kyaw' => 'U Kyaw'] as $key => $name) {
            $this->{$key} = $this->makeStaff('teacher', 'Teacher', "{$key}@test.local");
            $this->{$key}->user->update(['name' => $name]);
        }
        app(TimetableSettingsService::class)->startDefaults($this->year, $this->registrar->user);
        $this->nineA = $this->section('9', 'A', $this->kyaw);
        [$this->maths, $this->english] = $this->subjects('9', 2);
        $this->assign($this->nineA, $this->maths, $this->thida);
        $this->assign($this->nineA, $this->english, $this->aung);
        $this->publish($this->nineA, [[1, 1, $this->maths], [1, 4, $this->english]], doubleAt: [1, 1]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function at(string $time, string $date = self::MONDAY): void
    {
        Carbon::setTestNow(Carbon::parse("{$date} {$time}", config('app.timezone')));
        $this->flushSession();
    }

    private function section(string $grade, string $letter, ?StaffProfile $homeroom = null): Section
    {
        $level = GradeLevel::where('code', $grade)->sole();

        return Section::create(['academic_year_id' => $this->year->id, 'department_id' => $this->department->id, 'grade_level_id' => $level->id,
            'letter' => $letter, 'name' => Section::buildName($level->name, $letter), 'homeroom_teacher_id' => $homeroom?->id]);
    }

    private function subjects(string $grade, int $n): array
    {
        return SubjectOffering::active()->ordered()->where('grade_level_id', GradeLevel::where('code', $grade)->sole()->id)
            ->whereNull('track')->limit($n)->pluck('subject_id')->all();
    }

    private function assign(Section $section, int $subject, StaffProfile $teacher): void
    {
        TeachingAssignment::create(['section_id' => $section->id, 'subject_id' => $subject, 'teacher_id' => $teacher->id, 'starts_on' => TeachingAssignment::yearStart($section->id)]);
    }

    private function publish(Section $section, array $cells, ?array $doubleAt = null): void
    {
        $as = fn () => $this->actingAs($this->registrar->user)->from("/registrar/timetables/{$section->id}");
        $as()->post("/registrar/timetables/{$section->id}/draft")->assertSessionHasNoErrors();
        foreach ($cells as [$day, $period, $subject]) {
            $as()->post("/registrar/timetables/{$section->id}/entries", ['day' => $day, 'period' => $period, 'subject_id' => $subject])->assertSessionHasNoErrors();
        }
        if ($doubleAt) {
            $entry = TimetableEntry::where('day', $doubleAt[0])->where('period_number', $doubleAt[1])->latest('id')->first();
            $as()->post("/registrar/timetables/entries/{$entry->id}/double")->assertSessionHasNoErrors();
        }
        $as()->post("/registrar/timetables/{$section->id}/publish", ['effective_from' => today()->toDateString()])->assertSessionHasNoErrors();
    }

    private function student(string $name, ?Section $section = null): Student
    {
        $user = User::create(['name' => $name, 'email' => str()->slug($name).'@test.local', 'password' => Hash::make('password'), 'status' => 'Active']);
        $user->assignRole('student');
        $student = Student::create(['student_id_number' => 'T-'.fake()->unique()->numberBetween(10000, 99999), 'name' => $name, 'admission_date' => now()->subMonth(),
            'department_id' => $this->department->id, 'enrollment_status' => 'Enrolled', 'user_id' => $user->id]);
        Enrollment::create(['student_id' => $student->id, 'section_id' => ($section ?? $this->nineA)->id, 'status' => 'Active']);

        return $student;
    }

    private function daily(Student $s, string $status): void
    {
        AttendanceRecord::create(['student_id' => $s->id, 'section_id' => $this->nineA->id, 'term_id' => $this->term->id, 'attendance_date' => self::MONDAY, 'status' => $status, 'recorded_by' => $this->kyaw->id]);
    }

    /** Monday's maths double recorded: a row for each period. */
    private function maths(Student $s, string $status): void
    {
        foreach ([1, 2] as $p) {
            LessonAttendance::create(['student_id' => $s->id, 'section_id' => $this->nineA->id, 'subject_id' => $this->maths, 'term_id' => $this->term->id,
                'lesson_date' => self::MONDAY, 'period_number' => $p, 'status' => $status, 'teacher_id' => $this->thida->id, 'recorded_by' => $this->thida->id]);
        }
    }

    /** Ma Absent missed maths while present for the day; Ko Excused was excused from it; Ma Here attended. English never taken. */
    private function monday(): array
    {
        [$absent, $excused, $here] = [$this->student('Ma Absent'), $this->student('Ko Excused'), $this->student('Ma Here')];
        foreach ([$absent, $excused, $here] as $s) {
            $this->daily($s, 'Present');
        }
        $this->maths($absent, 'Absent');
        $this->maths($excused, 'Excused');
        $this->maths($here, 'Present');

        return [$absent, $excused, $here];
    }

    public function test_the_homeroom_teacher_sees_the_class_by_subject_and_who_missed_a_lesson(): void
    {
        [$absent, $excused, $here] = $this->monday();
        $this->at('16:00', '2027-03-02');

        // Held = taken + not taken, in periods: the maths double is two, English one.
        $coverage = app(LessonAttendanceSummary::class)->coverage($this->nineA, $this->term);
        $this->assertSame([3, 2, 1], [$coverage['held'], $coverage['taken'], $coverage['not_taken']]);
        $this->assertCount(1, $coverage['missing']);

        $html = $this->actingAs($this->kyaw->user)->get('/teacher/lesson-attendance/by-subject')->assertOk()
            ->assertSee(self::NOTE)->assertSee('a double period counts as two lessons (L35)', false)->getContent();
        $this->assertMatchesRegularExpression('/data-subject-row="'.$this->maths.'">.*?<td[^>]*>2<\/td>\s*<td[^>]*>\s*0\s*<\/td>.*?33%/s', $html);
        $this->assertMatchesRegularExpression('/data-subject-row="'.$this->english.'">.*?<td[^>]*>1<\/td>.*?yellow[^>]*>\s*1\s*</s', $html);
        $this->assertMatchesRegularExpression('/data-grid-row="'.$absent->id.'">.*?0%.*?2 absent/s', $html);
        $this->assertMatchesRegularExpression('/data-grid-row="'.$here->id.'">.*?100%/s', $html);
        $this->assertMatchesRegularExpression('/data-grid-row="'.$excused->id.'">.*?0%.*?2 excused/s', $html);
        // One line for the double; the excused lesson isn't listed.
        $this->assertSame(1, substr_count($html, 'data-missed-row'));
        $this->assertMatchesRegularExpression('/data-missed-row>.*?Ma Absent.*?period 1 and 2.*?Present for the day · lesson taken by Daw Thida/s', $html);
        $this->assertStringContainsString('Present for the day but missed a lesson (1)', $html);

        // Only homeroom classes; a subject teacher has no "By subject" tab.
        $this->actingAs($this->thida->user)->get("/teacher/lesson-attendance/by-subject?section={$this->nineA->id}")->assertForbidden();
        $this->actingAs($this->thida->user)->get('/teacher/lesson-attendance/by-subject')->assertOk()->assertSee('You have no homeroom class this school year.');
        $this->actingAs($this->thida->user)->get('/teacher/lesson-attendance')->assertOk()->assertDontSee('data-lesson-tabs', false);
        $this->actingAs($this->kyaw->user)->get('/teacher/lesson-attendance')->assertOk()->assertSee('data-lesson-tabs', false);
        $this->actingAs($this->registrar->user)->get('/teacher/lesson-attendance/by-subject')->assertForbidden();
    }

    public function test_the_subject_teacher_sees_their_lessons_still_to_take(): void
    {
        $s = $this->student('Maung Invented');
        // 09:10 on Monday: maths has started, English (11:45) hasn't.
        $this->at('09:10');
        $html = $this->actingAs($this->thida->user)->get('/teacher/lesson-attendance')->assertOk()->getContent();
        $this->assertStringContainsString('Lessons still to take (1)', $html);
        $this->assertSame(1, substr_count($html, 'data-to-take-open'));
        $this->actingAs($this->aung->user)->get('/teacher/lesson-attendance')->assertSee('Lessons still to take (0)');
        $this->actingAs($this->thida->user)->get('/teacher/dashboard')->assertOk()->assertSee('1 lesson still to take attendance');

        // Taken: gone from the list and the dashboard.
        $this->actingAs($this->thida->user)->from('/teacher/lesson-attendance')->post('/teacher/lesson-attendance',
            ['section_id' => $this->nineA->id, 'date' => self::MONDAY, 'period' => 1, 'subject_id' => $this->maths, 'statuses' => [$s->id => ['status' => 'Present']]])->assertSessionHasNoErrors();
        $this->actingAs($this->thida->user)->get('/teacher/lesson-attendance')->assertSee('Lessons still to take (0)');
        $this->actingAs($this->thida->user)->get('/teacher/dashboard')->assertDontSee('data-lessons-to-take', false);

        // Tuesday: U Aung's English can still be opened; Thursday (3 school days on) only the Registrar.
        $this->at('16:00', '2027-03-02');
        $this->actingAs($this->aung->user)->get('/teacher/lesson-attendance')->assertSee('Lessons still to take (1)')->assertSee('data-to-take-open', false);
        $this->at('09:00', '2027-03-04');
        $this->actingAs($this->aung->user)->get('/teacher/lesson-attendance')->assertSee('Lessons still to take (1)')
            ->assertSee('data-ask-registrar', false)->assertDontSee('data-to-take-open', false);
    }

    public function test_the_vp_and_principal_see_classes_subjects_and_lessons_not_taken_by_teacher(): void
    {
        $this->monday();
        $this->at('16:00', '2027-03-02');
        $principal = $this->makeStaff('principal', 'Principal', 'principal@test.local');
        $vp = $this->makeStaff('vp_academic', 'VP_Academic', 'vp@test.local');

        foreach ([$principal, $vp] as $leader) {
            $html = $this->actingAs($leader->user)->get('/lesson-attendance/overview')->assertOk()->assertSee(self::NOTE)->getContent();
            // Held 3, taken 2, not taken 1, and 2 of 6 maths records attended: 33%.
            $this->assertMatchesRegularExpression('/data-class-row="'.$this->nineA->id.'">.*?<td[^>]*>3<\/td>\s*<td[^>]*>2<\/td>.*?yellow[^>]*>\s*1\s*<.*?33%/s', $html);
            $this->assertMatchesRegularExpression('/data-teacher-row="'.$this->aung->id.'">.*?U Aung.*?Grade 9.*?1 lesson/s', $html);
            $this->assertStringNotContainsString('data-teacher-row="'.$this->thida->id.'"', $html);
        }
        $this->actingAs($vp->user)->get("/lesson-attendance/overview?teacher={$this->aung->id}")->assertOk()
            ->assertSee('Lessons not taken: U Aung')->assertSee('data-not-taken', false);
        $html = $this->actingAs($vp->user)->get("/lesson-attendance/overview?section={$this->nineA->id}")->assertOk()->getContent();
        $this->assertStringContainsString('data-lesson-grid', $html);
        $this->assertSame(1, substr_count($html, 'data-missed-row'));
        $this->actingAs($vp->user)->get('/lesson-attendance/overview?section=999999')->assertNotFound();

        // In both menus; nobody else.
        $this->assertContains('lesson-attendance.overview', array_column(config('portal_nav.principal.items'), 'route'));
        $this->assertContains('lesson-attendance.overview', array_column(config('portal_nav.vp_academic.items'), 'route'));
        foreach ([$this->registrar->user, $this->kyaw->user, Student::first()->user] as $user) {
            $this->actingAs($user)->get('/lesson-attendance/overview')->assertForbidden();
        }
    }

    public function test_families_see_a_summary_by_subject_apart_from_the_report_cards_figures(): void
    {
        [$absent] = $this->monday();
        $this->at('16:00', '2027-03-02');
        $guardianUser = User::create(['name' => 'Daw Invented', 'email' => 'guardian@test.local', 'password' => Hash::make('password'), 'status' => 'Active']);
        $guardianUser->assignRole('guardian');
        Guardian::create(['user_id' => $guardianUser->id, 'name' => 'Daw Invented', 'relationship' => 'Mother'])->students()->attach($absent->id, ['is_primary' => true]);
        $mathsName = \App\Models\Subject::find($this->maths)->name;

        foreach ([[$absent->user, '/student/attendance'], [$guardianUser, '/guardian/attendance'], [$absent->user, '/student/attendance?term='.$this->term->id]] as [$user, $url]) {
            $html = $this->actingAs($user)->get($url)->assertOk()->assertSee(self::NOTE)->getContent();
            $this->assertSame(1, substr_count($html, 'data-lesson-family-row'));
            $this->assertMatchesRegularExpression('/data-lesson-family-row>.*?'.preg_quote(e($mathsName), '/').'.*?0%.*?2 lessons recorded: 0 present, 0 late, 2 absent, 0 excused/s', $html);
            // A summary only: no lesson-by-lesson list, no question numbers; the daily figures as before.
            $this->assertStringNotContainsString('data-lesson-row', $html);
            $this->assertDoesNotMatchRegularExpression('/data-lesson-note.*?\(L3\d\)/s', $html);
            $this->assertMatchesRegularExpression('/data-days-absent>0</', $html);
        }
        // Another student's lessons don't show.
        $this->actingAs(Student::where('name', 'Ma Here')->first()->user)->get('/student/attendance')->assertSee('100%')->assertDontSee('2 absent');
    }

    public function test_held_lessons_skip_a_holiday_and_follow_each_days_timetable_version(): void
    {
        // A new version from Tuesday adds maths on Tuesday and English on Wednesday; Tuesday is a holiday.
        $as = fn () => $this->actingAs($this->registrar->user)->from("/registrar/timetables/{$this->nineA->id}");
        $as()->post("/registrar/timetables/{$this->nineA->id}/draft")->assertSessionHasNoErrors();
        $as()->post("/registrar/timetables/{$this->nineA->id}/entries", ['day' => 2, 'period' => 1, 'subject_id' => $this->maths])->assertSessionHasNoErrors();
        $as()->post("/registrar/timetables/{$this->nineA->id}/entries", ['day' => 3, 'period' => 4, 'subject_id' => $this->english])->assertSessionHasNoErrors();
        $as()->post("/registrar/timetables/{$this->nineA->id}/publish", ['effective_from' => '2027-03-02'])->assertSessionHasNoErrors();
        $this->assertSame(2, \App\Models\TimetableVersion::where('section_id', $this->nineA->id)->published()->count());
        \App\Models\CalendarEvent::create(['academic_year_id' => $this->year->id, 'title' => 'Invented Holiday', 'event_type' => 'Holiday',
            'status' => \App\Models\CalendarEvent::STATUS_PUBLISHED, 'start_date' => '2027-03-02', 'end_date' => null]);

        $this->at('16:00', '2027-03-04');
        $summary = app(LessonAttendanceSummary::class);
        // Monday 3 (first version), Tuesday 0 (holiday), Wednesday 1 (second version's English).
        $held = $summary->held($this->nineA, $this->term);
        $this->assertSame(['2027-03-01' => 3, '2027-03-03' => 1],
            collect($held)->groupBy('date')->map(fn ($g) => $g->sum(fn ($h) => count($h['lesson']['periods'])))->all());
        $this->assertSame(4, $summary->coverage($this->nineA, $this->term)['held']);
        // The range method agrees with the day-by-day one.
        $wednesday = Carbon::parse('2027-03-03');
        $this->assertSame(app(\App\Services\LessonAttendanceService::class)->lessons($this->nineA, $wednesday),
            app(\App\Services\LessonAttendanceService::class)->lessonsBetween($this->nineA, $wednesday, $wednesday)['2027-03-03']);
    }

    public function test_the_registrars_track_reminder_opens_the_class_or_the_list(): void
    {
        $tenA = $this->section('10', 'A');
        $this->student('Ko Undecided', $tenA);
        $html = $this->actingAs($this->registrar->user)->get('/registrar/dashboard')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/data-without-track>.*?<td[^>]*>1<\/td>.*?href="'.preg_quote(route('registrar.tracks.show', $tenA), '/').'"/s', $html);

        $tenB = $this->section('10', 'B');
        $this->student('Ma Undecided', $tenB);
        $html = $this->actingAs($this->registrar->user)->get('/registrar/dashboard')->getContent();
        $this->assertMatchesRegularExpression('/data-without-track>.*?<td[^>]*>2<\/td>.*?href="'.preg_quote(route('registrar.tracks.index'), '/').'" class="tap[^"]*" data-set-tracks/s', $html);

        // Set: no longer counted.
        foreach (Student::whereIn('name', ['Ko Undecided', 'Ma Undecided'])->get() as $s) {
            StudentTrack::create(['student_id' => $s->id, 'academic_year_id' => $this->year->id, 'track' => 'science']);
        }
        $this->assertMatchesRegularExpression('/data-without-track>.*?<td[^>]*>0<\/td>/s', $this->actingAs($this->registrar->user)->get('/registrar/dashboard')->getContent());
    }
}
