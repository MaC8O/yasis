<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\CalendarEvent;
use App\Models\GradeLevel;
use App\Models\GradingScheme;
use App\Models\Subject;
use App\Models\SubjectOffering;
use App\Models\Term;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * Admin review, December 2026: a refused save closed the editor and lost what was typed. Now the
 * same editor comes back open, with the typed values and each error beside its field.
 */
class RefusedSaveKeepsEditorTest extends TestCase
{
    use RefreshDatabase, SeedsCoreData;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->admin = $this->makeStaff('admin', 'Admin', 'admin@test.local')->user;
        $this->actingAs($this->admin);
    }

    private function year(): AcademicYear
    {
        $year = AcademicYear::create(['year_label' => '2027-2028', 'is_active' => false]);
        foreach ([['2027-06-01', '2027-08-02'], ['2027-08-03', '2027-10-04'], ['2027-10-05', '2027-12-06'], ['2027-12-07', '2028-02-06']] as $i => [$from, $to]) {
            Term::create(['academic_year_id' => $year->id, 'name' => 'Term '.($i + 1), 'sequence' => $i + 1, 'start_date' => $from, 'end_date' => $to]);
        }

        return $year;
    }

    /** The html between two markers, to check that something is beside its field. */
    private function between(string $html, string $from, string $to): string
    {
        $this->assertStringContainsString($from, $html);
        $rest = substr($html, strpos($html, $from) + strlen($from));

        return substr($rest, 0, strpos($rest, $to) ?: null);
    }

    public function test_academic_year_keeps_the_editor_open_with_the_error_beside_each_field(): void
    {
        $year = $this->year();
        $other = AcademicYear::create(['year_label' => '2030-2031', 'is_active' => false]);
        $terms = $year->terms()->orderBy('sequence')->get()->map(fn ($t) => ['id' => $t->id, 'start_date' => $t->start_date->toDateString(), 'end_date' => $t->end_date->toDateString()])->all();
        $terms[0]['end_date'] = '2027-08-20';

        $this->from(route('admin.academic-year.index'))->put(route('admin.academic-year.update', $year), [
            '_form' => "year-{$year->id}", 'year_label' => '2027-2028', 'starts_on' => '2027-06-15', 'ends_on' => '2028-03-31', 'terms' => $terms,
        ])->assertSessionHasErrors(['starts_on', 'terms']);

        $html = $this->get(route('admin.academic-year.index'))->assertOk()->getContent();
        $this->assertStringContainsString('x-data="{ editing: true }" data-year-editor="'.$year->id.'"', $html);
        $this->assertStringContainsString('x-data="{ editing: false }" data-year-editor="'.$other->id.'"', $html);
        $this->assertStringContainsString('value="2027-08-20"', $html);
        $this->assertStringContainsString('value="2028-03-31"', $html);
        $html = substr($html, strpos($html, 'data-year-editor="'.$year->id.'"'));
        $start = $this->between($html, 'id="ay-start-'.$year->id.'"', '</div>');
        $this->assertStringContainsString('value="2027-06-15"', $start);
        $this->assertStringContainsString('starts before the school year', $start);
        // The overlap is under Term 2, the term to move, and not under Term 1.
        $term2 = $this->between($html, 'name="terms[1][end_date]"', '</div>');
        $this->assertStringContainsString('Term 2 (3 Aug 2027 to 4 Oct 2027) overlaps Term 1', $term2);
        $this->assertStringNotContainsString('data-field-error', $this->between($html, 'name="terms[0][end_date]"', '</div>'));
    }

    public function test_adding_a_school_year_keeps_what_was_typed(): void
    {
        $this->from(route('admin.academic-year.index'))->post(route('admin.academic-year.store'), ['_form' => 'year-new', 'year_label' => '2028/29', 'start_date' => '2028-06-01'])
            ->assertSessionHasErrors('year_label');
        $html = $this->get(route('admin.academic-year.index'))->getContent();
        $this->assertStringContainsString('Write the school year as two years', $this->between($html, 'value="2028/29"', '</div>'));
        $this->assertStringContainsString('value="2028-06-01"', $html);
    }

    public function test_curriculum_stays_open_for_a_field_error_and_for_nothing_changed(): void
    {
        $level = GradeLevel::where('code', 'G7')->first() ?? GradeLevel::create(['code' => 'G7', 'name' => 'Grade 7', 'sort_order' => 700]);
        $subject = Subject::create(['name' => 'Invented Subject', 'code' => 'INV-7']);
        $row = SubjectOffering::create(['grade_level_id' => $level->id, 'subject_id' => $subject->id, 'sort_order' => 900, 'report_label' => 'Invented', 'is_compulsory' => true, 'grading_mode' => 'score', 'counts_in_result' => true]);
        $page = route('admin.curriculum.index', ['level' => 'G7']);
        $same = ['_row' => $row->id, 'report_label' => 'Invented', 'is_compulsory' => '1', 'grading_mode' => 'score', 'counts_in_result' => '1', 'track' => '', 'credit_hours' => ''];

        $this->from($page)->put(route('admin.curriculum.update', $row), ['report_label' => 'Typed label', 'track' => 'science'] + $same)->assertSessionHasErrors('track');
        $html = $this->get($page)->getContent();
        $this->assertStringContainsString('editing: true', $html);
        $this->assertStringContainsString('value="Typed label"', $html);
        $this->assertStringContainsString('A compulsory subject belongs to no track', $this->between($html, 'id="e'.$row->id.'-track"', '</div>'));

        $this->from($page)->put(route('admin.curriculum.update', $row), $same)->assertSessionHas('warning', 'Nothing was changed.');
        $this->get($page)->assertSee('editing: true', false);
        // A page opened afresh has every editor closed.
        $this->get($page)->assertDontSee('editing: true', false);
    }

    public function test_grade_level_rename_stays_open_and_does_not_fill_the_add_form(): void
    {
        $a = GradeLevel::create(['code' => 'T1', 'name' => 'Test Level One', 'sort_order' => 801]);
        GradeLevel::create(['code' => 'T2', 'name' => 'Test Level Two', 'sort_order' => 802]);
        $page = route('admin.grade-levels.index');
        $this->from($page)->put(route('admin.grade-levels.update', $a), ['_level' => $a->id, 'name' => 'Test Level Two'])->assertSessionHasErrors('name');

        $html = $this->get($page)->getContent();
        $this->assertSame(1, substr_count($html, 'editing: true'));
        $field = $this->between($html, 'id="gl-rename-'.$a->id.'"', '</div>');
        $this->assertStringContainsString('value="Test Level Two"', $field);
        $this->assertStringContainsString('already exists', $field);
        $this->assertStringContainsString('value=""', $this->between($html, 'id="gl-name"', '>'));
    }

    public function test_the_calendar_form_opens_again_for_a_new_event_and_for_an_edit(): void
    {
        $page = route('admin.calendar.index');
        $data = ['event_type' => 'Activity', 'start_date' => '2027-01-10', 'end_date' => '2027-01-05', 'description' => 'Typed text'];
        $this->from($page)->post(route('admin.calendar.store'), $data + ['_event' => 'new', 'title' => 'Typed title'])->assertSessionHasErrors('end_date');
        $this->get($page)->assertSee('open: true', false)->assertSee("mode: 'create'", false)->assertSee('Typed title')->assertSee('Typed text');

        $event = CalendarEvent::create(['title' => 'Stored', 'event_type' => 'Activity', 'start_date' => '2027-01-10', 'status' => 'Published', 'created_by' => $this->admin->id, 'created_by_role' => 'admin']);
        $this->from($page)->put(route('admin.calendar.update', $event), $data + ['_event' => $event->id, 'title' => 'Edited title'])->assertSessionHasErrors('end_date');
        $this->get($page)->assertSee('open: true', false)->assertSee("mode: 'edit'", false)->assertSee('Edited title');
        $this->get($page)->assertSee('open: false', false);
    }

    public function test_grading_scheme_settings_stay_open_when_nothing_was_changed(): void
    {
        $scheme = GradingScheme::firstOrFail();
        $page = route('admin.grading-schemes.index', ['scheme' => $scheme->id]);
        $this->from($page)->put(route('admin.grading-schemes.update', $scheme), ['_set' => 'settings'] + $scheme->only(['name', 'rounding_mode', 'subject_fail_rule', 'failed_ranking']))
            ->assertSessionHas('warning', 'Nothing was changed.');
        $this->get($page)->assertSee('editing: true', false);
    }

    public function test_create_user_keeps_the_role_and_set_a_password_now(): void
    {
        $page = route('admin.users.create');
        $data = ['name' => 'Invented Person', 'email' => 'invented@test.local', 'role' => 'registrar', 'staff_id_number' => 'INV-1', 'joined_date' => '2026-06-01', 'activation' => 'password'];
        $this->from($page)->post(route('admin.users.store'), $data + ['password' => 'abc', 'password_confirmation' => 'abc'])->assertSessionHasErrors('password');
        $html = $this->get($page)->assertDontSee('abc"', false)->getContent();
        $this->assertStringContainsString("role: 'registrar'", $html);
        $this->assertStringContainsString("mode: 'password'", $html);

        // "Set a password now" with no password is refused, not turned into a Pending account.
        $this->from($page)->post(route('admin.users.store'), $data)->assertSessionHasErrors('password');
        $this->assertDatabaseMissing('users', ['email' => 'invented@test.local']);
    }
}
