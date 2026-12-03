<?php

use App\Services\Sun\SunFamilyStatements;
use App\Services\Sun\SunLinks;
use App\Support\FeeInstalments;
use App\Support\LeaveYear;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The school's answers to the letter of 2 December 2026 (sdp_doc/YASIS_School_Answers_2.md) that
 * change settings and data. Results (L3, L5, L7), subject attendance (L2) and payroll (L17) come later.
 *
 * - L1, L14: confirmed defaults, flags cleared (FQ1, FQ8). L9: registrar_review = require.
 * - L4: Grade 10 has no Computer. The offering is retired (archived, not deleted); frozen results
 *   keep their own copy of the curriculum.
 * - L11, L12: the 2026-2027 tuition instalments become the school's amounts, flags FQ5 and FQ6
 *   cleared. A grade whose tuition total isn't the school's is left as it is and reported.
 * - L18: "Annual" leave becomes "Personal"; Personal 5 and Sick 5, the types' L18 flag cleared
 *   (the leave year stays open). This leave year's balances move to 5 unless HR adjusted them by
 *   hand; where more than 5 days are already taken or asked for, the allocation is what's taken
 *   (0 left) and the staff member is listed.
 * - L15: names are compared without a grade tag; a name change is a warning by default
 *   (`fees.sun_name_change` = warn). Held reviews that match once the tag is stripped are closed
 *   as the same student; the others become warnings.
 * - T7: 1000285005 is a student in 2026-2027, so the control-account setting is emptied if it
 *   still holds that old default. Past imports keep their flags; the next import follows the rule.
 * - L16: published statements get each line's typed date and reference, the year's first day and
 *   the "as of" date (when Sun printed the listing).
 *
 * What was changed is kept in the setting `migration.school_answers_2` so that down() can put it back.
 */
return new class extends Migration
{
    private const UNDO = 'migration.school_answers_2';

    private const OLD_CONTROL = '1000285005';

    private array $undo = [];

    public function up(): void
    {
        $now = now();

        // L1, L14, L9.
        $this->undo['rules'] = DB::table('report_rules')->whereIn('key', ['excused_absences', 'outstanding_fees_check', 'registrar_review'])
            ->get(['key', 'value', 'pending_question'])->map(fn ($r) => (array) $r)->all();
        DB::table('report_rules')->whereIn('key', ['excused_absences', 'outstanding_fees_check'])->update(['pending_question' => null, 'updated_at' => $now]);
        DB::table('report_rules')->where('key', 'registrar_review')->update(['value' => 'require', 'pending_question' => null, 'updated_at' => $now]);

        // L4: Grade 10 Computer.
        $comp = DB::table('subject_offerings as o')->join('grade_levels as g', 'g.id', '=', 'o.grade_level_id')->join('subjects as s', 's.id', '=', 'o.subject_id')
            ->where('g.code', '10')->where('s.code', 'COMP')->first(['o.id', 'o.archived_at', 'o.pending_question']);
        if ($comp) {
            $this->undo['comp'] = (array) $comp;
            DB::table('subject_offerings')->where('id', $comp->id)->update(['archived_at' => $comp->archived_at ?? $now, 'pending_question' => null, 'updated_at' => $now]);
        }

        $this->fees($now);
        $this->leave($now);
        $this->ledger($now);

        DB::table('system_settings')->updateOrInsert(['key' => self::UNDO], ['value' => json_encode($this->undo), 'created_at' => $now, 'updated_at' => $now]);
    }

    /** L11, L12: the school's 2026-2027 instalments. */
    private function fees($now): void
    {
        $yearId = DB::table('academic_years')->where('year_label', '2026-2027')->value('id');
        $scheduleId = $yearId ? DB::table('fee_schedules')->where('academic_year_id', $yearId)->value('id') : null;
        if (! $scheduleId) {
            return;
        }
        $items = DB::table('fee_schedule_items as i')->join('grade_levels as g', 'g.id', '=', 'i.grade_level_id')
            ->where('i.fee_schedule_id', $scheduleId)->get(['i.id', 'i.fee_type', 'i.amount', 'i.pending_question', 'g.code']);
        $skipped = [];
        foreach ($items as $item) {
            $flags = array_values(array_filter(array_map('trim', explode(',', (string) $item->pending_question)), fn ($q) => $q !== '' && ! in_array($q, ['FQ5', 'FQ6'], true)));
            $changes = [];
            if ($item->fee_type === 'tuition') {
                $rows = DB::table('fee_schedule_instalments')->where('fee_schedule_item_id', $item->id)->orderBy('number')->get(['id', 'number', 'amount', 'due_month']);
                $school = FeeInstalments::school2026((string) $item->code, (string) $item->amount);
                if (! $school || $rows->count() !== 4) {
                    $skipped[] = "Grade {$item->code}: tuition ".number_format((float) $item->amount).' Ks in '.$rows->count().' instalments';

                    continue; // flags stay: the school's amounts don't fit this row
                }
                $this->undo['instalments'][] = $rows->map(fn ($r) => (array) $r)->all();
                foreach ($rows as $i => $row) {
                    DB::table('fee_schedule_instalments')->where('id', $row->id)->update(['amount' => $school[$i]['amount'], 'due_month' => $school[$i]['due_month'], 'updated_at' => $now]);
                }
            }
            $flag = $flags ? implode(', ', $flags) : null;
            if ($flag !== $item->pending_question) {
                $this->undo['fee_flags'][$item->id] = $item->pending_question;
                DB::table('fee_schedule_items')->where('id', $item->id)->update(['pending_question' => $flag, 'updated_at' => $now]);
            }
        }
        $this->say('L12: tuition instalments left as they were (the total isn\'t the school\'s)', $skipped);
    }

    /** L18: Personal 5, Sick 5; this leave year's balances moved to the new defaults. */
    private function leave($now): void
    {
        $types = DB::table('leave_types')->whereIn('name', ['Annual', 'Personal', 'Sick'])->get(['id', 'name', 'default_days', 'pending_question']);
        if ($types->isEmpty()) {
            return;
        }
        $this->undo['leave_types'] = $types->map(fn ($t) => (array) $t)->all();
        DB::table('leave_types')->where('name', 'Annual')->update(['name' => 'Personal', 'updated_at' => $now]);
        DB::table('leave_types')->whereIn('id', $types->pluck('id'))->update(['default_days' => 5, 'pending_question' => null, 'updated_at' => $now]);

        $year = LeaveYear::current();
        $label = LeaveYear::label($year);
        // Adjusted by hand: HR's "Adjusted leave allocation" entries for this leave year (the type under either name).
        $adjusted = [];
        foreach (DB::table('audit_logs')->where('action', 'Adjusted leave allocation')->get(['entity_id', 'details']) as $log) {
            $d = json_decode((string) $log->details, true) ?: [];
            if ((string) ($d['year'] ?? '') === $label) {
                $name = ($d['leave_type'] ?? '') === 'Annual' ? 'Personal' : ($d['leave_type'] ?? '');
                $adjusted[$log->entity_id.'|'.$name] = true;
            }
        }
        $names = $types->mapWithKeys(fn ($t) => [$t->id => $t->name === 'Annual' ? 'Personal' : $t->name]);
        $over = [];
        $kept = 0;
        $balances = DB::table('leave_balances as b')->join('staff_profiles as s', 's.id', '=', 'b.staff_id')->leftJoin('users as u', 'u.id', '=', 's.id')
            ->where('b.year', $year)->whereIn('b.leave_type_id', $types->pluck('id'))
            ->get(['b.id', 'b.staff_id', 'b.leave_type_id', 'b.allocated', 'b.used', 'b.pending', 's.staff_id_number', 'u.name']);
        foreach ($balances as $b) {
            $type = $names[$b->leave_type_id];
            if (isset($adjusted[$b->staff_id.'|'.$type])) {
                $kept++;

                continue;
            }
            $taken = $b->used + $b->pending;
            $to = max(5, $taken);
            if ($taken > 5) {
                $over[] = "{$b->staff_id_number} ".($b->name ?? '').": {$type} {$taken} days taken or asked for, allocation {$taken}";
            }
            if ($to !== (int) $b->allocated) {
                $this->undo['balances'][$b->id] = (int) $b->allocated;
                DB::table('leave_balances')->where('id', $b->id)->update(['allocated' => $to, 'updated_at' => $now]);
            }
        }
        $this->say("L18: leave year {$label}: more than 5 days already taken or asked for (0 left)", $over);
        if ($kept) {
            $this->say("L18: leave year {$label}: {$kept} ".($kept === 1 ? 'balance' : 'balances').' adjusted by HR kept as they are', []);
        }
    }

    /** T7, L15, L16. */
    private function ledger($now): void
    {
        $control = DB::table('system_settings')->where('key', 'fees.sun_control_account')->value('value');
        if ($control === self::OLD_CONTROL) {
            $this->undo['control'] = $control;
            DB::table('system_settings')->where('key', 'fees.sun_control_account')->update(['value' => '', 'updated_at' => $now]);
        }
        if (! DB::table('system_settings')->where('key', 'fees.sun_name_change')->exists()) {
            DB::table('system_settings')->insert(['key' => 'fees.sun_name_change', 'value' => 'warn', 'created_at' => $now, 'updated_at' => $now]);
            $this->undo['name_change_added'] = true;
        }

        // Held name changes: closed as the same student if only the grade tag differs, else a warning.
        $reassign = [];
        foreach (DB::table('sun_account_reviews')->where('status', 'pending')->get() as $review) {
            $this->undo['reviews'][$review->id] = (array) $review;
            if (SunLinks::sameName($review->previous_name, $review->printed_name)) {
                DB::table('sun_account_reviews')->where('id', $review->id)->update(['status' => 'same', 'resolved_at' => $now, 'updated_at' => $now]);
                DB::table('sun_account_links')->where('sun_account_id', $review->sun_account_id)->whereNull('voided_at')
                    ->where('from_fiscal_year', '<=', $review->fiscal_year)
                    ->where(fn ($q) => $q->whereNull('to_fiscal_year')->orWhere('to_fiscal_year', '>=', $review->fiscal_year))
                    ->update(['accepted_name' => $review->printed_name, 'updated_at' => $now]);
            } else {
                DB::table('sun_account_reviews')->where('id', $review->id)->update(['status' => 'warning', 'updated_at' => $now]);
            }
            $reassign[] = [$review->sun_account_id, $review->fiscal_year];
        }
        foreach ($reassign as [$accountId, $fy]) {
            app(SunFamilyStatements::class)->reassign($accountId, $fy);
        }

        // L16: typed dates, references and the dates of the statement's first and last rows.
        $firstMonth = max(1, min(12, (int) (DB::table('system_settings')->where('key', 'fees.sun_period_one_month')->value('value') ?? 4)));
        DB::table('sun_family_statements')->orderBy('id')->chunkById(200, function ($statements) use ($firstMonth) {
            $batches = \App\Models\SunImportBatch::whereIn('id', $statements->pluck('batch_id')->unique())->get()->keyBy('id');
            foreach ($statements as $statement) {
                $content = json_decode($statement->content, true);
                if (! is_array($content) || isset($content['as_of'])) {
                    continue;
                }
                $ids = collect([...$content['lines'], ...$content['hidden']])->pluck('id');
                $lines = DB::table('sun_ledger_lines')->whereIn('id', $ids)->get(['id', 'txn_date', 'reference'])->keyBy('id');
                foreach (['lines', 'hidden'] as $key) {
                    $content[$key] = array_map(fn ($l) => $l + ['date' => $lines[$l['id']]->txn_date ?? null, 'reference' => $lines[$l['id']]->reference ?? null], $content[$key]);
                }
                $content['year_start'] = \App\Services\Sun\SunPeriods::month(1, (int) $statement->fiscal_year, $firstMonth);
                $content['as_of'] = isset($batches[$statement->batch_id]) ? SunFamilyStatements::asOf($batches[$statement->batch_id]) : null;
                DB::table('sun_family_statements')->where('id', $statement->id)->update(['content' => json_encode($content)]);
            }
        });
    }

    public function down(): void
    {
        $undo = json_decode((string) DB::table('system_settings')->where('key', self::UNDO)->value('value'), true) ?: [];
        $now = now();

        foreach ($undo['rules'] ?? [] as $rule) {
            DB::table('report_rules')->where('key', $rule['key'])->update(['value' => $rule['value'], 'pending_question' => $rule['pending_question'], 'updated_at' => $now]);
        }
        if ($comp = $undo['comp'] ?? null) {
            DB::table('subject_offerings')->where('id', $comp['id'])->update(['archived_at' => $comp['archived_at'], 'pending_question' => $comp['pending_question'], 'updated_at' => $now]);
        }
        foreach ($undo['instalments'] ?? [] as $rows) {
            foreach ($rows as $row) {
                DB::table('fee_schedule_instalments')->where('id', $row['id'])->update(['amount' => $row['amount'], 'due_month' => $row['due_month'], 'updated_at' => $now]);
            }
        }
        foreach ($undo['fee_flags'] ?? [] as $id => $flag) {
            DB::table('fee_schedule_items')->where('id', $id)->update(['pending_question' => $flag, 'updated_at' => $now]);
        }
        foreach ($undo['leave_types'] ?? [] as $type) {
            DB::table('leave_types')->where('id', $type['id'])->update(['name' => $type['name'], 'default_days' => $type['default_days'], 'pending_question' => $type['pending_question'], 'updated_at' => $now]);
        }
        foreach ($undo['balances'] ?? [] as $id => $allocated) {
            DB::table('leave_balances')->where('id', $id)->update(['allocated' => $allocated, 'updated_at' => $now]);
        }
        if (isset($undo['control'])) {
            DB::table('system_settings')->where('key', 'fees.sun_control_account')->update(['value' => $undo['control'], 'updated_at' => $now]);
        }
        if ($undo['name_change_added'] ?? false) {
            DB::table('system_settings')->where('key', 'fees.sun_name_change')->delete();
        }
        foreach ($undo['reviews'] ?? [] as $id => $review) {
            DB::table('sun_account_reviews')->where('id', $id)->update(['status' => $review['status'], 'resolved_at' => $review['resolved_at'], 'resolved_by' => $review['resolved_by'], 'updated_at' => $now]);
            DB::table('sun_account_links')->where('sun_account_id', $review['sun_account_id'])->whereNull('voided_at')
                ->where('accepted_name', $review['printed_name'])->update(['accepted_name' => $review['previous_name'], 'updated_at' => $now]);
        }
        foreach ($undo['reviews'] ?? [] as $review) {
            app(SunFamilyStatements::class)->reassign($review['sun_account_id'], $review['fiscal_year']);
        }
        // The statements' added keys (date, reference, year_start, as_of) are left: older code ignores them.
        DB::table('system_settings')->where('key', self::UNDO)->delete();
    }

    private function say(string $title, array $lines): void
    {
        if (! app()->runningInConsole() || app()->runningUnitTests() || (! $lines && ! str_contains($title, 'kept'))) {
            return;
        }
        echo "  {$title}".($lines ? ':' : '').PHP_EOL;
        foreach ($lines as $line) {
            echo "    - {$line}".PHP_EOL;
        }
    }
};
