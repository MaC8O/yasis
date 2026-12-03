<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\StaffProfile;
use App\Models\Student;
use App\Models\SunAccount;
use App\Models\SunAccountLink;
use App\Models\SunAccountReview;
use App\Models\SunFamilyStatement;
use App\Models\SunImportBatch;
use App\Services\Sun\SunLedgerImporter;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\BuildsResults;
use Tests\Feature\Concerns\BuildsSunLedger;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * Phase 8b-2, T3: links cover ranges of financial years. A linked code printed under another name
 * (a trailing grade tag aside) is a warning by default (L15: codes aren't reused), or held with
 * the `hold` setting until the Treasurer says whether it is the same student. Invented names only.
 */
class SunAccountLinksTest extends TestCase
{
    use BuildsResults, BuildsSunLedger, RefreshDatabase, SeedsCoreData;

    private StaffProfile $treasurer;

    private Student $first;

    private Student $second;

    private SunImportBatch $batch2021;

    protected function setUp(): void
    {
        parent::setUp();
        \App\Models\SystemSetting::set('fees.sun_control_account', \App\Support\Sun\ListingWriter::CONTROL); // the synthetic listings' control account
        $this->seedRoles();
        $this->seedYearWithTerms();
        $this->treasurer = $this->makeStaff('treasurer', 'Treasurer', 'treasurer@test.local');
        Storage::fake(SunLedgerImporter::DISK);

        $this->first = $this->pupil('Saw Example Student', $this->levelSection('Grade 5-A', '5'));
        $this->second = $this->pupil('Thiri New Pupil', $this->levelSection('Grade 6-A', '6'));
        $this->batch2021 = $this->importListing($this->ledger(2021)->render());
        $this->linkCode('1000286000', $this->first);
        $this->publish($this->batch2021);
    }

    private function account(): SunAccount
    {
        return SunAccount::where('code', '1000286000')->sole();
    }

    public function test_with_hold_a_renamed_code_is_held_from_every_family_and_only_the_treasurer_sees_it(): void
    {
        \App\Models\SystemSetting::set('fees.sun_name_change', 'hold');
        $this->publish($this->importListing($this->ledger(2022, ['1000286000' => 'Thiri New Pupil'])->render()));
        $review = SunAccountReview::sole();
        $this->assertSame([SunAccountReview::PENDING, 2022, 'Saw Example Student', 'Thiri New Pupil'],
            [$review->status, $review->fiscal_year, $review->previous_name, $review->printed_name]);
        $this->assertNull(SunFamilyStatement::where('fiscal_year', 2022)->where('sun_account_id', $this->account()->id)->value('student_id'));

        // Neither the old student's family, nor any other, sees the held year.
        $this->guardianFees($this->familyOf($this->first, 'first@test.local'), $this->first)
            ->assertSee('data-statement="2020-2021"', false)->assertDontSee('data-statement="2021-2022"', false);
        $this->guardianFees($this->familyOf($this->second, 'second@test.local'), $this->second)
            ->assertSee('No fee records have been published yet')->assertDontSee('Charging tuition fee for Dec 2020');
        $principal = $this->makeStaff('principal', 'Principal', 'principal@test.local');
        $this->actingAs($principal->user)->get('/principal/fees')->assertOk()->assertDontSee('Saw Example Student');
        $this->actingAs($principal->user)->get("/principal/fees/{$this->first->id}")->assertOk()->assertDontSee('data-statement="2021-2022"', false);

        // Only the Treasurer sees it, on Ledger Review and the account page.
        $this->actingAs($this->treasurer->user)->get('/treasurer/ledger/review?year=2022')->assertOk()
            ->assertSee('Name changes (1)')->assertSee('Held: the lines match nobody')->assertSee('Thiri New Pupil')->assertSee('Same student (the name was corrected)');
        $this->actingAs($this->treasurer->user)->get('/treasurer/ledger/accounts/'.$this->account()->id.'?year=2022')->assertOk()->assertSee('data-held', false);
    }

    public function test_same_student_records_the_accepted_name_so_a_reimport_does_not_ask_again(): void
    {
        $text = $this->ledger(2022, ['1000286000' => 'Saw Example Studnt'])->render();
        $this->publish($this->importListing($text));
        $review = SunAccountReview::sole();

        $this->actingAs($this->treasurer->user)->post("/treasurer/ledger/reviews/{$review->id}/same")->assertSessionHas('status');
        $this->assertSame([SunAccountReview::SAME, 'Saw Example Studnt'], [$review->fresh()->status, SunAccountLink::sole()->accepted_name]);
        $this->assertSame(1, AuditLog::where('action', 'Confirmed ledger account is the same student')->count());
        $guardian = $this->familyOf($this->first, 'first@test.local');
        $this->guardianFees($guardian, $this->first)->assertSee('data-statement="2021-2022"', false);

        // Re-importing the same year with the accepted name opens nothing.
        $this->actingAs($this->treasurer->user)->post('/treasurer/ledger/upload', ['file' => \Illuminate\Http\UploadedFile::fake()->createWithContent('again.PRN', $text)])
            ->assertOk()->assertDontSee('printed under a different name', false);
        $this->importListing($text);
        $this->assertSame(0, SunAccountReview::pending()->count());
    }

    public function test_spacing_and_case_alone_do_not_open_a_review(): void
    {
        $this->publish($this->importListing($this->ledger(2022, ['1000286000' => '  SAW   example  STUDENT'])->render()));

        $this->assertSame(0, SunAccountReview::count());
        $this->guardianFees($this->familyOf($this->first, 'first@test.local'), $this->first)->assertSee('data-statement="2021-2022"', false);
    }

    public function test_a_trailing_grade_tag_does_not_count_as_a_new_name(): void
    {
        // L15: Sun names carry the grade, so every name changes each year: "(G-1)", "(G1)", "(Grade 1)", or cut off.
        foreach ([2022 => 'Saw Example Student (G-1)', 2023 => 'Saw Example Student (G2)', 2024 => 'SAW EXAMPLE STUDENT (Grade 3)', 2025 => 'Saw Example Student (G-'] as $fy => $name) {
            $this->publish($this->importListing($this->ledger($fy, ['1000286000' => $name])->render()));
        }

        $this->assertSame(0, SunAccountReview::count());
        $this->guardianFees($this->familyOf($this->first, 'first@test.local'), $this->first)
            ->assertSee('data-statement="2021-2022"', false)->assertSee('data-statement="2024-2025"', false);
    }

    public function test_by_default_a_name_change_is_a_warning_and_the_family_keeps_its_lines(): void
    {
        // L15: codes aren't reused, so the default check only warns.
        $this->actingAs($this->treasurer->user)->post('/treasurer/ledger/upload', [
            'file' => \Illuminate\Http\UploadedFile::fake()->createWithContent('next.PRN', $this->ledger(2022, ['1000286000' => 'Saw Exampel Student'])->render()),
        ])->assertOk()->assertSee('1 linked account is printed under a different name')->assertSee('lines stay with the linked student');
        $this->publish($this->importListing($this->ledger(2022, ['1000286000' => 'Saw Exampel Student'])->render()));

        $review = SunAccountReview::sole();
        $this->assertSame([SunAccountReview::WARNING, 'Saw Example Student', 'Saw Exampel Student'], [$review->status, $review->previous_name, $review->printed_name]);
        $this->assertSame($this->first->id, SunFamilyStatement::where('fiscal_year', 2022)->where('sun_account_id', $this->account()->id)->value('student_id'));
        $this->guardianFees($this->familyOf($this->first, 'first@test.local'), $this->first)->assertSee('data-statement="2021-2022"', false);

        $this->actingAs($this->treasurer->user)->get('/treasurer/ledger/review?year=2022')->assertOk()
            ->assertSee('Name changes (1)')->assertSee('data-review-status="warning"', false)->assertSee('Warning: the lines stay with the linked student')
            ->assertDontSee('data-held-count', false);
        $this->actingAs($this->treasurer->user)->get('/treasurer/ledger/accounts/'.$this->account()->id.'?year=2022')->assertOk()
            ->assertSee('data-name-warning', false)->assertDontSee('data-held', false)->assertSee('data-linked', false);
        $this->actingAs($this->treasurer->user)->get('/treasurer/dashboard')->assertOk()->assertSee('Name changes to confirm');

        // The Treasurer confirms it like a held one.
        $this->actingAs($this->treasurer->user)->post("/treasurer/ledger/reviews/{$review->id}/same")->assertSessionHas('status');
        $this->assertSame([SunAccountReview::SAME, 'Saw Exampel Student'], [$review->fresh()->status, SunAccountLink::sole()->accepted_name]);
    }

    public function test_the_treasurer_sets_the_ledger_settings_and_others_cannot(): void
    {
        $this->actingAs($this->treasurer->user)->get('/treasurer/ledger/review')->assertOk()
            ->assertSee('data-ledger-settings', false)->assertSee('value="'.\App\Support\Sun\ListingWriter::CONTROL.'"', false)->assertDontSee('data-control-not-set', false);

        $this->actingAs($this->treasurer->user)->put('/treasurer/ledger/settings', ['control_account' => '', 'name_change' => 'hold'])
            ->assertSessionHas('status', 'Ledger settings saved. They apply from the next import.');
        $this->assertSame(['', 'hold'], [SunLedgerImporter::controlCode(), \App\Services\Sun\SunLinks::nameCheck()]);
        $log = AuditLog::where('action', 'Changed ledger settings')->sole();
        $this->assertSame(['fees.sun_control_account' => ['from' => \App\Support\Sun\ListingWriter::CONTROL, 'to' => ''], 'fees.sun_name_change' => ['from' => 'warn', 'to' => 'hold']], $log->details);
        $this->actingAs($this->treasurer->user)->get('/treasurer/ledger/review')->assertOk()
            ->assertSee('data-control-not-set', false)->assertSee("The Student Control account isn't set.", false);

        $this->actingAs($this->treasurer->user)->put('/treasurer/ledger/settings', ['control_account' => '', 'name_change' => 'hold'])->assertSessionHas('status', 'Nothing was changed.');
        $this->actingAs($this->treasurer->user)->put('/treasurer/ledger/settings', ['control_account' => '12ab', 'name_change' => 'maybe'])
            ->assertSessionHasErrors(['control_account', 'name_change']);
        $this->assertSame(1, AuditLog::where('action', 'Changed ledger settings')->count());

        foreach (['principal' => 'Principal', 'admin' => 'Admin'] as $role => $type) {
            $staff = $this->makeStaff($role, $type, "{$role}@test.local");
            $this->actingAs($staff->user)->put('/treasurer/ledger/settings', ['control_account' => '1', 'name_change' => 'warn'])->assertForbidden();
        }
    }

    public function test_a_different_student_ends_the_old_link_and_links_the_new_one(): void
    {
        $this->publish($this->importListing($this->ledger(2022, ['1000286000' => 'Thiri New Pupil'])->render()));
        $review = SunAccountReview::sole();

        $this->actingAs($this->treasurer->user)->post("/treasurer/ledger/reviews/{$review->id}/relink", ['student_id_number' => $this->second->student_id_number])
            ->assertSessionHas('status');

        $links = SunAccountLink::orderBy('id')->get();
        $this->assertSame([[$this->first->id, 2021, 2021], [$this->second->id, 2022, null]],
            $links->map(fn ($l) => [$l->student_id, $l->from_fiscal_year, $l->to_fiscal_year])->all());
        $this->assertSame(SunAccountReview::RELINKED, $review->fresh()->status);
        $this->assertSame(1, AuditLog::where('action', 'Linked reused ledger account to another student')->count());

        $this->guardianFees($this->familyOf($this->first, 'first@test.local'), $this->first)
            ->assertSee('data-statement="2020-2021"', false)->assertDontSee('data-statement="2021-2022"', false);
        $this->guardianFees($this->familyOf($this->second, 'second@test.local'), $this->second)
            ->assertSee('data-statement="2021-2022"', false)->assertDontSee('data-statement="2020-2021"', false);
    }

    public function test_one_open_link_per_code_and_per_student_is_enforced_by_the_database(): void
    {
        $base = ['accepted_name' => 'x', 'from_fiscal_year' => 2021, 'created_at' => now(), 'updated_at' => now()];
        $other = SunAccount::where('code', '1000286100')->sole();

        try {
            SunAccountLink::insert($base + ['sun_account_id' => $this->account()->id, 'student_id' => $this->second->id]);
            $this->fail('a second open link for one code was saved');
        } catch (QueryException) {
        }
        try {
            SunAccountLink::insert($base + ['sun_account_id' => $other->id, 'student_id' => $this->first->id]);
            $this->fail('a second open link for one student was saved');
        } catch (QueryException) {
        }

        // An ended link frees both: the code and the student can each have a new open link.
        SunAccountLink::sole()->update(['to_fiscal_year' => 2021]);
        SunAccountLink::insert($base + ['sun_account_id' => $other->id, 'student_id' => $this->first->id, 'from_fiscal_year' => 2022]);
        $this->assertSame(2, SunAccountLink::count());
    }

    public function test_unlinking_voids_the_link_keeps_it_and_takes_the_statements_away(): void
    {
        $this->actingAs($this->treasurer->user)->post('/treasurer/ledger/accounts/'.$this->account()->id.'/unlink')
            ->assertSessionHas('warning', 'This account has lines in a published import. Unpublish or revert that import before unlinking.');

        $this->actingAs($this->treasurer->user)->post("/treasurer/ledger/{$this->batch2021->id}/unpublish")->assertSessionHas('status');
        $this->actingAs($this->treasurer->user)->post('/treasurer/ledger/accounts/'.$this->account()->id.'/unlink')->assertSessionHas('status');

        $this->assertNotNull(SunAccountLink::sole()->voided_at);
        $this->assertSame(0, SunFamilyStatement::whereNotNull('student_id')->count());
    }
}
