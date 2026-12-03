<?php

namespace Tests\Feature;

use App\Models\StaffProfile;
use App\Models\Student;
use App\Models\SunAccount;
use App\Models\SunAccountBalance;
use App\Models\SunFamilyStatement;
use App\Models\SunLedgerLine;
use App\Models\SunLedgerVersion;
use App\Models\User;
use App\Services\Sun\SunLedgerImporter;
use App\Support\Sun\FamilyStatementRows;
use App\Support\Sun\ListingWriter;
use Barryvdh\DomPDF\Facade\Pdf;
use Brick\Math\BigDecimal;
use Database\Seeders\SunLedgerDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\BuildsResults;
use Tests\Feature\Concerns\BuildsSunLedger;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * Phase 10a: clearer fee views.
 *  - Families: the school's Statement of Account (L16) with a running Balance worked out from the lines they see
 *    (hand-hidden lines as one "Adjustments" row where the first of them falls), never Sun's own
 *    running balance; the last balance is the ledger's closing balance.
 *  - Treasurer: Debit, Credit and Sun's Balance on the ledger lines, and a read-only Changes tab.
 * Invented names and amounts only.
 */
class SunFeeViewsTest extends TestCase
{
    use BuildsResults, BuildsSunLedger, RefreshDatabase, SeedsCoreData;

    private StaffProfile $treasurer;

    protected function setUp(): void
    {
        parent::setUp();
        \App\Models\SystemSetting::set('fees.sun_control_account', \App\Support\Sun\ListingWriter::CONTROL); // the synthetic listings' control account
        $this->seedRoles();
        $this->seedYearWithTerms();
        // The demo seeder imports as treasurer@yasis.edu.
        $this->treasurer = $this->makeStaff('treasurer', 'Treasurer', 'treasurer@yasis.edu');
        Storage::fake(SunLedgerImporter::DISK);
    }

    /** [period, signed amount, memo, journal type, typed date, allocated, journal line]: a stable key across re-imports. */
    private static function l(int $period, string $amount, string $memo, int $n, string $type = 'JV'): array
    {
        return [$period, $amount, $memo, $type, null, true, $n];
    }

    /** Memos of the lines the Treasurer hides by hand in fixtures(). */
    private const HIDDEN = ['Internal correction A', 'Bank charge correction B', 'Late posting fix C', 'Posting error one D', 'Posting error two D',
        'Hidden one E', 'Hidden two E', 'Hidden plus G', 'Hidden minus G'];

    /**
     * Seven accounts: hidden lines in the middle (A), first (B), last (C), two apart (D), every line
     * hidden (E), none hidden (F), hidden lines that cancel out (G); openings owing, in credit and zero.
     */
    private function fixtures(int $fy = 2021): ListingWriter
    {
        return (new ListingWriter($fy, 30))
            ->account('1000287000', 'Example Alpha', '25000.00', [
                self::l(9, '52500.00', 'Charging tuition fee for Dec', 1), self::l(9, '-10500.00', 'Providing 20% edu allow for Dec', 2),
                self::l(10, '-3000.00', 'Internal correction A', 3), self::l(10, '-42000.00', 'Payment monthly fee', 4, 'CR'),
                self::l(11, '52500.00', 'Charging tuition fee for Jan', 5),
            ])
            ->account('1000287100', 'Example Bravo', '-5000.00', [
                self::l(1, '1500.00', 'Bank charge correction B', 1), self::l(2, '300000.00', 'Charging yearly fees B', 2),
                self::l(3, '-290000.00', 'Payment yearly fee B', 3, 'CR'),
            ])
            ->account('1000287200', 'Example Charlie', '0.00', [
                self::l(4, '100000.00', 'Charging tuition C', 1), self::l(5, '-100000.00', 'Payment C', 2, 'CR'),
                self::l(6, '2500.00', 'Late posting fix C', 3),
            ])
            ->account('1000287300', 'Example Delta', '0.00', [
                self::l(1, '100000.00', 'Charging tuition D', 1), self::l(2, '5000.00', 'Posting error one D', 2),
                self::l(3, '-50000.00', 'Payment D', 3, 'CR'), self::l(4, '-2000.00', 'Posting error two D', 4),
                self::l(5, '10000.00', 'Charging ferry D', 5),
            ])
            ->account('1000287400', 'Example Echo', '1000.00', [
                self::l(1, '7000.00', 'Hidden one E', 1), self::l(2, '-8000.00', 'Hidden two E', 2),
            ])
            ->account('1000287500', 'Example Foxtrot', '0.00', [
                self::l(1, '20000.00', 'Charging F', 1), self::l(2, '-20000.00', 'Payment F', 2, 'CR'),
            ])
            ->account('1000287600', 'Example Golf', '0.00', [
                self::l(1, '50000.00', 'Charging G', 1), self::l(2, '4000.00', 'Hidden plus G', 2),
                self::l(3, '-4000.00', 'Hidden minus G', 3), self::l(4, '-50000.00', 'Payment G', 4, 'CR'),
            ]);
    }

    private function hide(string $memo, bool $hide = true): void
    {
        $line = SunLedgerLine::where('memo', $memo)->sole();
        $this->actingAs($this->treasurer->user)->put("/treasurer/ledger/lines/{$line->id}", ['restricted' => $hide ? 1 : 0])->assertSessionHas('status');
    }

    private function publishedFixtures(): void
    {
        $batch = $this->importListing($this->fixtures()->render());
        foreach (self::HIDDEN as $memo) {
            $this->hide($memo);
        }
        $this->publish($batch);
    }

    /** Every row adds up from the opening balance, and the last balance is the ledger's closing balance. */
    private function assertAddsUp(SunFamilyStatement $statement, bool $showHidden = false): array
    {
        $c = $statement->content;
        $rows = FamilyStatementRows::rows($c, $showHidden);
        $balance = BigDecimal::of($c['opening']);
        foreach ($rows as $i => $row) {
            $balance = $balance->plus($row['charged'] ?? '0')->minus($row['credited'] ?? '0');
            $this->assertTrue($balance->isEqualTo($row['balance']), "account {$statement->sun_account_id}, row {$i}: {$balance} ≠ {$row['balance']}");
        }
        $closing = (string) SunAccountBalance::where('sun_account_id', $statement->sun_account_id)->where('fiscal_year', $statement->fiscal_year)->value('closing_balance');
        $this->assertTrue($balance->isEqualTo($closing), "account {$statement->sun_account_id}: ends at {$balance}, the ledger closes at {$closing}");
        if ($rows) {
            $this->assertTrue(BigDecimal::of(end($rows)['balance'])->isEqualTo($closing));
        }
        $totals = FamilyStatementRows::totals($rows);
        $this->assertTrue(BigDecimal::of($c['opening'])->plus($totals['charged'])->minus($totals['credited'])->isEqualTo($closing));

        return $rows;
    }

    // ── Families: the running balance ───────────────────────────────────────

    public function test_the_family_running_balance_adds_up_for_every_fixture_account(): void
    {
        $this->publishedFixtures();
        $statements = SunFamilyStatement::with('account')->get()->keyBy(fn ($s) => $s->account->code);
        $this->assertCount(7, $statements); // the control account gets none

        foreach ($statements as $statement) {
            $this->assertAddsUp($statement);
            $this->assertAddsUp($statement, showHidden: true); // leadership with the switch on
        }

        $kinds = fn (string $code) => array_column(FamilyStatementRows::rows($statements[$code]->content), 'kind');
        $balances = fn (string $code) => array_column(FamilyStatementRows::rows($statements[$code]->content), 'balance');
        // A: Adjustments where the hidden line falls, between the allowance and the payment.
        $this->assertSame(['line', 'line', 'adjustments', 'line', 'line'], $kinds('1000287000'));
        $this->assertSame(['77500.00', '67000.00', '64000.00', '22000.00', '74500.00'], $balances('1000287000'));
        // B: first; C: last; D: one Adjustments row (3,000) at the first hidden line; E: everything hidden.
        $this->assertSame(['adjustments', 'line', 'line'], $kinds('1000287100'));
        $this->assertSame(['line', 'line', 'adjustments'], $kinds('1000287200'));
        $this->assertSame(['line', 'adjustments', 'line', 'line'], $kinds('1000287300'));
        $this->assertSame(['100000.00', '103000.00', '53000.00', '63000.00'], $balances('1000287300'));
        $this->assertSame(['adjustments'], $kinds('1000287400'));
        $echo = FamilyStatementRows::rows($statements['1000287400']->content);
        $this->assertSame('0.00', $echo[0]['balance']);
        // F: nothing hidden; G: hidden lines that cancel out leave no Adjustments row.
        $this->assertSame(['line', 'line'], $kinds('1000287500'));
        $this->assertSame(['line', 'line'], $kinds('1000287600'));
    }

    public function test_the_running_balance_adds_up_for_the_demo_seeder_accounts(): void
    {
        $g9 = $this->levelSection('Grade 9-A', '9');
        $g12 = $this->levelSection('Grade 12-A', '12');
        foreach (['Demo Pupil One', 'Demo Pupil Two', 'Demo Pupil Three'] as $name) {
            $this->pupil($name, $g9);
        }
        foreach (['Demo Pupil Four', 'Demo Pupil Five'] as $name) {
            $this->pupil($name, $g12);
        }
        $this->seed(SunLedgerDemoSeeder::class);

        // One per student account, the code the demo leaves unmatched included.
        $statements = SunFamilyStatement::all();
        $this->assertCount(SunAccount::where('is_control', false)->count(), $statements);
        $this->assertGreaterThanOrEqual(5, $statements->count());
        $adjusted = 0;
        foreach ($statements as $statement) {
            $rows = $this->assertAddsUp($statement);
            $adjusted += collect($rows)->where('kind', 'adjustments')->count();
        }
        $this->assertSame(1, $adjusted, 'the demo hides one line by hand');
    }

    public function test_families_see_the_schools_statement_layout_and_their_own_balance_never_suns_running_balance(): void
    {
        $this->publishedFixtures();
        $student = $this->pupil('Example Delta', $this->levelSection('Grade 5-A', '5'));
        $this->linkCode('1000287300', $student);
        $guardian = $this->familyOf($student, 'delta.parent@test.local');
        // Account D's Sun balances after a hidden line (105,000 and 55,000) differ from the family's (103,000 and 53,000).
        $this->assertSame(['100000.00', '105000.00', '55000.00', '53000.00', '63000.00'],
            SunLedgerLine::where('sun_account_code', '1000287300')->orderBy('period')->pluck('running_balance')->map(fn ($b) => (string) $b)->all());

        $page = $this->guardianFees($guardian, $student);
        // L16: the school's Statement of Account, with the running balance.
        $page->assertSeeInOrder(['Date', 'Reference', 'Description', 'Debit', 'Credit', 'Balance'])
            ->assertSeeInOrder(['01 Apr 2020', 'Balance brought forward', '0.00',
                '15 Apr 2020', 'Jv 100', 'Charging tuition D', '100,000.00', 'Adjustments', '103,000.00', '15 Jun 2020', 'Cr 102', 'Payment D', '53,000.00',
                'Charging ferry D', '63,000.00', 'Balance as of 31 Mar 2021', '63,000.00'])
            ->assertSee('data-balance-as-of-line', false)
            ->assertSee('data-statement-cards', false)
            ->assertSeeInOrder(['data-balance-as-of-line', 'Balance as of 31 Mar 2021:', '63,000.00', 'data-status-line', 'Owing'], false)
            ->assertDontSee('105,000.00')->assertDontSee('55,000.00')
            ->assertDontSee('Posting error')->assertDontSee('/treasurer/ledger', false)->assertDontSee('data-changes', false);

        $user = User::create(['name' => 'Example Delta', 'email' => 'delta@test.local', 'password' => Hash::make('password'), 'status' => 'Active']);
        $user->assignRole('student');
        $student->update(['user_id' => $user->id]);
        $this->actingAs($user)->get('/student/fees')->assertOk()
            ->assertSee('103,000.00')->assertDontSee('105,000.00')->assertDontSee('55,000.00')->assertDontSee('/treasurer/ledger', false);

        // The PDF: the same rows and balances.
        $html = null;
        Pdf::shouldReceive('loadView')->once()->andReturnUsing(function ($view, $data) use (&$html) {
            $html = view($view, $data)->render();
            $pdf = \Mockery::mock(\Barryvdh\DomPDF\PDF::class);
            $pdf->shouldReceive('stream')->andReturn(response('%PDF', 200, ['Content-Type' => 'application/pdf']));

            return $pdf;
        });
        $this->actingAs($guardian)->get("/guardian/fees/statement?child={$student->id}")->assertOk();
        foreach (['Date', 'Reference', 'Debit', 'Credit', 'Balance', 'BALANCE BROUGHT FORWARD', '01 Apr 2020', '15 Jun 2020', 'Cr 102', 'Adjustments', '103,000.00', '53,000.00', '63,000.00',
            'Account Balance as of 31 Mar 2021', 'Owing'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $this->assertStringNotContainsString('105,000.00', $html);
        $this->assertStringNotContainsString('55,000.00', $html);
    }

    // ── Treasurer ─────────────────────────────────────────────────────────

    public function test_the_treasurer_sees_debit_credit_and_suns_balance_on_the_ledger_lines(): void
    {
        $this->importListing($this->fixtures()->render());
        $account = SunAccount::where('code', '1000287300')->sole();

        $this->actingAs($this->treasurer->user)->get("/treasurer/ledger/accounts/{$account->id}")->assertOk()
            ->assertSeeInOrder(['Debit', 'Credit', 'Balance'])
            ->assertSeeInOrder(['Posting error one D', '5,000.00', '105,000.00', 'Payment D', '50,000.00', '55,000.00'])
            ->assertSee(route('treasurer.ledger.changes', $account));
    }

    public function test_the_changes_tab_lists_every_kind_of_change_with_who_and_when(): void
    {
        $this->travelTo(now()->subDays(10));
        $this->flushSession();
        $first = $this->importListing($this->fixtures()->render(), 'GL first.PRN');
        $alpha = $this->pupil('Example Alpha', $this->levelSection('Grade 5-A', '5'));
        $this->linkCode('1000287000', $alpha);
        $this->publish($first);

        $this->travel(1)->days();
        $this->flushSession();
        $this->hide('Internal correction A');
        $line = SunLedgerLine::where('memo', 'Charging tuition fee for Jan')->sole();
        $this->actingAs($this->treasurer->user)->put("/treasurer/ledger/lines/{$line->id}", ['category' => 'transport'])->assertSessionHas('status');

        // Sun corrected the Jan charge: a changed line and a new closing balance.
        $this->travel(1)->days();
        $this->flushSession();
        $alphaLines = fn (array $extra = [], bool $allowance = true) => array_values(array_filter([
            self::l(9, '52500.00', 'Charging tuition fee for Dec', 1),
            $allowance ? self::l(9, '-10500.00', 'Providing 20% edu allow for Dec', 2) : null,
            self::l(10, '-3000.00', 'Internal correction A', 3), self::l(10, '-42000.00', 'Payment monthly fee', 4, 'CR'),
            self::l(11, '55000.00', 'Charging tuition fee for Jan', 5), ...$extra,
        ]));
        $second = $this->importListing((new ListingWriter(2021, 30))->account('1000287000', 'Example Alpha', '25000.00', $alphaLines())->render(), 'GL second.PRN');
        $this->publish($second);
        $this->travel(1)->hours();
        $this->flushSession();
        $this->actingAs($this->treasurer->user)->post("/treasurer/ledger/{$second->id}/unpublish")->assertSessionHas('status');
        $this->publish($second);

        // A third import that adds a line, then is reverted.
        $this->travel(1)->days();
        $this->flushSession();
        $third = $this->importListing((new ListingWriter(2021, 30))
            ->account('1000287000', 'Example Alpha', '25000.00', $alphaLines([self::l(12, '15000.00', 'Charging ferry fee', 6)]))->render(), 'GL third.PRN');
        $this->travel(1)->hours();
        $this->flushSession();
        $this->actingAs($this->treasurer->user)->post("/treasurer/ledger/{$third->id}/revert")->assertSessionHas('status');

        // A fourth import (not published) no longer has the allowance: a line missing from the file.
        $this->travel(1)->hours();
        $this->flushSession();
        $this->importListing((new ListingWriter(2021, 30))
            ->account('1000287000', 'Example Alpha', '25000.00', $alphaLines([], allowance: false))->render(), 'GL fourth.PRN');

        // The next year prints the code under another name: a possible reused code, given to another student.
        $this->travel(1)->days();
        $this->flushSession();
        $this->importListing((new ListingWriter(2022, 30))
            ->account('1000287000', 'Example Someone Else', '22000.00', [self::l(1, '1000.00', 'Charging yearly fees', 1)])->render(), 'GL 2022.PRN');
        $other = $this->pupil('Example Someone Else', $this->levelSection('Grade 6-A', '6'));
        $review = \App\Models\SunAccountReview::sole();
        $this->actingAs($this->treasurer->user)->post("/treasurer/ledger/reviews/{$review->id}/relink", ['student_id_number' => $other->student_id_number])
            ->assertSessionHas('status');

        $this->travelBack();
        $this->flushSession();
        $account = SunAccount::where('code', '1000287000')->sole();
        $page = $this->actingAs($this->treasurer->user)->get("/treasurer/ledger/accounts/{$account->id}/changes")->assertOk();
        $name = $this->treasurer->user->name;

        foreach (['import-added', 'import-changed', 'import-missing', 'import-balance', 'revert', 'category', 'visibility',
            'link', 'link-ended', 'review-flagged', 'review-resolved', 'publish', 'unpublish'] as $kind) {
            $page->assertSee('data-change="'.$kind.'"', false);
        }
        $page->assertSee($name)
            ->assertSeeInOrder(['GL second.PRN, 2020-2021): 1 line changed', 'Charging tuition fee for Jan', 'Amount', '52,500.00', '55,000.00'])
            ->assertSeeInOrder(['GL fourth.PRN, 2020-2021): 1 line missing from the file', 'Providing 20% edu allow for Dec'])
            ->assertSee('Closing balance')
            ->assertSee('GL third.PRN, 2020-2021) reverted')->assertSee('Lines removed (the import had added them)')
            ->assertSee('Charging ferry fee')                      // the line the third import added
            ->assertSee('Line hidden from families by hand')->assertSee('Category changed by hand')
            ->assertSee('Linked to Example Alpha')->assertSee('Link to Example Alpha')->assertSee('Linked to Example Someone Else')
            ->assertSee('Possible reused code: another student');

        // Newest first: the relink comes before the first import.
        $page->assertSeeInOrder(['Possible reused code: another student', 'GL third.PRN, 2020-2021) reverted', 'GL first.PRN']);
    }

    public function test_the_changes_tab_shows_unlink_and_not_an_isms_student(): void
    {
        $this->importListing($this->fixtures()->render());
        $bravo = $this->pupil('Example Bravo', $this->levelSection('Grade 5-A', '5'));
        $this->linkCode('1000287100', $bravo);
        $b = SunAccount::where('code', '1000287100')->sole();
        $this->actingAs($this->treasurer->user)->post("/treasurer/ledger/accounts/{$b->id}/unlink")->assertSessionHas('status');
        $c = SunAccount::where('code', '1000287200')->sole();
        $this->actingAs($this->treasurer->user)->post("/treasurer/ledger/accounts/{$c->id}/not-isms", ['not_isms' => 1])->assertSessionHas('status');

        $this->actingAs($this->treasurer->user)->get("/treasurer/ledger/accounts/{$b->id}/changes")->assertOk()
            ->assertSee('data-change="unlink"', false)->assertSee('Unlinked from Example Bravo');
        $this->actingAs($this->treasurer->user)->get("/treasurer/ledger/accounts/{$c->id}/changes")->assertOk()
            ->assertSee('data-change="not-isms"', false)->assertSee('Marked as not an ISMS student');
    }

    public function test_only_the_treasurer_opens_the_changes_tab(): void
    {
        $this->publishedFixtures();
        $student = $this->pupil('Example Alpha', $this->levelSection('Grade 5-A', '5'));
        $this->linkCode('1000287000', $student);
        $account = SunAccount::where('code', '1000287000')->sole();
        $url = "/treasurer/ledger/accounts/{$account->id}/changes";

        $this->actingAs($this->treasurer->user)->get($url)->assertOk();
        foreach (['admin' => 'Admin', 'principal' => 'Principal', 'vp_academic' => 'VP_Academic', 'registrar' => 'Registrar', 'teacher' => 'Teacher', 'hr_office' => 'HR_Office'] as $role => $type) {
            $this->actingAs($this->makeStaff($role, $type, "{$role}@test.local")->user)->get($url)->assertForbidden();
        }
        $this->actingAs($this->familyOf($student, 'alpha.parent@test.local'))->get($url)->assertForbidden();
        $user = User::create(['name' => 'Example Alpha', 'email' => 'alpha@test.local', 'password' => Hash::make('password'), 'status' => 'Active']);
        $user->assignRole('student');
        $this->actingAs($user)->get($url)->assertForbidden();
    }

    public function test_no_amount_can_be_edited_through_the_ledger_line_route(): void
    {
        $this->importListing($this->fixtures()->render());
        $line = SunLedgerLine::where('memo', 'Charging F')->sole();

        $this->actingAs($this->treasurer->user)->put("/treasurer/ledger/lines/{$line->id}", ['amount' => '1.00', 'running_balance' => '1.00', 'memo' => 'Changed']);

        $line->refresh();
        $this->assertSame('20000.00', (string) $line->amount);
        $this->assertSame('Charging F', $line->memo);
        $this->assertSame(0, SunLedgerVersion::whereNotNull('previous')->count());
    }
}
