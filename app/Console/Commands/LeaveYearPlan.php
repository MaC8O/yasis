<?php

namespace App\Console\Commands;

use App\Services\LeaveYearSwitch;
use Illuminate\Console\Command;

/**
 * C3: the dry run of the switch to the school leave year. Reads only; prints which requests move,
 * which balances change or are created, and anything that would stop the migration. Run it on a
 * server before deploying the migration. Staff appear by staff number, never by name.
 */
class LeaveYearPlan extends Command
{
    protected $signature = 'leave:school-year-plan';

    protected $description = 'Dry run: what switching the leave year to the school year would change (changes nothing)';

    public function handle(LeaveYearSwitch $switch): int
    {
        $plan = $switch->plan();
        foreach ($switch->describe($plan) as $line) {
            $this->line($line);
        }

        return $plan['stops'] ? self::FAILURE : self::SUCCESS;
    }
}
