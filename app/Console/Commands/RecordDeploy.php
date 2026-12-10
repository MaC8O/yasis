<?php

namespace App\Console\Commands;

use App\Support\DeployRecord;
use Illuminate\Console\Command;

/** A deploy step (sdp_doc/staging-deploy.md): records the time and commit for System Settings. */
class RecordDeploy extends Command
{
    protected $signature = 'deploy:record';

    protected $description = 'Record this deploy (time and commit) for System Settings › System information';

    public function handle(): int
    {
        $record = DeployRecord::write();
        $this->info('Deploy recorded: '.($record['commit'] ? substr($record['commit'], 0, 7) : 'no commit found').' at '.$record['recorded_at']);

        return self::SUCCESS;
    }
}
