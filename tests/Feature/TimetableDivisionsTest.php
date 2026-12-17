<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\BellSchedule;
use App\Models\Department;
use App\Models\Division;
use App\Models\GradeLevel;
use App\Models\Section;
use App\Models\StaffProfile;
use App\Models\SubjectOffering;
use App\Models\TeachingAssignment;
use App\Models\TimetableVersion;
use App\Services\DivisionService;
use App\Services\TimetableClock;
use App\Services\TimetableSettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * Timetable PR B: divisions (named groups of grades the Registrar edits, L33 defaults), each
 * division's own bell schedule, dated grade moves that never rewrite past times, teacher clashes
 * across divisions by clock time, and rule 3 when a division's times drop a period.
 */
class TimetableDivisionsTest extends TestCase
{
    use RefreshDatabase, SeedsCoreData;

    private StaffProfile $registrar;

    private StaffProfile $thida;

    private AcademicYear $year;

    private Department $department;

    private BellSchedule $bells;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->department = $this->seedDepartment();
        $this->year = $this->seedAcademicCalendar()->academicYear;
        $this->registrar = $this->makeStaff('registrar', 'Registrar', 'registrar@test.local');
        $this->thida = $this->makeStaff('teacher', 'Teacher', 'thida@test.local');
        $this->thida->user->update(['name' => 'Daw Thida']);
        $this->bells = app(TimetableSettingsService::class)->startDefaults($this->year, $this->registrar->user);
    }

    private function division(string $name): Division
    {
        return Division::where('name', $name)->sole();
    }

    private function grade(string $code): GradeLevel
    {
        return GradeLevel::where('code', $code)->sole();
    }

    private function settings()
    {
        return $this->actingAs($this->registrar->user)->from('/registrar/timetable-settings?year='.$this->year->id);
    }

    /** The division's schedule rows with one row's times changed. */
    private function rows(BellSchedule $schedule, array $times = []): array
    {
        return $schedule->slots()->get()->map(function ($s) use ($times) {
            [$start, $end] = $times[$s->kind === 'period' ? $s->period_number : $s->kind] ?? [$s->start(), $s->end()];

            return ['kind' => $s->kind, 'period_number' => $s->period_number, 'label' => $s->label, 'starts_at' => $start, 'ends_at' => $end, 'days' => array_map('strval', $s->days ?? [])];
        })->all();
    }

    private function section(string $grade, string $letter): Section
    {
        $level = $this->grade($grade);

        return Section::create(['academic_year_id' => $this->year->id, 'department_id' => $this->department->id, 'grade_level_id' => $level->id,
            'letter' => $letter, 'name' => Section::buildName($level->name, $letter)]);
    }

    private function firstSubject(string $grade): int
    {
        return SubjectOffering::active()->ordered()->where('grade_level_id', $this->grade($grade)->id)->value('subject_id');
    }

    private function publishWith(Section $section, array $cells): void
    {
        $this->actingAs($this->registrar->user)->from("/registrar/timetables/{$section->id}")->post("/registrar/timetables/{$section->id}/draft")->assertSessionHasNoErrors();
        foreach ($cells as [$day, $period, $subject]) {
            $this->actingAs($this->registrar->user)->from("/registrar/timetables/{$section->id}")
                ->post("/registrar/timetables/{$section->id}/entries", ['day' => $day, 'period' => $period, 'subject_id' => $subject])->assertSessionHasNoErrors();
        }
        $this->actingAs($this->registrar->user)->from("/registrar/timetables/{$section->id}")
            ->post("/registrar/timetables/{$section->id}/publish", ['effective_from' => today()->toDateString()])->assertSessionHasNoErrors();
    }

    public function test_the_four_default_divisions_hold_their_grades_flagged_l33_and_a_missing_grade_is_skipped(): void
    {
        $expected = ['Preschool' => ['KG1', 'KG2'], 'Elementary' => ['1', '2', '3', '4'], 'Middle School' => ['5', '6', '7'], 'High School' => ['8', '9', '10', '11', '12']];
        $this->assertSame(array_keys($expected), Division::ordered()->pluck('name')->all());
        foreach ($expected as $name => $codes) {
            $division = $this->division($name);
            $this->assertSame('L33', $division->pending_question);
            $this->assertSame($codes, $division->gradeLevels()->pluck('code')->all());
        }

        // Run again with KG2 gone and Grade 3 already elsewhere: KG2 is reported, Grade 3 isn't moved.
        $migration = require database_path('migrations/2027_08_01_090000_create_divisions.php');
        $this->grade('3')->update(['division_id' => $this->division('Preschool')->id]);
        $this->grade('KG2')->update(['division_id' => null]);
        $kg2 = $this->grade('KG2');
        \DB::table('grade_levels')->where('id', $kg2->id)->update(['code' => 'KG2-old']);
        $this->assertSame(['KG2'], $migration->seedDivisions());
        $this->assertSame(4, Division::count());
        $this->assertSame($this->division('Preschool')->id, $this->grade('3')->division_id);

        $page = $this->actingAs($this->registrar->user)->get('/registrar/timetable-settings?year='.$this->year->id)->assertOk();
        $page->assertSee('Divisions')->assertSee('Middle School')->assertSee('Needs confirmation (L33)', false);
        $vp = $this->makeStaff('vp_academic', 'VP_Academic', 'vp@test.local');
        $this->actingAs($vp->user)->get('/vp_academic/timetable-settings')->assertOk()->assertSee('Middle School')->assertDontSee('Add a division');
    }

    public function test_the_registrar_adds_renames_confirms_and_deletes_divisions_and_a_division_in_use_is_kept(): void
    {
        $this->settings()->post('/registrar/timetable-settings/divisions', ['name' => 'Sixth Form'])->assertSessionHasNoErrors();
        $this->settings()->post('/registrar/timetable-settings/divisions', ['name' => 'Sixth Form'])->assertSessionHasErrors('name');
        $sixth = $this->division('Sixth Form');
        $this->assertNull($sixth->pending_question);

        $high = $this->division('High School');
        $this->settings()->put("/registrar/timetable-settings/divisions/{$high->id}", ['name' => 'Upper School', 'confirmed' => '1'])->assertSessionHasNoErrors();
        $high->refresh();
        $this->assertSame(['Upper School', null], [$high->name, $high->pending_question]);

        $this->settings()->delete("/registrar/timetable-settings/divisions/{$high->id}")->assertSessionHas('warning', fn ($w) => str_contains($w, "can't be deleted") && str_contains($w, '5 grade(s)'));
        $this->assertNotNull($high->fresh());
        $this->settings()->delete("/registrar/timetable-settings/divisions/{$sixth->id}")->assertSessionHasNoErrors();
        $this->assertNull($sixth->fresh());

        // With no division schedule, moving grades needs no date.
        $this->settings()->put("/registrar/timetable-settings/divisions/{$this->division('Middle School')->id}/grades", ['grades' => [$this->grade('5')->id, $this->grade('6')->id, $this->grade('7')->id, $this->grade('8')->id]])
            ->assertSessionHasNoErrors();
        $this->assertSame($this->division('Middle School')->id, $this->grade('8')->fresh()->division_id);
        $this->assertSame(['9', '10', '11', '12'], $high->gradeLevels()->pluck('code')->all());

        $this->assertSame(1, AuditLog::where('action', 'Added division')->count());
        $this->assertSame(1, AuditLog::where('action', 'Updated division')->count());
        $this->assertSame(1, AuditLog::where('action', 'Deleted division')->count());
        $this->assertSame(1, AuditLog::where('action', 'Changed division grades')->count());
        $this->actingAs($this->makeStaff('admin', 'Admin', 'admin@test.local')->user)->get('/admin/audit-logs')->assertOk()->assertSee('Changed division grades');
    }

    public function test_a_division_has_its_own_times_and_its_classes_follow_them_and_others_the_whole_school(): void
    {
        $middle = $this->division('Middle School');
        $this->settings()->post("/registrar/timetable-settings/years/{$this->year->id}/division-schedules", ['division_id' => $middle->id, 'effective_from' => today()->toDateString()])
            ->assertSessionHasNoErrors();
        $ms = BellSchedule::where('division_id', $middle->id)->sole();
        $this->assertSame(['5', '6', '7'], $ms->gradeLevels()->orderBy('sort_order')->pluck('code')->all());
        $this->assertFalse($ms->isWholeSchool());
        $this->settings()->post("/registrar/timetable-settings/years/{$this->year->id}/division-schedules", ['division_id' => $middle->id, 'effective_from' => today()->toDateString()])
            ->assertSessionHas('warning', fn ($w) => str_contains($w, 'already has its own times'));

        // Middle School's period 1 starts at 08:30; a dated change keeps the division.
        app(TimetableSettingsService::class)->saveSchedule($ms, $this->rows($ms, [1 => ['08:30', '09:15'], 2 => ['09:15', '10:00'], 3 => ['10:00', '10:45']]), today()->toDateString(), false, $this->registrar->user);
        $later = today()->addWeek();
        app(TimetableSettingsService::class)->saveSchedule($ms->fresh(), $this->rows($ms->fresh(), [1 => ['08:40', '09:15']]), $later->toDateString(), false, $this->registrar->user);
        $next = BellSchedule::whereDate('effective_from', $later->toDateString())->sole();
        $this->assertSame($middle->id, $next->division_id);

        $clock = app(TimetableClock::class);
        $this->assertSame('08:30', TimetableClock::slot($clock->scheduleOn($this->year->id, $this->grade('6')->id, today()), 1, 1)->start());
        $this->assertSame('09:00', TimetableClock::slot($clock->scheduleOn($this->year->id, $this->grade('9')->id, today()), 1, 1)->start());
        $this->assertSame('08:40', TimetableClock::slot((new TimetableClock)->scheduleOn($this->year->id, $this->grade('6')->id, $later), 1, 1)->start());

        $page = $this->actingAs($this->registrar->user)->get('/registrar/timetable-settings?year='.$this->year->id)->assertOk();
        $page->assertSee('Division: Grade 5, Grade 6, Grade 7');
        $this->assertSame(1, AuditLog::where('action', 'Added division bell schedule')->count());
    }

    public function test_moving_a_grade_from_a_date_versions_both_divisions_schedules_and_keeps_earlier_days(): void
    {
        $middle = $this->division('Middle School');
        $high = $this->division('High School');
        $service = app(DivisionService::class);
        // Both divisions have their own times from today.
        $msOld = $service->addSchedule($this->year, $middle, today()->toDateString(), $this->registrar->user);
        $hsOld = $service->addSchedule($this->year, $high, today()->toDateString(), $this->registrar->user);

        // Moving Grade 8 needs a date while divisions have their own times.
        $ids = fn (array $codes) => GradeLevel::whereIn('code', $codes)->pluck('id')->all();
        $this->settings()->put("/registrar/timetable-settings/divisions/{$middle->id}/grades", ['grades' => $ids(['5', '6', '7', '8'])])->assertSessionHasErrors('effective_from');
        $this->assertSame($high->id, $this->grade('8')->fresh()->division_id);

        $from = today()->addDays(2);
        $this->settings()->put("/registrar/timetable-settings/divisions/{$middle->id}/grades", ['grades' => $ids(['5', '6', '7', '8']), 'effective_from' => $from->toDateString()])
            ->assertSessionHasNoErrors()->assertSessionHas('status', fn ($s) => str_contains($s, '2 bell schedule(s)'));

        // Before the date: the old versions, with the old grade lists. From it: the new ones.
        $this->assertSame($from->copy()->subDay()->toDateString(), $msOld->fresh()->effective_until->toDateString());
        $this->assertSame($from->copy()->subDay()->toDateString(), $hsOld->fresh()->effective_until->toDateString());
        $this->assertTrue($hsOld->gradeLevels()->where('code', '8')->exists());
        $msNew = BellSchedule::where('division_id', $middle->id)->whereNull('effective_until')->sole();
        $hsNew = BellSchedule::where('division_id', $high->id)->whereNull('effective_until')->sole();
        $this->assertSame([$msOld->id, $hsOld->id], [$msNew->replaces_id, $hsNew->replaces_id]);
        $this->assertTrue($msNew->gradeLevels()->where('code', '8')->exists());
        $this->assertFalse($hsNew->gradeLevels()->where('code', '8')->exists());
        $this->assertSame($msOld->slots()->count(), $msNew->slots()->count());

        $clock = new TimetableClock;
        $this->assertSame($hsOld->id, $clock->scheduleOn($this->year->id, $this->grade('8')->id, today())->id);
        $this->assertSame($msNew->id, $clock->scheduleOn($this->year->id, $this->grade('8')->id, $from)->id);

        // An earlier version still running on the chosen day would keep the old grades: refused.
        $this->settings()->put("/registrar/timetable-settings/divisions/{$middle->id}/grades", ['grades' => $ids(['5', '6', '7']), 'effective_from' => today()->toDateString()])
            ->assertSessionHas('warning', fn ($w) => str_contains($w, 'Cancel that change first'));
        $this->assertTrue($msNew->gradeLevels()->where('code', '8')->exists());

        // Emptying a division: its upcoming times are removed, so its grades follow the whole school.
        $this->settings()->put("/registrar/timetable-settings/divisions/{$middle->id}/grades", ['grades' => [], 'effective_from' => $from->toDateString()])->assertSessionHasNoErrors();
        $this->assertNull($msNew->fresh());
        $this->assertTrue((new TimetableClock)->scheduleOn($this->year->id, $this->grade('6')->id, $from)->isWholeSchool());
        $this->assertSame($msOld->id, (new TimetableClock)->scheduleOn($this->year->id, $this->grade('6')->id, today())->id);
        $this->assertSame(2, AuditLog::where('action', 'Changed division grades')->count());
        $this->actingAs($this->makeStaff('admin', 'Admin', 'admin@test.local')->user)->get('/admin/audit-logs')->assertOk();
    }

    public function test_a_grade_schedule_and_a_division_schedule_never_cover_the_same_grade(): void
    {
        app(TimetableSettingsService::class)->addGradeSchedule($this->year, 'Grade 6 only', [$this->grade('6')->id], today()->toDateString(), $this->registrar->user);
        $this->settings()->post("/registrar/timetable-settings/years/{$this->year->id}/division-schedules", ['division_id' => $this->division('Middle School')->id, 'effective_from' => today()->toDateString()])
            ->assertSessionHasErrors('grades');
        $this->assertSame(0, BellSchedule::whereNotNull('division_id')->count());
    }

    public function test_teacher_clashes_across_divisions_are_found_by_clock_time_not_period_number(): void
    {
        $middle = $this->division('Middle School');
        $ms = app(DivisionService::class)->addSchedule($this->year, $middle, today()->toDateString(), $this->registrar->user);
        // Middle School: period 2 is 09:00-09:45 (the High School's period 1); period 1 is 08:15-09:00.
        app(TimetableSettingsService::class)->saveSchedule($ms, $this->rows($ms, [1 => ['08:15', '09:00'], 2 => ['09:00', '09:45']]), today()->toDateString(), false, $this->registrar->user);

        $sixA = $this->section('6', 'A');
        $nineA = $this->section('9', 'A');
        $six = $this->firstSubject('6');
        $nine = $this->firstSubject('9');
        foreach ([[$sixA, $six], [$nineA, $nine]] as [$section, $subject]) {
            TeachingAssignment::create(['section_id' => $section->id, 'subject_id' => $subject, 'teacher_id' => $this->thida->id, 'starts_on' => TeachingAssignment::yearStart($section->id)]);
        }
        $this->publishWith($nineA, [[1, 1, $nine]]); // Mon 09:00-09:45

        $this->actingAs($this->registrar->user)->post("/registrar/timetables/{$sixA->id}/draft");
        $place = fn (int $period) => $this->actingAs($this->registrar->user)->from("/registrar/timetables/{$sixA->id}")
            ->post("/registrar/timetables/{$sixA->id}/entries", ['day' => 1, 'period' => $period, 'subject_id' => $six]);

        // Same period number, different clock time: no clash.
        $place(1)->assertSessionHasNoErrors();
        // Different period number, same clock time: refused.
        $place(2)->assertSessionHasErrors('teacher');
        $this->assertStringContainsString('Daw Thida', implode(' ', session('errors')->get('teacher')));
        $this->assertSame(1, TimetableVersion::where('section_id', $sixA->id)->where('status', 'draft')->sole()->entries()->count());
    }

    public function test_a_period_a_division_schedule_drops_is_kept_and_listed_at_publish(): void
    {
        $sixA = $this->section('6', 'A');
        $six = $this->firstSubject('6');
        TeachingAssignment::create(['section_id' => $sixA->id, 'subject_id' => $six, 'teacher_id' => $this->thida->id, 'starts_on' => TeachingAssignment::yearStart($sixA->id)]);
        $this->actingAs($this->registrar->user)->post("/registrar/timetables/{$sixA->id}/draft");
        $this->actingAs($this->registrar->user)->from("/registrar/timetables/{$sixA->id}")
            ->post("/registrar/timetables/{$sixA->id}/entries", ['day' => 1, 'period' => 7, 'subject_id' => $six])->assertSessionHasNoErrors();

        // Middle School gets its own times without a period 7.
        $ms = app(DivisionService::class)->addSchedule($this->year, $this->division('Middle School'), today()->toDateString(), $this->registrar->user);
        $rows = array_values(array_filter($this->rows($ms), fn ($r) => ! ($r['kind'] === 'period' && $r['period_number'] === 7)));
        app(TimetableSettingsService::class)->saveSchedule($ms, $rows, today()->toDateString(), false, $this->registrar->user);

        $draft = TimetableVersion::where('section_id', $sixA->id)->where('status', 'draft')->sole();
        $this->assertSame(1, $draft->entries()->count());
        $this->actingAs($this->registrar->user)->get("/registrar/timetables/{$sixA->id}")->assertOk()->assertSee('Not shown: Mon period 7');
        $this->actingAs($this->registrar->user)->from("/registrar/timetables/{$sixA->id}")
            ->post("/registrar/timetables/{$sixA->id}/publish", ['effective_from' => today()->toDateString()])->assertSessionHasErrors('publish');
        $this->assertStringContainsString('Mon period 7', implode(' ', session('errors')->get('publish')));
        $this->assertSame(1, $draft->entries()->count());
    }
}
