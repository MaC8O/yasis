<?php

namespace Tests\Feature;

use App\Http\Middleware\SetPublicLocale;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * Advisor review, 4 December 2026, point 5: the school's own 403, 404, 419 and 500 pages, with a
 * plain message and a link to the user's dashboard (the home page when signed out); on the public
 * pages in the visitor's English or Myanmar.
 */
class ErrorPagesTest extends TestCase
{
    use RefreshDatabase, SeedsCoreData;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        config(['app.debug' => false]);
        Route::middleware(['web', SetPublicLocale::class])->get('/apply/qa-expired', fn () => abort(419));
        Route::middleware('web')->get('/qa-broken', fn () => throw new \RuntimeException('broken'));
    }

    public function test_signed_out_an_unknown_address_shows_the_404_page_with_the_home_link(): void
    {
        $this->get('/no-such-page')->assertNotFound()
            ->assertSee('data-error-page="404"', false)->assertSee('Page not found')
            ->assertSee('Go to the home page')->assertSee('href="'.url('/').'"', false);
    }

    public function test_signed_in_the_error_pages_are_in_the_app_with_the_dashboard_link(): void
    {
        $teacher = $this->makeStaff('teacher', 'Teacher', 'teacher@test.local')->user;

        $this->actingAs($teacher)->get('/no-such-page')->assertNotFound()
            ->assertSee('Page not found')->assertSee('Teacher Portal')
            ->assertSee('Back to your dashboard')->assertSee('href="'.route('teacher.dashboard').'"', false);

        $this->actingAs($teacher)->get('/admin/dashboard')->assertForbidden()
            ->assertSee('data-error-page="403"', false)->assertSee('You can’t open this page', false)
            ->assertSee('href="'.route('teacher.dashboard').'"', false);
    }

    public function test_public_pages_follow_the_visitors_language(): void
    {
        // PR C2: the link to online registration only while it is on; off (the default), the home page.
        $this->get('/apply/qa-expired')->assertStatus(419)->assertSee('This page has expired')->assertSee('Go to the home page')->assertDontSee('Go to online registration');
        \App\Models\SystemSetting::set(\App\Support\OnlineRegistration::SETTING, '1');
        $this->get('/apply/qa-expired')->assertStatus(419)->assertSee('This page has expired')->assertSee('Go to online registration');

        $this->withSession([SetPublicLocale::KEY => 'my'])->get('/apply/qa-expired')->assertStatus(419)
            ->assertSee('ဤစာမျက်နှာ သက်တမ်းကုန်သွားပါပြီ')->assertSee('lang="my"', false)->assertSee('data-language-switch', false);
        $this->withSession([SetPublicLocale::KEY => 'my'])->get('/apply/no-such-page')->assertNotFound()->assertSee('စာမျက်နှာ ရှာမတွေ့ပါ');

        // A staff address stays in English, whatever was chosen on the public pages.
        $this->withSession([SetPublicLocale::KEY => 'my'])->get('/no-such-page')->assertNotFound()->assertSee('Page not found');
    }

    public function test_an_address_that_does_not_exist_is_the_styled_404_with_any_method(): void
    {
        foreach (['post', 'put', 'patch', 'delete'] as $method) {
            $this->{$method}('/no-such-page')->assertNotFound()->assertSee('data-error-page="404"', false);
        }
        $teacher = $this->makeStaff('teacher', 'Teacher', 'teacher@test.local')->user;
        $this->actingAs($teacher)->delete('/no-such-page/1')->assertNotFound()
            ->assertSee('Back to your dashboard')->assertSee('href="'.route('teacher.dashboard').'"', false);
    }

    public function test_an_address_that_exists_with_the_wrong_method_is_still_405(): void
    {
        // /login answers GET and POST only.
        $response = $this->put('/login')->assertStatus(405);
        $this->assertContains('GET', array_map('trim', explode(',', $response->headers->get('Allow'))));
        $this->delete('/login')->assertStatus(405);
        // A public address: /apply/status answers GET and POST, not DELETE. (A route with a parameter,
        // DELETE /behavior/reports/{id}, is covered by BehaviorReportWorkflowTest.)
        $this->delete('/apply/status')->assertStatus(405);
    }

    public function test_the_500_page_is_plain_and_reads_nothing_from_the_database(): void
    {
        DB::enableQueryLog();
        $response = $this->get('/qa-broken');
        $response->assertStatus(500)->assertSee('data-error-page="500"', false)->assertSee('Something went wrong')->assertDontSee('broken');
        $this->assertSame([], DB::getQueryLog());
    }
}
