<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The school's 2026-2027 fee sheet (sdp_doc/YASIS_Academic_and_Fee_Rules.md §10), loaded into
 * fee_schedules / fee_schedule_items by the data migration (when the school year exists) and by
 * the seeder (on a fresh seed, where the year is created after the migrations). Plain DB queries,
 * so the migration doesn't depend on the models.
 */
final class FeeSheet2026
{
    public const YEAR_LABEL = '2026-2027';

    /** Level code => [yearly fee, tuition for the year]. */
    private const AMOUNTS = [
        'KG1' => [250000, 2400000], 'KG2' => [250000, 2400000],
        '1' => [250000, 2400000], '2' => [250000, 2400000], '3' => [250000, 2400000], '4' => [250000, 2400000],
        '5' => [250000, 2550000], '6' => [250000, 2550000],
        '7' => [300000, 2550000], '8' => [300000, 2550000],
        '9' => [300000, 2600000], // grouped with Grades 11-12 on the sheet (Q17, confirmed)
        '10' => [300000, 2500000],
        '11' => [300000, 2600000], '12' => [300000, 2600000],
    ];

    private const DEPOSIT = 20000;

    private const INSTALMENTS = 4;

    /**
     * Create the 2026-2027 schedule, unpublished, for the school year with that label. Returns the
     * schedule's id, or null when the year doesn't exist or already has a schedule.
     */
    public static function load(): ?int
    {
        $yearId = DB::table('academic_years')->where('year_label', self::YEAR_LABEL)->value('id');
        if (! $yearId || DB::table('fee_schedules')->where('academic_year_id', $yearId)->exists()) {
            return null;
        }

        $now = now();
        // Run by the phase 8a migration too, before the instalment table and the notes exist: then the
        // sheet is written as 8a had it, and the later migration converts it.
        $current = Schema::hasTable('fee_schedule_instalments');
        if (! $current) {
            return self::loadAsIn8a($yearId, $now);
        }
        $scheduleId = DB::table('fee_schedules')->insertGetId([
            'academic_year_id' => $yearId, 'currency' => 'MMK', 'created_at' => $now, 'updated_at' => $now,
            'payment_note' => FeeInstalments::PAYMENT_NOTE, 'discount_notes' => FeeInstalments::DISCOUNT_NOTES,
        ]);

        $levels = DB::table('grade_levels')->whereIn('code', array_keys(self::AMOUNTS))->pluck('id', 'code');
        foreach ($levels as $code => $levelId) {
            [$yearly, $tuition] = self::AMOUNTS[$code];
            $base = ['fee_schedule_id' => $scheduleId, 'grade_level_id' => $levelId, 'created_at' => $now, 'updated_at' => $now];
            // The yearly fee is due with the first instalment (June); the deposit at registration, new students only.
            DB::table('fee_schedule_items')->insert($base + ['fee_type' => 'yearly', 'amount' => $yearly, 'instalments' => 1, 'new_students_only' => false,
                'due_month' => FeeInstalments::dueDate(self::YEAR_LABEL, FeeInstalments::YEARLY_DUE), 'pending_question' => null]);
            // Tuition: four instalments due June, August, October and January, split equally until the school gives the
            // 2026-2027 amounts (FQ6). KG1's 2,400,000 Ks is from the final fee sheet; the spreadsheet's rate gives 1,600,000 (FQ5).
            $tuitionId = DB::table('fee_schedule_items')->insertGetId($base + ['fee_type' => 'tuition', 'amount' => $tuition, 'instalments' => self::INSTALMENTS,
                'new_students_only' => false, 'due_month' => null, 'pending_question' => (string) $code === 'KG1' ? 'FQ5, FQ6' : 'FQ6']);
            foreach (FeeInstalments::defaults(self::YEAR_LABEL, (string) $tuition, self::INSTALMENTS) as $row) {
                DB::table('fee_schedule_instalments')->insert($row + ['fee_schedule_item_id' => $tuitionId, 'created_at' => $now, 'updated_at' => $now]);
            }
            DB::table('fee_schedule_items')->insert($base + ['fee_type' => 'deposit', 'amount' => self::DEPOSIT, 'instalments' => 1, 'new_students_only' => true,
                'due_month' => null, 'pending_question' => null]);
        }

        return $scheduleId;
    }

    /** The 2026-2027 sheet as phase 8a loaded it: equal instalments by count, every row flagged Q18 (Grade 9 tuition Q17 too). */
    private static function loadAsIn8a(int $yearId, $now): int
    {
        $scheduleId = DB::table('fee_schedules')->insertGetId(['academic_year_id' => $yearId, 'currency' => 'MMK', 'created_at' => $now, 'updated_at' => $now]);
        $levels = DB::table('grade_levels')->whereIn('code', array_keys(self::AMOUNTS))->pluck('id', 'code');
        $rows = [];
        foreach ($levels as $code => $levelId) {
            [$yearly, $tuition] = self::AMOUNTS[$code];
            $base = ['fee_schedule_id' => $scheduleId, 'grade_level_id' => $levelId, 'created_at' => $now, 'updated_at' => $now];
            $rows[] = $base + ['fee_type' => 'yearly', 'amount' => $yearly, 'instalments' => 1, 'new_students_only' => false, 'pending_question' => 'Q18'];
            $rows[] = $base + ['fee_type' => 'tuition', 'amount' => $tuition, 'instalments' => self::INSTALMENTS, 'new_students_only' => false,
                'pending_question' => (string) $code === '9' ? 'Q17, Q18' : 'Q18'];
            $rows[] = $base + ['fee_type' => 'deposit', 'amount' => self::DEPOSIT, 'instalments' => 1, 'new_students_only' => true, 'pending_question' => 'Q18'];
        }
        DB::table('fee_schedule_items')->insert($rows);

        return $scheduleId;
    }
}
