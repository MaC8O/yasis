<?php

namespace Tests\Feature;

use App\Http\Controllers\Principal\GovernanceController;
use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\ResultFreeze;
use App\Models\Section;
use App\Models\StaffProfile;
use App\Models\Term;
use App\Services\ResultFreezeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuildsResults;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * Finding 2 of the QA report of 4 December 2026: a term that ended without being locked could never
 * be locked, so the year could never be frozen. The Principal can now lock any ended, unlocked term
 * of the active year late, with a reason (audited). Between two terms the "current term" is the one
 * that just ended, not the year's last.
 */
class LateTermLockTest extends TestCase
{
    use BuildsResults, RefreshDatabase, SeedsCoreData;

    private StaffProfile $principal;

    private StaffProfile $registrar;

    private Section $section;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->seedYearWithTerms();
        $this->principal = $this->makeStaff('principal', 'Principal');
        $this->registrar = $this->makeStaff('registrar', 'Registrar');
        $this->section = $this->levelSection('Grade 2-A', '2');
        $pupil = $this->pupil('Invented Pupil', $this->section);
        foreach ($this->terms as $term) {
            $this->setMarks($pupil, $this->section, $term, self::KG_EXAMPLE);
        }
        // Today is in the third term: the first two have ended. The first was locked on time.
        $this->travelTo($this->terms[2]->start_date->copy()->addWeek());
        app(ResultFreezeService::class)->lock($this->terms[0], $this->principal->user);
    }

    private function lockLate(Term $term, array $fields = [])
    {
        return $this->actingAs($this->principal->user)->from('/principal/governance')
            ->post("/principal/governance/terms/{$term->id}/lock-late", array_merge(
                ['reason' => 'Missed before the term ended (invented)', 'acknowledge_empty_categories' => '1'], $fields));
    }

    public function test_the_principal_locks_an_ended_term_late_and_the_promotion_page_lists_only_the_terms_left(): void
    {
        $second = $this->terms[1];
        $this->actingAs($this->registrar->user)->get("/registrar/promotions/{$this->section->id}/create")
            ->assertSee('Not locked yet: Second, Third, Final.');

        $this->actingAs($this->principal->user)->get('/principal/governance')->assertOk()
            ->assertSee('data-late-lock="'.$second->id.'"', false)
            ->assertSee('Lock Second late')
            ->assertDontSee('data-late-lock="'.$this->terms[0]->id.'"', false)  // locked already
            ->assertDontSee('data-late-lock="'.$this->terms[2]->id.'"', false)  // current: its own toggle
            ->assertDontSee('data-late-lock="'.$this->terms[3]->id.'"', false); // not ended

        $this->lockLate($second)->assertSessionHasNoErrors()->assertSessionHas('status')->assertRedirect('/principal/governance');

        $this->assertTrue($second->fresh()->is_locked);
        $this->assertSame(1, ResultFreeze::active()->where('term_id', $second->id)->count());
        $audit = AuditLog::where('action', 'Locked term late')->sole();
        $this->assertSame($second->id, $audit->entity_id);
        $details = is_array($audit->details) ? $audit->details : json_decode($audit->details, true);
        $this->assertSame('Missed before the term ended (invented)', $details['reason']);
        $this->assertSame($second->end_date->toDateString(), $details['ended']);

        $this->actingAs($this->registrar->user)->get("/registrar/promotions/{$this->section->id}/create")
            ->assertSee('Not locked yet: Third, Final.')
            ->assertDontSee('Not locked yet: Second');
    }

    public function test_a_reason_is_required(): void
    {
        $this->lockLate($this->terms[1], ['reason' => '  '])->assertSessionHasErrors('reason');
        $this->assertFalse($this->terms[1]->fresh()->is_locked);
    }

    public function test_empty_gradebook_categories_must_be_acknowledged(): void
    {
        // These fixtures' gradebooks aren't on the school template, so every category counts as empty.
        $this->lockLate($this->terms[1], ['acknowledge_empty_categories' => '0'])->assertSessionHasErrors('acknowledge_empty_categories');
        $this->assertFalse($this->terms[1]->fresh()->is_locked);
    }

    public function test_the_current_term_a_term_not_ended_a_locked_term_and_another_years_term_are_refused(): void
    {
        $other = AcademicYear::create(['year_label' => '2025-2026', 'is_active' => false]);
        $oldTerm = Term::create(['academic_year_id' => $other->id, 'name' => 'Old', 'sequence' => 1,
            'start_date' => today()->subYear(), 'end_date' => today()->subYear()->addWeeks(9)]);

        foreach ([$this->terms[2], $this->terms[3], $this->terms[0], $oldTerm] as $term) {
            $this->lockLate($term)->assertSessionHas('warning');
        }
        $this->assertFalse($this->terms[2]->fresh()->is_locked);
        $this->assertFalse($this->terms[3]->fresh()->is_locked);
        $this->assertFalse($oldTerm->fresh()->is_locked);
        $this->assertSame(0, AuditLog::where('action', 'Locked term late')->count());
    }

    public function test_other_roles_cannot_lock_late(): void
    {
        $this->actingAs($this->registrar->user)->post("/principal/governance/terms/{$this->terms[1]->id}/lock-late", ['reason' => 'x'])
            ->assertForbidden();
        $this->assertFalse($this->terms[1]->fresh()->is_locked);
    }

    public function test_the_current_term_between_two_terms_is_the_one_that_just_ended(): void
    {
        // A holiday between the second and third terms.
        $this->terms[2]->update(['start_date' => $this->terms[1]->end_date->copy()->addWeeks(2)]);

        $this->travelTo($this->terms[1]->end_date->copy()->addWeek());
        $this->assertSame($this->terms[1]->id, GovernanceController::currentTermFor()->id);

        $this->travelTo($this->terms[2]->start_date->copy()->addDay());
        $this->assertSame($this->terms[2]->id, GovernanceController::currentTermFor()->id);

        $this->travelTo($this->terms[3]->end_date->copy()->addMonth());
        $this->assertSame($this->terms[3]->id, GovernanceController::currentTermFor()->id);

        $this->travelTo($this->terms[0]->start_date->copy()->subMonth());
        $this->assertSame($this->terms[3]->id, GovernanceController::currentTermFor()->id); // before the year: unchanged
    }
}
