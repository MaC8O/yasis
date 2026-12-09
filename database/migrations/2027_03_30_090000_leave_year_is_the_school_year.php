<?php

use App\Models\SystemSetting;
use App\Services\LeaveYearSwitch;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * C3 (L18, answered 9 December 2026): the leave year is the school year, from each school year's
 * start date (or its first term's start) to the day before the next one. Balances reset each
 * school year; HR's allocations are kept. See App\Services\LeaveYearSwitch.
 *
 * It prints the dry run first (the same lines as `php artisan leave:school-year-plan`), then
 * applies it. It STOPS, changing nothing, when a leave request starts before every school year,
 * two school years start in the same calendar year, or a balance would go below zero.
 *
 * Rolling back restores the balances it changed, removes the ones it created while they are still
 * as it left them (it refuses otherwise), and puts the settings back.
 */
return new class extends Migration
{
    private const UNDO = 'leave_year_switch_undo';

    public function up(): void
    {
        $switch = app(LeaveYearSwitch::class);
        $plan = $switch->plan();
        if (! app()->runningUnitTests()) {
            foreach ($switch->describe($plan) as $line) {
                echo '  '.$line.PHP_EOL;
            }
        }
        $applied = $switch->apply(); // throws on a stop, before any change
        SystemSetting::set(self::UNDO, json_encode($applied['undo']));
    }

    public function down(): void
    {
        $undo = json_decode((string) SystemSetting::get(self::UNDO, ''), true);
        if (! $undo) {
            return;
        }
        DB::transaction(function () use ($undo) {
            foreach ($undo['created'] as $id) {
                $row = DB::table('leave_balances')->where('id', $id)->first();
                if ($row && ($row->used > 0 || $row->pending > 0) && ! $this->createdAsIs($row)) {
                    throw new RuntimeException("Refused: leave balance #{$id} was created by this migration and has been used since. Roll back by restoring the database dump instead.");
                }
            }
            DB::table('leave_balances')->whereIn('id', $undo['created'])->delete();
            foreach ($undo['changed'] as $id => $before) {
                DB::table('leave_balances')->where('id', $id)->update($before + ['updated_at' => now()]);
            }
            foreach ($undo['settings'] as $key => $value) {
                $value === null ? DB::table('system_settings')->where('key', $key)->delete() : SystemSetting::set($key, $value);
            }
            DB::table('system_settings')->where('key', self::UNDO)->delete();
        });
    }

    /** Only the days the migration moved there: no request has been added since it ran. */
    private function createdAsIs(object $row): bool
    {
        return (string) $row->created_at === (string) $row->updated_at;
    }
};
