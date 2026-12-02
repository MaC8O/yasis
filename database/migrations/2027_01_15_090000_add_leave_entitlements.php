<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Phase 10c: leave entitlements and reminders.
     *
     * - leave_types.default_days: the yearly entitlement new balances start from (null: no balance
     *   is kept, as for Unpaid). Existing types get the seeder's figures (Annual 12, Sick 10),
     *   flagged L18 until the school gives its own.
     * - leave_balances.low_balance_notified_at: the low-balance reminder is sent once per staff
     *   member, type and leave year.
     *
     * Existing balances and requests are untouched. The leave year (`leave_year`) and the
     * low-balance number (`leave_low_balance_days`) are system settings with defaults in code.
     */
    public function up(): void
    {
        Schema::table('leave_types', function (Blueprint $table) {
            $table->unsignedSmallInteger('default_days')->nullable()->after('is_paid');
            $table->string('pending_question', 20)->nullable()->after('default_days');
        });
        Schema::table('leave_balances', function (Blueprint $table) {
            $table->dateTime('low_balance_notified_at')->nullable()->after('used');
        });

        foreach (['Annual' => 12, 'Sick' => 10] as $name => $days) {
            DB::table('leave_types')->where('name', $name)->update(['default_days' => $days, 'pending_question' => 'L18']);
        }
    }

    public function down(): void
    {
        Schema::table('leave_balances', fn (Blueprint $table) => $table->dropColumn('low_balance_notified_at'));
        Schema::table('leave_types', fn (Blueprint $table) => $table->dropColumn(['default_days', 'pending_question']));
    }
};
