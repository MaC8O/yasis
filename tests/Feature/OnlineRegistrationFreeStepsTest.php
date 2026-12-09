<?php

namespace Tests\Feature;

use App\Models\AdmissionApplication;
use App\Models\AdmissionApplicationDocument;
use App\Models\AdmissionPeriod;
use App\Models\GradeLevel;
use App\Models\StaffProfile;
use App\Services\Admissions\AdmissionPeriodService;
use App\Support\Admissions\ApplicationForm;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\BuildsResults;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * The application form's steps open in any order and only the submit is checked: the server still
 * refuses an incomplete application, and a refused one comes back with each error on its own step
 * (the step bar counts them), with everything typed kept except the files and the NRC number, which
 * the notice asks the parent to add again. Invented names only.
 */
class OnlineRegistrationFreeStepsTest extends TestCase
{
    use BuildsResults, RefreshDatabase, SeedsCoreData;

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
            'student_name' => 'Invented Applicant',
            'student_name_my' => 'စမ်းသပ်ကလေး',
            'date_of_birth' => '2016-05-01',
            'nationality' => 'Myanmar',
            'gender' => 'Female',
            'applicant_type' => 'new',
            'last_school' => 'Sample Primary School',
            'nrc_number' => '12/SAMPLE(N)123456',
            'checklist' => ['2.1', '2.7', '2.8'],
            'father' => ['name' => 'Invented Father', 'occupation' => 'Farmer', 'address' => 'No. 9, Sample Lane', 'phone' => '09 400 111 222', 'viber' => '', 'email' => ''],
            'mother' => ['name' => 'Invented Mother', 'occupation' => 'Trader', 'address' => '', 'same_address_as_father' => '1', 'phone' => '09 400 111 333', 'viber' => '', 'email' => ''],
            'other' => ['name' => '', 'relationship' => '', 'phone' => '', 'email' => ''],
            'main_contact' => 'father',
            'agree_student' => collect($texts['student'])->pluck('code')->all(),
            'agree_parent' => '1',
            'student_signature_name' => 'Invented Applicant',
            'parent_signature_name' => 'Invented Father',
            'wording_hash' => md5(json_encode($texts)),
        ], $over);
    }

    private function submit(array $payload)
    {
        return $this->withServerVariables(['REMOTE_ADDR' => '10.1.0.'.$this->ip++])->post('/apply', $payload);
    }

    /** The server errors the page hands its script (what the step bar and the list under Submit count). */
    private function serverErrorsOf($response): array
    {
        return $this->configOf($response)['serverErrors'] ?? [];
    }

    /** What the page hands the form's script (the step to open at, the server errors, ...). */
    private function configOf($response): array
    {
        // x-data="applyForm(JSON.parse('{...}'))": undo the HTML escaping, then the JavaScript string's.
        $html = html_entity_decode($response->getContent(), ENT_QUOTES);
        $this->assertSame(1, preg_match("/applyForm\(JSON\.parse\('(.*?)'\)\)/s", $html, $m), 'The form carries its configuration.');
        $json = preg_replace_callback('/\\\\(?:u([0-9a-fA-F]{4})|(\\\\))/', fn ($x) => $x[1] !== '' ? mb_chr(hexdec($x[1])) : '\\', $m[1]);

        return json_decode($json, true) ?? [];
    }

    public function test_every_field_name_belongs_to_one_step(): void
    {
        $expected = [
            1 => ['student_name', 'student_name_my', 'date_of_birth', 'gender', 'nationality', 'grade_level_id', 'applicant_type', 'last_school', 'last_attended_yas', 'religion', 'denomination', 'baptism_date'],
            2 => ['father.name', 'father.phone', 'mother.name', 'other.relationship', 'main_contact'],
            3 => ['checklist', 'documents.cpr.0', 'documents'],
            4 => ['agree_student', 'agree_parent', 'student_signature_name', 'parent_signature_name', 'nrc_number', 'wording_hash'],
        ];
        foreach ($expected as $step => $keys) {
            foreach ($keys as $key) {
                $this->assertSame($step, ApplicationForm::stepOf($key), "{$key} should be on step {$step}");
            }
        }
    }

    public function test_an_application_missing_things_from_every_step_is_refused_and_each_error_is_on_its_step(): void
    {
        $response = $this->submit($this->payload([
            'student_name' => '',                                          // step 1
            'father' => ['name' => '', 'phone' => ''],                     // step 2 (a phone and a name are needed)
            'mother' => ['name' => '', 'phone' => '', 'same_address_as_father' => '1'],
            'checklist' => ['2.1'],                                        // step 3 (2.8 must be ticked)
            'agree_parent' => null,                                        // step 4
            'student_signature_name' => '',
        ]));

        $response->assertRedirect('/apply')->assertSessionHasErrors(['student_name', 'father.phone', 'checklist', 'agree_parent', 'student_signature_name']);
        $this->assertSame(0, AdmissionApplication::count());

        $steps = collect(session('errors')->keys())->mapWithKeys(fn ($key) => [$key => ApplicationForm::stepOf($key)]);
        $this->assertSame(1, $steps['student_name']);
        $this->assertSame(2, $steps['father.phone']);
        $this->assertSame(3, $steps['checklist']);
        $this->assertSame(4, $steps['agree_parent']);
        $this->assertSame(4, $steps['student_signature_name']);
        $this->assertSame([1, 2, 3, 4], $steps->values()->unique()->sort()->values()->all());
    }

    public function test_the_refused_form_comes_back_with_its_errors_by_step_and_everything_typed(): void
    {
        $this->submit($this->payload(['student_name' => '', 'checklist' => ['2.1'], 'agree_parent' => null, 'father' => ['name' => 'Invented Father', 'phone' => '']]))
            ->assertRedirect('/apply');

        $page = $this->get('/apply')->assertOk();
        $errors = collect($this->serverErrorsOf($page));
        $this->assertEqualsCanonicalizing([1, 2, 3, 4], $errors->pluck('step')->unique()->values()->all());
        $this->assertSame(1, $errors->firstWhere('key', 'student_name')['step']);
        $this->assertSame(3, $errors->firstWhere('key', 'checklist')['step']);
        $this->assertSame(4, $errors->firstWhere('key', 'agree_parent')['step']);
        $this->assertSame(1, $this->configOf($page)['firstStep']);

        // Everything typed is still there, signatures and ticks included.
        $page->assertSee('value="Invented Father"', false)->assertSee('value="Invented Applicant"', false)
            ->assertSee('value="Invented Mother"', false)->assertSee('value="Sample Primary School"', false);
        // The NRC number is never kept, and the notice says to type it again; no files were sent.
        $page->assertDontSee('12/SAMPLE(N)123456', false)->assertSee('data-reattach-nrc', false)->assertDontSee('data-reattach-files', false);
    }

    public function test_the_notice_names_files_and_the_nrc_number_when_both_are_lost(): void
    {
        $response = $this->submit($this->payload([
            'student_name' => '',
            'documents' => ['cpr' => [UploadedFile::fake()->createWithContent('report.pdf', "%PDF-1.4\n1 0 obj << >> endobj\ntrailer << >>\n%%EOF\n")]],
        ]));
        $response->assertSessionHas('reattach', true)->assertSessionHas('reattach_nrc', true);

        $this->get('/apply')->assertSee('data-reattach-files', false)->assertSee('data-reattach-nrc', false)->assertSee('Please type the NRC number again.');

        // No NRC typed, nothing lost for it.
        $this->submit($this->payload(['student_name' => '', 'nrc_number' => '']))->assertSessionMissing('reattach_nrc');
    }

    public function test_the_notice_follows_the_language(): void
    {
        $this->submit($this->payload(['student_name' => '']));
        $this->withSession(['public_locale' => 'my'])->get('/apply')->assertSee('NRC နံပါတ်ကို ပြန်လည်ရိုက်ထည့်ပါ။');
    }

    public function test_a_complete_application_is_still_accepted_as_before(): void
    {
        $this->submit($this->payload())->assertRedirect('/apply/submitted');

        $application = AdmissionApplication::firstOrFail();
        $this->assertSame('Invented Applicant', $application->student_name);
        $this->assertCount(2, $application->contacts);
        $this->assertSame(1, AdmissionApplication::count());
    }

    public function test_fields_that_apply_only_to_some_children_count_only_for_them(): void
    {
        // A returning student needs "last attended YAS", not the last school; a new one the other way round.
        $this->submit($this->payload(['applicant_type' => 'returning', 'last_school' => '', 'last_attended_yas' => '2025']))->assertRedirect('/apply/submitted');
        $this->submit($this->payload(['applicant_type' => 'returning', 'last_school' => 'Sample Primary School', 'last_attended_yas' => '']))
            ->assertSessionHasErrors('last_attended_yas')->assertSessionDoesntHaveErrors('last_school');
        $this->submit($this->payload(['applicant_type' => 'new', 'last_school' => '']))
            ->assertSessionHasErrors('last_school')->assertSessionDoesntHaveErrors('last_attended_yas');
    }

    public function test_the_form_carries_the_markup_the_step_bar_and_submit_need(): void
    {
        $page = $this->get('/apply')->assertOk();
        foreach ([1, 2, 3, 4, 5] as $n) {
            $page->assertSee('data-step-button="'.$n.'"', false);
        }
        // Step buttons are buttons with aria-current; the state is part of their text; Submit is off
        // while something is missing and says why; the list is a live region.
        $page->assertSee(":aria-current=\"step === 3 ? 'step' : null\"", false)
            ->assertSee('data-step-state-text', false)
            ->assertSee(':disabled="sending || ! canSubmit"', false)
            ->assertSee('aria-describedby="submit-why"', false)
            ->assertSee('aria-live="polite"', false)->assertSee('data-missing-live', false);
    }
}
