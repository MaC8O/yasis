<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One row (id 1) holding the newest audit entry's id and hash. AuditService locks this row by its
 * primary key before appending, so audit writes take turns without the gap locks that "lock the
 * newest audit row" took: two sign-ins at the same moment deadlocked there (load test, 10 December).
 * The row starts at the current newest entry, so the chain continues unchanged.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_chain_head', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->unsignedBigInteger('last_log_id')->nullable();
            $table->string('hash', 64)->nullable();
            $table->timestamp('updated_at')->nullable();
        });

        $newest = DB::table('audit_logs')->orderByDesc('id')->first(['id', 'hash']);
        DB::table('audit_chain_head')->insert(['id' => 1, 'last_log_id' => $newest?->id, 'hash' => $newest?->hash, 'updated_at' => now()]);
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_chain_head');
    }
};
