<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\BellSchedule;
use App\Models\GradeLevel;
use App\Models\ReportRule;
use App\Models\StaffProfile;
use App\Models\SubjectOffering;
use App\Models\Term;
use App\Models\TimetableRule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * Timetable PR 1: the settings behind the timetable. The Registrar starts a year's bell schedule from
 * the defaults (flagged L23, L24, L26), changes it from a date (a new version, the old times kept),
 * gives some grades their own times, plans the periods a week (L25) and sets the timetable rules
 * (L27-L32). The Principal and the VP read the page; nobody else opens it. Every change is audited.
 */
class TimetableSettingsTest extends TestCase
{
    use RefreshDatabase, SeedsCoreData;

    private StaffProfile $registrar;

    private StaffProfile $principal;

    private StaffProfile $vp;

    private StaffProfile $admin;

    private Term $term;

    private AcademicYear $year;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->seedDepartment();
        $this->term = $this->seedAcademicCalendar();
        $this->year = $this->term->academicYear;
        $this->registrar = $this->makeStaff('registrar', 'Registrar', 'registrar@test.local');
        $this->principal = $this->makeStaff('principal', 'Principal', 'principal@test.local');
        $this->vp = $this->makeStaff('vp_academic', 'VP_Academic', 'vp@test.local');
        $this->admin = $this->makeStaff('admin', 'Admin', 'admin@test.local');
    }

    private function asRegistrar()
    {
        return $this->actingAs($this->registrar->user)->from('/registrar/timetable-settings?year='.$this->year->id);
    }

    private function startDefaults(?AcademicYear $year = null): BellSchedule
    {
        $year ??= $this->year;
        $this->asRegistrar()->post("/registrar/timetable-settings/years/{$year->id}/defaults")->assertSessionHasNoErrors()->assertSessionHas('status');

        return BellSchedule::where('academic_year_id', $year->id)->sole();
    }

    /** The schedule's rows as the form sends them, with changes by row index. */
    private function rows(BellSchedule $schedule, array $changes = []): array
    {
        $rows = $schedule->slots()->get()->map(fn ($s) => ['kind' => $s->kind, 'period_number' => $s->period_number, 'label' => $s->label, 'starts_at' => $s->start(), 'ends_at' => $s->end(), 'days' => $s->days ?? []])->all();
        foreach ($changes as $i => $change) {
            $rows[$i] = $change === null ? null : array_merge($rows[$i] ?? [], $change);
        }

        return array_values(array_filter($rows, fn ($r) => $r !== null));
    }

    private function grade(string $code): GradeLevel
    {
        return GradeLevel::where('code', $code)->sole();
    }

    public function test_the_registrar_starts_from_the_defaults_and_the_principal_and_vp_only_read(): void
    {
        $this->actingAs($this->registrar->user)->get('/registrar/timetable-settings')->assertOk()
            ->assertSee('has no bell schedule yet')->assertSee('Start from the defaults')
            ->assertSee('Needs confirmation (L25)')->assertSee('Needs confirmation (L29)')
            ->assertDontSee('Needs confirmation (L22)')->assertDontSee('Needs confirmation (L27)')->assertDontSee('Needs confirmation (L32)');

        $schedule = $this->startDefaults();
        $slots = $schedule->slots()->get();
        // The school's timetable copy: 45-minute periods from 09:00, lunch after period 3, Friday 6 periods.
        $this->assertSame(8, $slots->count());
        $this->assertSame(range(1, 7), $slots->where('kind', 'period')->pluck('period_number')->values()->all());
        $this->assertSame(['09:00-09:45', '11:15-11:45', '13:15-14:00', '14:00-14:45 (Mon, Tue, Wed, Thu)'], [$slots[0]->describe(), $slots[3]->describe(), $slots[6]->describe(), $slots[7]->describe()]);
        $this->assertSame(['period', 'period', 'period', 'lunch', 'period', 'period', 'period', 'period'], $slots->pluck('kind')->all());
        $this->assertSame(['L23', 'L24', 'L26'], $schedule->pendingQuestions());
        $this->assertSame($this->term->start_date->toDateString(), $schedule->effective_from->toDateString());
        $this->assertSame(1, AuditLog::where('action', 'Set up bell schedule')->count());

        $this->actingAs($this->registrar->user)->get('/registrar/timetable-settings')->assertOk()
            ->assertSee('Needs confirmation (L23, L24, L26)')->assertSee('Change times')->assertSee('Period 7');
        $this->asRegistrar()->post("/registrar/timetable-settings/years/{$this->year->id}/defaults")
            ->assertSessionHas('warning', "{$this->year->year_label} already has a bell schedule.");

        foreach ([[$this->principal, '/principal/timetable-settings'], [$this->vp, '/vp_academic/timetable-settings']] as [$who, $url]) {
            $this->actingAs($who->user)->get($url)->assertOk()->assertSee('Set by the Registrar; shown here read-only.')
                ->assertSee('Period 1')->assertDontSee('Change times')->assertDontSee('Save rules');
        }
        $teacher = $this->makeStaff('teacher', 'Teacher', 'teacher@test.local');
        $this->actingAs($teacher->user)->get('/registrar/timetable-settings')->assertForbidden();
        $this->actingAs($this->principal->user)->post("/registrar/timetable-settings/years/{$this->year->id}/defaults")->assertForbidden();
        $this->actingAs($this->principal->user)->put("/registrar/timetable-settings/schedules/{$schedule->id}", ['effective_from' => today()->toDateString()])->assertForbidden();
    }

    public function test_every_problem_with_the_rows_is_listed_at_once(): void
    {
        $schedule = $this->startDefaults();
        $rows = $this->rows($schedule, [
            1 => ['starts_at' => '09:40', 'ends_at' => '09:20'],                  // Period 2 ends before it starts
            2 => ['starts_at' => '10:30', 'ends_at' => '11:20'],                  // Period 3 overlaps lunch
            4 => ['days' => [6]],                                                 // Saturday: the school meets Mon-Fri
            7 => ['period_number' => 9],                                          // numbered 1..3, 5, 6, 9 on Monday
        ]);
        $rows[] = ['kind' => 'recess', 'starts_at' => '15:00', 'ends_at' => '15:10'];

        $this->asRegistrar()->put("/registrar/timetable-settings/schedules/{$schedule->id}", ['slots' => $rows, 'effective_from' => today()->toDateString()])
            ->assertSessionHasErrors('slots');
        $errors = session('errors')->get('slots');
        $this->assertContains('Row 9: choose period, break, lunch or assembly.', $errors);
        $this->assertContains('Row 5 applies to Sat, but the school meets Mon, Tue, Wed, Thu, Fri.', $errors);
        $this->assertContains('Period 2 (09:40-09:20) ends before it starts.', $errors);
        $this->assertContains('Lunch (11:15-11:45) overlaps Period 3 (10:30-11:20).', $errors);
        $this->assertTrue(collect($errors)->contains(fn ($e) => str_starts_with($e, 'On Mon, the periods must be numbered 1 to 6 in time order; they are 1, 2, 3, 5, 6, 9')));
        $this->assertGreaterThanOrEqual(5, count($errors));
        $this->assertSame('09:45-10:30', $schedule->slots()->where('period_number', 2)->sole()->describe());
        $this->assertSame(0, AuditLog::where('action', 'Updated bell schedule')->count());
    }

    public function test_a_change_from_a_later_day_is_a_new_version_and_the_old_times_stay(): void
    {
        $schedule = $this->startDefaults();
        $grade9 = $this->grade('9')->id;
        $rows = $this->rows($schedule, [0 => ['ends_at' => '09:40'], 1 => ['starts_at' => '09:40']]);

        // A past date waits for L29.
        $this->asRegistrar()->put("/registrar/timetable-settings/schedules/{$schedule->id}", ['slots' => $rows, 'effective_from' => today()->subDay()->toDateString()])
            ->assertSessionHasErrors(['effective_from' => 'Changes take effect from today or later (L29).']);

        $this->asRegistrar()->put("/registrar/timetable-settings/schedules/{$schedule->id}", ['slots' => $rows, 'effective_from' => today()->toDateString()])
            ->assertSessionHasNoErrors()->assertSessionHas('status');
        $versions = BellSchedule::where('academic_year_id', $this->year->id)->orderBy('id')->get();
        $this->assertCount(2, $versions);
        $this->assertSame(today()->subDay()->toDateString(), $versions[0]->effective_until->toDateString());
        $this->assertSame([today()->toDateString(), $schedule->id, 'L23, L24, L26'], [$versions[1]->effective_from->toDateString(), $versions[1]->replaces_id, $versions[1]->pending_question]);

        // Any day's bell times can still be found.
        $this->assertSame('09:00-09:45', BellSchedule::for($this->year->id, $grade9, today()->subDay())->slots->first()->describe());
        $this->assertSame('09:00-09:40', BellSchedule::for($this->year->id, $grade9, today())->slots->first()->describe());
        $this->assertNull(BellSchedule::for($this->year->id, $grade9, $this->term->start_date->copy()->subDay()));

        $log = AuditLog::where('action', 'Updated bell schedule')->sole();
        $this->assertSame([
            ['label' => 'Period 1', 'from' => 'Period 1 09:00-09:45', 'to' => 'Period 1 09:00-09:40'],
            ['label' => 'Period 2', 'from' => 'Period 2 09:45-10:30', 'to' => 'Period 2 09:40-10:30'],
        ], $log->details['changes']);
        $this->actingAs($this->registrar->user)->get('/registrar/timetable-settings')->assertOk()->assertSee('Earlier times (1)');

        // Saving the same rows again changes nothing.
        $this->asRegistrar()->put("/registrar/timetable-settings/schedules/{$versions[1]->id}", ['slots' => $this->rows($versions[1]), 'effective_from' => today()->toDateString()])
            ->assertSessionHas('warning', 'Nothing was changed.');
        // The ended version can't be changed.
        $this->asRegistrar()->put("/registrar/timetable-settings/schedules/{$schedule->id}", ['slots' => $rows, 'effective_from' => today()->toDateString()])
            ->assertSessionHas('warning');
    }

    public function test_a_schedule_not_yet_in_effect_is_edited_in_place_and_confirming_clears_its_flags(): void
    {
        $planned = AcademicYear::create(['year_label' => (now()->year + 1).'-'.(now()->year + 2), 'is_active' => false,
            'starts_on' => now()->addYear()->startOfYear()->addMonths(5)->toDateString(), 'ends_on' => now()->addYears(2)->startOfYear()->addMonths(2)->toDateString()]);
        $schedule = $this->startDefaults($planned);
        $this->assertSame($planned->starts_on->toDateString(), $schedule->effective_from->toDateString());

        $rows = $this->rows($schedule, [7 => null]); // drop period 7
        $this->asRegistrar()->put("/registrar/timetable-settings/schedules/{$schedule->id}", ['slots' => $rows, 'effective_from' => $planned->starts_on->toDateString(), 'confirmed' => '1'])
            ->assertSessionHasNoErrors();
        $this->assertSame(1, BellSchedule::where('academic_year_id', $planned->id)->count());
        $schedule->refresh();
        $this->assertSame([6, null], [$schedule->slots()->where('kind', 'period')->count(), $schedule->pending_question]);
        $this->assertSame('L23, L24, L26', AuditLog::where('action', 'Updated bell schedule')->sole()->details['confirmed']);
    }

    public function test_a_grade_schedule_covers_its_grades_and_no_grade_follows_two(): void
    {
        $whole = $this->startDefaults();
        [$g9, $g10, $g5] = [$this->grade('9')->id, $this->grade('10')->id, $this->grade('5')->id];

        $this->asRegistrar()->post("/registrar/timetable-settings/years/{$this->year->id}/grade-schedules", ['name' => 'Upper School', 'grades' => [$g9, $g10], 'effective_from' => today()->toDateString()])
            ->assertSessionHasNoErrors();
        $upper = BellSchedule::where('name', 'Upper School')->sole();
        $this->assertSame(8, $upper->slots()->count());
        $this->assertSame($upper->id, BellSchedule::for($this->year->id, $g9, today())->id);
        $this->assertSame($whole->id, BellSchedule::for($this->year->id, $g5, today())->id);
        $this->assertSame($whole->id, BellSchedule::for($this->year->id, $g9, today()->subDay())->id);

        $this->asRegistrar()->post("/registrar/timetable-settings/years/{$this->year->id}/grade-schedules", ['name' => 'Grade 10 only', 'grades' => [$g10], 'effective_from' => today()->addWeek()->toDateString()])
            ->assertSessionHasErrors(['grades' => 'Grade 10 already follows Upper School from '.today()->format('j M Y').'.']);
        $this->asRegistrar()->post("/registrar/timetable-settings/years/{$this->year->id}/grade-schedules", ['name' => 'Nobody', 'effective_from' => today()->toDateString()])
            ->assertSessionHasErrors(['grades' => 'Choose the grades that follow this schedule.']);

        // Stopped from tomorrow: Grade 9 goes back to the whole school then.
        $this->asRegistrar()->post("/registrar/timetable-settings/schedules/{$upper->id}/end", ['effective_from' => today()->addDay()->toDateString()])->assertSessionHasNoErrors();
        $this->assertSame(today()->toDateString(), $upper->fresh()->effective_until->toDateString());
        $this->assertSame($whole->id, BellSchedule::for($this->year->id, $g9, today()->addDay())->id);

        // One that hasn't started is removed; the whole-school schedule stays.
        $this->asRegistrar()->post("/registrar/timetable-settings/years/{$this->year->id}/grade-schedules", ['name' => 'Later', 'grades' => [$g10], 'effective_from' => today()->addWeek()->toDateString()])->assertSessionHasNoErrors();
        $later = BellSchedule::where('name', 'Later')->sole();
        $this->asRegistrar()->post("/registrar/timetable-settings/schedules/{$later->id}/end", ['effective_from' => today()->addWeek()->toDateString()])->assertSessionHasNoErrors();
        $this->assertNull(BellSchedule::find($later->id));
        $this->asRegistrar()->post("/registrar/timetable-settings/schedules/{$whole->id}/end", ['effective_from' => today()->addDay()->toDateString()])
            ->assertSessionHas('warning', 'The whole-school schedule stays; change its times instead.');
        $this->assertSame(['Set up bell schedule', 'Added grade bell schedule', 'Ended grade bell schedule', 'Added grade bell schedule', 'Removed grade bell schedule'],
            AuditLog::where('entity_type', 'BellSchedule')->orderBy('id')->pluck('action')->all());
    }

    public function test_periods_a_week_are_planned_per_grade_and_kept_apart_from_the_curriculum_flags(): void
    {
        $grade = $this->grade('10');
        $offerings = SubjectOffering::with('subject')->where('grade_level_id', $grade->id)->active()->ordered()->get();
        $this->assertTrue($offerings->every(fn ($o) => $o->periods_per_week === null));
        $this->actingAs($this->registrar->user)->get('/registrar/timetable-settings')->assertOk()->assertSee('Needs confirmation (L25)');

        // The Admin confirming a curriculum row leaves L25 alone.
        $flagged = $offerings->first();
        $flagged->update(['pending_question' => 'FQ4']);
        $this->asRegistrar()->put("/registrar/timetable-settings/periods/{$grade->id}", ['periods' => [$offerings[0]->id => 5, $offerings[1]->id => 4]])
            ->assertSessionHasNoErrors()->assertSessionHas('status', 'Grade 10: 2 subject(s) updated.');
        $this->assertSame([5, 4, 'FQ4'], [$offerings[0]->fresh()->periods_per_week, $offerings[1]->fresh()->periods_per_week, $offerings[0]->fresh()->pending_question]);
        $this->assertArrayNotHasKey('periods_per_week', $offerings[0]->fresh()->toSnapshot());

        $log = AuditLog::where('action', 'Updated periods per week')->sole();
        $this->assertSame('Grade 10', $log->details['grade']);
        $this->assertSame(['from' => null, 'to' => 5], array_intersect_key($log->details['changes'][0], ['from' => 1, 'to' => 1]));

        $this->asRegistrar()->put("/registrar/timetable-settings/periods/{$grade->id}", ['periods' => [$offerings[0]->id => 50]])->assertSessionHasErrors('periods.'.$offerings[0]->id);
        $this->asRegistrar()->put("/registrar/timetable-settings/periods/{$grade->id}", ['periods' => [$offerings[0]->id => 5]])->assertSessionHas('warning', 'Nothing was changed.');
        $this->actingAs($this->principal->user)->put("/registrar/timetable-settings/periods/{$grade->id}", ['periods' => [$offerings[0]->id => 6]])->assertForbidden();
    }

    public function test_the_timetable_rules_are_set_and_confirmed_and_l22_shows_on_report_card_rules(): void
    {
        // The school's answers of 17 December 2026 (L27, L28, L30, L31, L32 confirmed; L29 and L25 open).
        $this->assertSame([null, null, 'L29', null, null, null, 'L25'], TimetableRule::orderBy('id')->pluck('pending_question')->all());
        $this->asRegistrar()->put('/registrar/timetable-settings/rules', ['values' => ['rooms' => 'none', 'double_across_break' => 'maybe'], 'confirmed' => ['past_effective_dates']])
            ->assertSessionHasNoErrors()->assertSessionHas('status', 'Timetable rules saved.');
        $this->assertSame(['none', 'short_breaks'], [TimetableRule::value('rooms'), TimetableRule::value('double_across_break')]);
        $this->assertNull(TimetableRule::firstWhere('key', 'past_effective_dates')->pending_question);
        $log = AuditLog::where('action', 'Updated timetable rules')->sole();
        $this->assertEqualsCanonicalizing(['rooms value', 'past_effective_dates pending_question'], array_column($log->details['changes'], 'field'));

        $this->actingAs($this->principal->user)->get('/principal/timetable-settings')->assertOk()->assertSee('No rooms')->assertSee('Used by the timetable builder (Registrar → Timetables).');
        $this->assertNull(ReportRule::firstWhere('key', 'school_week')->pending_question); // L22 confirmed: Monday to Friday
        $this->actingAs($this->admin->user)->get('/admin/report-rules')->assertOk()->assertDontSee('Question L22 in the rules file', false);
    }

    public function test_the_audit_log_shows_every_timetable_settings_row(): void
    {
        $whole = $this->startDefaults();
        $this->asRegistrar()->put("/registrar/timetable-settings/schedules/{$whole->id}", ['slots' => $this->rows($whole, [0 => ['ends_at' => '09:40'], 1 => ['starts_at' => '09:40']]), 'effective_from' => today()->toDateString()]);
        $this->asRegistrar()->post("/registrar/timetable-settings/years/{$this->year->id}/grade-schedules", ['name' => 'Upper School', 'grades' => [$this->grade('11')->id], 'effective_from' => today()->toDateString()]);
        $this->asRegistrar()->post('/registrar/timetable-settings/schedules/'.BellSchedule::where('name', 'Upper School')->sole()->id.'/end', ['effective_from' => today()->addDay()->toDateString()]);
        $offering = SubjectOffering::where('grade_level_id', $this->grade('9')->id)->active()->first();
        $this->asRegistrar()->put("/registrar/timetable-settings/periods/{$this->grade('9')->id}", ['periods' => [$offering->id => 6]]);
        $this->asRegistrar()->put('/registrar/timetable-settings/rules', ['values' => ['rooms' => 'none']]);

        $actions = ['Set up bell schedule', 'Updated bell schedule', 'Added grade bell schedule', 'Ended grade bell schedule', 'Updated periods per week', 'Updated timetable rules'];
        $page = $this->actingAs($this->admin->user)->get('/admin/audit-logs?per_page=all')->assertOk();
        foreach ($actions as $action) {
            $page->assertSee($action);
        }
        $this->assertStringNotContainsString('Assessment #?', $page->getContent());
        $page->assertSee('Period 1 09:00-09:45 → Period 1 09:00-09:40');
        $filtered = $this->actingAs($this->admin->user)->get('/admin/audit-logs?per_page=all&category='.urlencode('Academic Records'))->assertOk();
        foreach ($actions as $action) {
            $filtered->assertSee($action);
        }
        $csv = $this->actingAs($this->admin->user)->get('/admin/audit-logs/export')->assertOk()->streamedContent();
        foreach ($actions as $action) {
            $this->assertStringContainsString($action, $csv);
        }
    }
}
