<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\BellSchedule;
use App\Models\CalendarEvent;
use App\Models\Department;
use App\Models\Division;
use App\Models\Enrollment;
use App\Models\GradeLevel;
use App\Models\Guardian;
use App\Models\Section;
use App\Models\StaffProfile;
use App\Models\Student;
use App\Models\StudentTrack;
use App\Models\Subject;
use App\Models\SubjectOffering;
use App\Models\TeachingAssignment;
use App\Models\User;
use App\Services\DivisionService;
use App\Services\TimetableSettingsService;
use App\Services\TimetableWeek;
use App\Support\SubjectPalette;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * Timetable PR 3: the student's My Schedule week (own track only), the guardian's Schedule, the
 * teacher's My Timetable (with breaks across divisions), the Principal's and VP's read-only views,
 * "No school" on holidays, the notice on publish (F), subject colours (H), and the two follow-ups
 * from the 17 December deploy.
 */
class TimetablePortalsTest extends TestCase
{
    use RefreshDatabase, SeedsCoreData;

    private StaffProfile $registrar;

    private StaffProfile $thida;

    private StaffProfile $aung;

    private StaffProfile $kyaw;

    private AcademicYear $year;

    private Department $department;

    private Carbon $monday;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->department = $this->seedDepartment();
        $this->year = $this->seedAcademicCalendar()->academicYear;
        $this->registrar = $this->makeStaff('registrar', 'Registrar', 'registrar@test.local');
        foreach (['thida' => 'Daw Thida', 'aung' => 'U Aung', 'kyaw' => 'U Kyaw'] as $key => $name) {
            $this->{$key} = $this->makeStaff('teacher', 'Teacher', "{$key}@test.local");
            $this->{$key}->user->update(['name' => $name]);
        }
        app(TimetableSettingsService::class)->startDefaults($this->year, $this->registrar->user);
        // Published from today, so next week is fully in force whatever day the tests run.
        $this->monday = TimetableWeek::weekOf(today())->addWeek();
    }

    private function section(string $grade, string $letter): Section
    {
        $level = GradeLevel::where('code', $grade)->sole();

        return Section::create(['academic_year_id' => $this->year->id, 'department_id' => $this->department->id, 'grade_level_id' => $level->id,
            'letter' => $letter, 'name' => Section::buildName($level->name, $letter)]);
    }

    private function subjects(string $grade, ?string $track = null, bool $common = false): array
    {
        return SubjectOffering::active()->ordered()->where('grade_level_id', GradeLevel::where('code', $grade)->sole()->id)
            ->when($track, fn ($q) => $q->where('track', $track))->when($common, fn ($q) => $q->whereNull('track'))->pluck('subject_id')->all();
    }

    private function assign(Section $section, int $subjectId, StaffProfile $teacher): void
    {
        TeachingAssignment::create(['section_id' => $section->id, 'subject_id' => $subjectId, 'teacher_id' => $teacher->id, 'starts_on' => TeachingAssignment::yearStart($section->id)]);
    }

    private function registrar(Section $section)
    {
        return $this->actingAs($this->registrar->user)->from("/registrar/timetables/{$section->id}");
    }

    /** Draft, place [day, period, subject] cells, publish from today. */
    private function publishWith(Section $section, array $cells)
    {
        $this->registrar($section)->post("/registrar/timetables/{$section->id}/draft")->assertSessionHasNoErrors();
        foreach ($cells as [$day, $period, $subject]) {
            $this->registrar($section)->post("/registrar/timetables/{$section->id}/entries", ['day' => $day, 'period' => $period, 'subject_id' => $subject])->assertSessionHasNoErrors();
        }

        return $this->registrar($section)->post("/registrar/timetables/{$section->id}/publish", ['effective_from' => today()->toDateString()])->assertSessionHasNoErrors();
    }

    private function student(Section $section, string $name, ?string $track = null): Student
    {
        $user = User::create(['name' => $name, 'email' => str()->slug($name).'@test.local', 'password' => Hash::make('password'), 'status' => 'Active']);
        $user->assignRole('student');
        $student = Student::create(['student_id_number' => 'T-'.fake()->unique()->numberBetween(10000, 99999), 'name' => $name, 'admission_date' => now()->subMonth(),
            'department_id' => $this->department->id, 'enrollment_status' => 'Enrolled', 'user_id' => $user->id]);
        Enrollment::create(['student_id' => $student->id, 'section_id' => $section->id, 'status' => 'Active']);
        if ($track) {
            StudentTrack::create(['student_id' => $student->id, 'academic_year_id' => $this->year->id, 'track' => $track]);
        }

        return $student;
    }

    private function guardianOf(Student ...$children): User
    {
        $user = User::create(['name' => 'Daw Invented Parent', 'email' => 'parent'.$children[0]->id.'@test.local', 'password' => Hash::make('password'), 'status' => 'Active']);
        $user->assignRole('guardian');
        $guardian = Guardian::create(['user_id' => $user->id, 'relationship' => 'Mother']);
        foreach ($children as $child) {
            $guardian->students()->attach($child->id, ['is_primary' => true]);
        }

        return $user;
    }

    private function week(): string
    {
        return $this->monday->toDateString();
    }

    public function test_my_schedule_is_the_students_week_with_their_own_track_teachers_rooms_and_day_tabs(): void
    {
        $tenA = $this->section('10', 'A');
        $tenA->update(['home_room' => 'Room 10']);
        $common = $this->subjects('10', null, true)[0];
        $science = $this->subjects('10', 'science')[0];
        $arts = $this->subjects('10', 'arts')[0];
        $this->assign($tenA, $common, $this->thida);
        $this->assign($tenA, $science, $this->aung);
        $this->assign($tenA, $arts, $this->kyaw);
        $this->publishWith($tenA, [[1, 1, $common], [2, 1, $science], [2, 1, $arts]]);

        $sci = $this->student($tenA, 'Maung Invented Science', 'science');
        $page = $this->actingAs($sci->user)->get('/student/schedule?week='.$this->week())->assertOk();
        $html = $page->getContent();
        $this->assertStringContainsString('data-subject="'.$common.'"', $html);
        $this->assertStringContainsString('data-subject="'.$science.'"', $html);
        $this->assertStringNotContainsString('data-subject="'.$arts.'"', $html);
        // Each period on its own day only: Monday's subject drawn twice (day tabs and grid), not every day.
        $this->assertSame(2, substr_count($html, 'data-subject="'.$common.'"'));
        $page->assertSee('Daw Thida')->assertSee('Room 10')->assertSee('Science track', false);
        // Each subject in its own colour.
        $this->assertStringContainsString(SubjectPalette::style(Subject::find($common)->colour), html_entity_decode($html));
        // Phones: one tab per school day; wider screens: the grid.
        $this->assertSame(5, substr_count($html, 'data-day-tab='));
        $this->assertStringContainsString('data-week-grid', $html);
        $this->assertStringContainsString('Lunch', $html);
        $page->assertSee('Next week')->assertSee('Previous week');

        // Without a track yet: both tracks, labelled.
        $none = $this->student($tenA, 'Ma Invented Undecided');
        $html = $this->actingAs($none->user)->get('/student/schedule?week='.$this->week())->assertOk()->getContent();
        $this->assertStringContainsString('data-subject="'.$arts.'"', $html);
        $this->assertStringContainsString('data-subject="'.$science.'"', $html);

        // The week before the timetable starts shows nothing yet.
        $this->actingAs($sci->user)->get('/student/schedule?week='.$this->monday->copy()->subWeeks(3)->toDateString())->assertOk()->assertSee('No timetable has been published for this week yet.');
        $this->actingAs($sci->user)->get('/student/schedule?week=not-a-date')->assertSessionHasErrors('week');
    }

    public function test_the_guardian_switches_between_children_and_sees_who_teaches(): void
    {
        $nineA = $this->section('9', 'A');
        $sixA = $this->section('6', 'A');
        $nine = $this->subjects('9')[0];
        $six = $this->subjects('6')[1];
        $this->assign($nineA, $nine, $this->thida);
        $this->assign($sixA, $six, $this->aung);
        $this->publishWith($nineA, [[1, 1, $nine]]);
        $this->publishWith($sixA, [[3, 2, $six]]);
        $older = $this->student($nineA, 'Maung Invented Older');
        $younger = $this->student($sixA, 'Ma Invented Younger');
        $parent = $this->guardianOf($older, $younger);

        $page = $this->actingAs($parent)->get('/guardian/schedule?week='.$this->week())->assertOk()->assertSee('Maung Invented Older')->assertSee('Daw Thida');
        $this->assertStringContainsString('data-subject="'.$nine.'"', $page->getContent());
        $page = $this->actingAs($parent)->get("/guardian/schedule?child={$younger->id}&week=".$this->week())->assertOk()->assertSee('U Aung')->assertSee('Grade 6-A');
        $this->assertStringContainsString('data-subject="'.$six.'"', $page->getContent());
        $this->assertStringNotContainsString('data-subject="'.$nine.'"', $page->getContent());

        // Another family's child isn't shown: the page falls back to the guardian's own first child.
        $stranger = $this->student($nineA, 'Saw Invented Stranger');
        $this->actingAs($parent)->get("/guardian/schedule?child={$stranger->id}")->assertOk()->assertDontSee('Saw Invented Stranger');
        $this->actingAs($parent)->get('/guardian/dashboard')->assertOk()->assertSee(route('guardian.schedule.index'), false);
    }

    public function test_my_timetable_lists_every_period_and_the_breaks_of_each_division(): void
    {
        // Middle School has lunch at 12:00-12:30 (period 4 first); the High School keeps 11:15-11:45.
        $ms = app(DivisionService::class)->addSchedule($this->year, Division::where('name', 'Middle School')->sole(), today()->toDateString(), $this->registrar->user);
        $rows = $ms->slots()->get()->map(fn ($s) => ['kind' => $s->kind, 'period_number' => $s->period_number, 'label' => $s->label,
            'starts_at' => $s->kind === 'lunch' ? '12:00' : ($s->period_number === 4 ? '11:15' : $s->start()),
            'ends_at' => $s->kind === 'lunch' ? '12:30' : ($s->period_number === 4 ? '12:00' : $s->end()),
            'days' => array_map('strval', $s->days ?? [])])->all();
        app(TimetableSettingsService::class)->saveSchedule($ms, $rows, today()->toDateString(), false, $this->registrar->user);

        $sixA = $this->section('6', 'A');
        $nineA = $this->section('9', 'A');
        $six = $this->subjects('6')[0];
        $nine = $this->subjects('9')[0];
        $this->assign($sixA, $six, $this->thida);
        $this->assign($nineA, $nine, $this->thida);
        $this->publishWith($sixA, [[1, 1, $six], [1, 4, $six]]);
        $this->publishWith($nineA, [[1, 2, $nine]]);

        $page = $this->actingAs($this->thida->user)->get('/teacher/timetable?week='.$this->week())->assertOk()
            ->assertSee('Grade 6-A')->assertSee('Grade 9-A')->assertSee('11:15-12:00')->assertSee('12:00-12:30')->assertSee('11:15-11:45');
        $html = $page->getContent();
        $this->assertStringContainsString('(Middle School)', $html);
        $this->assertStringContainsString('(High School)', $html);
        // 3 periods, each drawn twice (the phone day tabs and the week grid), in their subjects' colours.
        $this->assertSame(6, substr_count($html, 'data-subject='));
        foreach ([$six, $nine] as $subject) {
            $this->assertStringContainsString(SubjectPalette::style(Subject::find($subject)->colour), html_entity_decode($html));
        }

        $this->actingAs($this->aung->user)->get('/teacher/timetable?week='.$this->week())->assertOk()->assertSee('You have no periods on a published timetable this week.');
    }

    public function test_a_holiday_shows_no_school(): void
    {
        $nineA = $this->section('9', 'A');
        $nine = $this->subjects('9')[0];
        $this->assign($nineA, $nine, $this->thida);
        $this->publishWith($nineA, [[3, 1, $nine]]);
        $student = $this->student($nineA, 'Maung Invented Holiday');
        $wednesday = $this->monday->copy()->addDays(2);
        CalendarEvent::create(['academic_year_id' => $this->year->id, 'title' => 'Invented Full Moon Day', 'event_type' => 'Holiday', 'status' => CalendarEvent::STATUS_PUBLISHED,
            'start_date' => $wednesday->toDateString(), 'end_date' => $wednesday->toDateString(), 'created_by' => $this->registrar->user->id]);

        $html = $this->actingAs($student->user)->get('/student/schedule?week='.$this->week())->assertOk()->assertSee('No school: Invented Full Moon Day')->getContent();
        $this->assertStringNotContainsString('data-subject="'.$nine.'"', $html);
        $this->actingAs($this->thida->user)->get('/teacher/timetable?week='.$this->week())->assertOk()->assertSee('No school: Invented Full Moon Day');
        $principal = $this->makeStaff('principal', 'Principal', 'principal@test.local');
        $this->actingAs($principal->user)->get('/principal/timetables?date='.$wednesday->toDateString())->assertOk()->assertSee('No school: Invented Full Moon Day');
    }

    public function test_leaders_see_the_whole_school_a_class_and_a_teacher_read_only_with_drafts_waiting(): void
    {
        $nineA = $this->section('9', 'A');
        $sixA = $this->section('6', 'A');
        $nine = $this->subjects('9')[0];
        $six = $this->subjects('6')[0];
        $this->assign($nineA, $nine, $this->thida);
        $this->assign($sixA, $six, $this->aung);
        $this->publishWith($nineA, [[1, 1, $nine]]);
        // 6-A has only a draft.
        $this->registrar($sixA)->post("/registrar/timetables/{$sixA->id}/draft");
        $this->registrar($sixA)->post("/registrar/timetables/{$sixA->id}/entries", ['day' => 1, 'period' => 2, 'subject_id' => $six])->assertSessionHasNoErrors();

        $principal = $this->makeStaff('principal', 'Principal', 'principal@test.local');
        $vp = $this->makeStaff('vp_academic', 'VP_Academic', 'vp@test.local');
        $monday = $this->week();
        foreach ([[$principal, 'principal'], [$vp, 'vp_academic']] as [$leader, $portal]) {
            $page = $this->actingAs($leader->user)->get("/{$portal}/timetables?date={$monday}")->assertOk()->assertSee('Timetable on')->assertSee('Daw Thida');
            $html = $page->getContent();
            $this->assertSame(2, substr_count($html, 'data-day-class='));
            $this->assertSame(1, substr_count($html, 'data-draft-waiting'));
            $this->assertSame(0, preg_match_all('#<form(?![^>]*/logout")[^>]+method="POST"#i', $html)); // none but signing out (menu and idle warning)

            $this->actingAs($leader->user)->get("/{$portal}/timetables?date={$monday}&section={$sixA->id}")->assertRedirect(route("{$portal}.timetables.class", [$sixA, 'date' => $monday]));
            $class = $this->actingAs($leader->user)->get(route("{$portal}.timetables.class", [$sixA, 'date' => $monday]))->assertOk()->assertSee('Draft waiting')->assertSee('No timetable is published for this week.');
            $this->assertStringNotContainsString('data-subject="'.$six.'"', $class->getContent());
            $draft = $this->actingAs($leader->user)->get(route("{$portal}.timetables.class", [$sixA, 'date' => $monday, 'draft' => 1]))->assertOk()->getContent();
            $this->assertStringContainsString('data-draft-shown', $draft);
            $this->assertStringContainsString('data-subject="'.$six.'"', $draft);

            $this->actingAs($leader->user)->get("/{$portal}/timetables?date={$monday}&teacher={$this->thida->id}")->assertRedirect(route("{$portal}.timetables.teacher", [$this->thida, 'date' => $monday]));
            $this->actingAs($leader->user)->get(route("{$portal}.timetables.teacher", [$this->thida, 'date' => $monday]))->assertOk()->assertSee('Grade 9-A');
            $this->actingAs($leader->user)->get(route("{$portal}.timetables.teacher", [$this->registrar, 'date' => $monday]))->assertNotFound();
        }
        $sunday = $this->monday->copy()->addDays(6)->toDateString();
        $this->actingAs($principal->user)->get("/principal/timetables?date={$sunday}")->assertOk()->assertSee("The school doesn't meet on Sundays.", false);
        $this->actingAs($principal->user)->get('/principal/timetables?date=nonsense')->assertSessionHasErrors('date');
    }

    public function test_the_registrars_grid_shows_subject_colours_and_the_rules_hide_teachers_and_drafts(): void
    {
        $nineA = $this->section('9', 'A');
        $nine = $this->subjects('9')[0];
        $this->assign($nineA, $nine, $this->thida);
        $this->publishWith($nineA, [[1, 1, $nine]]);
        $this->registrar($nineA)->post("/registrar/timetables/{$nineA->id}/draft");
        $grid = $this->actingAs($this->registrar->user)->get("/registrar/timetables/{$nineA->id}")->assertOk()->getContent();
        $this->assertStringContainsString(SubjectPalette::style(Subject::find($nine)->colour), html_entity_decode($grid));

        $student = $this->student($nineA, 'Maung Invented Rules');
        $parent = $this->guardianOf($student);
        $principal = $this->makeStaff('principal', 'Principal', 'principal@test.local');
        $this->actingAs($parent)->get('/guardian/schedule?week='.$this->week())->assertOk()->assertSee('Daw Thida');
        $this->actingAs($principal->user)->get(route('principal.timetables.class', [$nineA, 'date' => $this->week()]))->assertOk()->assertSee('Draft waiting');

        // L31 "no": families don't see the teacher (the student's own page still lists them, as before).
        \App\Models\TimetableRule::where('key', 'families_see_teacher')->update(['value' => 'no']);
        $this->actingAs($parent)->get('/guardian/schedule?week='.$this->week())->assertOk()->assertDontSee('Daw Thida');
        // L28 "no": no "Draft waiting", and asking for the draft shows the published week.
        \App\Models\TimetableRule::where('key', 'leaders_see_drafts')->update(['value' => 'no']);
        $class = $this->actingAs($principal->user)->get(route('principal.timetables.class', [$nineA, 'date' => $this->week(), 'draft' => 1]))->assertOk()->assertDontSee('Draft waiting');
        $this->assertStringNotContainsString('data-draft-shown', $class->getContent());
        $this->assertStringContainsString('data-subject="'.$nine.'"', $class->getContent());
        $this->assertStringNotContainsString('data-draft-waiting', $this->actingAs($principal->user)->get('/principal/timetables?date='.$this->week())->getContent());
    }

    public function test_each_timetable_page_is_for_its_own_role_only(): void
    {
        $nineA = $this->section('9', 'A');
        $student = $this->student($nineA, 'Maung Invented Access');
        $parent = $this->guardianOf($student);
        $this->actingAs($student->user)->get('/guardian/schedule')->assertForbidden();
        $this->actingAs($student->user)->get('/teacher/timetable')->assertForbidden();
        $this->actingAs($parent)->get('/student/schedule')->assertForbidden();
        $this->actingAs($this->thida->user)->get('/principal/timetables')->assertForbidden();
        $this->actingAs($this->thida->user)->get('/vp_academic/timetables')->assertForbidden();
        $this->actingAs($this->registrar->user)->get('/teacher/timetable')->assertForbidden();
        $this->actingAs($this->registrar->user)->get("/principal/timetables/classes/{$nineA->id}")->assertForbidden();
    }

    public function test_publishing_sends_a_notice_to_the_class_students_guardians_and_teachers(): void
    {
        $nineA = $this->section('9', 'A');
        [$first, $second] = $this->subjects('9');
        $this->assign($nineA, $first, $this->thida);
        $this->assign($nineA, $second, $this->aung);
        $student = $this->student($nineA, 'Maung Invented Notice');
        $parent = $this->guardianOf($student);
        $other = $this->section('9', 'B');
        $outsider = $this->student($other, 'Ma Invented Elsewhere');

        $this->publishWith($nineA, [[1, 1, $first], [2, 1, $second]])->assertSessionHas('status', fn ($s) => str_contains($s, '4 notice(s) sent'));

        foreach ([$student->user, $parent, $this->thida->user, $this->aung->user] as $user) {
            $this->assertSame(1, $user->notifications()->count());
            $this->assertSame('timetable_published', $user->notifications()->first()->data['kind']);
        }
        $this->assertSame(0, $outsider->user->notifications()->count());
        $this->assertSame(0, $this->kyaw->user->notifications()->count());
        $this->assertStringContainsString('Grade 9-A has a new timetable from '.today()->format('j M Y'), $student->user->notifications()->first()->data['title']);
        $this->assertStringContainsString('/guardian/schedule?child='.$student->id, $parent->notifications()->first()->data['url']);
        $this->assertSame(4, AuditLog::where('action', 'Published timetable')->latest('id')->first()->details['notices']);
        $this->actingAs($parent)->get('/notifications')->assertOk()->assertSee('Grade 9-A has a new timetable');
    }

    public function test_every_subject_has_a_colour_distinct_in_each_of_its_grades_and_chapel_from_all(): void
    {
        $subjects = Subject::all();
        $this->assertTrue($subjects->every(fn ($s) => $s->colour >= 1 && $s->colour <= count(SubjectPalette::COLOURS)));
        foreach (SubjectOffering::get()->groupBy('grade_level_id') as $offerings) {
            $colours = Subject::whereIn('id', $offerings->pluck('subject_id'))->pluck('colour');
            $this->assertSame($colours->count(), $colours->unique()->count());
        }
        $chapel = Subject::where('code', 'CHAPEL')->sole();
        $this->assertSame(0, Subject::whereKeyNot($chapel->id)->where('colour', $chapel->colour)->count());

        // A new subject takes an unused colour; joining a grade whose subject has its colour moves it.
        $vp = $this->makeStaff('vp_academic', 'VP_Academic', 'vp@test.local');
        $this->actingAs($vp->user)->from('/vp_academic/subjects')->post('/vp_academic/subjects', ['code' => 'INVT', 'name' => 'Invented Studies', 'department_id' => $this->department->id])->assertSessionHasNoErrors();
        $new = Subject::where('code', 'INVT')->sole();
        $this->assertSame(0, Subject::whereKeyNot($new->id)->where('colour', $new->colour)->count());
        $grade = GradeLevel::where('code', '9')->sole();
        $taken = Subject::find($this->subjects('9')[0])->colour;
        $new->forceFill(['colour' => $taken])->saveQuietly();
        $admin = $this->makeStaff('admin', 'Admin', 'admin@test.local');
        $this->actingAs($admin->user)->from('/admin/curriculum?level=9')->post("/admin/curriculum/levels/{$grade->id}", [
            'subject_id' => $new->id, 'report_label' => 'INVENTED', 'is_compulsory' => '1', 'grading_mode' => 'score', 'counts_in_result' => '0',
        ])->assertSessionHasNoErrors();
        $this->assertNotSame($taken, $new->fresh()->colour);
        $this->assertNotContains($new->fresh()->colour, Subject::whereIn('id', $this->subjects('9'))->whereKeyNot($new->id)->pluck('colour')->all());

        // Every colour's text keeps a contrast above 6.9:1 on its background.
        $lum = function (string $hex) {
            $c = array_map(fn ($i) => hexdec(substr($hex, $i, 2)) / 255, [1, 3, 5]);
            $c = array_map(fn ($x) => $x <= 0.03928 ? $x / 12.92 : (($x + 0.055) / 1.055) ** 2.4, $c);

            return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
        };
        foreach (SubjectPalette::COLOURS as [$bg, , $ink]) {
            [$hi, $lo] = [max($lum($bg), $lum($ink)), min($lum($bg), $lum($ink))];
            $this->assertGreaterThan(6.9, ($hi + 0.05) / ($lo + 0.05));
        }
    }

    public function test_the_divisions_migration_says_nothing_during_a_dry_run_and_read_only_settings_have_no_forms(): void
    {
        $migration = require database_path('migrations/2027_08_01_090000_create_divisions.php');
        Log::spy();
        DB::connection()->pretend(fn () => $migration->up());
        Log::shouldNotHaveReceived('warning');

        $principal = $this->makeStaff('principal', 'Principal', 'principal@test.local');
        $html = $this->actingAs($principal->user)->get('/principal/timetable-settings')->assertOk()->assertSee('Periods a week')->getContent();
        $this->assertStringNotContainsString('timetable-settings/periods/', $html);
        $this->assertSame(0, preg_match_all('#<form(?![^>]*/logout")[^>]+method="POST"#i', $html)); // none but signing out (menu and idle warning)
        $this->assertStringContainsString('timetable-settings/periods/', $this->actingAs($this->registrar->user)->get('/registrar/timetable-settings')->getContent());
    }
}
