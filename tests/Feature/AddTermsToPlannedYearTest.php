<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\StaffProfile;
use App\Models\Term;
use App\Services\SchoolYearPlanningService;
use App\Support\TermDates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * "Create the next school year" (R4b) makes a year with no terms. The Admin adds its four terms on
 * Academic Year, filled in like a new year (nine-week terms back to back from the year's start; Term 4
 * ends on the year's end date when it has one), with the same checks as #124.
 */
class AddTermsToPlannedYearTest extends TestCase
{
    use RefreshDatabase, SeedsCoreData;

    private StaffProfile $admin;

    private AcademicYear $planned;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->admin = $this->makeStaff('admin', 'Admin', 'admin@test.local');
        $current = AcademicYear::create(['year_label' => '2026-2027', 'is_active' => true, 'starts_on' => '2026-06-01', 'ends_on' => '2027-03-31']);
        foreach ([['2026-06-01', '2026-08-09'], ['2026-08-10', '2026-10-18'], ['2026-10-19', '2026-12-27'], ['2027-01-04', '2027-03-14']] as $i => [$from, $to]) {
            Term::create(['academic_year_id' => $current->id, 'name' => 'Term '.($i + 1), 'sequence' => $i + 1, 'start_date' => $from, 'end_date' => $to]);
        }
        $this->planned = app(SchoolYearPlanningService::class)->createPlanned('2027-2028', '2027-06-07', '2028-03-31', $this->admin->user);
    }

    private function addTerms(array $dates)
    {
        $terms = array_map(fn ($d) => ['start_date' => $d[0], 'end_date' => $d[1]], $dates);

        return $this->actingAs($this->admin->user)->from(route('admin.academic-year.index'))
            ->post(route('admin.academic-year.terms.store', $this->planned), ['terms_year' => $this->planned->id, 'terms' => $terms]);
    }

    public function test_the_form_is_filled_in_like_a_new_year_with_term_4_ending_on_the_years_end(): void
    {
        $this->assertSame(0, $this->planned->terms()->count());
        $expected = [['2027-06-07', '2027-08-08'], ['2027-08-09', '2027-10-10'], ['2027-10-11', '2027-12-12'], ['2027-12-13', '2028-03-31']];
        $suggested = array_map(fn ($t) => [$t['start_date']->toDateString(), $t['end_date']->toDateString()], TermDates::suggest($this->planned->starts_on, $this->planned->ends_on));
        $this->assertSame($expected, $suggested);

        $page = $this->actingAs($this->admin->user)->get(route('admin.academic-year.index'))->assertOk();
        $page->assertSee('data-add-terms="'.$this->planned->id.'"', false)->assertSee('Add the 4 terms');
        foreach ($expected as $i => [$from, $to]) {
            $page->assertSee('name="terms['.$i.'][start_date]" required', false);
            $page->assertSee('value="'.$from.'"', false)->assertSee('value="'.$to.'"', false);
        }
        // Without an end date, Term 4 is nine weeks too; the active year (with terms) has no form.
        $this->assertSame('2028-02-13', TermDates::suggest($this->planned->starts_on)[3]['end_date']->toDateString());
        $this->assertSame(1, substr_count($page->getContent(), 'data-add-terms='));
    }

    public function test_saving_adds_four_terms_and_an_audit_row(): void
    {
        $dates = [['2027-06-07', '2027-08-08'], ['2027-08-09', '2027-10-10'], ['2027-10-11', '2027-12-12'], ['2028-01-03', '2028-03-31']];
        $this->addTerms($dates)->assertRedirect(route('admin.academic-year.index'))->assertSessionHas('status', '2027-2028 now has 4 terms.');

        $terms = $this->planned->terms()->orderBy('sequence')->get();
        $this->assertSame(['Term 1', 'Term 2', 'Term 3', 'Term 4'], $terms->pluck('name')->all());
        $this->assertSame($dates, $terms->map(fn ($t) => [$t->start_date->toDateString(), $t->end_date->toDateString()])->all());
        $log = AuditLog::where('action', 'Added terms to academic year')->sole();
        $this->assertSame($this->planned->id, (int) $log->entity_id);
        $this->assertSame('2028-03-31', $log->details['terms'][3]['end']);
        // The form is gone; a second add is refused.
        $this->actingAs($this->admin->user)->get(route('admin.academic-year.index'))->assertDontSee('data-add-terms=', false);
        $this->addTerms($dates)->assertSessionHas('warning', '2027-2028 already has its terms. Change their dates with Edit.');
        $this->assertSame(4, $this->planned->terms()->count());
    }

    public function test_overlapping_out_of_order_and_outside_the_year_are_refused_together_and_nothing_is_saved(): void
    {
        $this->addTerms([['2027-06-01', '2027-08-08'], ['2027-08-01', '2027-10-10'], ['2027-12-01', '2027-12-20'], ['2027-11-01', '2028-04-30']])
            ->assertRedirect(route('admin.academic-year.index'))
            ->assertSessionHasErrors(['terms', 'starts_on', 'ends_on']);
        $errors = session('errors');
        $this->assertSame([
            'Term 2 (1 Aug 2027 to 10 Oct 2027) overlaps Term 1 (1 Jun 2027 to 8 Aug 2027). Term 2 must start after 8 Aug 2027.',
            'Term 4 (1 Nov 2027 to 30 Apr 2028) overlaps Term 3 (1 Dec 2027 to 20 Dec 2027). Term 4 must start after 20 Dec 2027.',
        ], $errors->get('terms'));
        $this->assertSame(['Term 1 (1 Jun 2027 to 8 Aug 2027) starts before the school year (7 Jun 2027). Move the term, or the school year\'s start date.'], $errors->get('starts_on'));
        $this->assertSame(['Term 4 (1 Nov 2027 to 30 Apr 2028) ends after the school year (31 Mar 2028). Move the term, or the school year\'s end date.'], $errors->get('ends_on'));
        $this->assertSame(0, $this->planned->terms()->count());
        $this->assertSame(0, AuditLog::where('action', 'Added terms to academic year')->count());
        // What the Admin typed comes back in the form.
        $this->actingAs($this->admin->user)->withSession(['_old_input' => ['terms_year' => $this->planned->id, 'terms' => [['start_date' => '2027-06-01', 'end_date' => '2027-08-08']]]])
            ->get(route('admin.academic-year.index'))->assertSee('value="2027-06-01"', false);
    }

    public function test_an_end_before_the_start_and_missing_dates_are_refused(): void
    {
        $this->addTerms([['2027-06-07', '2027-06-01'], ['2027-08-09', '2027-10-10'], ['2027-10-11', '2027-12-12'], ['2027-12-13', '2028-03-31']])
            ->assertSessionHasErrors(['terms' => 'Term 1 (7 Jun 2027 to 1 Jun 2027) ends before it starts. Its end date must be after 7 Jun 2027.']);
        $this->addTerms([['2027-06-07', ''], ['2027-08-09', '2027-10-10'], ['2027-10-11', '2027-12-12'], ['2027-12-13', '2028-03-31']])
            ->assertSessionHasErrors(['terms.0.end_date' => 'Give every term an end date.']);
        $this->addTerms([['2027-06-07', '2027-08-08']])->assertSessionHasErrors('terms');
        $this->assertSame(0, $this->planned->terms()->count());
    }

    public function test_only_the_admin_adds_terms(): void
    {
        $registrar = $this->makeStaff('registrar', 'Registrar', 'registrar@test.local');
        $dates = [['2027-06-07', '2027-08-08'], ['2027-08-09', '2027-10-10'], ['2027-10-11', '2027-12-12'], ['2027-12-13', '2028-03-31']];
        $this->actingAs($registrar->user)->post(route('admin.academic-year.terms.store', $this->planned), ['terms' => array_map(fn ($d) => ['start_date' => $d[0], 'end_date' => $d[1]], $dates)])
            ->assertForbidden();
        $this->assertSame(0, $this->planned->terms()->count());
    }
}
