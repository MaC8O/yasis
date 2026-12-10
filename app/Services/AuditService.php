<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AuditService
{
    /** Tries for an audit write that runs on its own; inside a caller's transaction the caller's transaction decides. */
    public const ATTEMPTS = 3;

    /**
     * @param  array<string, mixed>|null  $details  Structured before/after context (e.g. per-student grade from→to).
     */
    public function log(User $user, string $action, string $entityType, ?int $entityId = null, ?array $details = null): AuditLog
    {
        $request = request();

        // Capture request context for non-repudiation, but only when the action originates
        // from an actual HTTP request. A bound route is the reliable signal for that: routed
        // controller actions have one; console commands and queue jobs (e.g. scheduled
        // retention, the create-admin command) do not, and get null IP/agent.
        $fromHttp = $request->route() !== null;
        $ipAddress = $fromHttp ? $request->ip() : null;
        $userAgent = $fromHttp && $request->userAgent() ? Str::limit($request->userAgent(), 500, '') : null;
        // "Chrome on Android": from the browser text only, never a location lookup. Not hashed:
        // the hash covers the user agent it comes from.
        $device = $fromHttp ? \App\Support\DeviceDescription::from($request->userAgent()) : null;

        return DB::transaction(function () use ($user, $action, $entityType, $entityId, $details, $ipAddress, $userAgent, $device) {
            // Appends take turns on the one-row chain head, locked by its primary key: a plain row
            // lock, held until the enclosing transaction commits (so a caller's own transaction is
            // covered too). Locking the newest audit row instead also locked the gap after it, and
            // two writes at the same moment deadlocked (load test, 10 December). Callers keep the
            // audit write as the last step of their transaction, so the turn is short.
            $head = $this->lockHead();
            $prevHash = $head->hash;

            $log = new AuditLog([
                'user_id' => $user->id,
                'role' => $user->getRoleNames()->first() ?? 'Unknown',
                'ip_address' => $ipAddress,
                'user_agent' => $userAgent,
                'device' => $device,
                'action' => $action,
                'entity_type' => $entityType,
                'entity_id' => $entityId,
                'details' => $details,
                'created_at' => now(),
                'prev_hash' => $prevHash,
            ]);
            $log->hash = $log->computeHash($prevHash);
            $log->save();
            DB::table('audit_chain_head')->where('id', 1)->update(['last_log_id' => $log->id, 'hash' => $log->hash, 'updated_at' => now()]);

            return $log;
        }, self::ATTEMPTS); // a deadlock is retried when the write runs on its own (not inside another transaction)
    }

    /** The chain head row, locked. Created from the newest entry if it is missing. */
    private function lockHead(): object
    {
        $head = DB::table('audit_chain_head')->where('id', 1)->lockForUpdate()->first();
        if ($head) {
            return $head;
        }
        $newest = AuditLog::orderByDesc('id')->first(['id', 'hash']);
        DB::table('audit_chain_head')->insertOrIgnore(['id' => 1, 'last_log_id' => $newest?->id, 'hash' => $newest?->hash, 'updated_at' => now()]);

        return DB::table('audit_chain_head')->where('id', 1)->lockForUpdate()->first();
    }
}
