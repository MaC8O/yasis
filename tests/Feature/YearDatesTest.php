<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Term;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * Admin review, December 2026: a year without its own start date skipped the checks against its
 * name and the other years, so it saved and was refused later, when its start date was set to
 * Term 1's. Now every create and edit runs the same checks, and a new year saves its start date.
 */
class YearDatesTest extends TestCase
{
    use RefreshDatabase, SeedsCoreData;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->actingAs($this->makeStaff('admin', 'Admin', 'admin@test.local')->user);
        $this->from(route('admin.academic-year.index'));
    }

    private function year(string $label, array $dates, array $own = []): AcademicYear
    {
        $year = AcademicYear::create(['year_label' => $label, 'is_active' => false] + $own);
        foreach ($dates as $i => [$from, $to]) {
            Term::create(['academic_year_id' => $year->id, 'name' => 'Term '.($i + 1), 'sequence' => $i + 1, 'start_date' => $from, 'end_date' => $to]);
        }

        return $year;
    }

    private function save(AcademicYear $year, array $fields = [])
    {
        return $this->put(route('admin.academic-year.update', $year), $fields + ['year_label' => $year->year_label, 'starts_on' => null, 'ends_on' => null,
            'terms' => $year->terms()->orderBy('sequence')->get()->map(fn ($t) => ['id' => $t->id, 'start_date' => $t->start_date->toDateString(), 'end_date' => $t->end_date->toDateString()])->all()]);
    }

    public function test_creating_a_year_saves_its_start_date_and_setting_it_again_is_fine(): void
    {
        $this->post(route('admin.academic-year.store'), ['year_label' => '2027-2028', 'start_date' => '2027-06-01'])->assertSessionHasNoErrors();
        $year = AcademicYear::where('year_label', '2027-2028')->sole();
        $this->assertSame('2027-06-01', $year->starts_on->toDateString());
        $this->assertSame('2027-06-01', $year->terms->min('start_date')->toDateString());
        $this->save($year, ['starts_on' => '2027-06-01'])->assertSessionHasNoErrors();
    }

    public function test_a_clean_year_without_a_start_date_accepts_term_ones_start(): void
    {
        $year = $this->year('2027-2028', [['2027-06-01', '2027-08-02'], ['2027-08-03', '2027-10-04']]);
        $this->save($year)->assertSessionHasNoErrors();
        $this->save($year, ['starts_on' => '2027-06-01'])->assertSessionHasNoErrors();
        $this->assertSame('2027-06-01', $year->fresh()->starts_on->toDateString());
    }

    public function test_a_new_year_that_overlaps_another_is_refused_when_it_is_created(): void
    {
        $this->year('2026-2027', [['2026-06-01', '2027-02-06']]);
        $this->post(route('admin.academic-year.store'), ['year_label' => '2027-2028', 'start_date' => '2027-01-15'])->assertSessionHasErrors('starts_on');
        $this->assertSame(['These dates overlap 2026-2027 (1 Jun 2026 to 6 Feb 2027).'], session('errors')->get('starts_on'));
        $this->assertSame(1, AcademicYear::count());
    }

    public function test_a_year_without_its_own_dates_is_checked_the_same_way(): void
    {
        $this->year('2028-2029', [['2028-01-12', '2028-09-08']]);
        $year = $this->year('2027-2028', [['2027-06-01', '2028-03-08']]);
        $this->save($year)->assertSessionHasErrors('starts_on');
        $this->assertSame(['2027-2028 (1 Jun 2027 to 8 Mar 2028, from its terms) overlaps 2028-2029 (12 Jan 2028 to 8 Sep 2028).'], session('errors')->get('starts_on'));

        $early = $this->year('2031-2032', [['2030-12-30', '2031-08-02']]);
        $this->save($early)->assertSessionHasErrors('starts_on');
        $this->assertSame(['2031-2032 must start in 2031, but Term 1 starts on 30 Dec 2030.'], session('errors')->get('starts_on'));
    }

    public function test_term_and_year_problems_are_listed_together(): void
    {
        $this->year('2028-2029', [['2028-01-12', '2028-09-08']]);
        $year = $this->year('2027-2028', [['2027-06-01', '2027-11-25'], ['2027-08-25', '2027-11-03'], ['2028-01-06', '2028-03-08']]);
        $this->save($year, ['starts_on' => '2027-06-01'])->assertSessionHasErrors(['terms', 'starts_on']);
        $this->assertCount(1, session('errors')->get('terms'));
        $this->assertCount(1, session('errors')->get('starts_on'));
        $this->assertNull($year->fresh()->starts_on);
    }

    public function test_the_page_says_why_a_year_has_its_own_dates(): void
    {
        $this->year('2027-2028', [['2027-06-01', '2027-08-02']]);
        $this->get(route('admin.academic-year.index'))->assertOk()
            ->assertSee('Why a school year has its own dates:')
            ->assertSee('The leave year uses these dates')
            ->assertSee('the year starts with its first term (1 Jun 2027).');
    }
}
