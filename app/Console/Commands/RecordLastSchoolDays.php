<?php

namespace App\Console\Commands;

use App\Exceptions\ActionRefused;
use App\Models\Student;
use App\Models\User;
use App\Services\StudentLeavingService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * For an installation where students were marked Transferred or Graduated before last school days were
 * recorded. Takes the day from the audit log's entry. Prints counts only, never a name, and changes
 * nothing until it is confirmed.
 */
class RecordLastSchoolDays extends Command
{
    protected $signature = 'students:record-last-days
        {--actor= : Email of the Registrar or Admin the change is recorded under}
        {--confirm : Record them without asking (for a host with no interactive terminal)}';

    protected $description = 'Record the last school day of students who left before it was recorded, from the audit log';

    public function handle(StudentLeavingService $leavings): int
    {
        $found = StudentLeavingService::withoutLastDay()->orderBy('id')->get([...Student::BASIC, 'admission_date']);
        $days = [];
        $counts = ['no_entry' => 0, 'not_possible' => 0];
        foreach ($found as $student) {
            $entry = $leavings->dayFromAudit($student);
            if (! $entry) {
                $counts['no_entry']++;
            } elseif ($leavings->dateProblem($student, Carbon::parse($entry[0]))) {
                $counts['not_possible']++;
            } else {
                $days[$student->id] = $entry;
            }
        }

        $this->table(['Students marked as left with no last school day', $found->count()], [
            ['The day is in the audit log: can be recorded', count($days)],
            ['No audit entry: the Registrar adds the day', $counts['no_entry']],
            ["The entry's day can't be right: the Registrar adds the day", $counts['not_possible']],
        ]);
        if ($days === []) {
            $this->info('Nothing to record.');

            return self::SUCCESS;
        }
        $this->line('Each one: their class place becomes Left, attendance after that day no longer counts, and they have no position in an open term they left before its last day. Locked terms don\'t change.');

        $actor = User::where('email', (string) $this->option('actor'))->where('status', 'Active')->first();
        if (! $actor || ! $actor->hasAnyRole(['registrar', 'admin'])) {
            $this->warn('Nothing was changed. To record them, run it again with --actor and the email of an active Registrar or Admin; the change is audited under it.');

            return $this->option('confirm') ? self::FAILURE : self::SUCCESS;
        }
        if (! $this->option('confirm') && ! $this->confirm('Record the last school day of '.count($days).' '.(count($days) === 1 ? 'student' : 'students').'?')) {
            $this->info('Nothing was changed.');

            return self::SUCCESS;
        }

        $done = 0;
        foreach ($days as $id => [$day, $entry]) {
            try {
                // One transaction each, checked again under a lock: someone may have added the day by hand since.
                $leavings->recordLastDay($actor, $found->find($id), Carbon::parse($day), ['audit_entry' => $entry]);
                $done++;
            } catch (ActionRefused) {
                $counts['not_possible']++;
            }
        }
        $this->info("Recorded: {$done}. Left for the Registrar: ".array_sum($counts).'.');

        return self::SUCCESS;
    }
}
