<?php

namespace Tests\Feature;

use App\Models\AdmissionApplication;
use App\Models\AdmissionPeriod;
use App\Models\AuditLog;
use App\Models\GradeLevel;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\Admissions\AdmissionPeriodService;
use App\Support\OnlineRegistration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuildsResults;
use Tests\Feature\Concerns\MakesPortalAccounts;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * PR C2: the online registration switch. Off by default: the Admissions menus, pages and the
 * Registrar's panel are hidden for every role, the staff admission addresses answer 404, and /apply
 * and /apply/status say online registration is not available. Only the Principal turns it on or
 * off (Setup & Controls), audited; periods and applications are kept. Invented data only.
 */
class OnlineRegistrationSwitchTest extends TestCase
{
    use BuildsResults, MakesPortalAccounts, RefreshDatabase, SeedsCoreData;

    private User $registrar;

    private User $principal;

    private AdmissionPeriod $period;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->seedYearWithTerms();
        $this->registrar = $this->makeStaff('registrar', 'Registrar', 'registrar@test.local')->user;
        $this->principal = $this->makeStaff('principal', 'Principal', 'principal@test.local')->user;
        // An open period, made while the switch is off: the service itself doesn't depend on it.
        $this->period = app(AdmissionPeriodService::class)->create([
            'academic_year_id' => $this->year->id, 'opens_at' => now()->subDay()->format('Y-m-d\TH:i'),
            'closes_at' => now()->addDays(10)->format('Y-m-d\TH:i'), 'note' => null,
            'grade_level_ids' => GradeLevel::whereIn('code', ['3', '5'])->pluck('id')->all(), 'agreement_texts' => null,
        ], $this->registrar);
    }

    private function turn(string $state): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->principal)->from(route('principal.governance.index'))
            ->put(route('principal.governance.online-registration'), ['online_registration' => $state]);
    }

    public function test_it_is_off_by_default(): void
    {
        $this->assertFalse(OnlineRegistration::enabled());
        $this->assertNull(SystemSetting::get(OnlineRegistration::SETTING));
    }

    public function test_the_public_pages_say_not_available_while_off(): void
    {
        $this->get('/apply')->assertOk()->assertSee('Online registration is not available')
            ->assertDontSee('data-apply-form', false);
        $this->get('/apply/status')->assertOk()->assertSee('Online registration is not available')
            ->assertDontSee('data-status-form', false);
        // Sending the form, the receipt, a status lookup and the keep-alive ping do nothing.
        $this->post('/apply', ['admission_period_id' => $this->period->id, 'student_name' => 'Test Child'])
            ->assertNotFound()->assertSee('Online registration is not available');
        $this->post('/apply/status', ['reference' => 'APP-2027-00001'])->assertNotFound();
        $this->get('/apply/submitted')->assertNotFound();
        $this->getJson('/apply/keep-alive')->assertNotFound();
        $this->assertSame(0, AdmissionApplication::count());

        // In Myanmar too.
        $this->withSession([\App\Http\Middleware\SetPublicLocale::KEY => 'my'])->get('/apply')->assertOk()->assertSee('အွန်လိုင်းဖြင့် ကျောင်းအပ်၍ မရနိုင်သေးပါ');
    }

    public function test_the_staff_admission_pages_answer_404_for_every_role_while_off(): void
    {
        $accounts = [
            $this->registrar,
            $this->makeAccount('admin', 'admin@test.local'),
            $this->principal,
            $this->makeAccount('vp_academic', 'vp@test.local'),
            $this->makeAccount('treasurer', 'treasurer@test.local'),
        ];
        foreach ($accounts as $user) {
            $this->actingAs($user)->get(route('admissions.applications.index'))->assertNotFound();
            $this->actingAs($user)->get(route('admissions.periods.index'))->assertNotFound();
        }
        // An action is refused too, and changes nothing.
        $this->actingAs($this->registrar)->post(route('admissions.periods.close', $this->period))->assertNotFound();
        $this->assertTrue($this->period->fresh()->isOpen());
        // Signed out: the same 404, not a sign-in redirect.
        auth()->logout();
        $this->get(route('admissions.periods.index'))->assertNotFound();
    }

    public function test_menus_the_registrar_panel_and_the_sign_in_link_are_hidden_while_off(): void
    {
        $dashboard = $this->actingAs($this->registrar)->get(route('registrar.dashboard'))->assertOk();
        $dashboard->assertDontSee('data-registration-card', false)
            ->assertDontSee(route('admissions.applications.index'), false)
            ->assertDontSee(route('admissions.periods.index'), false);
        $this->actingAs($this->principal)->get(route('principal.governance.index'))->assertOk()
            ->assertDontSee(route('admissions.applications.index'), false);
        $admin = $this->makeAccount('admin', 'admin@test.local');
        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()
            ->assertDontSee('Registration Periods');

        auth()->logout();
        $this->get(route('login'))->assertOk()->assertDontSee('data-apply-link', false);
    }

    public function test_the_principal_turns_it_on_and_off_audited_and_nothing_is_lost(): void
    {
        $this->actingAs($this->principal)->get(route('principal.governance.index'))->assertOk()
            ->assertSee('data-online-registration-card', false)->assertSee('Turn online registration on');

        $this->turn('on')->assertRedirect(route('principal.governance.index'))->assertSessionHas('status');
        $this->assertTrue(OnlineRegistration::enabled());
        $this->assertSame(1, AuditLog::where('action', 'Turned online registration on')->where('user_id', $this->principal->id)->count());

        // Everything is back as before.
        $this->get('/apply')->assertOk()->assertSee('data-apply-form', false);
        $this->get('/apply/status')->assertOk()->assertSee('data-status-form', false);
        $this->actingAs($this->registrar)->get(route('admissions.periods.index'))->assertOk();
        $this->actingAs($this->registrar)->get(route('admissions.applications.index'))->assertOk();
        $this->actingAs($this->registrar)->get(route('registrar.dashboard'))->assertOk()
            ->assertSee('data-registration-card', false)->assertSee(route('admissions.periods.index'), false);
        auth()->logout();
        $this->get(route('login'))->assertSee('data-apply-link', false);

        $this->turn('off')->assertSessionHas('status');
        $this->assertFalse(OnlineRegistration::enabled());
        $log = AuditLog::where('action', 'Turned online registration off')->sole();
        $this->assertSame(['setting' => OnlineRegistration::SETTING, 'from' => 'on', 'to' => 'off'], $log->details);
        // The period is kept, still open, with its dates.
        $this->assertTrue($this->period->fresh()->isOpen());
        $this->assertSame(1, AdmissionPeriod::count());
    }

    public function test_turning_it_to_its_current_state_changes_nothing(): void
    {
        $this->turn('off')->assertSessionHas('status', 'Online registration is already off. Nothing was changed.');
        $this->assertSame(0, AuditLog::where('action', 'like', 'Turned online registration%')->count());
        $this->turn('maybe')->assertSessionHasErrors('online_registration');
    }

    public function test_only_the_principal_may_switch_it(): void
    {
        foreach ([$this->registrar, $this->makeAccount('admin', 'admin@test.local'), $this->makeAccount('vp_academic', 'vp@test.local')] as $user) {
            $this->actingAs($user)->put(route('principal.governance.online-registration'), ['online_registration' => 'on'])->assertForbidden();
        }
        $this->assertFalse(OnlineRegistration::enabled());
    }

    public function test_adding_a_single_student_by_hand_still_works_while_off(): void
    {
        $this->actingAs($this->registrar)->get(route('registrar.students.create'))->assertOk();
        $this->actingAs($this->registrar)->get(route('registrar.students.index'))->assertOk();
    }
}
