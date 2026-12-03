<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\FeeSchedule;
use App\Models\FeeScheduleItem;
use App\Models\GradeLevel;
use App\Models\Guardian;
use App\Models\StaffProfile;
use App\Models\User;
use App\Services\FeeScheduleService;
use App\Support\FeeInstalments;
use App\Support\FeeSheet2026;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Feature\Concerns\BuildsResults;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * Phase 8a (sdp_doc/YASIS_Academic_and_Fee_Rules.md §10): the fee schedule, with the school's fee
 * documents applied: tuition instalments as amounts with due months (FQ6), KG1 tuition (FQ5), and
 * the payment and discount notes. Invented names only.
 */
class FeeScheduleTest extends TestCase
{
    use BuildsResults, RefreshDatabase, SeedsCoreData;

    private StaffProfile $treasurer;

    private FeeSchedule $schedule;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->seedYearWithTerms(); // the 2026-2027 school year
        $this->treasurer = $this->makeStaff('treasurer', 'Treasurer', 'treasurer@test.local');
        $this->schedule = FeeSchedule::findOrFail(FeeSheet2026::load());
    }

    private function item(string $levelCode, string $type): FeeScheduleItem
    {
        return $this->schedule->items()->where('fee_type', $type)
            ->where('grade_level_id', GradeLevel::where('code', $levelCode)->value('id'))->sole();
    }

    /** The whole grid as the form sends it, with $changes (item id => [amount]) applied. */
    private function grid(array $changes = []): array
    {
        return $this->schedule->items()->get()->mapWithKeys(fn ($i) => [$i->id => array_merge(['amount' => (int) $i->amount], $changes[$i->id] ?? [])])->all();
    }

    /** Every instalment as the form sends it (id => amount), with $levels (level code => amounts) applied. */
    private function instalments(array $levels = []): array
    {
        $out = [];
        foreach ($this->schedule->items()->where('fee_type', 'tuition')->with(['instalmentRows', 'gradeLevel'])->get() as $item) {
            foreach ($item->instalmentRows as $i => $row) {
                $out[$row->id] = $levels[$item->gradeLevel->code][$i] ?? (int) $row->amount;
            }
        }

        return $out;
    }

    private function save(array $payload)
    {
        return $this->actingAs($this->treasurer->user)->put("/treasurer/fee-schedule/{$this->schedule->id}", $payload + ['instalments' => $this->instalments()]);
    }

    private function guardianOf(string $levelCode): array
    {
        $student = $this->pupil('Ei Mon Kyaw', $this->levelSection("Grade {$levelCode}-A", $levelCode));
        $user = User::create(['name' => 'Daw Khin Lay', 'email' => 'parent@test.local', 'password' => Hash::make('password'), 'status' => 'Active']);
        $user->assignRole('guardian');
        Guardian::create(['user_id' => $user->id, 'relationship' => 'Mother', 'phone' => '09'])->students()->attach($student->id, ['is_primary' => true]);

        return [$user, $student];
    }

    public function test_the_2026_2027_sheet_loads_every_grade_with_its_instalments_due_months_and_flags(): void
    {
        $service = app(FeeScheduleService::class);
        $this->assertSame(42, $this->schedule->items()->count());
        $this->assertFalse($this->schedule->isPublished());

        // L12: the school's instalments, one month of tuition in the first and three in each of the others.
        foreach (['KG1' => ['250000', '2400000', '240000', '720000'], '4' => ['250000', '2400000', '240000', '720000'], '6' => ['250000', '2550000', '255000', '765000'],
            '7' => ['300000', '2550000', '255000', '765000'], '9' => ['300000', '2600000', '260000', '780000'], '10' => ['300000', '2500000', '250000', '750000'],
            '11' => ['300000', '2600000', '260000', '780000'], '12' => ['300000', '2600000', '260000', '780000']] as $code => [$yearly, $tuition, $first, $each]) {
            $lines = $service->forLevel(GradeLevel::where('code', $code)->first(), $this->year);
            $this->assertSame([$yearly, $tuition, [$first, $each, $each, $each], '20000', true],
                [$lines['yearly']['amount'], $lines['tuition']['amount'], array_column($lines['tuition']['instalments'], 'amount'),
                    $lines['deposit']['amount'], $lines['deposit']['new_students_only']], "Grade {$code}");
            // Due June, August, October and January; the yearly fee with the first, the deposit at registration.
            $this->assertSame(['2026-06', '2026-08', '2026-10', '2027-01'], array_map(fn ($i) => $i['due_month']->format('Y-m'), $lines['tuition']['instalments']));
            $this->assertSame(['2026-06', null], [$lines['yearly']['due_month']->format('Y-m'), $lines['deposit']['due_month']]);
        }
        // L11 and L12 answered: no row waits on the school.
        $this->assertSame(0, $this->schedule->items()->whereNotNull('pending_question')->count());
        $this->assertNull($this->item('8', 'deposit')->pending_question);
        $this->assertNull($this->item('8', 'yearly')->pending_question);
        $this->assertSame([FeeInstalments::PAYMENT_NOTE, FeeInstalments::DISCOUNT_NOTES], [$this->schedule->payment_note, $this->schedule->discount_notes]);
        $this->assertNull(FeeSheet2026::load()); // never loaded twice
    }

    public function test_the_default_split_is_whole_kyats_and_the_last_takes_the_remainder(): void
    {
        $this->assertSame(['637500', '637500', '637500', '637501'], FeeInstalments::split('2550001', 4));
        $this->assertSame(['33', '33', '34'], FeeInstalments::split('100', 3));
        $this->assertSame(['250000'], FeeInstalments::split('250000.00', 1));
    }

    public function test_the_treasurer_sets_each_instalment_and_a_save_must_add_up_to_the_tuition(): void
    {
        $tuition12 = $this->item('12', 'tuition');
        // A smaller first instalment, as the school's payment table has: 250,000 + 783,334 + 783,333 + 783,333 = 2,600,000.
        $this->save(['items' => $this->grid(), 'instalments' => $this->instalments(['12' => [250000, 783334, 783333, 783333]])])
            ->assertSessionHas('status', 'Fee schedule saved (1 change).');
        $this->assertSame(['250000.00', '783334.00', '783333.00', '783333.00'], $tuition12->instalmentRows()->pluck('amount')->map(fn ($a) => (string) $a)->all());
        $log = AuditLog::where('action', 'Updated fee schedule')->sole();
        $this->assertSame(['from' => '260000', 'to' => '250000'], $log->details['changes'][0]['changes']['1st instalment (Jun 2026)']);

        // Not adding up: refused, nothing saved, and the message names the grade.
        $this->actingAs($this->treasurer->user)->put("/treasurer/fee-schedule/{$this->schedule->id}",
            ['items' => $this->grid(), 'instalments' => $this->instalments(['12' => [300000, 783334, 783333, 783333]])])
            ->assertSessionHas('warning', 'Not saved: each grade\'s instalments must add up to its tuition for the year. Grade 12: the instalments add up to 2,650,000 Ks, the tuition is 2,600,000 Ks.');
        $this->assertSame('250000.00', (string) $tuition12->instalmentRows()->first()->amount);

        // The tuition and its instalments change together.
        $this->actingAs($this->treasurer->user)->put("/treasurer/fee-schedule/{$this->schedule->id}", [
            'items' => $this->grid([$tuition12->id => ['amount' => 2700000]]), 'instalments' => $this->instalments(['12' => [300000, 800000, 800000, 800000]]),
        ])->assertSessionHas('status');
        $this->assertSame('2700000.00', (string) $tuition12->fresh()->amount);
        $this->actingAs($this->treasurer->user)->put("/treasurer/fee-schedule/{$this->schedule->id}", ['items' => $this->grid([$tuition12->id => ['amount' => 2800000]])] + ['instalments' => $this->instalments()])
            ->assertSessionHas('warning');
        $this->assertSame('2700000.00', (string) $tuition12->fresh()->amount);
    }

    public function test_the_treasurer_saves_changes_audited_with_before_and_after(): void
    {
        $yearly9 = $this->item('9', 'yearly');
        $this->save(['items' => $this->grid([$yearly9->id => ['amount' => 320000]])])->assertSessionHas('status', 'Fee schedule saved (1 change).');

        $this->assertSame('320000.00', (string) $yearly9->fresh()->amount);
        $log = AuditLog::where('action', 'Updated fee schedule')->sole();
        $this->assertSame('treasurer', $log->role);
        $this->assertSame([['grade' => 'Grade 9', 'fee' => 'Yearly fee', 'changes' => ['amount' => ['from' => '300000', 'to' => '320000']]]], $log->details['changes']);
        $this->assertArrayNotHasKey('reason', $log->details); // not published yet

        $this->save(['items' => $this->grid()])->assertSessionHas('warning', 'Nothing was changed.');
        // The notes as a browser's textarea sends them (CRLF lines) aren't a change either.
        $this->save(['items' => $this->grid(), 'payment_note' => FeeInstalments::PAYMENT_NOTE, 'discount_notes' => str_replace("\n", "\r\n", FeeInstalments::DISCOUNT_NOTES)])
            ->assertSessionHas('warning', 'Nothing was changed.');
        $this->save(['items' => $this->grid([$yearly9->id => ['amount' => -1]])])->assertSessionHasErrors();
        $this->save(['items' => $this->grid([$yearly9->id => ['amount' => '2550000.50']])])->assertSessionHasErrors();
        $this->actingAs($this->treasurer->user)->put("/treasurer/fee-schedule/{$this->schedule->id}", ['items' => $this->grid(), 'instalments' => [$this->item('9', 'tuition')->instalmentRows()->value('id') => -5]])
            ->assertSessionHasErrors();
    }

    public function test_a_published_schedule_needs_a_reason_for_every_change(): void
    {
        $this->actingAs($this->treasurer->user)->post("/treasurer/fee-schedule/{$this->schedule->id}/publish")->assertSessionHas('status');
        $deposit = $this->item('3', 'deposit');

        $this->save(['items' => $this->grid([$deposit->id => ['amount' => 25000]])])->assertSessionHasErrors('reason');
        $this->assertSame('20000.00', (string) $deposit->fresh()->amount);

        $this->save(['items' => $this->grid([$deposit->id => ['amount' => 25000]]), 'reason' => 'Board raised the deposit for 2026-2027'])
            ->assertSessionHas('status');
        $log = AuditLog::where('action', 'Updated fee schedule')->sole();
        $this->assertSame(['Board raised the deposit for 2026-2027', true], [$log->details['reason'], $log->details['published']]);
        $this->assertSame(['from' => '20000', 'to' => '25000'], $log->details['changes'][0]['changes']['amount']);
    }

    public function test_confirming_a_question_clears_only_that_flag(): void
    {
        // Flags as they were before the school's answers (L11, L12).
        $this->schedule->items()->where('fee_type', 'tuition')->update(['pending_question' => 'FQ6']);
        $this->item('KG1', 'tuition')->update(['pending_question' => 'FQ5, FQ6']);
        $this->save(['items' => $this->grid(), 'confirmed' => ['FQ6']])->assertSessionHas('status');

        $this->assertSame('FQ5', $this->item('KG1', 'tuition')->pending_question);
        $this->assertSame(0, $this->schedule->items()->where('pending_question', 'like', '%FQ6%')->count());
        $this->assertSame(1, $this->schedule->items()->whereNotNull('pending_question')->count());
    }

    public function test_starting_a_year_copies_the_amounts_instalments_and_notes_a_year_later_unpublished_and_without_flags(): void
    {
        $this->actingAs($this->treasurer->user)->post("/treasurer/fee-schedule/{$this->schedule->id}/publish");
        $this->save(['items' => $this->grid([$this->item('9', 'tuition')->id => ['amount' => 2650000]]), 'reason' => 'Corrected',
            'payment_note' => 'Invented payment note.', 'discount_notes' => FeeInstalments::DISCOUNT_NOTES]
            + ['instalments' => $this->instalments(['9' => [662500, 662500, 662500, 662500]])]);
        $next = AcademicYear::create(['year_label' => '2027-2028', 'is_active' => false]);

        $this->actingAs($this->treasurer->user)->post("/treasurer/fee-schedule/start/{$next->id}")->assertSessionHas('status');
        $copy = FeeSchedule::where('academic_year_id', $next->id)->sole();
        $this->assertFalse($copy->isPublished());
        $this->assertSame(42, $copy->items()->count());
        $this->assertSame(0, $copy->items()->whereNotNull('pending_question')->count());
        $this->assertSame('2650000.00', (string) $copy->items()->where('fee_type', 'tuition')
            ->where('grade_level_id', GradeLevel::where('code', '9')->value('id'))->value('amount'));
        $this->assertSame('2026-2027', AuditLog::where('action', 'Started fee schedule')->sole()->details['copied_from']);
        $tuition = $copy->items()->where('fee_type', 'tuition')->where('grade_level_id', GradeLevel::where('code', '9')->value('id'))->sole();
        $this->assertSame(['2027-06', '2027-08', '2027-10', '2028-01'], $tuition->instalmentRows->map(fn ($r) => $r->due_month->format('Y-m'))->all());
        $this->assertSame('662500.00', (string) $tuition->instalmentRows->first()->amount);
        $this->assertSame('2027-06', $copy->items()->where('fee_type', 'yearly')->first()->due_month->format('Y-m'));
        $this->assertSame('Invented payment note.', $copy->payment_note);

        $this->actingAs($this->treasurer->user)->post("/treasurer/fee-schedule/start/{$next->id}")->assertSessionHas('warning', '2027-2028 already has a fee schedule.');
    }

    public function test_families_see_only_a_published_schedule_for_their_childs_grade(): void
    {
        [$guardian, $student] = $this->guardianOf('9');
        $url = "/guardian/fees?child={$student->id}";
        $this->actingAs($guardian)->get($url)->assertOk()->assertDontSee('data-fee-card', false);

        $this->actingAs($this->treasurer->user)->post("/treasurer/fee-schedule/{$this->schedule->id}/publish");
        $this->actingAs($guardian)->get($url)->assertOk()
            ->assertSee('2026-2027 fees for Grade 9')
            ->assertSeeInOrder(['Yearly fee', 'due June 2026 with the first instalment', '300,000 Ks', 'Tuition', 'in 4 instalments', '2,600,000 Ks',
                '1st instalment · due June 2026', '260,000 Ks', '2nd instalment · due August 2026', '780,000 Ks', '3rd instalment · due October 2026', '4th instalment · due January 2027',
                'Refundable deposit', 'at registration, new students only', '20,000 Ks',
                // L12: the first payment is the yearly fee plus the first instalment.
                'When to pay', 'June 2026, on registration day', '560,000 Ks', 'yearly fee 300,000 + tuition 260,000',
                'August 2026', '780,000 Ks', 'tuition', 'October 2026', 'January 2027', 'The refundable deposit, for new students only, is paid separately at registration.',
                'Fees are payable between the 1st and the 15th of the month.', 'Discounts', 'Second child: 5% off tuition.', 'Fourth child: no tuition.'])
            // The schedule only: no question flags, and no paid, unpaid or overdue status per instalment.
            ->assertDontSee('FQ6')->assertDontSee('FQ5')->assertDontSee('overdue')->assertDontSee('Overdue')->assertDontSee('Unpaid');

        // The Treasurer edits the notes; families see the new text.
        $this->save(['items' => $this->grid(), 'reason' => 'Notes updated', 'payment_note' => 'Invented: pay by the 10th.', 'discount_notes' => "Invented discount one.\nInvented discount two."]);
        $this->actingAs($guardian)->get($url)->assertOk()->assertSee('Invented: pay by the 10th.')->assertSeeInOrder(['Invented discount one.', 'Invented discount two.'])
            ->assertDontSee('Second child');
        $this->assertSame('payment_note', AuditLog::where('action', 'Updated fee schedule')->sole()->details['changes'][0]['note']);

        $this->actingAs($this->treasurer->user)->post("/treasurer/fee-schedule/{$this->schedule->id}/unpublish");
        $this->actingAs($guardian)->get($url)->assertOk()->assertDontSee('data-fee-card', false);
        $this->assertSame(['Published fee schedule', 'Unpublished fee schedule'],
            AuditLog::where('entity_type', 'FeeSchedule')->whereIn('action', ['Published fee schedule', 'Unpublished fee schedule'])->orderBy('id')->pluck('action')->all());
    }

    public function test_leadership_reads_the_schedule_and_others_are_refused(): void
    {
        foreach (['principal' => 'Principal', 'vp_academic' => 'VP_Academic', 'registrar' => 'Registrar'] as $role => $type) {
            $staff = $this->makeStaff($role, $type, "{$role}@test.local");
            $this->actingAs($staff->user)->get("/{$role}/fee-schedule")->assertOk()
                ->assertSee('Grade 9')->assertSee('2,600,000')->assertDontSee('FQ6')->assertDontSee('Q17')->assertDontSee('Save fees');
            $this->actingAs($staff->user)->put("/treasurer/fee-schedule/{$this->schedule->id}", ['items' => $this->grid()])->assertForbidden();
        }

        $teacher = $this->makeStaff('teacher', 'Teacher', 'teacher@test.local');
        $this->actingAs($teacher->user)->get('/treasurer/fee-schedule')->assertForbidden();
        [$guardian] = $this->guardianOf('2');
        $this->actingAs($guardian)->get('/treasurer/fee-schedule')->assertForbidden();
        $this->actingAs($this->treasurer->user)->get('/treasurer/fee-schedule')->assertOk()
            ->assertSee('Save fees')->assertSee('Publish to families')->assertSee('Kindergarten 1 to Grade 6')->assertDontSee('Reason for the change');
    }
}
