<?php

namespace Tests\Feature;

use App\Models\ReportRule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/** Carolyn's Admin review, the clean-ups: what the Admin's pages say and leave out. */
class AdminPageClarityTest extends TestCase
{
    use RefreshDatabase, SeedsCoreData;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->seedDepartment();
        $this->seedAcademicCalendar();
        $this->actingAs($this->makeStaff('admin', 'Admin', 'admin@test.local')->user);
    }

    public function test_calendars_start_with_every_type_shown_and_an_all_button(): void
    {
        $registrar = $this->makeStaff('registrar', 'Registrar', 'registrar@test.local')->user;
        foreach ([[auth()->user(), '/admin/calendar'], [$registrar, '/registrar/calendar'], [$registrar, route('calendar.index', absolute: false)]] as [$user, $url]) {
            $this->actingAs($user)->get($url)->assertOk()->assertSee('data-filter-all', false)->assertSee('active: [],', false)
                ->assertSee('data-filter-type="Holiday"', false);
        }
    }

    public function test_academic_year_and_the_admins_calendar_link_to_each_other(): void
    {
        $this->get('/admin/academic-year')->assertOk()->assertSee('data-to-calendar', false);
        $this->get('/admin/calendar')->assertOk()->assertSee('data-to-academic-year', false);
        // The Registrar can't open Academic Year, so their calendar has no link to it.
        $this->actingAs($this->makeStaff('registrar', 'Registrar', 'registrar@test.local')->user)
            ->get('/registrar/calendar')->assertOk()->assertDontSee('data-to-academic-year', false);
    }

    public function test_view_only_pages_say_who_makes_changes(): void
    {
        $this->get('/admin/classes')->assertOk()->assertSee('the Registrar manages classes and assignments');
        $this->get(route('lesson-plans.index'))->assertOk()->assertSee('Teachers upload plans and the VP Academic reviews them. You can only view them here.');
        $this->get('/admin/grading-schemes')->assertOk()->assertSee("A new scheme can't be added here", false);
    }

    public function test_a_rule_with_one_choice_is_text_and_the_page_still_saves(): void
    {
        $single = collect(ReportRule::RULES)->filter(fn ($r) => is_array($r[1]) && count($r[1]) === 1)->keys();
        $this->assertCount(4, $single);
        $page = $this->get('/admin/report-rules')->assertOk();
        foreach ($single as $key) {
            $page->assertSee("data-single-choice=\"{$key}\"", false)->assertDontSee("<select id=\"rule-{$key}\"", false);
        }
        $page->assertSee('<select id="rule-registrar_review"', false);

        // What the form sends, with one other rule changed.
        $before = ReportRule::allWithDefaults()->pluck('value', 'key')->all();
        $values = $before;
        $values['registrar_review'] = $before['registrar_review'] === 'warn' ? 'require' : 'warn';
        $this->put('/admin/report-rules', ['values' => $values])->assertSessionHasNoErrors()->assertSessionHas('status');
        $this->assertEquals($values, ReportRule::allWithDefaults()->pluck('value', 'key')->all());
    }

    public function test_email_says_who_sets_it_up_and_hides_the_test_until_then(): void
    {
        config(['mail.default' => 'log']);
        foreach (['/admin/settings', '/admin/mail-test'] as $url) {
            $this->get($url)->assertOk()->assertSee("Whoever manages the school's server sets up mail", false)
                ->assertSee('Setting up mail')->assertDontSee('data-mail-test-form', false);
        }
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => 'smtp.example.com', 'mail.mailers.smtp.username' => 'u', 'mail.mailers.smtp.password' => 'p', 'mail.from.address' => 'office@example.com']);
        foreach (['/admin/settings', '/admin/mail-test'] as $url) {
            $this->get($url)->assertOk()->assertSee('data-mail-test-form', false);
        }
    }
}
