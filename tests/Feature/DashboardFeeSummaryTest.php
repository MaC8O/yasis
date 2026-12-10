<?php

namespace Tests\Feature;

use App\Models\StaffProfile;
use App\Models\Student;
use App\Services\Sun\SunFeeOverview;
use App\Services\Sun\SunLedgerImporter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuildsResults;
use Tests\Feature\Concerns\BuildsSunLedger;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * The Principal's fee figures come from the latest published statements alone (load test,
 * 10 December): the same counts and totals as before, when every student and their class history
 * was loaded too. Invented names only.
 */
class DashboardFeeSummaryTest extends TestCase
{
    use BuildsResults, BuildsSunLedger, RefreshDatabase, SeedsCoreData;

    private StaffProfile $treasurer;

    protected function setUp(): void
    {
        parent::setUp();
        \App\Models\SystemSetting::set('fees.sun_control_account', \App\Support\Sun\ListingWriter::CONTROL);
        $this->seedRoles();
        $this->seedYearWithTerms();
        $this->treasurer = $this->makeStaff('treasurer', 'Treasurer', 'treasurer@test.local');
        Storage::fake(SunLedgerImporter::DISK);
    }

    public function test_the_fee_summary_gives_the_same_counts_and_totals_as_before(): void
    {
        $section = $this->levelSection('Grade 5-A', '5');
        $owing = $this->pupil('Saw Example Student', $section);    // 22,000 owed
        $credit = $this->pupil('Naw Example Girl', $section);      // 50,000 in credit
        $settled = $this->pupil('Invented Settled', $section);     // paid exactly
        $this->pupil('Invented No Statement', $section);          // enrolled, no account: not counted
        $ledger = $this->ledger(2021)
            ->account('1000286200', 'Invented Settled', '0.00', [[1, '120000.00', 'Charging for 2020-2021 yearly fees'], [2, '-120000.00', 'Payment yearly fee', 'CR']])
            ->account('1000286300', 'Invented Unlinked', '0.00', [[1, '80000.00', 'Charging for 2020-2021 yearly fees']]); // no student: not counted
        $batch = $this->importListing($ledger->render());
        $this->linkCode('1000286000', $owing);
        $this->linkCode('1000286100', $credit);
        $this->linkCode('1000286200', $settled);
        $this->publish($batch);

        $fees = app(SunFeeOverview::class);
        $rows = $fees->publishedRows();
        $before = ['distribution' => $fees->distribution($rows), 'totals' => $fees->totals($rows), 'students' => $rows->count()];
        $now = $fees->publishedSummary();

        $this->assertEquals($before, $now);
        $this->assertSame(['Owing' => 1, 'Settled' => 1, 'In credit' => 1], $now['distribution']);
        $this->assertEquals(['owing' => 22000.0, 'credit' => 50000.0], $now['totals']);
        $this->assertSame(3, $now['students']);

        $principal = $this->makeStaff('principal', 'Principal', 'principal@test.local');
        $page = $this->actingAs($principal->user)->get('/principal/dashboard')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/Students owing fees.*?<p[^>]*>\s*1\s*<\/p>/s', $page);
        $this->assertMatchesRegularExpression('/Owed to the school \(Ks\).*?22,000/s', $page);
    }

    public function test_with_nothing_published_the_summary_is_empty(): void
    {
        $this->pupil('Invented No Statement', $this->levelSection('Grade 5-A', '5'));
        $this->assertSame(['distribution' => ['Owing' => 0, 'Settled' => 0, 'In credit' => 0], 'totals' => ['owing' => 0, 'credit' => 0], 'students' => 0],
            app(SunFeeOverview::class)->publishedSummary());
    }
}
