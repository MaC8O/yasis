<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\CalendarEvent;
use App\Models\Department;
use App\Models\Enrollment;
use App\Models\GradeLevel;
use App\Models\Guardian;
use App\Models\Section;
use App\Models\StaffProfile;
use App\Models\Student;
use App\Models\SubjectOffering;
use App\Models\TeachingAssignment;
use App\Models\TimetableEntry;
use App\Models\User;
use App\Services\TimetablePdf;
use App\Services\TimetableSettingsService;
use App\Services\TimetableToday;
use App\Services\TimetableWeek;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * Timetable PR 4: the Today card (before, during and after school, no school, the current period)
 * on the student, guardian and teacher dashboards, and the week as a PDF for each role that may print
 * it, refused to the others. The clock is fixed on a Monday, in the school's time zone (Asia/Yangon).
 */
class TimetableTodayPdfTest extends TestCase
{
    use RefreshDatabase, SeedsCoreData;

    private const MONDAY = '2027-03-01';

    private StaffProfile $registrar;

    private StaffProfile $thida;

    private StaffProfile $aung;

    private AcademicYear $year;

    private Department $department;

    private Section $nineA;

    private Student $maung;

    private User $parent;

    private int $maths;

    private int $english;

    protected function setUp(): void
    {
        parent::setUp();
        $this->at('07:00');
        $this->seedRoles();
        $this->department = $this->seedDepartment();
        $this->year = $this->seedAcademicCalendar()->academicYear;
        $this->registrar = $this->makeStaff('registrar', 'Registrar', 'registrar@test.local');
        $this->thida = $this->makeStaff('teacher', 'Teacher', 'thida@test.local');
        $this->thida->user->update(['name' => 'Daw Thida']);
        $this->aung = $this->makeStaff('teacher', 'Teacher', 'aung@test.local');
        $this->aung->user->update(['name' => 'U Aung']);
        app(TimetableSettingsService::class)->startDefaults($this->year, $this->registrar->user);

        $level = GradeLevel::where('code', '9')->sole();
        $this->nineA = Section::create(['academic_year_id' => $this->year->id, 'department_id' => $this->department->id, 'grade_level_id' => $level->id,
            'letter' => 'A', 'name' => Section::buildName($level->name, 'A'), 'home_room' => 'Room 9']);
        [$this->maths, $this->english] = SubjectOffering::active()->ordered()->where('grade_level_id', $level->id)->whereNull('track')->limit(2)->pluck('subject_id')->all();
        foreach ([[$this->maths, $this->thida], [$this->english, $this->aung]] as [$subject, $teacher]) {
            TeachingAssignment::create(['section_id' => $this->nineA->id, 'subject_id' => $subject, 'teacher_id' => $teacher->id, 'starts_on' => TeachingAssignment::yearStart($this->nineA->id)]);
        }
        // Monday: maths as a double in periods 1 and 2, English in period 4 (after lunch is period 4: 11:45).
        $this->publish([[1, 1, $this->maths], [1, 4, $this->english], [2, 1, $this->english]], doubleAt: [1, 1]);

        $this->maung = $this->student('Maung Invented');
        $this->parent = $this->guardianOf($this->maung);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function at(string $time, string $date = self::MONDAY): void
    {
        Carbon::setTestNow(Carbon::parse("{$date} {$time}", config('app.timezone')));
        // A fresh session: moving the clock on would otherwise trip the idle sign-out.
        $this->flushSession();
    }

    private function publish(array $cells, ?array $doubleAt = null): void
    {
        $as = fn () => $this->actingAs($this->registrar->user)->from("/registrar/timetables/{$this->nineA->id}");
        $as()->post("/registrar/timetables/{$this->nineA->id}/draft")->assertSessionHasNoErrors();
        foreach ($cells as [$day, $period, $subject]) {
            $as()->post("/registrar/timetables/{$this->nineA->id}/entries", ['day' => $day, 'period' => $period, 'subject_id' => $subject])->assertSessionHasNoErrors();
        }
        if ($doubleAt) {
            $entry = TimetableEntry::where('day', $doubleAt[0])->where('period_number', $doubleAt[1])->latest('id')->first();
            $as()->post("/registrar/timetables/entries/{$entry->id}/double")->assertSessionHasNoErrors();
        }
        $as()->post("/registrar/timetables/{$this->nineA->id}/publish", ['effective_from' => today()->toDateString()])->assertSessionHasNoErrors();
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

    private function guardianOf(Student $child): User
    {
        $user = User::create(['name' => 'Daw Invented Parent', 'email' => 'parent'.$child->id.'@test.local', 'password' => Hash::make('password'), 'status' => 'Active']);
        $user->assignRole('guardian');
        Guardian::create(['user_id' => $user->id, 'relationship' => 'Mother'])->students()->attach($child->id, ['is_primary' => true]);

        return $user;
    }

    private function card(User $user, string $path): string
    {
        $response = $this->actingAs($user)->get($path);
        $this->assertSame(200, $response->status(), $path.' → '.$response->headers->get('Location'));
        $html = $response->getContent();
        $this->assertStringContainsString('data-today-card', $html);

        return $html;
    }

    private function currentStart(string $html): ?string
    {
        return preg_match('/data-today-item data-start="([0-9:]+)"[^>]*data-current/', $html, $m) ? $m[1] : null;
    }

    public function test_before_school_the_card_says_when_the_first_period_starts(): void
    {
        $this->at('07:30');
        $html = $this->card($this->maung->user, '/student/dashboard');
        $this->assertStringContainsString('data-state="before"', $html);
        $this->assertMatchesRegularExpression('/data-state-text="before"\s*>First period at 9:00/', $html);
        $this->assertNull($this->currentStart($html));
        // Monday's periods and the lunch, in time order, each subject in its colour; Tuesday's English isn't today.
        $this->assertSame(3, substr_count($html, 'data-today-period'));
        $this->assertSame(1, substr_count($html, 'data-break'));
        $this->assertMatchesRegularExpression('/9:00–9:45.*9:45–10:30.*Lunch.*11:45–12:30/s', $html);
        $this->assertStringContainsString('border-left:4px solid', $html);
        $this->assertStringContainsString(route('student.schedule.index'), $html);
    }

    public function test_during_school_the_current_period_or_break_is_marked(): void
    {
        $this->at('09:50');
        $html = $this->card($this->maung->user, '/student/dashboard');
        $this->assertStringContainsString('data-state="during"', $html);
        $this->assertSame('09:45', $this->currentStart($html));
        $this->assertSame(1, substr_count($html, 'data-current'));
        $this->assertMatchesRegularExpression('/data-state-text="during"[^>]*>School is in session/', $html);

        $this->at('11:20');
        $this->assertSame('11:15', $this->currentStart($this->card($this->maung->user, '/student/dashboard')));

        // Between two placed periods with nothing on: still the school day, nothing marked.
        $this->at('10:40');
        $html = $this->card($this->maung->user, '/student/dashboard');
        $this->assertStringContainsString('data-state="during"', $html);
        $this->assertNull($this->currentStart($html));

        // The state and the current item, as the minute script works them out.
        $items = [['kind' => 'period', 'start' => '09:00', 'end' => '09:45'], ['kind' => 'break', 'start' => '11:15', 'end' => '11:45'], ['kind' => 'period', 'start' => '11:45', 'end' => '12:30']];
        $this->assertSame(['before', 'during', 'during', 'after'], array_map(fn ($t) => TimetableToday::state($items, $t), ['08:59', '09:00', '12:29', '12:30']));
        $this->assertSame([0, null, 1, 2, null], array_map(fn ($t) => TimetableToday::current($items, $t), ['09:00', '09:45', '11:15', '11:45', '12:30']));
    }

    public function test_after_school_the_card_says_done_for_today(): void
    {
        $this->at('15:10');
        $html = $this->card($this->maung->user, '/student/dashboard');
        $this->assertStringContainsString('data-state="after"', $html);
        $this->assertMatchesRegularExpression('/data-state-text="after"[^>]*>Done for today/', $html);
        $this->assertNull($this->currentStart($html));
    }

    public function test_no_school_on_a_day_the_school_does_not_meet_or_a_holiday(): void
    {
        $this->at('10:00', '2027-03-06');
        $html = $this->card($this->maung->user, '/student/dashboard');
        $this->assertStringContainsString('data-state="closed"', $html);
        $this->assertStringContainsString('No school today: Saturday', $html);

        CalendarEvent::create(['academic_year_id' => $this->year->id, 'title' => 'Invented Full Moon Day', 'event_type' => 'Holiday', 'status' => CalendarEvent::STATUS_PUBLISHED,
            'start_date' => '2027-03-02', 'end_date' => '2027-03-02', 'created_by' => $this->registrar->user->id]);
        $this->at('10:00', '2027-03-02');
        foreach ([[$this->maung->user, '/student/dashboard'], [$this->parent, '/guardian/dashboard'], [$this->aung->user, '/teacher/dashboard']] as [$user, $path]) {
            $html = $this->card($user, $path);
            $this->assertStringContainsString('No school today: Invented Full Moon Day', $html);
            $this->assertStringNotContainsString('data-today-period', $html);
        }
    }

    public function test_the_guardian_sees_each_childs_day_and_the_teacher_their_own(): void
    {
        $other = Section::create(['academic_year_id' => $this->year->id, 'department_id' => $this->department->id, 'grade_level_id' => $this->nineA->grade_level_id,
            'letter' => 'B', 'name' => Section::buildName($this->nineA->gradeLevel->name, 'B')]);
        $sister = $this->student('Ma Invented Sister', $other);
        Guardian::where('user_id', $this->parent->id)->first()->students()->attach($sister->id, ['is_primary' => true]);

        // One card per child on the one dashboard: Maung's with the period running now, the sister's (9-B has no timetable) saying so.
        $this->at('09:10');
        $html = $this->card($this->parent, '/guardian/dashboard');
        $this->assertSame(2, substr_count($html, 'data-today-card'));
        $this->assertStringContainsString('Today · Maung Invented', $html);
        $this->assertStringContainsString('Today · Ma Invented Sister', $html);
        $this->assertSame('09:00', $this->currentStart($html));
        $this->assertStringContainsString('Daw Thida', $html);
        $this->assertStringContainsString(e(route('guardian.schedule.index', ['child' => $this->maung->id])), $html);
        $this->assertStringContainsString(e(route('guardian.schedule.index', ['child' => $sister->id])), $html);
        $this->assertMatchesRegularExpression('/data-today-none>\s*No timetable has been published for today\./', $html);

        // The teacher: only their own periods (U Aung teaches English in period 4 on Monday).
        $html = $this->card($this->aung->user, '/teacher/dashboard');
        $this->assertSame(1, substr_count($html, 'data-today-period'));
        $this->assertStringContainsString('Grade 9-A', $html);
        $this->assertStringContainsString('data-state="before"', $html);
        $this->assertMatchesRegularExpression('/First period at 11:45/', $html);

        // A school day without periods: the teacher has none; the class has a timetable, just nothing that day.
        $this->at('09:10', '2027-03-03');
        $this->assertMatchesRegularExpression('/data-today-none>\s*You have no periods today\./', $this->card($this->thida->user, '/teacher/dashboard'));
        $html = $this->card($this->maung->user, '/student/dashboard');
        $this->assertMatchesRegularExpression('/data-today-none>\s*No periods today\./', $html);
        $this->assertStringNotContainsString('data-break', $html);
    }

    public function test_the_pdf_merges_a_double_period_and_prints_the_header_breaks_rooms_and_names(): void
    {
        $week = app(TimetableWeek::class)->forSection($this->nineA, TimetableWeek::weekOf(today()));
        $grid = TimetablePdf::grid($week);
        $this->assertSame(2, $grid['p1'][self::MONDAY]['span']);
        $this->assertSame('covered', $grid['p2'][self::MONDAY]);
        $this->assertSame(1, $grid['p1']['2027-03-02']['span']);

        $html = view('timetables.pdf.week', ['week' => $week, 'title' => $this->nineA->name, 'monday' => TimetableWeek::weekOf(today()), 'grid' => $grid,
            'effective' => Carbon::parse($week['effective']), 'printed' => now()])->render();
        $this->assertStringContainsString('In effect from 1 Mar 2027', $html);
        $this->assertStringContainsString('Printed 1 Mar 2027', $html);
        $this->assertStringContainsString(\App\Support\SchoolProfile::current()->nameEn(), $html);
        $this->assertStringContainsString('data:image', $html);
        $this->assertStringContainsString('Lunch', $html);
        $this->assertSame(1, substr_count($html, 'Double period'));
        $this->assertStringContainsString('Room 9', $html);
        $this->assertStringContainsString('rowspan="2"', $html);
        $this->assertStringContainsString('border-left:4px solid', $html);
    }

    public function test_each_role_that_may_print_gets_the_pdf(): void
    {
        $vp = $this->makeStaff('vp_academic', 'VP_Academic', 'vp@test.local');
        $principal = $this->makeStaff('principal', 'Principal', 'principal@test.local');
        $id = $this->nineA->id;
        $cases = [
            [$this->registrar->user, "/registrar/timetables/{$id}/pdf", 'grade-9-a'],
            [$this->registrar->user, "/registrar/timetables/teachers/{$this->thida->id}/pdf", 'daw-thida'],
            [$principal->user, "/principal/timetables/classes/{$id}/pdf?date=".self::MONDAY, 'grade-9-a'],
            [$principal->user, "/principal/timetables/teachers/{$this->aung->id}/pdf", 'u-aung'],
            [$vp->user, "/vp_academic/timetables/classes/{$id}/pdf", 'grade-9-a'],
            [$vp->user, "/vp_academic/timetables/teachers/{$this->thida->id}/pdf", 'daw-thida'],
            [$this->thida->user, '/teacher/timetable/pdf?week='.self::MONDAY, 'daw-thida'],
            [$this->maung->user, '/student/schedule/pdf', 'grade-9-a'],
            [$this->parent, '/guardian/schedule/pdf?child='.$this->maung->id, 'grade-9-a'],
        ];
        foreach ($cases as [$user, $path, $slug]) {
            $response = $this->actingAs($user)->get($path)->assertOk();
            $this->assertSame('application/pdf', $response->headers->get('Content-Type'), $path);
            $this->assertStringStartsWith('%PDF', $response->getContent(), $path);
            $this->assertStringContainsString("timetable-{$slug}-".self::MONDAY.'.pdf', $response->headers->get('Content-Disposition'), $path);
        }
        // The button on each page.
        foreach ([[$this->maung->user, '/student/schedule'], [$this->parent, '/guardian/schedule'], [$this->thida->user, '/teacher/timetable'],
            [$principal->user, "/principal/timetables/classes/{$id}"], [$vp->user, "/vp_academic/timetables/teachers/{$this->thida->id}"],
            [$this->registrar->user, "/registrar/timetables/{$id}"]] as [$user, $path]) {
            $this->actingAs($user)->get($path)->assertOk()->assertSee('Download PDF');
        }
        // The Registrar's teacher picker leads to the teacher's PDF.
        $this->actingAs($this->registrar->user)->get("/registrar/timetables?teacher={$this->aung->id}&week=".self::MONDAY)
            ->assertRedirect(route('registrar.timetables.teacher.pdf', [$this->aung, 'week' => self::MONDAY]));
    }

    public function test_everyone_else_is_refused_the_pdf(): void
    {
        $treasurer = $this->makeStaff('treasurer', 'Treasurer', 'treasurer@test.local');
        $id = $this->nineA->id;
        $leaders = ["/registrar/timetables/{$id}/pdf", "/registrar/timetables/teachers/{$this->thida->id}/pdf",
            "/principal/timetables/classes/{$id}/pdf", "/principal/timetables/teachers/{$this->thida->id}/pdf",
            "/vp_academic/timetables/classes/{$id}/pdf", "/vp_academic/timetables/teachers/{$this->thida->id}/pdf"];
        foreach ([$this->thida->user, $this->maung->user, $this->parent, $treasurer->user] as $user) {
            foreach ($leaders as $path) {
                $this->actingAs($user)->get($path)->assertForbidden();
            }
        }
        // Each family or teacher route is for its own role only.
        foreach ([[$this->maung->user, '/teacher/timetable/pdf'], [$this->parent, '/student/schedule/pdf'], [$this->thida->user, '/guardian/schedule/pdf'],
            [$treasurer->user, '/student/schedule/pdf'], [$this->registrar->user, '/teacher/timetable/pdf']] as [$user, $path]) {
            $this->actingAs($user)->get($path)->assertForbidden();
        }
        // A guardian asking for another family's child gets their own child's class, never the other's.
        $stranger = $this->student('Ko Invented Stranger', Section::create(['academic_year_id' => $this->year->id, 'department_id' => $this->department->id,
            'grade_level_id' => $this->nineA->grade_level_id, 'letter' => 'C', 'name' => Section::buildName($this->nineA->gradeLevel->name, 'C')]));
        $file = $this->actingAs($this->parent)->get('/guardian/schedule/pdf?child='.$stranger->id)->assertOk()->headers->get('Content-Disposition');
        $this->assertStringContainsString('grade-9-a', $file);
        $this->assertStringNotContainsString('grade-9-c', $file);
        // A student with no class this year has nothing to print.
        $loose = User::create(['name' => 'Loose', 'email' => 'loose@test.local', 'password' => Hash::make('password'), 'status' => 'Active']);
        $loose->assignRole('student');
        Student::create(['student_id_number' => 'T-00001', 'name' => 'Loose', 'admission_date' => now()->subMonth(), 'department_id' => $this->department->id,
            'enrollment_status' => 'Enrolled', 'user_id' => $loose->id]);
        $this->actingAs($loose)->get('/student/schedule/pdf')->assertNotFound();
        // Signed out: to the sign-in page.
        auth()->logout();
        $this->get('/student/schedule/pdf')->assertRedirect();
    }
}
