<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\StaffProfile;
use App\Models\Term;
use App\Support\TermDates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * Terms of one school year (defence finding, 17 December 2026): no overlap, in order, each ending
 * after it starts, and within the school year's own dates when they are set. Checked when a year is
 * created and when it or its terms are edited; every clashing term is listed in one refusal;
 * existing data isn't changed.
 */
class TermDatesTest extends TestCase
{
    use RefreshDatabase, SeedsCoreData;

    private StaffProfile $admin;

    private AcademicYear $year;

    /** @var list<Term> */
    private array $terms;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->admin = $this->makeStaff('admin', 'Admin', 'admin@test.local');
        $this->year = AcademicYear::create(['year_label' => '2026-2027', 'is_active' => false, 'starts_on' => '2026-06-01', 'ends_on' => '2027-03-31']);
        $dates = [['2026-06-01', '2026-08-09'], ['2026-08-10', '2026-10-18'], ['2026-10-19', '2026-12-27'], ['2027-01-04', '2027-03-14']];
        foreach ($dates as $i => [$from, $to]) {
            $this->terms[] = Term::create(['academic_year_id' => $this->year->id, 'name' => 'Term '.($i + 1), 'sequence' => $i + 1, 'start_date' => $from, 'end_date' => $to]);
        }
    }

    /** Saves the year with the given term dates (null keeps a term's dates) and year fields. */
    private function save(array $termDates = [], array $year = [])
    {
        $terms = collect($this->terms)->map(fn (Term $t, $i) => ['id' => $t->id,
            'start_date' => $termDates[$i][0] ?? $t->fresh()->start_date->toDateString(), 'end_date' => $termDates[$i][1] ?? $t->fresh()->end_date->toDateString()])->all();

        return $this->actingAs($this->admin->user)->from(route('admin.academic-year.index'))->put(route('admin.academic-year.update', $this->year), $year + [
            'year_label' => '2026-2027', 'starts_on' => $this->year->starts_on?->toDateString(), 'ends_on' => $this->year->ends_on?->toDateString(), 'terms' => $terms,
        ]);
    }

    private function dates(): array
    {
        return collect($this->terms)->map(fn (Term $t) => [$t->fresh()->start_date->toDateString(), $t->fresh()->end_date->toDateString()])->all();
    }

    public function test_a_valid_set_of_terms_saves(): void
    {
        $this->save([1 => ['2026-08-12', '2026-10-16'], 3 => ['2027-01-05', '2027-03-31']])->assertSessionHasNoErrors()->assertSessionHas('status');
        $this->assertSame(['2026-08-12', '2026-10-16'], $this->dates()[1]);
        $this->assertSame(['2027-01-05', '2027-03-31'], $this->dates()[3]);
        // A term may start the day after the one before ends.
        $this->save([1 => ['2026-08-10', '2026-10-18']])->assertSessionHasNoErrors();
    }

    public function test_overlapping_terms_are_refused_naming_every_clash_and_nothing_is_saved(): void
    {
        $before = $this->dates();
        $response = $this->save([0 => ['2026-06-01', '2026-11-30'], 1 => ['2026-07-01', '2026-10-31'], 2 => ['2026-11-02', '2026-12-27']]);

        $response->assertSessionHasErrors('terms');
        $this->assertSame([
            'Term 2 (1 Jul 2026 to 31 Oct 2026) overlaps Term 1 (1 Jun 2026 to 30 Nov 2026). Term 2 must start after 30 Nov 2026.',
            'Term 3 (2 Nov 2026 to 27 Dec 2026) overlaps Term 1 (1 Jun 2026 to 30 Nov 2026). Term 3 must start after 30 Nov 2026.',
        ], session('errors')->get('terms'));
        $this->assertSame($before, $this->dates());
        $this->actingAs($this->admin->user)->get(route('admin.academic-year.index'))
            ->assertSee('Term 3 (2 Nov 2026 to 27 Dec 2026) overlaps Term 1 (1 Jun 2026 to 30 Nov 2026).');
    }

    public function test_terms_out_of_order_are_refused(): void
    {
        $this->save([1 => ['2026-06-01', '2026-06-20'], 0 => ['2026-06-22', '2026-08-09']])->assertSessionHasErrors('terms');
        $this->assertSame(['Term 2 (1 Jun 2026 to 20 Jun 2026) comes before Term 1 (22 Jun 2026 to 9 Aug 2026). Term 2 must start after 9 Aug 2026.'],
            session('errors')->get('terms'));
        $this->assertSame('2026-06-01', $this->terms[0]->fresh()->start_date->toDateString());
    }

    public function test_a_term_ending_before_it_starts_is_refused(): void
    {
        $this->save([2 => ['2026-12-20', '2026-10-19']])->assertSessionHasErrors('terms.2.end_date');
        $this->assertSame(['2026-10-19', '2026-12-27'], $this->dates()[2]);

        // Data already stored that way (the form can't send it) is named by the shared check.
        $this->terms[2]->end_date = $this->terms[2]->start_date->copy()->subDay();
        $this->assertSame(['Term 3 (19 Oct 2026 to 18 Oct 2026) ends before it starts. Its end date must be after 19 Oct 2026.'],
            TermDates::problems($this->year, collect($this->terms))['terms']);
    }

    public function test_a_term_outside_the_school_years_dates_is_refused(): void
    {
        $this->save([0 => ['2026-05-25', '2026-08-09'], 3 => ['2027-01-04', '2027-04-10']])->assertSessionHasErrors(['starts_on', 'ends_on']);
        $errors = session('errors');
        $this->assertSame(["Term 1 (25 May 2026 to 9 Aug 2026) starts before the school year (1 Jun 2026). Move the term, or the school year's start date."], $errors->get('starts_on'));
        $this->assertSame(["Term 4 (4 Jan 2027 to 10 Apr 2027) ends after the school year (31 Mar 2027). Move the term, or the school year's end date."], $errors->get('ends_on'));

        // Editing the school year's own dates: a term left outside is named too.
        $this->save([], ['ends_on' => '2027-02-28'])->assertSessionHasErrors('ends_on');
        $this->assertSame(["Term 4 (4 Jan 2027 to 14 Mar 2027) ends after the school year (28 Feb 2027). Move the term, or the school year's end date."], session('errors')->get('ends_on'));
        $this->assertSame('2027-03-31', $this->year->fresh()->ends_on->toDateString());

        // Without the year's own dates, only the order counts.
        $this->save([3 => ['2027-01-04', '2027-04-10']], ['starts_on' => null, 'ends_on' => null])->assertSessionHasNoErrors();
    }

    public function test_an_existing_bad_year_is_left_as_it_is_and_one_save_shows_everything_to_fix(): void
    {
        // As found on staging: Term 1 runs over Terms 2 and 3. Stored directly; nothing changes it.
        $this->terms[0]->update(['end_date' => '2026-11-30']);
        $this->terms[1]->update(['start_date' => '2026-07-01', 'end_date' => '2026-10-31']);
        $this->assertSame(['2026-06-01', '2026-11-30'], $this->dates()[0]);
        $this->actingAs($this->admin->user)->get(route('admin.academic-year.index'))->assertOk();

        // Renaming alone sends the terms as they are: refused, naming every clash (Term 1 with Terms 2 and 3, Term 3 with Term 2).
        $this->save([], ['year_label' => '2026-2027'])->assertSessionHasErrors('terms');
        $this->assertCount(3, session('errors')->get('terms'));
        $this->assertSame(['2026-06-01', '2026-11-30'], $this->dates()[0]);

        // Fixing Terms 1 and 2 as the messages say clears all of them in one save.
        $this->save([0 => ['2026-06-01', '2026-06-30'], 1 => ['2026-07-01', '2026-10-18']])->assertSessionHasNoErrors();
    }

    public function test_a_new_school_years_four_terms_pass_the_check(): void
    {
        $this->actingAs($this->admin->user)->post(route('admin.academic-year.store'), ['year_label' => '2027-2028', 'start_date' => '2027-06-07'])
            ->assertSessionHasNoErrors();
        $new = AcademicYear::where('year_label', '2027-2028')->sole();
        $this->assertCount(4, $new->terms);
        $this->assertSame([], TermDates::problems($new, $new->terms));
    }

    public function test_the_audit_log_shows_each_changed_date_with_its_old_and_new_value(): void
    {
        $terms = $this->year->terms()->orderBy('sequence')->get();
        $old = $terms[1]->end_date->toDateString();
        $new = $terms[1]->end_date->copy()->subDay()->toDateString();
        $dates = $terms->map(fn (Term $t) => ['id' => $t->id, 'start_date' => $t->start_date->toDateString(), 'end_date' => $t->end_date->toDateString()])->all();
        $dates[1]['end_date'] = $new;
        $this->year->refresh();
        $save = fn (array $rows) => $this->actingAs($this->admin->user)->put(route('admin.academic-year.update', $this->year), [
            'year_label' => $this->year->year_label, 'starts_on' => $this->year->starts_on?->toDateString(),
            'ends_on' => $this->year->ends_on?->toDateString(), 'terms' => $rows,
        ])->assertSessionHasNoErrors();

        $save($dates);
        $log = \App\Models\AuditLog::where('action', 'Edited academic year')->sole();
        $this->assertSame([['label' => $terms[1]->name.' end', 'from' => $old, 'to' => $new]], $log->details['changes']);
        $this->get('/admin/audit-logs')->assertOk()->assertSee($terms[1]->name.' end')->assertSee($old)->assertSee($new);

        // Saved again with nothing changed: the entry lists no change.
        $save($dates);
        $this->assertSame(0, \App\Models\AuditLog::where('action', 'Edited academic year')->latest('id')->first()->changeCount());

        // The year's name and own dates are listed with the terms' dates.
        $dates[3]['end_date'] = '2027-03-15';
        $this->put(route('admin.academic-year.update', $this->year), ['year_label' => $this->year->year_label, 'starts_on' => '2026-05-30', 'ends_on' => null, 'terms' => $dates])->assertSessionHasNoErrors();
        $this->assertSame(['School year start', 'School year end', $terms[3]->name.' end'],
            array_column(\App\Models\AuditLog::where('action', 'Edited academic year')->latest('id')->first()->details['changes'], 'label'));

        // An entry from before this change kept its two dates under another name: they show too.
        $older = new \App\Models\AuditLog(['entity_type' => 'AcademicYear', 'details' => ['dates' => ['starts_on' => ['from' => null, 'to' => '2026-05-18']]]]);
        $this->assertSame([['label' => 'Starts on', 'from' => '—', 'to' => '2026-05-18', 'value' => null]], $older->changeLines());
    }
}
