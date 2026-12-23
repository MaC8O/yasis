<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\AuditLog;
use App\Models\ResultFreeze;
use App\Models\Section;
use App\Models\StaffProfile;
use App\Models\Student;
use App\Services\ResultFreezeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuildsResults;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * Defence follow-up, PR A: how a mistake is corrected after a term is locked is shown where locked
 * results are shown; Unlock needs a reason (audited) and is refused once the results are released;
 * an attendance correction in a locked term warns that the report card keeps its frozen figure.
 */
class CorrectAfterLockTest extends TestCase
{
    use BuildsResults, RefreshDatabase, SeedsCoreData;

    private StaffProfile $principal;

    private StaffProfile $registrar;

    private Section $section;

    private Student $pupil;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->seedYearWithTerms();
        $this->principal = $this->makeStaff('principal', 'Principal');
        $this->registrar = $this->makeStaff('registrar', 'Registrar', 'registrar@test.local');
        $this->section = $this->levelSection('Grade 2-A', '2');
        $this->pupil = $this->pupil('Sample Pupil', $this->section);
        $this->setMarks($this->pupil, $this->section, $this->terms[0], array_fill_keys(self::KG_CODES, 75));
        app(ResultFreezeService::class)->lock($this->terms[0], $this->principal->user);
    }

    private function unlock(array $fields)
    {
        return $this->actingAs($this->principal->user)->post("/principal/governance/terms/{$this->terms[0]->id}/unlock", $fields);
    }

    public function test_unlock_needs_a_reason_and_the_reason_is_in_the_audit_log(): void
    {
        $this->unlock(['reason' => '   '])->assertSessionHasErrors(['reason' => 'Say why First is being unlocked.']);
        $this->assertTrue($this->terms[0]->fresh()->is_locked);
        $this->assertSame(0, AuditLog::where('action', 'Unlocked term results')->count());

        $this->unlock(['reason' => 'Maths marks were entered for the wrong class (invented reason).'])->assertSessionHasNoErrors()->assertSessionHas('status');
        $this->assertFalse($this->terms[0]->fresh()->is_locked);
        $this->assertSame('Maths marks were entered for the wrong class (invented reason).', AuditLog::where('action', 'Unlocked term results')->sole()->details['reason']);
    }

    public function test_unlock_is_refused_once_the_results_are_released(): void
    {
        $this->terms[0]->update(['results_released' => true]);

        $this->unlock(['reason' => 'A late correction (invented reason).'])
            ->assertSessionHas('warning', "First's results are released, so it can't be unlocked. A single mark is corrected with a grade change request.");
        $this->assertTrue($this->terms[0]->fresh()->is_locked);
        $this->assertSame(1, ResultFreeze::whereNull('lifted_at')->count());
        $this->assertSame(0, AuditLog::where('action', 'Unlocked term results')->count());

        // The service refuses too, whoever calls it.
        $this->expectException(\App\Exceptions\ActionRefused::class);
        app(ResultFreezeService::class)->unlock($this->terms[0], $this->principal->user, 'x');
    }

    public function test_governance_shows_the_reason_box_before_release_and_no_unlock_after(): void
    {
        $page = $this->actingAs($this->principal->user)->get('/principal/governance')->assertOk();
        $page->assertSee('Why unlock First?', false)->assertSee('name="reason"', false)->assertSee('How to correct results after a lock')
            ->assertSee('Before the results are first released, the Principal can also unlock the term, with a reason.');

        $this->terms[0]->update(['results_released' => true]);
        $page = $this->actingAs($this->principal->user)->get('/principal/governance')->assertOk();
        $page->assertSee('data-unlock-refused', false)->assertDontSee('Why unlock First?', false)
            ->assertDontSee('Before the results are first released, the Principal can also unlock the term', false)
            ->assertSee('the Principal reopens the class', false);
    }

    public function test_results_review_shows_the_note_only_for_a_locked_term(): void
    {
        $url = fn ($term) => "/results-review?section={$this->section->id}&term={$term->id}";
        $this->actingAs($this->registrar->user)->get($url($this->terms[0]))->assertOk()
            ->assertSee('How to correct results after a lock')->assertSee('grade change request');
        $this->actingAs($this->registrar->user)->get($url($this->terms[1]))->assertOk()
            ->assertDontSee('How to correct results after a lock');
    }

    public function test_an_attendance_correction_in_a_locked_term_is_saved_with_a_warning(): void
    {
        $record = AttendanceRecord::create([
            'student_id' => $this->pupil->id, 'section_id' => $this->section->id, 'term_id' => $this->terms[0]->id,
            'attendance_date' => today()->toDateString(), 'status' => 'Absent', 'recorded_by' => $this->registrar->id,
        ]);

        $this->actingAs($this->registrar->user)->get('/registrar/attendance-corrections')->assertOk()
            ->assertSee('First locked: the report card keeps its frozen days absent');

        $this->actingAs($this->registrar->user)->put("/registrar/attendance-corrections/{$record->id}", ['status' => 'Excused'])
            ->assertSessionHasNoErrors()->assertSessionHas('status')
            ->assertSessionHas('warning', "First is locked, so the report card keeps the days absent frozen with the term until the class's results are frozen again.");
        $this->assertSame('Excused', $record->fresh()->status);

        // In an open term: no warning.
        $open = AttendanceRecord::create([
            'student_id' => $this->pupil->id, 'section_id' => $this->section->id, 'term_id' => $this->terms[1]->id,
            'attendance_date' => today()->addWeeks(10)->toDateString(), 'status' => 'Absent', 'recorded_by' => $this->registrar->id,
        ]);
        $this->actingAs($this->registrar->user)->put("/registrar/attendance-corrections/{$open->id}", ['status' => 'Excused'])
            ->assertSessionHasNoErrors()->assertSessionMissing('warning');
    }
}
