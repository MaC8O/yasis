<?php

namespace Tests\Feature;

use App\Models\AdmissionApplication;
use App\Models\AdmissionApplicationDocument;
use App\Models\AdmissionPeriod;
use App\Models\AuditLog;
use App\Models\GradeLevel;
use App\Models\User;
use App\Services\Admissions\AdmissionPeriodService;
use App\Services\Admissions\AgreementWordingService;
use App\Services\Admissions\ApplicationSubmissionService;
use App\Support\Admissions\ApplicationForm;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Concerns\BuildsResults;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * Online registration R4c (section 11.3): the Agreement wording page per period. Statements are
 * added, edited, reordered and removed in English and Myanmar, the parent paragraph edited, a
 * preview in both languages; **bold** is the only formatting; applications keep their own copy;
 * every change is audited. Invented wording and names only.
 */
class OnlineRegistrationR4cTest extends TestCase
{
    use BuildsResults, RefreshDatabase, SeedsCoreData;

    private User $registrar;

    private AdmissionPeriod $period;

    protected function setUp(): void
    {
        parent::setUp();
        \App\Models\SystemSetting::set(\App\Support\OnlineRegistration::SETTING, '1'); // PR C2: online registration is off by default
        Storage::fake(AdmissionApplicationDocument::DISK);
        Notification::fake();
        $this->seedRoles();
        $this->seedYearWithTerms();
        $this->registrar = $this->makeStaff('registrar', 'Registrar', 'registrar@test.local')->user;
        $this->period = app(AdmissionPeriodService::class)->create([
            'academic_year_id' => $this->year->id, 'opens_at' => now()->subDay()->toDateTimeString(), 'closes_at' => now()->addDays(20)->toDateTimeString(),
            'note' => null, 'grade_level_ids' => GradeLevel::whereIn('code', ['5'])->pluck('id')->all(), 'agreement_texts' => null,
        ], $this->registrar);
    }

    private function url(string $suffix = ''): string
    {
        return "/admissions/periods/{$this->period->id}/wording{$suffix}";
    }

    private function save(array $student, array $parent, ?User $as = null)
    {
        return $this->actingAs($as ?? $this->registrar)->put($this->url(), ['student' => $student, 'parent' => $parent]);
    }

    private function current(): array
    {
        return $this->period->fresh()->agreement_texts;
    }

    public function test_the_page_shows_every_statement_both_languages_the_preview_and_the_own_copy_note(): void
    {
        $page = $this->actingAs($this->registrar)->get($this->url())->assertOk();
        $page->assertSee('data-wording-form', false)->assertSee('data-preview-tab="en"', false)->assertSee('data-preview-tab="my"', false)
            ->assertSee('Each application keeps its own copy of the wording it agreed to')
            ->assertSee('I will uphold Biblical principles of life and conduct.', false);
        // The Myanmar wording goes to the editor (as escaped JSON, so it is checked on the view data).
        $page->assertViewHas('texts', fn ($t) => str_starts_with($t['student'][1]['my'], 'ကျွန်ုပ်သည်သမ္မာကျမ်းစာပါ'));
        $this->actingAs($this->registrar)->get('/admissions/periods')->assertSee('data-wording', false);
        $this->actingAs($this->registrar)->get("/admissions/periods/{$this->period->id}/edit")->assertSee('Edit the agreement wording')->assertDontSee('name="agreement_texts', false);

        // The Admin too; nobody else.
        $this->actingAs($this->makeStaff('admin', 'Admin', 'admin@test.local')->user)->get($this->url())->assertOk();
        $this->actingAs($this->makeStaff('teacher', 'Teacher', 'teacher@test.local')->user)->get($this->url())->assertForbidden();
        $this->actingAs($this->makeStaff('treasurer', 'Treasurer', 'treasurer@test.local')->user)->put($this->url(), ['student' => [], 'parent' => []])->assertForbidden();
    }

    public function test_statements_are_added_edited_reordered_and_removed_and_numbered_in_order(): void
    {
        $t = $this->current();
        $student = $t['student'];
        // Edit 3.1, move 3.10 to the top, remove 3.5, add one at the end.
        $student[0]['en'] = 'I will not smoke or vape, **on or off campus**.';
        $last = array_pop($student);
        array_unshift($student, $last);
        unset($student[5]); // was 3.5 (index 4 before the move)
        $student[] = ['en' => 'I will look after the school library books.', 'my' => 'စမ်းသပ်စာကြောင်း'];
        $this->save(array_values($student), $t['parent'])->assertSessionHas('status');

        $saved = $this->current()['student'];
        $this->assertSame(array_map(fn ($i) => '3.'.$i, range(1, 10)), array_column($saved, 'code'));
        $this->assertSame('I will study the student handbook (issued by the school) and comply accordingly.', $saved[0]['en']);
        $this->assertSame('I will not smoke or vape, **on or off campus**.', $saved[1]['en']);
        $this->assertNotContains($t['student'][4]['en'], array_column($saved, 'en'));
        $this->assertSame(['en' => 'I will look after the school library books.', 'my' => 'စမ်းသပ်စာကြောင်း'], array_intersect_key($saved[9], ['en' => 1, 'my' => 1]));

        // The public form shows the new order and asks for every new code.
        $this->get('/apply')->assertOk()->assertSeeInOrder(['3.1', 'I will study the student handbook', '3.2', 'I will not smoke or vape, <strong>on or off campus</strong>.'], false)
            ->assertSee('I will look after the school library books.');
    }

    public function test_the_parent_paragraph_is_edited_in_both_languages(): void
    {
        $t = $this->current();
        $this->save($t['student'], ['en' => "We agree to the rules.\r\n**We will pay the fees on time.**", 'my' => '  ကျွန်ုပ်တို့ **သဘောတူပါသည်**  '])->assertSessionHas('status');
        $this->assertSame(['en' => "We agree to the rules.\n**We will pay the fees on time.**", 'my' => 'ကျွန်ုပ်တို့ **သဘောတူပါသည်**'], $this->current()['parent']);
        $this->get('/apply')->assertSee('<strong>We will pay the fees on time.</strong>', false);
        $this->withCookie('public_locale', 'my')->get('/apply')->assertSeeInOrder(['ကျွန်ုပ်တို့ <strong>သဘောတူပါသည်</strong>', 'We agree to the rules.'], false);
    }

    public function test_bold_is_the_only_formatting_and_problems_are_named_by_statement_and_language(): void
    {
        $t = $this->current();
        $s = $t['student'];
        $s[1]['en'] = 'I agree to <b>this</b>.';
        $s[2]['my'] = 'မြန်မာ **မပြီးသေး';
        $s[3]['en'] = '   ';
        $before = $this->current();
        $this->save($s, ['en' => '<script>alert(1)</script> Parent', 'my' => ''])
            ->assertSessionHasErrors([
                'student.1.en' => 'Statement 3.2 (English): only **bold** is allowed. Remove the tag <b>.',
                'student.2.my' => 'Statement 3.3 (Myanmar): a ** has no partner. Put two stars before and after the words to show in bold.',
                'student.3.en' => 'Statement 3.4 (English): the English wording is needed.',
                'parent.en' => 'Part IV (English): only **bold** is allowed. Remove the tag <script>.',
            ]);
        $this->assertSame($before, $this->current());

        // What was typed comes back on the page, with the messages.
        $this->actingAs($this->registrar)->get($this->url())->assertSee('Statement 3.2 (English): only **bold** is allowed.', false)
            ->assertViewHas('texts', fn ($t) => $t['student'][1]['en'] === 'I agree to <b>this</b>.');

        // Counts and lengths.
        $this->save([], $t['parent'])->assertSessionHasErrors(['student' => 'Part III needs between 1 and 30 statements; there are 0.']);
        $this->save(array_fill(0, 31, ['en' => 'Sample', 'my' => '']), $t['parent'])->assertSessionHasErrors('student');
        $this->save([['en' => str_repeat('a', 1001), 'my' => '']], $t['parent'])->assertSessionHasErrors(['student.0.en' => 'Statement 3.1 (English): at most 1000 characters.']);

        // A comparison such as "age < 5" is plain text, not a tag.
        $this->save([['en' => 'Children with age < 5 years need a parent present.', 'my' => '']], $t['parent'])->assertSessionHas('status');
        $this->get('/apply')->assertSee('age &lt; 5 years', false);
    }

    public function test_the_service_numbers_and_tidies_the_json(): void
    {
        $texts = app(AgreementWordingService::class)->normalise([
            'student' => ['x' => ['en' => ' First ', 'my' => null], 'y' => ['en' => 'Second'], 'z' => 'not a statement'],
            'parent' => ['en' => 'Parent'],
        ]);
        $this->assertSame(['student' => [['code' => '3.1', 'en' => 'First', 'my' => ''], ['code' => '3.2', 'en' => 'Second', 'my' => '']], 'parent' => ['en' => 'Parent', 'my' => '']], $texts);

        $this->expectException(ValidationException::class);
        app(AgreementWordingService::class)->normalise(['student' => [['en' => 'Only']], 'parent' => ['en' => '']]);
    }

    public function test_an_application_keeps_its_own_copy_when_the_wording_changes(): void
    {
        $agreed = $this->current();
        $a = app(ApplicationSubmissionService::class)->submit($this->period->fresh(['academicYear', 'gradeLevels']), [
            'grade_level_id' => GradeLevel::where('code', '5')->value('id'),
            'student_name' => 'Invented Pupil', 'student_name_my' => 'စမ်းသပ်', 'date_of_birth' => '2016-05-01',
            'nationality' => 'Myanmar', 'ethnicity' => null, 'gender' => 'Female', 'applicant_type' => 'new',
            'last_school' => 'Sample Primary School', 'last_attended_yas' => null, 'blood_type' => null, 'religion' => 'Samplefaith',
            'denomination' => null, 'baptism_date' => null, 'nrc_number' => null, 'checklist' => ['2.1', '2.8'], 'main_contact' => 'mother',
            'student_signature_name' => 'Invented Pupil', 'parent_signature_name' => 'Invented Mother',
            'contacts' => ['mother' => ['name' => 'Invented Mother', 'relationship' => 'Mother', 'occupation' => null, 'address' => 'No. 9, Sample Lane', 'same_address_as_father' => false, 'phone' => '09 400 111 333', 'viber' => null, 'email' => null]],
        ], [], null);

        $this->save([['en' => 'One new statement only.', 'my' => '']], ['en' => 'A new parent paragraph.', 'my' => ''])->assertSessionHas('status');

        $a = AdmissionApplication::find($a->id);
        $this->assertSame($agreed, $a->agreement_texts);
        $this->actingAs($this->registrar)->get("/admissions/applications/{$a->id}")->assertOk()
            ->assertSee('I will uphold Biblical principles of life and conduct.')->assertDontSee('One new statement only.');
    }

    public function test_every_change_is_audited_with_what_changed_and_unchanged_or_archived_is_refused(): void
    {
        $t = $this->current();
        $this->save($t['student'], $t['parent'])->assertSessionHas('warning', 'Nothing was changed.');
        $this->assertFalse(AuditLog::where('action', 'Changed agreement wording')->exists());

        $s = $t['student'];
        $s[2]['my'] = 'စမ်းသပ်';
        array_pop($s);
        $this->save($s, $t['parent'])->assertSessionHas('status');
        $log = AuditLog::where('action', 'Changed agreement wording')->sole();
        $this->assertSame(['registrar', 'AdmissionPeriod', $this->period->id], [$log->role, $log->entity_type, $log->entity_id]);
        $this->assertSame(['statements' => ['from' => 10, 'to' => 9], 'changed' => ['3.3'], 'removed' => ['3.10'], 'parent_changed' => false],
            array_intersect_key($log->details, array_flip(['statements', 'changed', 'removed', 'parent_changed'])));
        $this->assertSame($t, $log->details['from']);
        $this->assertSame($this->current(), $log->details['to']);

        $this->period->update(['closed_early_at' => now(), 'archived_at' => now()]);
        $this->save($t['student'], $t['parent'])->assertSessionHas('warning', 'This period is archived and can no longer be changed.');
        $this->actingAs($this->registrar)->get($this->url())->assertNotFound();
    }

    public function test_the_form_wording_check_catches_a_change_made_while_a_parent_has_the_form_open(): void
    {
        $page = $this->get('/apply')->assertOk();
        preg_match('/name="wording_hash" value="([^"]+)"/', $page->getContent(), $m);
        $t = $this->current();
        $t['student'][0]['en'] = 'Changed while the form was open.';
        $this->save($t['student'], $t['parent'])->assertSessionHas('status');
        preg_match('/name="wording_hash" value="([^"]+)"/', $this->get('/apply')->getContent(), $n);
        $this->assertNotSame($m[1], $n[1]);
        $this->assertTrue(ApplicationForm::emphasis('**x** <i>y</i>')->toHtml() === '<strong>x</strong> &lt;i&gt;y&lt;/i&gt;');
    }
}
