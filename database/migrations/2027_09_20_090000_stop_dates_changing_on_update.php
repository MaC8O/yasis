<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Five dates that must never change by themselves. MariaDB before 10.10 (and any server with
 * explicit_defaults_for_timestamp off) gives the first NOT NULL timestamp of a table "ON UPDATE
 * current_timestamp()", so unlocking a term also moved its lock date, and withdrawing a release its
 * release date. Only the definition changes; no stored value does.
 *
 * Only where the column has it: on MariaDB 12 (staging) there is nothing to do, and `--pretend` shows
 * no ALTER on any server, because it doesn't run the check. The DEFAULT must be written out: a plain
 * `timestamp not null` (also what ->change() writes) would bring ON UPDATE back.
 */
return new class extends Migration
{
    private const DATES = [
        'result_freezes' => 'frozen_at',                 // when results were locked
        'report_acknowledgements' => 'acknowledged_at',  // confirmed, reviewed, released or acknowledged
        'archived_accounts' => 'archived_at',            // when an account was archived
        'term_reopenings' => 'requested_at',             // when a reopen was requested
        'report_card_revisions' => 'revised_at',         // when a card was revised
    ];

    public function up(): void
    {
        foreach (self::DATES as $table => $column) {
            $changesItself = DB::select("SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE()
                AND table_name = ? AND column_name = ? AND extra LIKE '%on update%'", [$table, $column]);
            if ($changesItself) {
                DB::statement("ALTER TABLE {$table} MODIFY {$column} TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP");
            }
        }
    }

    public function down(): void
    {
        // Nothing: putting ON UPDATE back would bring the fault back.
    }
};
