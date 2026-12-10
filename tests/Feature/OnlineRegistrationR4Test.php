<?php

namespace Tests\Feature;

use App\Models\AdmissionApplication;
use App\Models\AdmissionApplicationDocument;
use App\Models\AdmissionPeriod;
use App\Models\GradeLevel;
use App\Models\StaffProfile;
use App\Services\Admissions\AdmissionPeriodService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\BuildsResults;
use Tests\Feature\Concerns\MakesPortalAccounts;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * Online registration, R4a (section 11.1, 11.2 and the status-page heading of 11.6): the public
 * pages in English and Myanmar, fields checked only when they apply, the day-month-year date and
 * phone numbers in either form. Invented names and data only.
 */
class OnlineRegistrationR4Test extends TestCase
{
    use BuildsResults, MakesPortalAccounts, RefreshDatabase, SeedsCoreData;

    private StaffProfile $registrar;

    private AdmissionPeriod $period;

    private int $ip = 1;

    protected function setUp(): void
    {
        parent::setUp();
        \App\Models\SystemSetting::set(\App\Support\OnlineRegistration::SETTING, '1'); // PR C2: online registration is off by default
        Storage::fake(AdmissionApplicationDocument::DISK);
        $this->seedRoles();
        $this->seedYearWithTerms();
        $this->registrar = $this->makeStaff('registrar', 'Registrar', 'registrar@test.local');
        $this->period = app(AdmissionPeriodService::class)->create([
            'academic_year_id' => $this->year->id,
            'opens_at' => now()->subDay()->toDateTimeString(),
            'closes_at' => now()->addDays(30)->toDateTimeString(),
            'note' => null,
            'grade_level_ids' => GradeLevel::whereIn('code', ['KG1', '5'])->pluck('id')->all(),
            'agreement_texts' => null,
        ], $this->registrar->user);
    }

    private function payload(array $over = []): array
    {
        $texts = $this->period->fresh()->agreement_texts;

        return array_replace([
            'grade_level_id' => GradeLevel::where('code', '5')->value('id'),
            'student_name' => 'Invented Child',
            'student_name_my' => 'စမ်းသပ်ကလေး',
            'date_of_birth_day' => '1',
            'date_of_birth_month' => '5',
            'date_of_birth_year' => '2016',
            'nationality' => 'Myanmar',
            'gender' => 'Female',
            'applicant_type' => 'new',
            'last_school' => 'Sample Primary School',
            'checklist' => ['2.1', '2.7', '2.8'],
            'father' => ['name' => 'Invented Father', 'phone' => '09 400 222 111'],
            'mother' => ['name' => 'Invented Mother', 'phone' => '09 400 222 333', 'same_address_as_father' => '1'],
            'other' => ['name' => ''],
            'main_contact' => 'father',
            'agree_student' => collect($texts['student'])->pluck('code')->all(),
            'agree_parent' => '1',
            'student_signature_name' => 'Invented Child',
            'parent_signature_name' => 'Invented Father',
            'wording_hash' => md5(json_encode($texts)),
        ], $over);
    }

    private function submit(array $payload)
    {
        return $this->withServerVariables(['REMOTE_ADDR' => '10.4.0.'.$this->ip++])->post('/apply', $payload);
    }

    private function pdf(string $name): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj << >> endobj\ntrailer << >>\n%%EOF\n");
    }

    // ── 11.1 Language ────────────────────────────────────────────────────────────────────────

    public function test_the_language_switch_is_remembered_for_the_visit_and_staff_pages_stay_english(): void
    {
        $this->get('/apply')->assertOk()->assertSee('<html lang="en">', false)->assertSee('Send application');

        $this->get('/apply?lang=my')->assertRedirect('/apply')->assertSessionHas('public_locale', 'my')->assertCookie('public_locale');
        $this->get('/apply')->assertOk()->assertSee('<html lang="my">', false)
            ->assertSee('ကျောင်းလျှောက်လွှာပုံစံ')->assertSee('လျှောက်လွှာ ပေးပို့မည်')->assertDontSee('Send application');
        $this->get('/apply/status')->assertSee('လျှောက်လွှာ အခြေအနေ စစ်ရန်')->assertSee('ဇန်နဝါရီ');
        $this->get('/reset-code')->assertOk()->assertSee('<html lang="my">', false)->assertSee('ပြန်လည်သတ်မှတ်ရန် ကုဒ်');

        // The sign-in page follows the choice too (usability review MY-1); staff pages are never translated.
        $this->get('/login')->assertOk()->assertSee('<html lang="my">', false);
        $this->actingAs($this->registrar->user)->get('/admissions/applications')->assertOk()->assertSee('<html lang="en">', false);
        auth()->logout();

        // Any other value is ignored; English can be chosen back.
        $this->get('/apply?lang=fr')->assertOk()->assertSee('<html lang="my">', false);
        $this->get('/apply?lang=en')->assertRedirect('/apply');
        $this->get('/apply')->assertSee('<html lang="en">', false);
    }

    public function test_step_one_is_told_the_schools_today_so_a_birth_date_not_in_the_past_is_refused_there(): void
    {
        // QA finding 3: the browser check compares with the server's today (Yangon), not the device's clock.
        $today = today()->toDateString();
        $this->get('/apply')->assertOk()
            ->assertSee('data-date-parts="date_of_birth"  data-before="'.$today.'" data-before-message="The date of birth must be in the past."', false)
            ->assertSee('data-date-parts="baptism_date"  role="group"', false); // no such check for baptism
        $this->withSession(['public_locale' => 'my'])->get('/apply')
            ->assertSee('data-before-message="'.e(__('apply.errors.dob_past', [], 'my')).'"', false);
    }

    public function test_the_cookie_brings_the_language_back_on_a_new_visit(): void
    {
        $this->withCookie('public_locale', 'my')->get('/apply/status')->assertSee('<html lang="my">', false);
    }

    public function test_the_english_and_myanmar_files_have_the_same_keys_and_cover_every_key_the_public_pages_use(): void
    {
        foreach (['apply', 'reset_code'] as $file) {
            $en = array_keys(Arr::dot(require lang_path("en/{$file}.php")));
            $my = array_keys(Arr::dot(require lang_path("my/{$file}.php")));
            $this->assertSame([], array_values(array_diff($en, $my)), "lang/my/{$file}.php misses keys");
            $this->assertSame([], array_values(array_diff($my, $en)), "lang/en/{$file}.php misses keys");
        }

        // Every key named in a public page or the code behind it.
        $sources = array_merge(
            File::glob(resource_path('views/apply/*.blade.php')),
            [resource_path('views/auth/reset-code.blade.php'), resource_path('views/components/layouts/public.blade.php'),
                resource_path('views/components/public-language-switch.blade.php'), resource_path('views/components/date-parts.blade.php'),
                app_path('Http/Controllers/Admissions/PublicApplicationController.php'), app_path('Http/Controllers/Auth/ResetCodeController.php'),
                app_path('Services/ResetCodeService.php'), app_path('Services/Admissions/AdmissionPeriodService.php'),
                app_path('Http/Middleware/LimitApplicationSize.php'), app_path('Support/Admissions/PublicDate.php')],
        );
        $keys = [];
        foreach ($sources as $path) {
            preg_match_all("/(?:__|trans_choice)\\(\\s*'((?:apply|reset_code)\\.[a-z0-9_.]+)'/i", File::get($path), $m);
            $keys = array_merge($keys, $m[1]);
        }
        $keys = array_filter(array_unique($keys), fn ($k) => ! str_ends_with($k, '.')); // a key ending in "." is completed at run time
        $this->assertGreaterThan(80, count($keys));
        foreach ($keys as $key) {
            foreach (['en', 'my'] as $locale) {
                $this->assertTrue(trans()->hasForLocale($key, $locale), "{$key} is missing in lang/{$locale}");
            }
        }
        // Keys built at run time: the choices, the checklist and the statuses.
        foreach (['Submitted', 'Under review', 'Granted', 'Withheld', 'Denied'] as $status) {
            foreach (['en', 'my'] as $locale) {
                $this->assertTrue(trans()->hasForLocale("apply.status_page.statuses.{$status}", $locale));
                $this->assertTrue(trans()->hasForLocale("apply.status_page.explain.{$status}", $locale));
            }
        }
        foreach (['en', 'my'] as $locale) {
            $items = __('apply.checklist', [], $locale);
            foreach (array_keys(\App\Support\Admissions\ApplicationForm::CHECKLIST) as $code) {
                $this->assertNotEmpty($items[$code]['label'] ?? null, "checklist {$code} label missing in lang/{$locale}");
                $this->assertNotEmpty($items[$code]['applies'] ?? null);
            }
        }
        app()->setLocale('my');
        $this->assertSame(__('apply.checklist', [], 'my')['2.6']['label'], \App\Support\Admissions\ApplicationForm::itemText('2.6'));
        app()->setLocale('en');

        // Laravel's own messages for every rule the public pages use.
        foreach (['accepted', 'after', 'array', 'before', 'before_or_equal', 'boolean', 'confirmed', 'date', 'email', 'in', 'integer',
            'max.string', 'min.string', 'regex', 'required', 'required_if', 'string', 'password.letters', 'password.mixed', 'password.numbers'] as $rule) {
            $this->assertTrue(trans()->hasForLocale("validation.{$rule}", 'my'), "validation.{$rule} is missing in lang/my");
        }
        $this->assertCount(12, __('apply.months', [], 'my'));
    }

    public function test_server_messages_and_the_receipt_come_in_myanmar(): void
    {
        $this->withSession(['public_locale' => 'my']);
        $this->submit($this->payload(['student_name' => '']))->assertSessionHasErrors(['student_name' => 'ကျောင်းသား၏ အင်္ဂလိပ်အမည် ကို ဖြည့်ရန် လိုအပ်ပါသည်။']);
        $this->get('/apply')->assertSee('လျှောက်လွှာ မပို့ရသေးပါ။');

        $this->submit($this->payload())->assertRedirect('/apply/submitted');
        $this->get('/apply/submitted')->assertOk()->assertSee('ကျေးဇူးတင်ပါသည်')->assertSee('1 မေ 2016')->assertDontSee('Thank you');
        // The receipt clears the browser draft.
        $this->get('/apply/submitted')->assertSee("startsWith('yasis-apply-draft')", false);
    }

    public function test_in_myanmar_the_myanmar_wording_of_the_agreements_comes_first(): void
    {
        $texts = $this->period->agreement_texts;
        $en = $texts['student'][0]['en'];
        $my = $texts['student'][0]['my'];

        $page = $this->get('/apply')->getContent();
        $this->assertLessThan(strpos($page, e($my)), strpos($page, e($en)));

        $page = $this->withSession(['public_locale' => 'my'])->get('/apply')->getContent();
        $this->assertLessThan(strpos($page, e($en)), strpos($page, e($my)));
    }

    // ── 11.2 Conditional fields ──────────────────────────────────────────────────────────────

    public function test_fields_for_the_other_kind_of_applicant_are_neither_required_nor_kept(): void
    {
        // A former student: no last school needed; a last school sent anyway is not kept.
        $this->submit($this->payload(['applicant_type' => 'returning', 'last_school' => 'Ignored School', 'last_attended_yas' => 'March 2024', 'checklist' => ['2.4', '2.5', '2.7', '2.8']]))
            ->assertRedirect('/apply/submitted');
        $a = AdmissionApplication::with('checklist')->sole();
        $this->assertSame([null, 'March 2024'], [$a->last_school, $a->last_attended_yas]);
        // 2.4 and 2.5 are for new students only: not shown, so not recorded as ticked.
        $this->assertSame(['2.7', '2.8'], $a->checklist->where('will_bring', true)->pluck('item_code')->values()->all());

        // A new student: the date in YAS isn't needed and isn't kept; the last school is required.
        $this->submit($this->payload(['last_attended_yas' => 'Kept nowhere', 'student_name' => 'Invented Second']))->assertRedirect('/apply/submitted');
        $this->assertNull(AdmissionApplication::where('student_name', 'Invented Second')->value('last_attended_yas'));
        $this->submit($this->payload(['last_school' => '']))->assertSessionHasErrors(['last_school' => 'Enter the last school attended (1.6a) for a new student.']);
        $this->submit($this->payload(['applicant_type' => 'returning', 'last_attended_yas' => '']))->assertSessionHasErrors('last_attended_yas');
    }

    public function test_denomination_only_for_christians_and_the_baptism_date_only_for_sda(): void
    {
        $this->submit($this->payload(['religion_choice' => 'Buddhist', 'denomination_choice' => 'Seventh-day Adventist', 'baptism_date_day' => '1', 'baptism_date_month' => '1', 'baptism_date_year' => '2020']));
        $a = AdmissionApplication::latest('id')->first();
        $this->assertSame(['Buddhist', null, null], [$a->religion, $a->denomination, $a->baptism_date]);

        $this->submit($this->payload(['religion_choice' => 'Christian', 'denomination_choice' => 'Other', 'denomination_other' => 'Sample Church', 'baptism_date_day' => '1', 'baptism_date_month' => '1', 'baptism_date_year' => '2020']));
        $a = AdmissionApplication::latest('id')->first();
        $this->assertSame(['Christian', 'Sample Church', null], [$a->religion, $a->denomination, $a->baptism_date]);

        // An impossible baptism date is refused only where the date is asked for.
        $this->submit($this->payload(['religion_choice' => 'Christian', 'denomination_choice' => 'Seventh-day Adventist', 'baptism_date_day' => '30', 'baptism_date_month' => '2', 'baptism_date_year' => '2020']))
            ->assertSessionHasErrors('baptism_date');
        $this->submit($this->payload(['religion_choice' => 'Other', 'religion_other' => 'Samplefaith', 'baptism_date_day' => '30', 'baptism_date_month' => '2', 'baptism_date_year' => '2020']))
            ->assertRedirect('/apply/submitted');
        $this->assertSame('Samplefaith', AdmissionApplication::latest('id')->value('religion'));
    }

    public function test_the_birth_certificate_is_only_for_kg_and_its_upload_is_ignored_otherwise(): void
    {
        $this->submit($this->payload(['checklist' => ['2.3', '2.7', '2.8']]) + ['documents' => ['birth_certificate' => [$this->pdf('birth.pdf')], 'medical' => [$this->pdf('medical.pdf')]]])
            ->assertRedirect('/apply/submitted');
        $a = AdmissionApplication::with(['checklist', 'documents'])->sole();
        $this->assertFalse($a->checklist->firstWhere('item_code', '2.3')->will_bring);
        $this->assertSame(['2.7'], $a->documents->pluck('item_code')->all());

        $this->submit($this->payload(['grade_level_id' => GradeLevel::where('code', 'KG1')->value('id'), 'student_name' => 'Invented Small', 'checklist' => ['2.3', '2.7', '2.8']])
            + ['documents' => ['birth_certificate' => [$this->pdf('birth.pdf')]]])->assertRedirect('/apply/submitted');
        $kg = AdmissionApplication::with(['checklist', 'documents'])->where('student_name', 'Invented Small')->sole();
        $this->assertTrue($kg->checklist->firstWhere('item_code', '2.3')->will_bring);
        $this->assertSame(['2.3'], $kg->documents->pluck('item_code')->all());
    }

    public function test_the_form_marks_conditional_fields_and_ticks_the_same_address_by_default(): void
    {
        $page = $this->get('/apply')->assertOk();
        $page->assertSee('data-conditional="new"', false)->assertSee('data-conditional="returning"', false)
            ->assertSee('data-conditional="christian"', false)->assertSee('data-conditional="sda"', false)
            ->assertSee('(only if a parent is SDA)')->assertSee('data-same-address-default="1"', false)
            ->assertSee('name="date_of_birth_day"', false)->assertDontSee('type="date"', false);
    }

    // ── 11.2 Date and phone ──────────────────────────────────────────────────────────────────

    public function test_the_date_of_birth_comes_from_day_month_and_year(): void
    {
        $this->submit($this->payload())->assertRedirect('/apply/submitted');
        $this->assertSame('2016-05-01', AdmissionApplication::sole()->date_of_birth->toDateString());

        $this->submit($this->payload(['date_of_birth_day' => '31', 'date_of_birth_month' => '2']))
            ->assertSessionHasErrors(['date_of_birth' => 'The date of birth is not a real date. Check the day and the month.']);
        $this->submit($this->payload(['date_of_birth_year' => '']))->assertSessionHasErrors('date_of_birth');

        // The status page takes the same three parts.
        $ref = AdmissionApplication::sole()->reference;
        $this->post('/apply/status', ['reference' => $ref, 'date_of_birth_day' => '1', 'date_of_birth_month' => '5', 'date_of_birth_year' => '2016'])
            ->assertOk()->assertSee('data-status-value="Submitted"', false);
    }

    public function test_phone_numbers_are_accepted_in_either_form_and_kept_in_one(): void
    {
        $this->submit($this->payload(['father' => ['name' => 'Invented Father', 'phone' => '+95 9 400 222 111', 'viber' => '(09) 400-222-444']]))->assertRedirect('/apply/submitted');
        $father = AdmissionApplication::sole()->contacts()->where('role', 'father')->sole();
        $this->assertSame(['09400222111', '09400222444'], [$father->phone, $father->viber]);

        $this->submit($this->payload(['student_name' => 'Invented Abroad', 'father' => ['name' => 'Invented Father', 'phone' => '+66 81 234 5678']]))->assertRedirect('/apply/submitted');
        $this->assertSame('+66812345678', AdmissionApplication::where('student_name', 'Invented Abroad')->sole()->contacts()->where('role', 'father')->value('phone'));

        foreach (['12345', '09 abc 111', '9400222111'] as $bad) {
            $this->submit($this->payload(['father' => ['name' => 'Invented Father', 'phone' => $bad]]))->assertSessionHasErrors('father.phone');
        }
    }

    // ── 11.6 The status page's own error heading ─────────────────────────────────────────────

    public function test_the_status_page_says_it_could_not_find_the_application(): void
    {
        $this->post('/apply/status', ['reference' => 'APP-2027-09999', 'date_of_birth' => '2016-05-01'])->assertRedirect();
        $this->get('/apply/status')->assertSee("We couldn't find that application.")
            ->assertSee('No application matches this reference number and date of birth. Check both and try again.')
            ->assertDontSee('The application was not sent');

        $this->withSession(['public_locale' => 'my'])->post('/apply/status', ['reference' => 'APP-2027-09999', 'date_of_birth' => '2016-05-01']);
        $this->get('/apply/status')->assertSee('ထိုလျှောက်လွှာကို ရှာမတွေ့ပါ။');
    }

    public function test_the_reset_code_answer_is_the_same_in_myanmar_for_any_wrong_detail(): void
    {
        $this->withSession(['public_locale' => 'my'])->post('/reset-code', ['login' => '09400999999', 'code' => 'AAAA-BBBB', 'password' => 'Invented-Pass9', 'password_confirmation' => 'Invented-Pass9'])
            ->assertSessionHasErrors(['code' => __('reset_code.wrong', [], 'my')]);
    }
}
