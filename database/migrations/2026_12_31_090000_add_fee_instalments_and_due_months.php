<?php

use App\Support\FeeInstalments;
use App\Support\FeeSheet2026;
use Brick\Math\BigDecimal;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * §10, the school's fee documents: tuition instalments become one row each (number, amount,
     * due month) instead of an equal split, and the yearly fee gets its due month (with the first
     * instalment). Existing schedules get the default: four equal instalments due June, August,
     * October and January of their school year (FQ6). Flags: Q17 (Grade 9 tuition) is confirmed;
     * Q18 is answered in part, so tuition now waits on FQ6 (the amounts) and the yearly fee and the
     * deposit on nothing; KG1 tuition (2,400,000 Ks) waits on FQ5.
     */
    public function up(): void
    {
        Schema::create('fee_schedule_instalments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fee_schedule_item_id')->constrained('fee_schedule_items')->restrictOnDelete();
            $table->unsignedTinyInteger('number');
            $table->decimal('amount', 12, 2);
            $table->date('due_month');
            $table->timestamps();
            $table->unique(['fee_schedule_item_id', 'number']);
        });
        Schema::table('fee_schedule_items', function (Blueprint $table) {
            $table->date('due_month')->nullable()->after('new_students_only');
        });

        DB::transaction(function () {
            $now = now();
            $items = DB::table('fee_schedule_items as i')->join('fee_schedules as s', 's.id', '=', 'i.fee_schedule_id')
                ->join('academic_years as y', 'y.id', '=', 's.academic_year_id')->join('grade_levels as g', 'g.id', '=', 'i.grade_level_id')
                ->get(['i.id', 'i.fee_type', 'i.amount', 'i.instalments', 'i.pending_question', 'y.year_label', 'g.code']);
            foreach ($items as $item) {
                $flags = array_values(array_diff($this->flags($item->pending_question), ['Q17', 'Q18']));
                if ($item->fee_type === 'tuition') {
                    foreach (FeeInstalments::defaults($item->year_label, (string) $item->amount, max(1, (int) $item->instalments)) as $row) {
                        DB::table('fee_schedule_instalments')->insert($row + ['fee_schedule_item_id' => $item->id, 'created_at' => $now, 'updated_at' => $now]);
                    }
                    if ($this->flags($item->pending_question) !== []) {
                        // The 2026-2027 sheet's tuition: the amounts wait on FQ6, and KG1's on FQ5 as well.
                        $flags = array_merge($item->code === 'KG1' ? ['FQ5'] : [], ['FQ6'], $flags);
                    }
                }
                DB::table('fee_schedule_items')->where('id', $item->id)->update([
                    'due_month' => $item->fee_type === 'yearly' ? FeeInstalments::dueDate($item->year_label, FeeInstalments::YEARLY_DUE) : null,
                    'pending_question' => $flags === [] ? null : implode(', ', array_unique($flags)),
                ]);
            }
        });
    }

    public function down(): void
    {
        // Refused once the Treasurer has set an instalment to something other than the equal split.
        $items = DB::table('fee_schedule_items')->where('fee_type', 'tuition')->get(['id', 'amount']);
        foreach ($items as $item) {
            $rows = DB::table('fee_schedule_instalments')->where('fee_schedule_item_id', $item->id)->orderBy('number')->pluck('amount')
                ->map(fn ($a) => (string) BigDecimal::of((string) $a)->toScale(0))->all();
            if ($rows !== [] && $rows !== FeeInstalments::split((string) $item->amount, count($rows))) {
                throw new RuntimeException('Not rolled back: the Treasurer has set instalment amounts that differ from an equal split, and rolling back would lose them.');
            }
        }

        DB::transaction(function () {
            foreach (DB::table('fee_schedule_items')->where('fee_type', 'tuition')->get(['id']) as $item) {
                DB::table('fee_schedule_items')->where('id', $item->id)
                    ->update(['instalments' => max(1, DB::table('fee_schedule_instalments')->where('fee_schedule_item_id', $item->id)->count())]);
            }
            // The 2026-2027 sheet's flags as they were.
            $yearId = DB::table('academic_years')->where('year_label', FeeSheet2026::YEAR_LABEL)->value('id');
            $scheduleId = $yearId ? DB::table('fee_schedules')->where('academic_year_id', $yearId)->value('id') : null;
            if ($scheduleId) {
                $items = DB::table('fee_schedule_items as i')->join('grade_levels as g', 'g.id', '=', 'i.grade_level_id')
                    ->where('i.fee_schedule_id', $scheduleId)->get(['i.id', 'i.fee_type', 'i.pending_question', 'g.code']);
                foreach ($items as $item) {
                    $answered = array_values(array_diff($this->flags($item->pending_question), ['FQ5', 'FQ6']));
                    $wasFlagged = $item->fee_type !== 'tuition' || in_array('FQ6', $this->flags($item->pending_question), true);
                    if ($wasFlagged || $answered !== []) {
                        $old = $item->fee_type === 'tuition' && $item->code === '9' ? ['Q17', 'Q18'] : ['Q18'];
                        DB::table('fee_schedule_items')->where('id', $item->id)->update(['pending_question' => implode(', ', array_unique(array_merge($old, $answered)))]);
                    }
                }
            }
        });

        Schema::table('fee_schedule_items', function (Blueprint $table) {
            $table->dropColumn('due_month');
        });
        Schema::dropIfExists('fee_schedule_instalments');
    }

    /** @return list<string> */
    private function flags(?string $value): array
    {
        return array_values(array_filter(array_map('trim', explode(',', (string) $value))));
    }
};
