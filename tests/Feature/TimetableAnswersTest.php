<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\BellSchedule;
use App\Models\Department;
use App\Models\GradeLevel;
use App\Models\ReportRule;
use App\Models\Section;
use App\Models\StaffProfile;
use App\Models\Subject;
use App\Models\SubjectOffering;
use App\Models\TeachingAssignment;
use App\Models\TimetableRule;
use App\Models\TimetableVersion;
use App\Services\TimetableSettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * Timetable PR A: the school's answers of 17 December 2026. L22, L27, L28, L30, L31 and L32 confirmed;
 * L25 one number per grade (still flagged); L26 Friday 6 periods and Chapel as a timetable-only subject;
 * each class's home room; the default day from the school's timetable copy (L23, L24, L26 still flagged).
 */
class TimetableAnswersTest extends TestCase
{
    use RefreshDatabase, SeedsCoreData;

    private StaffProfile $registrar;

    private StaffProfile $teacher;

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
        $this->teacher = $this->makeStaff('teacher', 'Teacher', 'teacher@test.local');
        $this->bells = app(TimetableSettingsService::class)->startDefaults($this->year, $this->registrar->user);
    }

    private function section(string $grade, string $letter = 'A'): Section
    {
        $level = GradeLevel::where('code', $grade)->sole();

        return Section::create(['academic_year_id' => $this->year->id, 'department_id' => $this->department->id, 'grade_level_id' => $level->id,
            'letter' => $letter, 'name' => Section::buildName($level->name, $letter)]);
    }

    private function subjects(string $grade, ?string $track = null): array
    {
        return SubjectOffering::active()->ordered()->where('grade_level_id', GradeLevel::where('code', $grade)->sole()->id)
            ->when($track, fn ($q) => $q->where('track', $track))->pluck('subject_id')->all();
    }

    private function draftFor(Section $section): TimetableVersion
    {
        $this->actingAs($this->registrar->user)->from("/registrar/timetables/{$section->id}")->post("/registrar/timetables/{$section->id}/draft")->assertSessionHasNoErrors();

        return TimetableVersion::where('section_id', $section->id)->where('status', 'draft')->sole();
    }

    private function place(Section $section, int $day, int $period, int $subject, array $extra = [])
    {
        return $this->actingAs($this->registrar->user)->from("/registrar/timetables/{$section->id}")
            ->post("/registrar/timetables/{$section->id}/entries", ['day' => $day, 'period' => $period, 'subject_id' => $subject] + $extra);
    }

    public function test_the_confirmed_answers_are_set_and_the_open_ones_stay_flagged(): void
    {
        $rules = TimetableRule::all()->keyBy('key');
        $this->assertSame(['short_breaks', null], [$rules['double_across_break']->value, $rules['double_across_break']->pending_question]);
        $this->assertSame(['yes', null], [$rules['leaders_see_drafts']->value, $rules['leaders_see_drafts']->pending_question]);
        $this->assertSame(['no', 'L29'], [$rules['past_effective_dates']->value, $rules['past_effective_dates']->pending_question]);
        $this->assertSame(['yes', null], [$rules['track_subjects_share_period']->value, $rules['track_subjects_share_period']->pending_question]);
        $this->assertSame(['yes', null], [$rules['families_see_teacher']->value, $rules['families_see_teacher']->pending_question]);
        $this->assertSame(['home_room', null], [$rules['rooms']->value, $rules['rooms']->pending_question]);
        $this->assertSame(['same', 'L25'], [$rules['periods_per_week_basis']->value, $rules['periods_per_week_basis']->pending_question]);
        $this->assertSame(['mon_fri', null], [ReportRule::value('school_week'), ReportRule::firstWhere('key', 'school_week')->pending_question]);
        $this->assertSame(['L23', 'L24', 'L26'], $this->bells->pendingQuestions());
        $chapel = Subject::where('code', 'CHAPEL')->sole();
        $this->assertTrue($chapel->timetable_only);
        $this->assertSame(0, SubjectOffering::where('subject_id', $chapel->id)->count());

        $this->actingAs($this->registrar->user)->get('/registrar/timetable-settings')->assertOk()
            ->assertSee('Each class has a fixed home room')->assertSee('Across a short break, but not lunch')->assertSee('Needs confirmation (L25)');
    }

    public function test_the_answers_change_only_rows_still_at_their_first_default(): void
    {
        // As before the migration, except the Registrar had already chosen "No rooms" (still flagged).
        DB::table('timetable_rules')->where('key', 'double_across_break')->update(['value' => 'no', 'pending_question' => 'L27']);
        DB::table('timetable_rules')->where('key', 'rooms')->update(['value' => 'none', 'pending_question' => 'L32']);
        DB::table('timetable_rules')->where('key', 'families_see_teacher')->update(['value' => 'no', 'pending_question' => null]);
        DB::table('report_rules')->where('key', 'school_week')->update(['value' => 'mon_sat', 'pending_question' => 'L22']);

        $migration = require database_path('migrations/2027_07_25_090000_apply_timetable_answers.php');
        $migration->applyAnswers();
        $migration->applyAnswers(); // a second run changes nothing

        $this->assertSame(['short_breaks', null], [TimetableRule::value('double_across_break'), TimetableRule::firstWhere('key', 'double_across_break')->pending_question]);
        $this->assertSame(['none', 'L32'], [TimetableRule::value('rooms'), TimetableRule::firstWhere('key', 'rooms')->pending_question]);
        $this->assertSame('no', TimetableRule::value('families_see_teacher'));
        $this->assertSame(['mon_sat', 'L22'], [ReportRule::value('school_week'), ReportRule::firstWhere('key', 'school_week')->pending_question]);
        $this->assertSame(1, TimetableRule::where('key', 'periods_per_week_basis')->count());
        $this->assertSame(1, Subject::where('code', 'CHAPEL')->count());
    }

    public function test_a_double_crosses_a_short_break_but_not_lunch(): void
    {
        // From today a 10-minute break after period 1.
        $rows = $this->bells->slots()->get()->map(fn ($s) => ['kind' => $s->kind, 'period_number' => $s->period_number, 'label' => $s->label,
            'starts_at' => $s->period_number === 2 ? '09:55' : $s->start(), 'ends_at' => $s->end(), 'days' => $s->days ?? []])->all();
        $rows[] = ['kind' => 'break', 'period_number' => null, 'label' => null, 'starts_at' => '09:45', 'ends_at' => '09:55', 'days' => []];
        app(TimetableSettingsService::class)->saveSchedule($this->bells, $rows, today()->toDateString(), false, $this->registrar->user);

        $nineA = $this->section('9');
        [$maths, $english] = $this->subjects('9');
        $draft = $this->draftFor($nineA);
        $this->place($nineA, 1, 1, $maths)->assertSessionHasNoErrors();
        $this->place($nineA, 1, 3, $english)->assertSessionHasNoErrors();
        $first = $draft->entries()->where('period_number', 1)->sole();
        $third = $draft->entries()->where('period_number', 3)->sole();

        $this->actingAs($this->registrar->user)->from("/registrar/timetables/{$nineA->id}")->post("/registrar/timetables/entries/{$first->id}/double")->assertSessionHasNoErrors();
        $this->assertTrue($draft->entries()->where('period_number', 2)->sole()->joins_previous);
        $this->actingAs($this->registrar->user)->from("/registrar/timetables/{$nineA->id}")->post("/registrar/timetables/entries/{$third->id}/double")
            ->assertSessionHas('warning', fn ($w) => str_contains($w, 'across lunch') && str_contains($w, 'L27'));
        $this->assertSame(0, $draft->entries()->where('period_number', 4)->count());
    }

    public function test_a_class_home_room_shows_on_its_timetable_and_only_track_subjects_name_another_room(): void
    {
        $tenA = $this->section('10');
        $this->actingAs($this->registrar->user)->from('/registrar/sections')->put("/registrar/sections/{$tenA->id}", [
            'grade_level_id' => $tenA->grade_level_id, 'letter' => 'A', 'department_id' => $this->department->id, 'capacity' => 30, 'home_room' => 'Room 12',
        ])->assertSessionHasNoErrors();
        $this->assertSame('Room 12', $tenA->fresh()->home_room);
        $this->assertSame(['from' => null, 'to' => 'Room 12'], AuditLog::where('action', 'Updated section')->latest('id')->first()->details['changes']['home_room']);

        $science = $this->subjects('10', 'science')[0];
        $plain = collect($this->subjects('10'))->diff($this->subjects('10', 'science'))->diff($this->subjects('10', 'arts'))->first();
        $draft = $this->draftFor($tenA);
        $this->place($tenA, 1, 1, $science, ['room' => 'Lab 1'])->assertSessionHasNoErrors();
        $this->place($tenA, 1, 2, $plain, ['room' => 'Lab 2'])->assertSessionHasNoErrors();
        $this->assertSame('Lab 1', $draft->entries()->where('period_number', 1)->sole()->room);
        $this->assertNull($draft->entries()->where('period_number', 2)->sole()->room);

        $page = $this->actingAs($this->registrar->user)->get("/registrar/timetables/{$tenA->id}")->assertOk()
            ->assertSee('Home room:')->assertSee('Room 12')->assertSee('Lab 1')->assertDontSee('Lab 2');
        $this->assertStringContainsString('Room (track subjects only)', $page->getContent());
    }

    public function test_one_number_of_periods_a_week_per_grade_with_a_subject_able_to_differ(): void
    {
        $grade = GradeLevel::where('code', '9')->sole();
        $offerings = SubjectOffering::where('grade_level_id', $grade->id)->active()->ordered()->get();
        $this->actingAs($this->registrar->user)->from('/registrar/timetable-settings')
            ->put("/registrar/timetable-settings/periods/{$grade->id}", ['grade_periods' => 2, 'periods' => [$offerings[1]->id => 1]])
            ->assertSessionHasNoErrors()->assertSessionHas('status', 'Grade 9: 2 subject(s) updated.');
        $this->assertSame(2, $grade->fresh()->periods_per_week);
        $this->assertSame('Grade 9: every subject', AuditLog::where('action', 'Updated periods per week')->sole()->details['changes'][0]['label']);

        $nineA = $this->section('9');
        foreach ($offerings as $o) {
            TeachingAssignment::create(['section_id' => $nineA->id, 'subject_id' => $o->subject_id, 'teacher_id' => $this->teacher->id]);
        }
        $this->draftFor($nineA);
        $this->place($nineA, 1, 1, $offerings[0]->subject_id)->assertSessionHasNoErrors();
        $this->place($nineA, 2, 1, $offerings[1]->subject_id)->assertSessionHasNoErrors();
        $this->actingAs($this->registrar->user)->from("/registrar/timetables/{$nineA->id}")
            ->post("/registrar/timetables/{$nineA->id}/publish", ['effective_from' => today()->toDateString()])->assertSessionHasErrors('publish');
        $problems = implode(' | ', session('errors')->get('publish'));
        $name0 = $offerings[0]->report_label ?: $offerings[0]->subject->name;
        $name1 = $offerings[1]->report_label ?: $offerings[1]->subject->name;
        $this->assertStringContainsString("{$name0}: 1 placed, 2 planned a week.", $problems);
        $this->assertStringNotContainsString("{$name1}: 1 placed", $problems);
        $this->actingAs($this->registrar->user)->get("/registrar/timetables/{$nineA->id}")->assertOk()->assertSee("(the grade's number)");

        // Clearing the grade's number leaves the subject's own.
        $this->actingAs($this->registrar->user)->from('/registrar/timetable-settings')
            ->put("/registrar/timetable-settings/periods/{$grade->id}", ['grade_periods' => ''])->assertSessionHasNoErrors();
        $this->assertNull($grade->fresh()->periods_per_week);
        $this->assertSame(1, $offerings[1]->fresh()->periods_per_week);
    }

    public function test_chapel_is_placed_in_any_grade_without_a_teacher_or_a_count_and_stays_out_of_the_curriculum(): void
    {
        $chapel = Subject::where('code', 'CHAPEL')->sole();
        $nineA = $this->section('9');
        $maths = $this->subjects('9')[0];
        TeachingAssignment::create(['section_id' => $nineA->id, 'subject_id' => $maths, 'teacher_id' => $this->teacher->id]);
        $draft = $this->draftFor($nineA);
        $this->actingAs($this->registrar->user)->get("/registrar/timetables/{$nineA->id}")->assertOk()->assertSee('Chapel')->assertSee('no teacher needed');
        $this->place($nineA, 5, 1, $chapel->id)->assertSessionHasNoErrors();
        $this->place($nineA, 1, 1, $maths)->assertSessionHasNoErrors();
        $this->assertNull($draft->entries()->where('subject_id', $chapel->id)->sole()->track);

        $this->actingAs($this->registrar->user)->from("/registrar/timetables/{$nineA->id}")
            ->post("/registrar/timetables/{$nineA->id}/publish", ['effective_from' => today()->toDateString()])->assertSessionHasNoErrors();
        $this->assertSame('published', $draft->fresh()->status);
        $this->actingAs($this->registrar->user)->get("/registrar/timetables/{$nineA->id}")->assertOk()->assertSee('No teacher needed')->assertSee('Not counted');

        // Not offered to the Admin as a curriculum subject, and on a timetable it can't be removed from the catalogue.
        $admin = $this->makeStaff('admin', 'Admin', 'admin@test.local');
        $this->actingAs($admin->user)->get('/admin/curriculum?level=9')->assertOk()->assertSee('Add a subject', false)->assertDontSee('Chapel (CHAPEL');
        $this->actingAs($this->registrar->user)->get('/registrar/teaching-assignments')->assertOk()->assertDontSee('Chapel');
        $this->actingAs($this->registrar->user)->get('/registrar/timetable-settings')->assertOk()->assertDontSee('Chapel');

        // The VP's subject catalogue lists it as timetable-only, with no Remove, and refuses removal.
        $vp = $this->makeStaff('vp_academic', 'VP_Academic', 'vp@test.local');
        $catalogue = $this->actingAs($vp->user)->get('/vp_academic/subjects')->assertOk()->assertSee('Timetable only');
        $this->assertDoesNotMatchRegularExpression('#subjects/'.$chapel->id.'"#', $catalogue->getContent());
        $this->actingAs($vp->user)->from('/vp_academic/subjects')->delete("/vp_academic/subjects/{$chapel->id}")
            ->assertSessionHasErrors(['subject' => 'CHAPEL is a timetable-only subject the Registrar places on timetables, so it stays in the catalogue.']);
        $this->assertNotNull($chapel->fresh());
        $this->assertSame(1, \App\Models\TimetableEntry::where('subject_id', $chapel->id)->count());
    }
}
