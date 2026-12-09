<?php

namespace Tests\Feature;

use App\Models\AdmissionApplication;
use App\Models\AdmissionApplicationDocument;
use App\Models\GradeLevel;
use App\Services\Admissions\AdmissionPeriodService;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\BuildsResults;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * Findings 11 and 12 of the QA report of 4 December 2026: a sign-in form or an online application
 * sent after its session ended showed the bare "Page expired" (419) page. The sign-in form now
 * returns to the sign-in page with the login kept; the application form keeps its session alive
 * while open and, if a 419 still happens, returns to /apply in its language with a clear message.
 * All names are invented.
 */
class StaleSignInAndApplicationFormTest extends TestCase
{
    use BuildsResults, RefreshDatabase, SeedsCoreData;

    protected function setUp(): void
    {
        parent::setUp();
        \App\Models\SystemSetting::set(\App\Support\OnlineRegistration::SETTING, '1'); // PR C2: online registration is off by default

        // Laravel skips the CSRF check in tests; this checks tokens as in a real request.
        $this->app->bind(ValidateCsrfToken::class, fn ($app) => new class($app, $app['encrypter']) extends ValidateCsrfToken
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });

        Storage::fake(AdmissionApplicationDocument::DISK);
        $this->seedRoles();
        $this->seedYearWithTerms();
    }

    private function openPeriod(): void
    {
        $registrar = $this->makeStaff('registrar', 'Registrar', 'registrar@test.local');
        app(AdmissionPeriodService::class)->create([
            'academic_year_id' => $this->year->id,
            'opens_at' => now()->subDay()->toDateTimeString(),
            'closes_at' => now()->addDays(30)->toDateTimeString(),
            'note' => null,
            'grade_level_ids' => GradeLevel::whereIn('code', ['KG1', '5'])->pluck('id')->all(),
            'agreement_texts' => null,
        ], $registrar->user);
    }

    public function test_a_stale_sign_in_form_returns_to_the_sign_in_page_with_the_login_kept(): void
    {
        $this->makeStaff('teacher', 'Teacher', 'invented.teacher@test.local');

        $this->withSession(['_token' => 'new-session-token'])
            ->post('/login', ['_token' => 'token-from-an-old-page', 'email' => '09 400 111 222', 'password' => 'Typed-secret1'])
            ->assertRedirect('/login')
            ->assertSessionHas('status', 'The page had expired. Please sign in again.')
            ->assertSessionHasInput('email', '09 400 111 222')
            ->assertSessionMissing('_old_input.password');

        $page = $this->get('/login')->assertOk()
            ->assertSee('The page had expired. Please sign in again.')
            ->assertSee('value="09 400 111 222"', false);
        $this->assertStringNotContainsString('Typed-secret1', $page->getContent());
        $this->assertGuest();
    }

    public function test_a_valid_sign_in_still_works(): void
    {
        $teacher = $this->makeStaff('teacher', 'Teacher', 'invented.teacher@test.local')->user;

        $this->withSession(['_token' => 'current-token'])
            ->post('/login', ['_token' => 'current-token', 'email' => 'invented.teacher@test.local', 'password' => 'password'])
            ->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($teacher);
    }

    public function test_the_application_form_pings_to_keep_its_session_and_sends_its_language(): void
    {
        $this->openPeriod();

        $this->get('/apply')->assertOk()
            ->assertSee('<input type="hidden" name="lang" value="en">', false)
            ->assertSee(trim(json_encode(route('apply.keep-alive')), '"'), false) // as @js writes it
            ->assertSee('10 * 60 * 1000', false);
        $this->withSession(['public_locale' => 'my'])->get('/apply')
            ->assertSee('<input type="hidden" name="lang" value="my">', false);

        $alive = $this->withSession(['_token' => 'current-token'])->get('/apply/keep-alive')->assertOk();
        $this->assertSame('current-token', $alive->json('token'));
        $alive->assertHeader('Cache-Control', 'max-age=0, no-store, private');
    }

    public function test_a_stale_application_returns_to_the_form_in_its_language_with_a_clear_message(): void
    {
        $this->openPeriod();

        foreach (['en' => __('apply.expired', [], 'en'), 'my' => __('apply.expired', [], 'my')] as $lang => $message) {
            // The old session is gone: a new one, with no language in it.
            $this->flushSession();
            $this->withSession(['_token' => 'new-session-token'])
                ->post('/apply', ['_token' => 'token-from-the-expired-session', 'lang' => $lang, 'student_name' => 'Invented Applicant'])
                ->assertRedirect('/apply')
                ->assertSessionHas('apply_expired', true)
                ->assertSessionHas('public_locale', $lang);

            $this->get('/apply')->assertOk()
                ->assertSee('<html lang="'.$lang.'">', false)
                ->assertSee('data-apply-expired', false)
                ->assertSee($message);
        }
        $this->assertStringContainsString('attach the files again', __('apply.expired', [], 'en'));
        $this->assertSame(0, AdmissionApplication::count());
    }

    public function test_an_unknown_language_falls_back_to_the_sessions_or_english(): void
    {
        $this->openPeriod();

        $this->withSession(['_token' => 'new-session-token'])
            ->post('/apply', ['_token' => 'stale', 'lang' => 'xx'])
            ->assertRedirect('/apply')
            ->assertSessionHas('public_locale', 'en');
    }
}
