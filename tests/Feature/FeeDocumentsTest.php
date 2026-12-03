<?php

namespace Tests\Feature;

use App\Models\FeeSchedule;
use App\Models\FeeScheduleInstalment;
use App\Models\ReportRule;
use App\Models\Section;
use App\Models\StaffProfile;
use App\Models\Student;
use App\Models\SystemSetting;
use App\Services\ResultFreezeService;
use App\Services\Sun\SunLedgerImporter;
use App\Services\Sun\SunScheduleCheck;
use App\Support\FeeSheet2026;
use Brick\Math\BigDecimal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\BuildsResults;
use Tests\Feature\Concerns\BuildsSunLedger;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * The school's fee documents: the Statement of Marks warning for fees owing (FQ8: a warning with
 * the balance and its year, never a block), the instalments migration's rollback, and the ledger
 * schedule check with unequal instalments. Invented names only.
 */
class FeeDocumentsTest extends TestCase
{
    use BuildsResults, BuildsSunLedger, RefreshDatabase, SeedsCoreData;

    private StaffProfile $treasurer;

    private StaffProfile $registrar;

    private StaffProfile $principal;

    private Section $section;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->seedYearWithTerms();
        $this->treasurer = $this->makeStaff('treasurer', 'Treasurer', 'treasurer@test.local');
        $this->registrar = $this->makeStaff('registrar', 'Registrar', 'registrar@test.local');
        $this->principal = $this->makeStaff('principal', 'Principal', 'principal@test.local');
        SystemSetting::set('transcript_issuance_enabled', '1');
        Storage::fake(SunLedgerImporter::DISK);
        $this->section = $this->levelSection('Grade 2-A', '2');
    }

    /** A Grade 2 student with a complete, frozen year, so a Statement of Marks can be prepared. */
    private function student(string $name): Student
    {
        $student = $this->pupil($name, $this->section);
        foreach ($this->terms as $term) {
            $this->setMarks($student, $this->section, $term, self::KG_EXAMPLE);
        }

        return $student;
    }

    private function prepare(Student $student)
    {
        return $this->actingAs($this->registrar->user)->post('/registrar/statements-of-marks', [
            'student_id_number' => $student->student_id_number, 'academic_year_id' => $this->year->id,
            'examination_date' => 'March 2-5, 2027', 'issue_date' => '2027-03-26',
        ]);
    }

    public function test_preparing_a_statement_for_a_student_owing_fees_warns_with_the_balance_and_its_year_and_blocks_nothing(): void
    {
        $owing = $this->student('Invented Owing');
        $inCredit = $this->student('Invented In Credit');
        $unlinked = $this->student('Invented Unlinked');
        foreach ($this->terms as $term) {
            app(ResultFreezeService::class)->lock($term, $this->principal->user);
        }
        $batch = $this->importListing($this->ledger(2021)->render());
        $this->linkCode('1000286000', $owing);     // closes 22,000 owing
        $this->linkCode('1000286100', $inCredit);  // closes 50,000 in credit
        $this->publish($batch);

        $this->prepare($owing)->assertSessionHas('status')
            ->assertSessionHas('warning', "Invented Owing's latest published fee statement (2020-2021) shows 22,000.00 Ks owing. Nothing is blocked: the Registrar decides whether to issue the statement.");
        $this->actingAs($this->registrar->user)->get('/registrar/documents')->assertOk()
            ->assertSee('data-fees-owing', false)->assertSee('Fees owing');

        // In credit, or no linked account: no warning.
        $this->prepare($inCredit)->assertSessionHas('status')->assertSessionMissing('warning');
        $this->prepare($unlinked)->assertSessionHas('status')->assertSessionMissing('warning');

        // The rule switched off: no warning either; the statement can still be issued.
        ReportRule::where('key', 'outstanding_fees_check')->update(['value' => 'off']);
        $this->actingAs($this->registrar->user)->get('/registrar/documents')->assertOk()->assertDontSee('data-fees-owing', false);
        $this->assertNull(ReportRule::where('key', 'outstanding_fees_check')->value('pending_question')); // L14: the school confirmed the warning
    }

    public function test_an_unpublished_ledger_import_gives_no_warning(): void
    {
        $owing = $this->student('Invented Owing');
        foreach ($this->terms as $term) {
            app(ResultFreezeService::class)->lock($term, $this->principal->user);
        }
        $this->importListing($this->ledger(2021)->render());
        $this->linkCode('1000286000', $owing);

        $this->prepare($owing)->assertSessionHas('status')->assertSessionMissing('warning');
    }

    public function test_the_instalments_migration_refuses_to_roll_back_once_an_instalment_differs_from_the_equal_split(): void
    {
        // Only the refusal is tested here: it throws before any schema change. The full rollback (which
        // drops a table and a column, so it can't run inside a test's transaction) is checked on a fresh seed.
        $schedule = FeeSchedule::findOrFail(FeeSheet2026::load());
        $migration = require database_path('migrations/2026_12_31_090000_add_fee_instalments_and_due_months.php');
        $rows = $schedule->items()->where('fee_type', 'tuition')->whereHas('gradeLevel', fn ($q) => $q->where('code', '12'))->sole()->instalmentRows;
        $rows[0]->update(['amount' => 250000]);
        $rows[1]->update(['amount' => 1050000]);

        try {
            $migration->down();
            $this->fail('The rollback should have been refused.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Not rolled back', $e->getMessage());
        }
        $this->assertSame(56, FeeScheduleInstalment::count());
        $this->assertSame('250000.00', (string) $rows[0]->fresh()->amount);
    }

    public function test_the_ledger_check_accepts_the_first_or_last_instalments_when_they_are_unequal(): void
    {
        $line = ['amount' => '2600000', 'instalments' => array_map(fn ($a) => ['amount' => $a], ['250000', '783334', '783333', '783333'])];
        $matches = new \ReflectionMethod(SunScheduleCheck::class, 'matches');
        $check = app(SunScheduleCheck::class);
        $ok = fn (string $charged) => $matches->invoke($check, 'tuition', BigDecimal::of($charged), $line);

        $this->assertTrue($ok('2600000'));   // the year
        $this->assertTrue($ok('250000'));    // the first (left after one)
        $this->assertTrue($ok('1033334'));   // the first two
        $this->assertTrue($ok('783333'));    // the last (joined for the last one)
        $this->assertTrue($ok('2350000'));   // the last three
        $this->assertFalse($ok('650000'));   // an equal quarter isn't any of them
    }
}
