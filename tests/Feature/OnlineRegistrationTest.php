<?php

namespace Tests\Feature;

use App\Models\AdmissionApplication;
use App\Models\AdmissionApplicationDocument;
use App\Models\AdmissionPeriod;
use App\Models\AuditLog;
use App\Models\GradeLevel;
use App\Models\StaffProfile;
use App\Notifications\ApplicationReceivedNotice;
use App\Services\Admissions\AdmissionPeriodService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\BuildsResults;
use Tests\Feature\Concerns\MakesPortalAccounts;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * Online registration, R1: the public form, its receipt, the status page, documents and the
 * Registrar's list. Invented names and data only.
 */
class OnlineRegistrationTest extends TestCase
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
        $this->period = $this->makePeriod(now()->subDay(), now()->addDays(30), ['KG1', '5']);
    }

    private function makePeriod($opens, $closes, array $grades): AdmissionPeriod
    {
        return app(AdmissionPeriodService::class)->create([
            'academic_year_id' => $this->year->id,
            'opens_at' => $opens->toDateTimeString(),
            'closes_at' => $closes->toDateTimeString(),
            'note' => null,
            'grade_level_ids' => GradeLevel::whereIn('code', $grades)->pluck('id')->all(),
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
            'ethnicity' => 'Sampletribe',
            'gender' => 'Female',
            'applicant_type' => 'new',
            'last_school' => 'Sample Primary School',
            'blood_type' => 'O',
            'religion_choice' => 'Other',
            'religion_other' => 'Samplefaith',
            'nrc_number' => '12/SAMPLE(N)123456',
            'checklist' => ['2.1', '2.7', '2.8'],
            'father' => ['name' => 'Invented Father', 'occupation' => 'Farmer', 'address' => 'No. 9, Sample Lane', 'phone' => '09 400 111 222', 'viber' => '', 'email' => 'invented.father@example.com'],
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

    /** Each submit from its own address, so the per-IP limit doesn't get in the way. */
    private function submit(array $payload, ?string $ip = null)
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip ?? '10.0.0.'.$this->ip++])->post('/apply', $payload);
    }

    private function pdf(string $name = 'report.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj << >> endobj\ntrailer << >>\n%%EOF\n");
    }

    public function test_the_form_opens_and_closes_by_its_dates(): void
    {
        $this->get('/apply')->assertOk()->assertSee('Application Form')->assertSee('Grade 5')->assertSee('Kindergarten 1')->assertDontSee('Grade 6');

        $this->travelTo($this->period->closes_at->copy()->addMinute());
        $this->get('/apply')->assertOk()->assertSee('Registration for 2026-2027 is closed.')->assertDontSee('data-apply-form', false);

        $later = $this->makePeriod(now()->addDays(10), now()->addDays(20), ['5']);
        $this->get('/apply')->assertSee('Registration for 2026-2027 opens on '.$later->opens_at->format('j F Y'));

        AdmissionPeriod::query()->update(['archived_at' => now()]);
        $this->get('/apply')->assertSee('Registration is closed. Please contact the school.');
    }

    public function test_a_full_submission_stores_every_part_and_gives_a_reference(): void
    {
        $response = $this->submit($this->payload([
            'religion_choice' => 'Christian', 'denomination_choice' => 'Seventh-day Adventist',
            'baptism_date_day' => '6', 'baptism_date_month' => '1', 'baptism_date_year' => '2024',
        ]) + ['documents' => [
            'cpr' => [$this->pdf('cpr.pdf')],
            'photos' => [UploadedFile::fake()->image('photo.jpg', 600, 800), UploadedFile::fake()->image('photo2.png', 300, 400)],
            'church' => [$this->pdf('pastor letter.pdf')],
        ]]);
        $response->assertRedirect('/apply/submitted');

        $a = AdmissionApplication::with(['contacts', 'checklist', 'documents', 'events'])->sole();
        $this->assertSame('APP-2027-00001', $a->reference);
        $this->assertSame([AdmissionApplication::SUBMITTED, 'Invented Applicant', 'စမ်းသပ်ကလေး', '2016-05-01', 'new'], [$a->status, $a->student_name, $a->student_name_my, $a->date_of_birth->toDateString(), $a->applicant_type]);
        $this->assertSame(['Sampletribe', 'O', 'Christian', 'Seventh-day Adventist', '2024-01-06', '12/SAMPLE(N)123456'], [$a->ethnicity, $a->blood_type, $a->religion, $a->denomination, $a->baptism_date->toDateString(), $a->nrc_number]);
        $this->assertNotSame('12/SAMPLE(N)123456', DB::table('admission_applications')->value('nrc_number')); // encrypted at rest
        $this->assertSame(['father', 'mother'], $a->contacts->pluck('role')->all());
        $this->assertSame([true, false], $a->contacts->pluck('is_main')->all());
        $this->assertSame(['No. 9, Sample Lane', true], [$a->contacts[1]->address, $a->contacts[1]->same_address_as_father]);
        $this->assertSame(['2.1', '2.7', '2.8'], $a->checklist->where('will_bring', true)->pluck('item_code')->values()->all());
        $this->assertSame(8, $a->checklist->count());
        $this->assertSame(['2.1', '2.5', '2.5', '2.6'], $a->documents->pluck('item_code')->all());
        $this->assertSame(['application/pdf', 'image/jpeg', 'image/png', 'application/pdf'], $a->documents->pluck('mime')->all());
        foreach ($a->documents as $d) {
            Storage::disk(AdmissionApplicationDocument::DISK)->assertExists($d->stored_path);
            $this->assertStringStartsWith($a->id.'/', $d->stored_path);
            $this->assertStringNotContainsString('cpr', $d->stored_path);
        }
        $this->assertSame(['Invented Applicant', 'Invented Father'], [$a->student_signature_name, $a->parent_signature_name]);
        $this->assertSame($this->period->fresh()->agreement_texts, $a->agreement_texts);
        $this->assertSame(64, strlen($a->ip_hash));
        $this->assertSame([null, 'Submitted', null], [$a->events->sole()->from_status, $a->events->sole()->to_status, $a->events->sole()->actor_user_id]);

        $this->get('/apply/submitted')->assertOk()->assertSee('APP-2027-00001')->assertSee('Invented Applicant')->assertDontSee('12/SAMPLE');

        // A second application in the same school year takes the next number.
        $this->submit($this->payload(['student_name' => 'Second Invented']))->assertRedirect('/apply/submitted');
        $this->assertSame('APP-2027-00002', AdmissionApplication::latest('id')->value('reference'));
    }

    public function test_refused_outside_a_period_and_for_a_grade_not_open(): void
    {
        $this->submit($this->payload(['grade_level_id' => GradeLevel::where('code', '6')->value('id')]))->assertSessionHasErrors('grade_level_id');

        $this->travelTo($this->period->closes_at->copy()->addMinute());
        $this->submit($this->payload())->assertRedirect('/apply')->assertSessionHas('warning', 'Registration for 2026-2027 is closed.');
        $this->assertSame(0, AdmissionApplication::count());
    }

    public function test_agreements_signatures_and_a_phone_are_required(): void
    {
        $payload = $this->payload();
        array_pop($payload['agree_student']);
        $this->submit($payload)->assertSessionHasErrors(['agree_student' => 'Tick every statement in Part III (3.10 not ticked).']);
        $this->submit($this->payload(['agree_parent' => null]))->assertSessionHasErrors('agree_parent');
        $this->submit($this->payload(['parent_signature_name' => '']))->assertSessionHasErrors('parent_signature_name');
        $this->submit($this->payload(['checklist' => ['2.1']]))->assertSessionHasErrors('checklist');

        $noPhones = $this->payload(['father' => ['name' => 'Invented Father', 'phone' => ''], 'mother' => ['name' => 'Invented Mother', 'phone' => '']]);
        $this->submit($noPhones)->assertSessionHasErrors('father.phone');

        // New students need the last school; former students say when they were at YAS.
        $this->submit($this->payload(['last_school' => '']))->assertSessionHasErrors('last_school');
        $this->submit($this->payload(['applicant_type' => 'returning', 'last_school' => '', 'last_attended_yas' => '']))->assertSessionHasErrors('last_attended_yas');

        // Changed wording since the page was opened.
        $this->submit($this->payload(['wording_hash' => 'old']))->assertSessionHasErrors('wording_hash');
        $this->assertSame(0, AdmissionApplication::count());

        // The other guardian alone is enough, with a relationship.
        $this->submit($this->payload([
            'father' => ['name' => ''], 'mother' => ['name' => ''], 'main_contact' => 'other',
            'other' => ['name' => 'Invented Aunt', 'relationship' => 'Aunt', 'phone' => '09 400 999 000', 'email' => ''],
        ]))->assertRedirect('/apply/submitted');
        $this->assertSame(['other', 'Aunt'], [AdmissionApplication::sole()->contacts->sole()->role, AdmissionApplication::sole()->contacts->sole()->relationship]);
    }

    public function test_uploads_are_refused_by_content_size_and_count_and_nothing_is_kept(): void
    {
        $fakePdf = UploadedFile::fake()->createWithContent('cpr.pdf', 'just text pretending to be a PDF');
        $this->submit($this->payload() + ['documents' => ['cpr' => [$fakePdf]]])
            ->assertSessionHasErrors(['documents' => 'Item 2.1: cpr.pdf is not a JPG, PNG or PDF file.'])
            ->assertSessionHas('reattach', true);

        $renamed = UploadedFile::fake()->createWithContent('photo.png', "%PDF-1.4\n%%EOF\n");
        $this->submit($this->payload() + ['documents' => ['photos' => [$renamed]]])->assertSessionHasErrors('documents');

        $big = UploadedFile::fake()->createWithContent('big.pdf', "%PDF-1.4\n".str_repeat('x', 5 * 1024 * 1024));
        $this->submit($this->payload() + ['documents' => ['medical' => [$big]]])
            ->assertSessionHasErrors(['documents' => 'Item 2.7: big.pdf is larger than 5 MB. Take the photo again at a lower size, or scan the document at a lower resolution.']);

        $eleven = collect(range(1, 11))->map(fn ($i) => $this->pdf("page{$i}.pdf"))->all();
        $this->submit($this->payload() + ['documents' => ['cpr' => $eleven]])
            ->assertSessionHasErrors(['documents' => 'Attach at most 10 files in all. You attached 11.']);

        $this->assertSame(0, AdmissionApplication::count());
        $this->assertSame([], Storage::disk(AdmissionApplicationDocument::DISK)->allFiles());

        // A refusal without files doesn't ask for them again; the NRC is never kept in the session.
        $this->submit($this->payload(['student_name' => '']))->assertSessionMissing('reattach');
        $this->assertNull(session()->getOldInput('nrc_number'));
        $this->get('/apply')->assertDontSee('12/SAMPLE');
    }

    public function test_the_honeypot_quietly_stores_nothing_and_the_submit_is_rate_limited(): void
    {
        $this->submit($this->payload(['website' => 'http://spam.example']))->assertRedirect('/apply/submitted');
        $this->assertSame(0, AdmissionApplication::count());

        foreach (range(1, 5) as $i) {
            $this->submit($this->payload(['student_name' => '']), '10.9.9.9')->assertRedirect('/apply');
        }
        $this->submit($this->payload(), '10.9.9.9')->assertStatus(429);
        $this->assertSame(0, AdmissionApplication::count());
    }

    public function test_the_status_page_shows_only_the_status_and_is_rate_limited(): void
    {
        $this->submit($this->payload())->assertRedirect('/apply/submitted');
        $a = AdmissionApplication::sole();
        $a->update(['status' => AdmissionApplication::UNDER_REVIEW, 'status_changed_at' => now()->subDay()]);

        $this->post('/apply/status', ['reference' => 'app-2027-00001', 'date_of_birth' => '2016-05-01'])->assertOk()
            ->assertSee('Under review')->assertSee('Since '.now()->subDay()->format('j F Y'))
            ->assertDontSee('Invented Applicant')->assertDontSee('Invented Father')->assertDontSee('Grade 5');

        $wrong = 'No application matches this reference number and date of birth. Check both and try again.';
        $this->post('/apply/status', ['reference' => 'APP-2027-00001', 'date_of_birth' => '2016-05-02'])->assertSessionHasErrors(['reference' => $wrong]);
        $this->post('/apply/status', ['reference' => 'APP-2027-09999', 'date_of_birth' => '2016-05-01'])->assertSessionHasErrors(['reference' => $wrong]);

        // Five wrong tries lock that reference for a while, even with the right date.
        foreach (range(1, 4) as $i) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.1.1.{$i}"])->post('/apply/status', ['reference' => 'APP-2027-00001', 'date_of_birth' => '2010-01-01']);
        }
        $this->withServerVariables(['REMOTE_ADDR' => '10.1.2.1'])->post('/apply/status', ['reference' => 'APP-2027-00001', 'date_of_birth' => '2016-05-01'])
            ->assertSessionHasErrors('reference');

        // And per address: ten lookups a minute.
        foreach (range(1, 10) as $i) {
            $this->withServerVariables(['REMOTE_ADDR' => '10.3.3.3'])->post('/apply/status', ['reference' => "APP-2027-1{$i}", 'date_of_birth' => '2016-05-01']);
        }
        $this->withServerVariables(['REMOTE_ADDR' => '10.3.3.3'])->post('/apply/status', ['reference' => 'APP-2027-00001', 'date_of_birth' => '2016-05-01'])->assertStatus(429);
    }

    public function test_documents_download_only_for_staff_and_item_2_6_only_for_the_registrar_and_principal(): void
    {
        $this->submit($this->payload() + ['documents' => ['cpr' => [$this->pdf('cpr.pdf')], 'church' => [$this->pdf('church.pdf')]]]);
        $a = AdmissionApplication::sole();
        [$cpr, $church] = $a->documents->all();

        $this->actingAs($this->registrar->user)->get("/admissions/applications/{$a->id}/documents/{$church->id}")
            ->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('Content-Type', 'application/pdf');
        $this->assertSame(['registrar', '2.6'], [AuditLog::where('action', 'Downloaded application document')->sole()->role, AuditLog::where('action', 'Downloaded application document')->sole()->details['item']]);

        $vp = $this->makeStaff('vp_academic', 'VP_Academic', 'vp@test.local');
        $this->actingAs($vp->user)->get("/admissions/applications/{$a->id}/documents/{$cpr->id}")->assertOk();
        $this->actingAs($vp->user)->get("/admissions/applications/{$a->id}/documents/{$church->id}")->assertForbidden();

        $principal = $this->makeStaff('principal', 'Principal', 'principal@test.local');
        $this->actingAs($principal->user)->get("/admissions/applications/{$a->id}/documents/{$church->id}")->assertOk();

        foreach ([$this->makeStaff('teacher', 'Teacher', 'teacher@test.local')->user, $this->makeGuardian()->user, $this->makeStaff('admin', 'Admin', 'admin@test.local')->user] as $user) {
            $this->actingAs($user)->get("/admissions/applications/{$a->id}/documents/{$cpr->id}")->assertForbidden();
            $this->actingAs($user)->get('/admissions/applications')->assertForbidden();
        }
        auth()->logout();
        $this->get("/admissions/applications/{$a->id}/documents/{$cpr->id}")->assertRedirect('/login');
    }

    public function test_sensitive_fields_are_hidden_from_the_vp_and_left_out_of_the_csv(): void
    {
        $this->submit($this->payload());
        $this->submit($this->payload(['student_name' => 'invented  applicant']));
        $a = AdmissionApplication::orderBy('id')->first();

        $this->actingAs($this->registrar->user)->get("/admissions/applications/{$a->id}")->assertOk()
            ->assertSee('Samplefaith')->assertSee('Sampletribe')->assertSee('12/SAMPLE(N)123456')->assertSee('Possible duplicate');
        $this->actingAs($this->registrar->user)->get('/admissions/applications')->assertOk()
            ->assertSee('APP-2027-00001')->assertSee('APP-2027-00002')->assertSee('Possible duplicate')->assertSee('Grade 5');

        $vp = $this->makeStaff('vp_academic', 'VP_Academic', 'vp@test.local');
        $this->actingAs($vp->user)->get("/admissions/applications/{$a->id}")->assertOk()
            ->assertSee('Invented Applicant')->assertDontSee('Samplefaith')->assertDontSee('Sampletribe')->assertDontSee('Sampledenomination')->assertDontSee('12/SAMPLE');
        $this->actingAs($vp->user)->get('/admissions/applications')->assertOk()->assertDontSee('Registration periods');

        $csv = $this->actingAs($this->registrar->user)->get("/admissions/applications/export/{$this->period->id}")->assertOk()->streamedContent();
        $this->assertStringContainsString('APP-2027-00001', $csv);
        $this->assertStringContainsString('Invented Father', $csv);
        foreach (['Samplefaith', 'Sampletribe', 'Sampledenomination', '12/SAMPLE', '2024-01-06', 'Religion', 'Blood'] as $hidden) {
            $this->assertStringNotContainsString($hidden, $csv);
        }
        $this->assertSame(1, AuditLog::where('action', 'Exported applications')->count());
    }

    public function test_nothing_from_an_application_is_logged_when_mail_is_the_log_mailer(): void
    {
        config(['mail.default' => 'log']);
        $logged = [];
        Event::listen(MessageLogged::class, function (MessageLogged $e) use (&$logged) {
            $logged[] = $e->message.' '.json_encode($e->context);
        });

        $this->submit($this->payload(['student_name' => '']))->assertSessionHasErrors('student_name'); // a refusal
        $this->submit($this->payload())->assertRedirect('/apply/submitted');
        $this->get('/apply/submitted')->assertSee('APP-2027-00001')->assertDontSee('A confirmation has been e-mailed');
        $a = AdmissionApplication::sole();

        foreach (['APP-2027-00001', 'invented.father@example.com', 'Invented Applicant', 'Invented Father', '09 400 111 222', 'Samplefaith', '12/SAMPLE'] as $value) {
            $this->assertStringNotContainsString($value, implode("\n", $logged), "{$value} reached the log.");
        }
        $this->assertSame('No confirmation e-mail: mail is not set up on this server.', $a->events->sole()->note);
    }

    public function test_the_confirmation_is_emailed_only_when_mail_is_really_set_up(): void
    {
        Notification::fake();
        $this->useRealMail();
        $this->submit($this->payload())->assertRedirect('/apply/submitted');

        Notification::assertSentOnDemand(ApplicationReceivedNotice::class, function ($notice, $channels, AnonymousNotifiable $notifiable) {
            return $notifiable->routes['mail'] === 'invented.father@example.com' && $notice->reference === 'APP-2027-00001';
        });
        $this->assertSame('Confirmation e-mailed to the main contact.', AdmissionApplication::sole()->events->sole()->note);

        // No e-mail given: nothing to send.
        $this->submit($this->payload(['father' => ['name' => 'Invented Father', 'phone' => '09 400 111 222', 'email' => '']]));
        Notification::assertSentOnDemandTimes(ApplicationReceivedNotice::class, 1);
        $this->assertSame('No confirmation e-mail: no e-mail address was given.', AdmissionApplication::latest('id')->first()->events->sole()->note);
    }
}
