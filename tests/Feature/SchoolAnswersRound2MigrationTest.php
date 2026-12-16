<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\FeeSchedule;
use App\Models\FeeScheduleItem;
use App\Models\GradeLevel;
use App\Models\LeaveBalance;
use App\Models\LeaveType;
use App\Models\ReportRule;
use App\Models\StaffProfile;
use App\Models\SubjectOffering;
use App\Models\SunAccount;
use App\Models\SunAccountLink;
use App\Models\SunAccountReview;
use App\Models\SunFamilyStatement;
use App\Models\SystemSetting;
use App\Services\Sun\SunLedgerImporter;
use App\Support\FeeInstalments;
use App\Support\FeeSheet2026;
use App\Support\LeaveYear;
use App\Support\Sun\ListingWriter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\BuildsResults;
use Tests\Feature\Concerns\BuildsSunLedger;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * The migration that applies the school's answers of 3 December 2026 (2027_01_20_090000), run on
 * data as it was before them, then rolled back. Invented names only.
 */
class SchoolAnswersRound2MigrationTest extends TestCase
{
    use BuildsResults, BuildsSunLedger, RefreshDatabase, SeedsCoreData;

    private StaffProfile $treasurer;

    private FeeSchedule $schedule;

    private object $migration;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->seedYearWithTerms();
        $this->treasurer = $this->makeStaff('treasurer', 'Treasurer', 'treasurer@test.local');
        $this->schedule = FeeSchedule::findOrFail(FeeSheet2026::load());
        $this->migration = require database_path('migrations/2027_01_20_090000_apply_school_answers_round_2.php');
    }

    private function item(string $levelCode): FeeScheduleItem
    {
        return $this->schedule->items()->where('fee_type', 'tuition')->where('grade_level_id', GradeLevel::where('code', $levelCode)->value('id'))->sole();
    }

    private function computer(): SubjectOffering
    {
        return SubjectOffering::whereHas('gradeLevel', fn ($q) => $q->where('code', '10'))->whereHas('subject', fn ($q) => $q->where('code', 'COMP'))->sole();
    }

    /** Rules, curriculum and fees as they were before the answers. */
    private function oldSettings(): void
    {
        ReportRule::where('key', 'excused_absences')->update(['pending_question' => 'FQ1']);
        ReportRule::where('key', 'outstanding_fees_check')->update(['pending_question' => 'FQ8']);
        ReportRule::where('key', 'registrar_review')->update(['value' => 'warn', 'pending_question' => 'L9']);
        // Answered later (L3, 2027_01_25_090000); this migration leaves it alone.
        ReportRule::where('key', 'supw_incomplete_blocks_promotion')->update(['value' => 'no', 'pending_question' => 'FQ3']);
        $this->computer()->update(['archived_at' => null, 'pending_question' => 'FQ4']);
        foreach ($this->schedule->items()->where('fee_type', 'tuition')->with('instalmentRows', 'gradeLevel')->get() as $item) {
            foreach (FeeInstalments::split((string) $item->amount, 4) as $i => $amount) {
                $item->instalmentRows[$i]->update(['amount' => $amount]);
            }
            $item->update(['pending_question' => $item->gradeLevel->code === 'KG1' ? 'FQ5, FQ6' : 'FQ6']);
        }
        // A grade whose tuition the Treasurer changed: the school's amounts don't add up to it, so it's left alone.
        $twelve = $this->item('12');
        $twelve->update(['amount' => 2650000]);
        foreach ($twelve->instalmentRows as $row) {
            $row->update(['amount' => 662500]);
        }
        SystemSetting::set('fees.sun_control_account', '1000285005');
        SystemSetting::where('key', 'fees.sun_name_change')->delete();
    }

    public function test_settings_curriculum_and_fees_follow_the_answers_and_roll_back(): void
    {
        $this->oldSettings();

        $this->migration->up();

        $this->assertSame([null, null], [ReportRule::where('key', 'excused_absences')->value('pending_question'), ReportRule::where('key', 'outstanding_fees_check')->value('pending_question')]);
        $this->assertSame(['require', null], [ReportRule::value('registrar_review'), ReportRule::where('key', 'registrar_review')->value('pending_question')]);
        $this->assertSame('FQ3', ReportRule::where('key', 'supw_incomplete_blocks_promotion')->value('pending_question')); // not answered: kept
        $this->assertSame([true, null], [$this->computer()->isArchived(), $this->computer()->pending_question]);
        $this->assertSame(1, SubjectOffering::whereHas('subject', fn ($q) => $q->where('code', 'COMP'))->whereHas('gradeLevel', fn ($q) => $q->where('code', '10'))->count()); // not deleted

        $amounts = fn (string $code) => $this->item($code)->instalmentRows()->pluck('amount')->map(fn ($a) => (string) (int) $a)->all();
        $this->assertSame(['240000', '720000', '720000', '720000'], $amounts('KG1'));
        $this->assertSame(['255000', '765000', '765000', '765000'], $amounts('8'));
        $this->assertSame(['250000', '750000', '750000', '750000'], $amounts('10'));
        $this->assertSame(['260000', '780000', '780000', '780000'], $amounts('11'));
        $this->assertSame(['662500', '662500', '662500', '662500'], $amounts('12')); // not the school's total: left
        $this->assertSame([null, null, 'FQ6'], [$this->item('KG1')->pending_question, $this->item('9')->pending_question, $this->item('12')->pending_question]);

        $this->assertSame(['', 'warn'], [SunLedgerImporter::controlCode(), SystemSetting::get('fees.sun_name_change')]);

        $this->migration->down();

        $this->assertSame(['FQ1', 'FQ8'], [ReportRule::where('key', 'excused_absences')->value('pending_question'), ReportRule::where('key', 'outstanding_fees_check')->value('pending_question')]);
        $this->assertSame(['warn', 'L9'], [ReportRule::value('registrar_review'), ReportRule::where('key', 'registrar_review')->value('pending_question')]);
        $this->assertSame([false, 'FQ4'], [$this->computer()->isArchived(), $this->computer()->pending_question]);
        $this->assertSame(['600000', '600000', '600000', '600000'], $amounts('KG1'));
        $this->assertSame(['FQ5, FQ6', 'FQ6'], [$this->item('KG1')->pending_question, $this->item('9')->pending_question]);
        $this->assertSame(['1000285005', null], [SystemSetting::get('fees.sun_control_account'), SystemSetting::get('fees.sun_name_change')]);
        $this->assertNull(SystemSetting::get('migration.school_answers_2'));
    }

    public function test_leave_becomes_personal_and_sick_five_and_this_years_balances_follow_unless_hr_adjusted_them(): void
    {
        $annual = LeaveType::create(['name' => 'Annual', 'is_paid' => true, 'default_days' => 12, 'pending_question' => 'L18']);
        $sick = LeaveType::create(['name' => 'Sick', 'is_paid' => true, 'default_days' => 10, 'pending_question' => 'L18']);
        $unpaid = LeaveType::firstOrCreate(['name' => 'Unpaid'], ['is_paid' => false, 'limited' => false]); // made by the 2027_06_15 migration
        $year = LeaveYear::current();
        $a = $this->makeStaff('teacher', 'Teacher', 'a@test.local');
        $b = $this->makeStaff('teacher', 'Teacher', 'b@test.local');
        $c = $this->makeStaff('teacher', 'Teacher', 'c@test.local');
        $balance = fn ($staff, $type, $allocated, $used = 0, $pending = 0, $y = null) => LeaveBalance::create(['staff_id' => $staff->id, 'leave_type_id' => $type->id,
            'year' => $y ?? $year, 'allocated' => $allocated, 'used' => $used, 'pending' => $pending]);
        $aAnnual = $balance($a, $annual, 12, 2);
        $aSick = $balance($a, $sick, 10);
        $aLastYear = $balance($a, $annual, 12, 4, 0, $year - 1);
        $bAnnual = $balance($b, $annual, 12, 6, 1); // 7 taken or asked for: more than 5
        $cAnnual = $balance($c, $annual, 14, 1); // adjusted by HR this year
        AuditLog::create(['user_id' => $this->treasurer->id, 'role' => 'hr_office', 'action' => 'Adjusted leave allocation', 'entity_type' => 'StaffProfile', 'entity_id' => $c->id,
            'details' => ['leave_type' => 'Annual', 'year' => LeaveYear::label($year), 'from' => 12, 'to' => 14, 'reason' => 'Invented reason']]);

        $this->migration->up();

        $this->assertSame(['Personal', 5, null], [$annual->fresh()->name, $annual->fresh()->default_days, $annual->fresh()->pending_question]);
        $this->assertSame([5, null], [$sick->fresh()->default_days, $sick->fresh()->pending_question]);
        $this->assertNull($unpaid->fresh()->default_days);
        $this->assertSame([5, 5, 12, 7, 14], [$aAnnual->fresh()->allocated, $aSick->fresh()->allocated, $aLastYear->fresh()->allocated, $bAnnual->fresh()->allocated, $cAnnual->fresh()->allocated]);
        $this->assertSame(0, $bAnnual->fresh()->allocated - 7); // nothing left, never negative

        $this->migration->down();

        $this->assertSame(['Annual', 12, 'L18'], [$annual->fresh()->name, $annual->fresh()->default_days, $annual->fresh()->pending_question]);
        $this->assertSame([12, 10, 12, 12, 14], [$aAnnual->fresh()->allocated, $aSick->fresh()->allocated, $aLastYear->fresh()->allocated, $bAnnual->fresh()->allocated, $cAnnual->fresh()->allocated]);
    }

    public function test_balance_as_of_is_sun_s_printed_date_unless_it_is_before_the_ledger(): void
    {
        Storage::fake(SunLedgerImporter::DISK);
        SystemSetting::set('fees.sun_control_account', ListingWriter::CONTROL);
        $first = $this->pupil('Saw Example Student', $this->levelSection('Grade 5-A', '5'));

        $listing = fn (string $printed) => (new ListingWriter(2021, 30, $printed))->account('1000286000', 'Saw Example Student', '0.00', [[9, '52500.00', 'Charging tuition fee for Dec 2020']])->render();
        $this->publish($this->importListing($listing('05/01/2021')));
        $this->linkCode('1000286000', $first);
        $this->assertSame('2021-01-05', SunFamilyStatement::sole()->content['as_of']);

        // Printed "before" its own lines (a wrong date in Sun): the day it was imported.
        $this->publish($this->importListing($listing('19/08/2019')));
        $this->assertSame(today()->toDateString(), SunFamilyStatement::latest('id')->first()->content['as_of']);
    }

    public function test_held_name_changes_become_warnings_or_close_and_statements_get_dates_and_references(): void
    {
        Storage::fake(SunLedgerImporter::DISK);
        SystemSetting::set('fees.sun_control_account', ListingWriter::CONTROL);
        $first = $this->pupil('Saw Example Student', $this->levelSection('Grade 5-A', '5'));
        $second = $this->pupil('Naw Example Girl', $this->levelSection('Grade 6-A', '6'));
        $this->publish($batch = $this->importListing($this->ledger(2021)->render()));
        $this->linkCode('1000286000', $first);
        $this->linkCode('1000286100', $second);

        // As before L15: both held for 2020-2021; one differs only by a grade tag.
        $review = fn (string $code, string $printed) => SunAccountReview::create(['sun_account_id' => SunAccount::where('code', $code)->value('id'), 'fiscal_year' => 2021,
            'previous_name' => SunAccountLink::whereHas('account', fn ($q) => $q->where('code', $code))->value('accepted_name'), 'printed_name' => $printed, 'status' => 'pending']);
        $tagOnly = $review('1000286000', 'Saw Example Student (G-2)');
        $renamed = $review('1000286100', 'Naw Other Girl');
        // Statements as built before L16: no dates, references or "as of".
        foreach (SunFamilyStatement::all() as $statement) {
            $content = $statement->content;
            unset($content['as_of'], $content['year_start']);
            foreach (['lines', 'hidden'] as $key) {
                $content[$key] = array_map(fn ($l) => array_diff_key($l, ['date' => 1, 'reference' => 1]), $content[$key]);
            }
            $statement->update(['content' => $content]);
        }

        $this->migration->up();

        $this->assertSame(['same', 'warning'], [$tagOnly->fresh()->status, $renamed->fresh()->status]);
        $this->assertSame('Saw Example Student (G-2)', SunAccountLink::where('student_id', $first->id)->value('accepted_name'));
        $this->assertSame($second->id, SunFamilyStatement::where('sun_account_id', $renamed->sun_account_id)->value('student_id')); // no longer held
        $content = SunFamilyStatement::where('sun_account_id', $tagOnly->sun_account_id)->sole()->content;
        $this->assertSame(['2020-04-01', '2021-03-31'], [$content['year_start'], $content['as_of']]);
        $this->assertSame(['2020-12-15', 'Jv 100'], [$content['lines'][0]['date'], $content['lines'][0]['reference']]);

        $this->migration->down();

        $this->assertSame(['pending', 'pending'], [$tagOnly->fresh()->status, $renamed->fresh()->status]);
        $this->assertSame('Saw Example Student', SunAccountLink::where('student_id', $first->id)->value('accepted_name'));
        $this->assertNull(SunFamilyStatement::where('sun_account_id', $renamed->sun_account_id)->value('student_id')); // held again
    }
}
