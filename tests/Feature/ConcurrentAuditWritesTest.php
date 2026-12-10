<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Services\AuditIntegrityService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\MakesPortalAccounts;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * Audit entries written at the same moment by separate processes all succeed and keep one
 * unbroken hash chain. Before the chain-head row, two writes at once could deadlock (the 10-user
 * load test on 10 December: three sign-ins failed with a 500).
 *
 * The writers are real processes, so they only see committed data: this test runs without the
 * usual wrapping transaction and removes what it wrote at the end.
 */
class ConcurrentAuditWritesTest extends TestCase
{
    use MakesPortalAccounts;
    use RefreshDatabase;
    use SeedsCoreData;

    /** No wrapping transaction: the child processes must see the account and the chain head. */
    protected $connectionsToTransact = [];

    private const WRITERS = 4;

    private const EACH = 25;

    public function test_concurrent_audit_writes_neither_fail_nor_fork_the_chain(): void
    {
        $rolesBefore = DB::table('roles')->pluck('id')->all();
        $this->seedRoles();
        $startId = (int) AuditLog::max('id');
        $head = DB::table('audit_chain_head')->where('id', 1)->first();
        $user = $this->makeAccount('teacher', 'concurrent.audit@test.local');

        try {
            $startAt = (int) (microtime(true) * 1000) + 1500;
            $procs = [];
            for ($w = 1; $w <= self::WRITERS; $w++) {
                $cmd = [PHP_BINARY, base_path('tests/fixtures/concurrent-audit-writer.php'), (string) $user->id, (string) self::EACH, (string) $startAt, "w{$w}"];
                $proc = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path());
                $this->assertIsResource($proc);
                $procs[] = [$proc, $pipes];
            }
            $results = [];
            foreach ($procs as [$proc, $pipes]) {
                $out = stream_get_contents($pipes[1]);
                $err = stream_get_contents($pipes[2]);
                fclose($pipes[1]);
                fclose($pipes[2]);
                $this->assertSame(0, proc_close($proc), "writer failed: {$err}");
                $results[] = json_decode($out, true) ?? ['raw' => $out, 'stderr' => $err];
            }

            foreach ($results as $r) {
                $this->assertSame([], $r['errors'] ?? ['no result: '.json_encode($r)], 'writer '.($r['label'] ?? '?').' had errors');
                $this->assertSame(self::EACH, $r['written']);
            }
            $this->assertSame(self::WRITERS * self::EACH, AuditLog::where('id', '>', $startId)->where('action', 'Concurrent audit test')->count());

            // One unbroken chain: each new entry follows the one before it, and the head is the newest.
            $rows = AuditLog::where('id', '>', $startId)->orderBy('id')->get(['id', 'prev_hash', 'hash']);
            $previous = $startId ? AuditLog::whereKey($startId)->value('hash') : $head?->hash;
            foreach ($rows as $row) {
                $this->assertSame($previous, $row->prev_hash, "entry #{$row->id} doesn't follow the entry before it");
                $previous = $row->hash;
            }
            $this->assertTrue(app(AuditIntegrityService::class)->verify()['ok']);
            $now = DB::table('audit_chain_head')->where('id', 1)->first();
            $this->assertSame($rows->last()->id, (int) $now->last_log_id);
            $this->assertSame($rows->last()->hash, $now->hash);
        } finally {
            AuditLog::where('id', '>', $startId)->delete();
            DB::table('audit_chain_head')->where('id', 1)->update(['last_log_id' => $head?->last_log_id, 'hash' => $head?->hash]);
            DB::table('model_has_roles')->where('model_id', $user->id)->where('model_type', \App\Models\User::class)->delete();
            $user->delete();
            DB::table('roles')->whereNotIn('id', $rolesBefore)->delete();
            app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }

    public function test_the_chain_head_follows_each_entry_and_the_chain_still_verifies(): void
    {
        $rolesBefore = DB::table('roles')->pluck('id')->all();
        $this->seedRoles();
        $startId = (int) AuditLog::max('id');
        $head = DB::table('audit_chain_head')->where('id', 1)->first();
        $user = $this->makeAccount('teacher', 'head.audit@test.local');
        try {
            $a = app(\App\Services\AuditService::class)->log($user, 'First', 'User', $user->id);
            $b = app(\App\Services\AuditService::class)->log($user, 'Second', 'User', $user->id);
            $this->assertSame($a->hash, $b->prev_hash);
            $now = DB::table('audit_chain_head')->where('id', 1)->first();
            $this->assertSame([$b->id, $b->hash], [(int) $now->last_log_id, $now->hash]);
            $this->assertTrue(app(AuditIntegrityService::class)->verify()['ok']);
        } finally {
            AuditLog::where('id', '>', $startId)->delete();
            DB::table('audit_chain_head')->where('id', 1)->update(['last_log_id' => $head?->last_log_id, 'hash' => $head?->hash]);
            DB::table('model_has_roles')->where('model_id', $user->id)->where('model_type', \App\Models\User::class)->delete();
            $user->delete();
            DB::table('roles')->whereNotIn('id', $rolesBefore)->delete();
            app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }
}
