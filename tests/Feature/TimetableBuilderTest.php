<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\BellSchedule;
use App\Models\Department;
use App\Models\GradeLevel;
use App\Models\Section;
use App\Models\StaffProfile;
use App\Models\SubjectOffering;
use App\Models\TeachingAssignment;
use App\Models\Term;
use App\Models\TimetableEntry;
use App\Models\TimetableRule;
use App\Models\TimetableVersion;
use App\Services\TimetableSettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * Timetable PR 2: the Registrar's builder. Drafts (from the live timetable, empty, or copied from
 * another class or last year), place / move / swap / double / split / remove, track cells (L30), the
 * teacher clash checks (by clock time, against every published timetable from the earliest day, and
 * on teaching assignment changes), publishing from a date, discarding, and the history lookup.
 */
class TimetableBuilderTest extends TestCase
{
    use RefreshDatabase, SeedsCoreData;

    private StaffProfile $registrar;

    private StaffProfile $thida;

    private StaffProfile $aung;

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
        $this->aung = $this->makeStaff('teacher', 'Teacher', 'aung@test.local');
        $this->aung->user->update(['name' => 'U Aung']);
        $this->bells = app(TimetableSettingsService::class)->startDefaults($this->year, $this->registrar->user);
    }

    private function section(string $grade, string $letter, ?AcademicYear $year = null): Section
    {
        $level = GradeLevel::where('code', $grade)->sole();

        return Section::create(['academic_year_id' => ($year ?? $this->year)->id, 'department_id' => $this->department->id, 'grade_level_id' => $level->id,
            'letter' => $letter, 'name' => Section::buildName($level->name, $letter)]);
    }

    /** The grade's subjects in curriculum order. */
    private function subjects(string $grade, ?string $track = null)
    {
        return SubjectOffering::active()->ordered()->where('grade_level_id', GradeLevel::where('code', $grade)->sole()->id)
            ->when($track, fn ($q) => $q->where('track', $track))->pluck('subject_id')->all();
    }

    private function assign(Section $section, int $subjectId, StaffProfile $teacher): void
    {
        TeachingAssignment::create(['section_id' => $section->id, 'subject_id' => $subjectId, 'teacher_id' => $teacher->id, 'starts_on' => TeachingAssignment::yearStart($section->id)]);
    }

    private function asRegistrar(?Section $section = null)
    {
        return $this->actingAs($this->registrar->user)->from($section ? "/registrar/timetables/{$section->id}" : '/registrar/timetables');
    }

    private function draft(Section $section): TimetableVersion
    {
        return TimetableVersion::where('section_id', $section->id)->where('status', 'draft')->sole();
    }

    private function place(Section $section, int $day, int $period, int $subjectId, array $extra = [])
    {
        return $this->asRegistrar($section)->post("/registrar/timetables/{$section->id}/entries", ['day' => $day, 'period' => $period, 'subject_id' => $subjectId] + $extra);
    }

    private function entry(Section $section, int $day, int $period, ?int $subjectId = null): TimetableEntry
    {
        return $this->draft($section)->entries()->where('day', $day)->where('period_number', $period)->when($subjectId, fn ($q) => $q->where('subject_id', $subjectId))->sole();
    }

    /** Starts a draft, places the periods ([day, period, subject]) and publishes it from the date. */
    private function publishWith(Section $section, array $cells, string $from): TimetableVersion
    {
        $this->asRegistrar($section)->post("/registrar/timetables/{$section->id}/draft")->assertSessionHasNoErrors();
        foreach ($cells as [$day, $period, $subject]) {
            $this->place($section, $day, $period, $subject)->assertSessionHasNoErrors();
        }
        $this->asRegistrar($section)->post("/registrar/timetables/{$section->id}/publish", ['effective_from' => $from])->assertSessionHasNoErrors();

        return TimetableVersion::where('section_id', $section->id)->published()->whereDate('effective_from', $from)->sole();
    }

    public function test_a_draft_is_built_checked_and_published_from_a_date_and_only_the_registrar_opens_the_builder(): void
    {
        $nineA = $this->section('9', 'A');
        [$maths, $english] = $this->subjects('9');
        $this->assign($nineA, $maths, $this->thida);

        $this->actingAs($this->registrar->user)->get('/registrar/timetables')->assertOk()->assertSee('Grade 9-A')->assertSee('No timetable');
        $this->actingAs($this->thida->user)->get('/registrar/timetables')->assertForbidden();
        $this->actingAs($this->thida->user)->get("/registrar/timetables/{$nineA->id}")->assertForbidden();

        $this->actingAs($this->registrar->user)->get("/registrar/timetables/{$nineA->id}")->assertOk()->assertSee('Start an empty draft');
        $this->asRegistrar($nineA)->post("/registrar/timetables/{$nineA->id}/draft")->assertSessionHasNoErrors();
        $this->asRegistrar($nineA)->post("/registrar/timetables/{$nineA->id}/draft")->assertSessionHas('warning', fn ($w) => str_contains($w, 'already has a draft'));

        // L32: the class's home room; a room typed on a non-track subject isn't kept.
        $nineA->update(['home_room' => 'Room 9']);
        $this->place($nineA, 1, 1, $maths, ['room' => 'Lab 2'])->assertSessionHasNoErrors();
        $this->assertNull($this->entry($nineA, 1, 1)->room);
        $this->place($nineA, 1, 1, $english)->assertSessionHasErrors('cell');
        $this->place($nineA, 6, 1, $maths)->assertSessionHasErrors('cell'); // Saturday: the school doesn't meet
        $this->place($nineA, 1, 9, $maths)->assertSessionHasErrors('cell'); // no period 9
        $other = SubjectOffering::where('grade_level_id', GradeLevel::where('code', '1')->sole()->id)->whereNotIn('subject_id', $this->subjects('9'))->value('subject_id');
        if ($other) {
            $this->place($nineA, 1, 2, $other)->assertSessionHasErrors('subject_id');
        }
        $this->place($nineA, 2, 1, $english)->assertSessionHasNoErrors();

        $page = $this->actingAs($this->registrar->user)->get("/registrar/timetables/{$nineA->id}")->assertOk()->assertSee('Home room:')->assertSee('Room 9')->assertDontSee('Lab 2')->assertSee('Daw Thida')->assertSee('No teacher assigned');
        $page->assertSee('no teacher is assigned on', false);

        // Planned periods a week: one placed against five planned is listed with both counts.
        SubjectOffering::where('grade_level_id', $nineA->grade_level_id)->where('subject_id', $maths)->update(['periods_per_week' => 5]);
        $this->asRegistrar($nineA)->post("/registrar/timetables/{$nineA->id}/publish", ['effective_from' => today()->toDateString()])
            ->assertSessionHasErrors('publish');
        $errors = session('errors')->get('publish');
        $this->assertTrue(collect($errors)->contains(fn ($e) => str_contains($e, '1 placed, 5 planned a week')));
        $this->assertTrue(collect($errors)->contains(fn ($e) => str_contains($e, 'Tue period 1') && str_contains($e, 'no teacher is assigned')));
        $this->assertSame('draft', $this->draft($nineA)->status);

        // Past dates are refused (L29).
        $this->asRegistrar($nineA)->post("/registrar/timetables/{$nineA->id}/publish", ['effective_from' => today()->subDay()->toDateString()])->assertSessionHasErrors('effective_from');

        SubjectOffering::where('grade_level_id', $nineA->grade_level_id)->where('subject_id', $maths)->update(['periods_per_week' => 1]);
        $this->assign($nineA, $english, $this->aung);
        $this->asRegistrar($nineA)->post("/registrar/timetables/{$nineA->id}/publish", ['effective_from' => today()->toDateString(), 'note' => 'First timetable'])
            ->assertSessionHasNoErrors()->assertSessionHas('status');
        $live = TimetableVersion::where('section_id', $nineA->id)->sole();
        $this->assertSame('published', $live->status);
        $this->assertSame(today()->toDateString(), $live->effective_from->toDateString());
        $this->assertNull($live->effective_until);

        $log = AuditLog::where('action', 'Published timetable')->sole();
        $this->assertSame('TimetableVersion', $log->entity_type);
        $this->assertSame('Academic Records', $log->category);
        $this->assertCount(2, $log->changeLines());
        $this->assertSame(1, AuditLog::where('action', 'Started timetable draft')->count());
        $this->assertSame(2, AuditLog::where('action', 'Placed timetable period')->count());
        $this->actingAs($this->registrar->user)->get('/registrar/timetables')->assertOk()->assertSee('Published from '.today()->format('j M Y'));
    }

    public function test_place_move_swap_double_split_and_remove(): void
    {
        $nineA = $this->section('9', 'A');
        [$maths, $english, $science] = $this->subjects('9');
        foreach ([$maths, $english, $science] as $s) {
            $this->assign($nineA, $s, $this->thida);
        }
        $this->asRegistrar($nineA)->post("/registrar/timetables/{$nineA->id}/draft");
        $this->place($nineA, 1, 1, $maths)->assertSessionHasNoErrors();
        $this->place($nineA, 1, 2, $english)->assertSessionHasNoErrors();

        // Move to an empty cell, then onto a filled one: the two swap.
        $m = $this->entry($nineA, 1, 1);
        $this->asRegistrar($nineA)->put("/registrar/timetables/entries/{$m->id}/move", ['day' => 3, 'period' => 1])->assertSessionHasNoErrors();
        $this->assertSame([3, 1], [$m->fresh()->day, $m->fresh()->period_number]);
        $this->asRegistrar($nineA)->put("/registrar/timetables/entries/{$m->id}/move", ['day' => 1, 'period' => 2])->assertSessionHasNoErrors();
        $this->assertSame($maths, $this->entry($nineA, 1, 2)->subject_id);
        $this->assertSame($english, $this->entry($nineA, 3, 1)->subject_id);
        $this->assertSame(1, AuditLog::where('action', 'Swapped timetable periods')->count());

        // Double: the next period gets the same subject; not across the break after period 3 (L27).
        $this->asRegistrar($nineA)->post("/registrar/timetables/entries/{$m->id}/double")->assertSessionHasNoErrors();
        $second = $this->entry($nineA, 1, 3);
        $this->assertSame($maths, $second->subject_id);
        $this->assertTrue($second->joins_previous);
        $this->asRegistrar($nineA)->post("/registrar/timetables/entries/{$m->id}/double")->assertSessionHas('warning', fn ($w) => str_contains($w, 'already a double'));
        $this->asRegistrar($nineA)->post("/registrar/timetables/entries/{$second->id}/double")->assertSessionHas('warning', fn ($w) => str_contains($w, 'already a double'));
        $this->place($nineA, 2, 3, $science)->assertSessionHasNoErrors();
        $p3 = $this->entry($nineA, 2, 3);
        $this->asRegistrar($nineA)->post("/registrar/timetables/entries/{$p3->id}/double")->assertSessionHas('warning', fn ($w) => str_contains($w, 'across lunch') && str_contains($w, 'L27'));
        TimetableRule::where('key', 'double_across_break')->update(['value' => 'yes']);
        $this->asRegistrar($nineA)->post("/registrar/timetables/entries/{$p3->id}/double")->assertSessionHasNoErrors();
        $this->assertTrue($this->entry($nineA, 2, 4)->joins_previous);

        $this->actingAs($this->registrar->user)->get("/registrar/timetables/{$nineA->id}")->assertOk()->assertSee('Double, first half')->assertSee('Double, second half');

        // Split keeps both periods as singles; remove deletes one.
        $this->asRegistrar($nineA)->post("/registrar/timetables/entries/{$m->id}/split")->assertSessionHasNoErrors();
        $this->assertFalse($second->fresh()->joins_previous);
        $this->asRegistrar($nineA)->post("/registrar/timetables/entries/{$m->id}/split")->assertSessionHas('warning', fn ($w) => str_contains($w, "isn't a double"));
        $this->asRegistrar($nineA)->delete("/registrar/timetables/entries/{$second->id}")->assertSessionHasNoErrors();
        $this->assertNull($second->fresh());

        // Removing the first half of a double leaves the second as a single.
        $this->asRegistrar($nineA)->delete("/registrar/timetables/entries/{$p3->id}")->assertSessionHasNoErrors();
        $this->assertFalse($this->entry($nineA, 2, 4)->joins_previous);

        $room = $this->entry($nineA, 1, 2);
        $this->asRegistrar($nineA)->put("/registrar/timetables/entries/{$room->id}/room", ['room' => 'Lab 1'])
            ->assertSessionHas('warning', fn ($w) => str_contains($w, 'Only track subjects name another room'));
        $this->assertNull($room->fresh()->room);
        TimetableRule::where('key', 'rooms')->update(['value' => 'text']);
        $this->asRegistrar($nineA)->put("/registrar/timetables/entries/{$room->id}/room", ['room' => 'Lab 1'])->assertSessionHasNoErrors();
        $this->assertSame('Lab 1', $room->fresh()->room);

        foreach (['Placed timetable period', 'Moved timetable period', 'Made double period', 'Split double period', 'Removed timetable period', 'Changed timetable room'] as $action) {
            $this->assertGreaterThan(0, AuditLog::where('action', $action)->count(), $action);
        }
        foreach (AuditLog::where('entity_type', 'TimetableVersion')->get() as $log) {
            $this->assertIsArray($log->details['changes'] ?? [], $log->action);
        }
        $this->actingAs($this->makeStaff('admin', 'Admin', 'admin@test.local')->user)->get('/admin/audit-logs?per_page=all')->assertOk()->assertSee('Swapped timetable periods');
    }

    public function test_track_subjects_share_a_cell_when_their_tracks_differ(): void
    {
        $tenA = $this->section('10', 'A');
        $science = $this->subjects('10', 'science');
        $arts = $this->subjects('10', 'arts');
        $this->assertNotEmpty($science);
        $this->assertNotEmpty($arts);
        $this->assign($tenA, $science[0], $this->thida);
        $this->assign($tenA, $arts[0], $this->aung);
        if (isset($science[1])) {
            $this->assign($tenA, $science[1], $this->aung);
        }
        $this->asRegistrar($tenA)->post("/registrar/timetables/{$tenA->id}/draft");
        $this->place($tenA, 1, 1, $science[0])->assertSessionHasNoErrors();
        $this->place($tenA, 1, 1, $arts[0])->assertSessionHasNoErrors();
        $this->assertSame(2, $this->draft($tenA)->entries()->where('day', 1)->where('period_number', 1)->count());
        if (isset($science[1])) {
            $this->place($tenA, 1, 1, $science[1])->assertSessionHasErrors('cell');
        }
        $this->actingAs($this->registrar->user)->get("/registrar/timetables/{$tenA->id}")->assertOk()->assertSee('(science)')->assertSee('(arts)');

        // The same teacher can't take both track subjects at once.
        if (isset($science[1])) {
            $this->place($tenA, 2, 1, $science[1])->assertSessionHasNoErrors(); // U Aung
            $this->place($tenA, 2, 1, $arts[0])->assertSessionHasErrors('teacher'); // also U Aung
        }

        // With L30 answered "no", one subject per period.
        TimetableRule::where('key', 'track_subjects_share_period')->update(['value' => 'no']);
        $this->place($tenA, 3, 1, $science[0])->assertSessionHasNoErrors();
        $this->place($tenA, 3, 1, $arts[0])->assertSessionHasErrors('cell');
    }

    public function test_a_teacher_is_never_placed_in_two_classes_at_once_by_clock_time_and_other_drafts_only_warn(): void
    {
        $nineA = $this->section('9', 'A');
        $eightA = $this->section('8', 'A');
        $maths = $this->subjects('9')[0];
        $mathsEight = $this->subjects('8')[0];
        $this->assign($nineA, $maths, $this->thida);
        $this->assign($eightA, $mathsEight, $this->thida);
        $this->publishWith($nineA, [[1, 1, $maths]], today()->toDateString()); // Mon 09:00-09:45

        // Grade 8 runs on its own bell schedule: period 1 is 08:20-09:05, so Mon period 1 overlaps.
        $settings = app(TimetableSettingsService::class);
        $middle = $settings->addGradeSchedule($this->year, 'Middle School', [$eightA->grade_level_id], today()->toDateString(), $this->registrar->user);
        $rows = $middle->slots()->get()->map(fn ($s) => ['kind' => $s->kind, 'period_number' => $s->period_number, 'label' => $s->label,
            'starts_at' => now()->setTimeFromTimeString($s->start())->addMinutes(20)->format('H:i'), 'ends_at' => now()->setTimeFromTimeString($s->end())->addMinutes(20)->format('H:i'), 'days' => []])->all();
        $settings->saveSchedule($middle, $rows, today()->toDateString(), false, $this->registrar->user);

        $this->asRegistrar($eightA)->post("/registrar/timetables/{$eightA->id}/draft");
        $this->place($eightA, 1, 1, $mathsEight)->assertSessionHasErrors('teacher');
        $message = implode(' ', session('errors')->get('teacher'));
        $this->assertStringContainsString('Daw Thida already teaches Grade 9-A', $message);
        $this->assertStringContainsString('Mon 09:00-09:45', $message);
        // Period 2 there is 09:05-09:50: clear of 9-A's period 1 (different period numbers are compared by time).
        $this->place($eightA, 1, 2, $mathsEight)->assertSessionHasNoErrors();
        $this->place($eightA, 2, 1, $mathsEight)->assertSessionHasNoErrors();

        // Another class's draft overlapping is a warning only.
        $nineB = $this->section('9', 'B');
        $this->assign($nineB, $maths, $this->thida);
        $this->asRegistrar($nineB)->post("/registrar/timetables/{$nineB->id}/draft");
        $this->place($nineB, 2, 1, $maths)->assertSessionHasNoErrors()->assertSessionHas('warning', fn ($w) => str_contains(implode(' ', (array) $w), 'Warning: Daw Thida already teaches Grade 8-A') && str_contains(implode(' ', (array) $w), 'in its draft'));
        $this->assertSame(1, $this->draft($nineB)->entries()->count());

        // At publish the draft overlap is a clash once the other draft is published.
        $this->asRegistrar($eightA)->post("/registrar/timetables/{$eightA->id}/publish", ['effective_from' => today()->toDateString()])->assertSessionHasNoErrors();
        $this->asRegistrar($nineB)->post("/registrar/timetables/{$nineB->id}/publish", ['effective_from' => today()->toDateString()])->assertSessionHasErrors('publish');
        $this->assertStringContainsString('Daw Thida already teaches Grade 8-A', implode(' ', session('errors')->get('publish')));
    }

    public function test_clash_checks_cover_every_published_version_from_the_date_onward_not_only_the_one_in_force(): void
    {
        $nineA = $this->section('9', 'A');
        $nineB = $this->section('9', 'B');
        [$maths, $english] = $this->subjects('9');
        $this->assign($nineA, $maths, $this->thida);
        $this->assign($nineA, $english, $this->aung);
        $this->assign($nineB, $maths, $this->thida);

        // 9-A: today Maths on Tue period 1 only; from two weeks on, Maths moves to Mon period 1.
        $this->publishWith($nineA, [[2, 1, $maths]], today()->toDateString());
        $this->asRegistrar($nineA)->post("/registrar/timetables/{$nineA->id}/draft");
        $tue = $this->entry($nineA, 2, 1);
        $this->asRegistrar($nineA)->put("/registrar/timetables/entries/{$tue->id}/move", ['day' => 1, 'period' => 1])->assertSessionHasNoErrors();
        $later = today()->addWeeks(2)->toDateString();
        $this->asRegistrar($nineA)->post("/registrar/timetables/{$nineA->id}/publish", ['effective_from' => $later])->assertSessionHasNoErrors();
        $this->assertSame(today()->addWeeks(2)->subDay()->toDateString(), TimetableVersion::where('section_id', $nineA->id)->whereDate('effective_from', today())->sole()->effective_until->toDateString());

        // 9-B, Mon period 1: only the later 9-A version has Maths there, and it still clashes.
        $this->asRegistrar($nineB)->post("/registrar/timetables/{$nineB->id}/draft");
        $this->place($nineB, 1, 1, $maths)->assertSessionHasErrors('teacher');
        $this->assertStringContainsString('(from '.today()->addWeeks(2)->format('j M Y').')', implode(' ', session('errors')->get('teacher')));
        // Tue period 1 clashes with the version in force now (until the day before the later one).
        $this->place($nineB, 2, 1, $maths)->assertSessionHasErrors('teacher');
        $this->place($nineB, 3, 1, $maths)->assertSessionHasNoErrors();

        // Published from a date: the earlier version's dates are still compared.
        $wed = $this->entry($nineB, 3, 1);
        $wed->update(['day' => 1]); // as if copied in: Mon period 1
        $this->asRegistrar($nineB)->post("/registrar/timetables/{$nineB->id}/publish", ['effective_from' => today()->toDateString()])->assertSessionHasErrors('publish');
        $wed->update(['day' => 2]); // Tue period 1: clashes only until the later 9-A version starts
        $this->asRegistrar($nineB)->post("/registrar/timetables/{$nineB->id}/publish", ['effective_from' => today()->toDateString()])->assertSessionHasErrors('publish');
        // From the later date, Tue period 1 is free.
        $this->asRegistrar($nineB)->post("/registrar/timetables/{$nineB->id}/publish", ['effective_from' => $later])->assertSessionHasNoErrors();
    }

    public function test_a_teaching_assignment_from_a_date_is_refused_when_published_timetables_would_clash(): void
    {
        $nineA = $this->section('9', 'A');
        $nineB = $this->section('9', 'B');
        [$maths, $english, $science] = $this->subjects('9');
        $this->assign($nineA, $maths, $this->thida);
        $this->assign($nineA, $science, $this->thida);
        $this->assign($nineB, $english, $this->aung);
        $this->assign($nineB, $science, $this->aung);
        $this->publishWith($nineA, [[1, 1, $maths], [3, 1, $science]], today()->toDateString());
        $this->publishWith($nineB, [[1, 1, $english], [3, 1, $science], [4, 1, $science]], today()->toDateString());

        // Changing 9-B English to Daw Thida from today: Mon period 1 she is in 9-A. Refused, nothing changed.
        $english9B = TeachingAssignment::where('section_id', $nineB->id)->where('subject_id', $english)->sole();
        $this->asRegistrar()->from("/registrar/sections/{$nineB->id}")
            ->put("/registrar/sections/{$nineB->id}/assignments", ['teachers' => [$english => $this->thida->id]])
            ->assertSessionHasErrors('teacher_id');
        $errors = implode(' ', session('errors')->get('teacher_id'));
        $this->assertStringContainsString("Daw Thida can't take this from ".today()->format('j M Y'), $errors);
        $this->assertStringContainsString('Grade 9-B', $errors);
        $this->assertStringContainsString('Mon 09:00-09:45', $errors);
        $this->assertStringContainsString('already teaches Grade 9-A', $errors);
        $this->assertSame($this->aung->id, $english9B->fresh()->teacher_id);
        $this->assertNull($english9B->fresh()->ended_on);
        $this->assertSame(0, AuditLog::where('action', 'Changed teacher for section/subject')->count());

        // Adding: 9-B Science has periods on Wed and Thu period 1 but, once removed, no teacher. Daw Thida
        // is in 9-A on Wed period 1, so giving her 9-B Science is refused naming that period.
        $science9B = TeachingAssignment::where('section_id', $nineB->id)->where('subject_id', $science)->sole();
        $this->assertSame('deleted', app(\App\Services\TeachingAssignmentService::class)->remove($science9B, $this->registrar->user));
        $this->asRegistrar()->from('/registrar/teaching-assignments')
            ->post('/registrar/teaching-assignments', ['section_id' => $nineB->id, 'subject_id' => $science, 'teacher_id' => $this->thida->id])
            ->assertSessionHasErrors('teacher_id');
        $errors = implode(' ', session('errors')->get('teacher_id'));
        $this->assertStringContainsString('Wed 09:00-09:45', $errors);
        $this->assertStringNotContainsString('Thu 09:00-09:45: ', $errors);
        $this->assertSame(0, TeachingAssignment::where('section_id', $nineB->id)->where('subject_id', $science)->count());

        // Without a clash, the same change goes through.
        $this->asRegistrar()->from('/registrar/teaching-assignments')
            ->post('/registrar/teaching-assignments', ['section_id' => $nineB->id, 'subject_id' => $science, 'teacher_id' => $this->aung->id])
            ->assertSessionHasNoErrors();
        $this->assertSame(1, TeachingAssignment::where('section_id', $nineB->id)->where('subject_id', $science)->count());
    }

    public function test_publishing_ends_the_earlier_version_withdraws_a_later_one_and_the_history_lookup_finds_each_day(): void
    {
        $nineA = $this->section('9', 'A');
        [$maths, $english] = $this->subjects('9');
        $this->assign($nineA, $maths, $this->thida);
        $this->assign($nineA, $english, $this->aung);
        $first = $this->publishWith($nineA, [[1, 1, $maths]], today()->toDateString());

        $this->asRegistrar($nineA)->post("/registrar/timetables/{$nineA->id}/draft");
        $this->assertSame($first->id, $this->draft($nineA)->copied_from_version_id);
        $this->assertSame(1, $this->draft($nineA)->entries()->count());
        $this->place($nineA, 2, 1, $english)->assertSessionHasNoErrors();
        $this->asRegistrar($nineA)->post("/registrar/timetables/{$nineA->id}/publish", ['effective_from' => today()->addWeeks(3)->toDateString()])->assertSessionHasNoErrors();
        $later = TimetableVersion::where('section_id', $nineA->id)->whereDate('effective_from', today()->addWeeks(3))->sole();

        // A third from next week: the first now ends the day before, the not-yet-started one is withdrawn.
        $this->asRegistrar($nineA)->post("/registrar/timetables/{$nineA->id}/draft");
        $this->place($nineA, 3, 1, $english)->assertSessionHasNoErrors();
        $this->asRegistrar($nineA)->post("/registrar/timetables/{$nineA->id}/publish", ['effective_from' => today()->addWeek()->toDateString()])->assertSessionHasNoErrors();
        $this->assertSame(today()->addWeek()->subDay()->toDateString(), $first->fresh()->effective_until->toDateString());
        $this->assertSame('withdrawn', $later->fresh()->status);
        $this->assertStringContainsString('withdrawn', implode(' ', AuditLog::where('action', 'Published timetable')->latest('id')->first()->details['replaces']));

        // The lookup by date.
        $this->actingAs($this->registrar->user)->get("/registrar/timetables/{$nineA->id}?on=".today()->toDateString())->assertOk()
            ->assertSee('In force on '.today()->format('j M Y'))->assertSee('until '.today()->addWeek()->subDay()->format('j M Y'));
        $this->actingAs($this->registrar->user)->get("/registrar/timetables/{$nineA->id}?on=".today()->addWeeks(4)->toDateString())->assertOk()
            ->assertSee('In effect from '.today()->addWeek()->format('j M Y'));
        $this->actingAs($this->registrar->user)->get("/registrar/timetables/{$nineA->id}?on=".today()->subYears(2)->toDateString())->assertOk()->assertSee('No timetable was in force');
        $this->actingAs($this->registrar->user)->get("/registrar/timetables/{$nineA->id}")->assertOk()->assertSee('Withdrawn (was to start');

        // The teacher shown is the one assigned on the day looked up.
        TeachingAssignment::where('section_id', $nineA->id)->where('subject_id', $maths)->update(['ended_on' => today()->addDays(2)->toDateString()]);
        TeachingAssignment::create(['section_id' => $nineA->id, 'subject_id' => $maths, 'teacher_id' => $this->aung->id, 'starts_on' => today()->addDays(3)->toDateString()]);
        $clock = app(\App\Services\TimetableClock::class);
        $this->assertSame('Daw Thida', collect($clock->on($nineA, today())['periods'])->firstWhere('entry.subject_id', $maths)['teacher']);
        $this->assertSame('U Aung', collect($clock->on($nineA, today()->addDays(4))['periods'])->firstWhere('entry.subject_id', $maths)['teacher']);

        $this->assertAuditPagesShow(['Published timetable', 'Started timetable draft']);
    }

    public function test_discard_removes_only_the_draft(): void
    {
        $nineA = $this->section('9', 'A');
        $maths = $this->subjects('9')[0];
        $this->assign($nineA, $maths, $this->thida);
        $live = $this->publishWith($nineA, [[1, 1, $maths]], today()->toDateString());
        $this->asRegistrar($nineA)->post("/registrar/timetables/{$nineA->id}/draft");
        $this->place($nineA, 2, 1, $maths)->assertSessionHasNoErrors();
        $this->asRegistrar($nineA)->delete("/registrar/timetables/{$nineA->id}/draft")->assertSessionHasNoErrors()->assertSessionHas('status');
        $this->assertSame(0, TimetableVersion::where('status', 'draft')->count());
        $this->assertSame(1, $live->fresh()->entries()->count());
        $this->assertSame(2, AuditLog::where('action', 'Discarded timetable draft')->sole()->details['periods']);

        // Entries of a published version can't be changed directly.
        $entry = $live->entries()->sole();
        $this->asRegistrar($nineA)->delete("/registrar/timetables/entries/{$entry->id}")->assertSessionHas('warning', fn ($w) => str_contains($w, 'Only a draft'));
        $this->assertNotNull($entry->fresh());
    }

    public function test_a_draft_copied_from_another_class_or_last_year_drops_what_does_not_fit(): void
    {
        $nineA = $this->section('9', 'A');
        $nineB = $this->section('9', 'B');
        [$maths, $english] = $this->subjects('9');
        $this->assign($nineA, $maths, $this->thida);
        $this->assign($nineA, $english, $this->aung);
        $this->asRegistrar($nineA)->post("/registrar/timetables/{$nineA->id}/draft");
        $this->place($nineA, 1, 1, $maths)->assertSessionHasNoErrors();
        $this->asRegistrar($nineA)->post('/registrar/timetables/entries/'.$this->entry($nineA, 1, 1)->id.'/double')->assertSessionHasNoErrors();
        $this->place($nineA, 2, 1, $english)->assertSessionHasNoErrors();
        $this->asRegistrar($nineA)->post("/registrar/timetables/{$nineA->id}/publish", ['effective_from' => today()->toDateString()])->assertSessionHasNoErrors();
        $source = TimetableVersion::where('section_id', $nineA->id)->published()->sole();

        // Another class this year: everything fits, the double included.
        $this->asRegistrar($nineB)->post("/registrar/timetables/{$nineB->id}/copy", ['source_version_id' => $source->id])
            ->assertSessionHasNoErrors()->assertSessionHas('status', 'Draft started as a copy.');
        $copy = $this->draft($nineB);
        $this->assertSame($source->id, $copy->copied_from_version_id);
        $this->assertSame(3, $copy->entries()->count());
        $this->assertTrue($copy->entries()->where('period_number', 2)->sole()->joins_previous);
        $this->asRegistrar($nineB)->post("/registrar/timetables/{$nineB->id}/copy", ['source_version_id' => $source->id])
            ->assertSessionHas('warning', fn ($w) => str_contains($w, 'already has a draft'));
        $nineC = $this->section('9', 'C');
        $this->asRegistrar($nineC)->post("/registrar/timetables/{$nineC->id}/copy", ['source_version_id' => $copy->id])
            ->assertSessionHas('warning', fn ($w) => str_contains($w, 'not a draft'));

        // Last year's 9-C: a Saturday, a period 9 and a subject outside Grade 9 are dropped.
        $lastYear = AcademicYear::create(['year_label' => (now()->year - 1).'-'.now()->year, 'is_active' => false]);
        Term::create(['academic_year_id' => $lastYear->id, 'name' => 'Term 1', 'sequence' => 1, 'start_date' => now()->subYear()->subWeeks(2), 'end_date' => now()->subYear()->addWeeks(7)]);
        $oldC = $this->section('9', 'C', $lastYear);
        $old = TimetableVersion::create(['section_id' => $oldC->id, 'status' => 'published', 'effective_from' => now()->subYear()->toDateString()]);
        $notGrade9 = SubjectOffering::whereNotIn('subject_id', $this->subjects('9'))->value('subject_id');
        foreach ([[1, 1, $english], [6, 1, $english], [1, 9, $english], [2, 2, $notGrade9]] as [$d, $p, $subject]) {
            $old->entries()->create(['day' => $d, 'period_number' => $p, 'subject_id' => $subject]);
        }
        $page = $this->actingAs($this->registrar->user)->get("/registrar/timetables/{$nineC->id}")->assertOk()->assertSee('Or copy from')->assertSee($lastYear->year_label);
        $this->assertMatchesRegularExpression('/<option value="'.$old->id.'" selected>/', $page->getContent());
        $this->asRegistrar($nineC)->post("/registrar/timetables/{$nineC->id}/copy", ['source_version_id' => $old->id])
            ->assertSessionHasNoErrors()->assertSessionHas('status', fn ($m) => str_contains($m, "3 period(s) didn't fit"));
        $this->assertSame(1, $this->draft($nineC)->entries()->count());
        $log = AuditLog::where('action', 'Copied timetable')->latest('id')->first();
        $this->assertSame(3, $log->details['dropped']);
        $this->assertStringContainsString('Grade 9-C', $log->details['copied_from']);

        $this->asRegistrar($nineC)->delete("/registrar/timetables/{$nineC->id}/draft")->assertSessionHasNoErrors();
        $this->assertAuditPagesShow(['Copied timetable', 'Discarded timetable draft', 'Published timetable']);
    }

    /** The Admin's audit log page and its CSV both load and show the actions (#131: no detail breaks them). */
    private function assertAuditPagesShow(array $actions): void
    {
        $admin = StaffProfile::whereHas('user', fn ($q) => $q->where('email', 'admin@test.local'))->first() ?? $this->makeStaff('admin', 'Admin', 'admin@test.local');
        $page = $this->actingAs($admin->user)->get('/admin/audit-logs?per_page=all')->assertOk();
        $csv = $this->actingAs($admin->user)->get('/admin/audit-logs/export')->assertOk()->streamedContent();
        foreach ($actions as $action) {
            $page->assertSee($action);
            $this->assertStringContainsString($action, $csv);
        }
    }

    public function test_a_period_the_bell_schedule_no_longer_has_is_kept_listed_at_publish_and_not_shown(): void
    {
        $nineA = $this->section('9', 'A');
        $maths = $this->subjects('9')[0];
        $this->assign($nineA, $maths, $this->thida);
        $this->asRegistrar($nineA)->post("/registrar/timetables/{$nineA->id}/draft");
        $this->place($nineA, 1, 7, $maths)->assertSessionHasNoErrors(); // Mon period 7
        $entry = $this->entry($nineA, 1, 7);

        // From today period 7 meets Tuesday to Thursday only.
        $rows = $this->bells->slots()->get()->map(fn ($s) => ['kind' => $s->kind, 'period_number' => $s->period_number, 'label' => $s->label,
            'starts_at' => $s->start(), 'ends_at' => $s->end(), 'days' => $s->kind === 'period' && $s->period_number === 7 ? [2, 3, 4] : []])->all();
        app(TimetableSettingsService::class)->saveSchedule($this->bells, $rows, today()->toDateString(), false, $this->registrar->user);

        $this->assertNotNull($entry->fresh());
        $this->actingAs($this->registrar->user)->get("/registrar/timetables/{$nineA->id}")->assertOk()
            ->assertSee('Not shown: Mon period 7')->assertSee('has no period 7 that day');
        $this->asRegistrar($nineA)->post("/registrar/timetables/{$nineA->id}/publish", ['effective_from' => today()->toDateString()])->assertSessionHasErrors('publish');
        $this->assertStringContainsString('Mon period 7', implode(' ', session('errors')->get('publish')));
        $this->assertNotNull($entry->fresh());
    }

    public function test_a_class_or_subject_on_a_timetable_is_refused_deletion_not_failed(): void
    {
        $nineA = $this->section('9', 'A');
        $maths = $this->subjects('9')[0];
        $this->asRegistrar($nineA)->post("/registrar/timetables/{$nineA->id}/draft");
        $this->draft($nineA)->entries()->create(['day' => 1, 'period_number' => 1, 'subject_id' => $maths]);
        $this->assertContains('1 timetable', app(\App\Services\SectionService::class)->deleteBlockers($nineA));

        $subject = \App\Models\Subject::findOrFail($maths);
        $this->assertTrue(\App\Models\TimetableEntry::where('subject_id', $subject->id)->exists());
        $vp = $this->makeStaff('vp_academic', 'VP_Academic', 'vp@test.local');
        $route = collect(app('router')->getRoutes()->getRoutes())->first(fn ($r) => str_contains($r->getActionName(), 'SubjectCatalogController@destroySubject'));
        $this->assertNotNull($route);
        $this->actingAs($vp->user)->from('/')->delete('/'.str_replace('{subject}', (string) $subject->id, $route->uri()))
            ->assertSessionHasErrors('subject');
        $this->assertStringContainsString('on a class timetable', session('errors')->first('subject'));
        $this->assertNotNull($subject->fresh());
    }
}
