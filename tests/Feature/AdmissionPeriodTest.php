<?php

namespace Tests\Feature;

use App\Models\AdmissionPeriod;
use App\Models\AuditLog;
use App\Models\GradeLevel;
use App\Support\Admissions\ApplicationForm;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuildsResults;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * Registration periods (online registration R1): created, edited, closed early and archived by the
 * Registrar or the Admin, audited, never overlapping, and the wording carried to the next period.
 */
class AdmissionPeriodTest extends TestCase
{
    use BuildsResults, RefreshDatabase, SeedsCoreData;

    protected function setUp(): void
    {
        parent::setUp();
        \App\Models\SystemSetting::set(\App\Support\OnlineRegistration::SETTING, '1'); // PR C2: online registration is off by default
        $this->seedRoles();
        $this->seedYearWithTerms();
    }

    private function form(array $over = []): array
    {
        $texts = ApplicationForm::defaultAgreementTexts();

        return array_replace([
            'academic_year_id' => $this->year->id,
            'opens_at' => now()->subDay()->format('Y-m-d\TH:i'),
            'closes_at' => now()->addDays(20)->format('Y-m-d\TH:i'),
            'note' => 'Bring the originals.',
            'grade_level_ids' => GradeLevel::whereIn('code', ['KG1', '1'])->pluck('id')->all(),
            'agreement_texts' => $texts,
        ], $over);
    }

    public function test_the_registrar_creates_edits_closes_and_archives_a_period(): void
    {
        $registrar = $this->makeStaff('registrar', 'Registrar', 'registrar@test.local')->user;

        $this->actingAs($registrar)->get('/admissions/periods/create')->assertOk()->assertSee('A new period starts with the wording of the latest period.');
        $this->actingAs($registrar)->post('/admissions/periods', $this->form())->assertRedirect('/admissions/periods');
        $period = AdmissionPeriod::sole();
        $this->assertSame([AdmissionPeriod::OPEN, ['KG1', '1']], [$period->status(), $period->gradeLevels->pluck('code')->all()]);
        $this->assertSame('registrar', AuditLog::where('action', 'Created registration period')->sole()->role);
        $this->actingAs($registrar)->get('/admissions/periods')->assertSee('Open')->assertSee('Kindergarten 1, Grade 1');

        // Myanmar wording added to statement 3.2, on the period's Agreement wording page (R4c).
        $texts = $period->agreement_texts;
        $texts['student'][1]['my'] = 'မြန်မာစာသား';
        $this->actingAs($registrar)->put("/admissions/periods/{$period->id}/wording", ['student' => $texts['student'], 'parent' => $texts['parent']])->assertSessionHas('status');
        $this->assertSame('မြန်မာစာသား', $period->fresh()->agreement_texts['student'][1]['my']);
        $this->get('/apply')->assertSee('မြန်မာစာသား');
        // The period form no longer carries the wording: saving it keeps the wording.
        $this->actingAs($registrar)->put("/admissions/periods/{$period->id}", $this->form(['note' => 'Bring the originals and a photo.']))->assertRedirect('/admissions/periods');
        $this->assertSame('မြန်မာစာသား', $period->fresh()->agreement_texts['student'][1]['my']);
        $this->actingAs($registrar)->put("/admissions/periods/{$period->id}", $this->form(['note' => 'Bring the originals and a photo.']))->assertSessionHas('warning', 'Nothing was changed.');

        $this->actingAs($registrar)->post("/admissions/periods/{$period->id}/archive")->assertSessionHas('warning', 'Close the period before archiving it.');
        $this->actingAs($registrar)->post("/admissions/periods/{$period->id}/close")->assertSessionHas('status');
        $this->assertSame(AdmissionPeriod::CLOSED, $period->fresh()->status());
        $this->get('/apply')->assertSee('Registration for 2026-2027 is closed.');
        $this->actingAs($registrar)->post("/admissions/periods/{$period->id}/archive")->assertSessionHas('status');
        $this->assertSame(AdmissionPeriod::ARCHIVED, $period->fresh()->status());
        $this->actingAs($registrar)->get("/admissions/periods/{$period->id}/edit")->assertNotFound();

        $this->assertSame(['Created registration period', 'Changed agreement wording', 'Changed registration period', 'Closed registration period early', 'Archived registration period'],
            AuditLog::where('entity_type', 'AdmissionPeriod')->orderBy('id')->pluck('action')->all());

        // The next period starts from the latest wording.
        $this->actingAs($registrar)->post('/admissions/periods', $this->form(['agreement_texts' => null]))->assertRedirect('/admissions/periods');
        $this->assertSame('မြန်မာစာသား', AdmissionPeriod::latest('id')->first()->agreement_texts['student'][1]['my']);
    }

    public function test_periods_may_not_overlap_and_need_a_grade_and_valid_dates(): void
    {
        $admin = $this->makeStaff('admin', 'Admin', 'admin@test.local')->user;
        $this->actingAs($admin)->post('/admissions/periods', $this->form())->assertRedirect('/admissions/periods');
        $this->assertSame('admin', AuditLog::where('action', 'Created registration period')->sole()->role);

        $this->actingAs($admin)->post('/admissions/periods', $this->form(['opens_at' => now()->addDays(19)->format('Y-m-d\TH:i'), 'closes_at' => now()->addDays(40)->format('Y-m-d\TH:i')]))
            ->assertSessionHas('warning', fn ($m) => str_contains($m, 'Only one period can be open at a time.'));
        $this->actingAs($admin)->post('/admissions/periods', $this->form(['opens_at' => now()->addDays(30)->format('Y-m-d\TH:i'), 'closes_at' => now()->addDays(29)->format('Y-m-d\TH:i')]))
            ->assertSessionHas('warning', 'The closing date and time must be after the opening.');
        $this->actingAs($admin)->post('/admissions/periods', $this->form(['grade_level_ids' => []]))->assertSessionHasErrors('grade_level_ids');
        $this->assertSame(1, AdmissionPeriod::count());

        // After the first one, a later period is fine.
        $this->actingAs($admin)->post('/admissions/periods', $this->form(['opens_at' => now()->addDays(25)->format('Y-m-d\TH:i'), 'closes_at' => now()->addDays(40)->format('Y-m-d\TH:i')]))
            ->assertRedirect('/admissions/periods');
        $this->assertSame([AdmissionPeriod::OPEN, AdmissionPeriod::PLANNED], AdmissionPeriod::orderBy('opens_at')->get()->map->status()->all());
    }

    public function test_only_the_registrar_and_the_admin_manage_periods(): void
    {
        foreach ([['principal', 'Principal'], ['vp_academic', 'VP_Academic'], ['teacher', 'Teacher']] as [$role, $type]) {
            $user = $this->makeStaff($role, $type, "{$role}@test.local")->user;
            $this->actingAs($user)->get('/admissions/periods')->assertForbidden();
            $this->actingAs($user)->post('/admissions/periods', $this->form())->assertForbidden();
        }
        $this->assertSame(0, AdmissionPeriod::count());
    }
}
