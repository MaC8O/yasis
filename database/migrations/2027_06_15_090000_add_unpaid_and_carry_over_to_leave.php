<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Leave beyond the rules (defence question, 16 December 2026). Each new rule is a setting whose
     * default keeps today's behaviour, flagged until the school answers.
     *
     * - leave_types.limited: a yearly number of days (true, as before) or no limit (Unpaid). This
     *   replaces the name check `name !== 'Unpaid'`.
     * - leave_types.enabled: whether staff can ask for the type. Every existing type stays on, so an
     *   Unpaid type that already exists stays on; flagged L20. Where there is no Unpaid type, one is
     *   created, switched off (a new install).
     * - leave_types.carry_over_days: unused days carried into the next leave year, default 0
     *   (today: nothing is carried). Flagged L21 by the `leave_carry_over_confirmed` setting.
     * - leave_balances.carried: the days carried in, already counted in `allocated` and kept only to
     *   show "5 + 2 carried". Null while the row's leave year hasn't started (the carry is worked
     *   out once it has). Existing rows get 0: nothing already recorded changes.
     * - leave_requests.split_of_id: the second half of a split request (Sick + Unpaid) points at
     *   the first.
     */
    public function up(): void
    {
        Schema::table('leave_types', function (Blueprint $table) {
            $table->boolean('limited')->default(true)->after('is_paid');
            $table->boolean('enabled')->default(true)->after('limited');
            $table->unsignedSmallInteger('carry_over_days')->default(0)->after('default_days');
        });
        Schema::table('leave_balances', function (Blueprint $table) {
            $table->smallInteger('carried')->nullable()->default(0)->after('allocated');
        });
        Schema::table('leave_requests', function (Blueprint $table) {
            $table->foreignId('split_of_id')->nullable()->after('leave_type_id')->constrained('leave_requests')->nullOnDelete();
        });

        $now = now();
        if (DB::table('leave_types')->where('name', 'Unpaid')->exists()) {
            DB::table('leave_types')->where('name', 'Unpaid')->update(['limited' => false, 'enabled' => true, 'default_days' => null, 'pending_question' => 'L20', 'updated_at' => $now]);
        } else {
            DB::table('leave_types')->insert(['name' => 'Unpaid', 'is_paid' => false, 'limited' => false, 'enabled' => false,
                'default_days' => null, 'pending_question' => 'L20', 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        DB::table('leave_types')->where('name', 'Unpaid')->where('pending_question', 'L20')->update(['pending_question' => null]);
        DB::table('system_settings')->where('key', 'leave_carry_over_confirmed')->delete();
        Schema::table('leave_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('split_of_id');
        });
        Schema::table('leave_balances', fn (Blueprint $table) => $table->dropColumn('carried'));
        Schema::table('leave_types', fn (Blueprint $table) => $table->dropColumn(['limited', 'enabled', 'carry_over_days']));
    }
};
