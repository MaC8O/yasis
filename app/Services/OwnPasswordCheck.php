<?php

namespace App\Services;

use App\Support\SecurityPolicy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * An action that can't be undone (erasing or deleting an account, erasing a student or guardian)
 * asks for the signed-in person's own password again, so a screen left open isn't enough.
 *
 * Wrong tries are audited (never what was typed) and limited by the lockout settings, per person
 * across all these actions. Reaching the limit stops only these actions: it doesn't lock the
 * account, or anyone at an open screen could lock the Admin out.
 */
class OwnPasswordCheck
{
    public const FIELD = 'current_password'; // never kept in the session as old input

    public function __construct(private AuditService $audit) {}

    /** @param string $doing what was being confirmed, for the audit entry: "erase or delete an account" */
    public function confirm(Request $request, string $doing, string $entityType, ?int $entityId): void
    {
        $user = $request->user();
        $key = 'own-password:'.$user->id;
        $max = SecurityPolicy::lockoutThreshold();
        $fail = fn (string $message) => throw ValidationException::withMessages([self::FIELD => $message]);

        if (RateLimiter::tooManyAttempts($key, $max)) {
            $minutes = max(1, (int) ceil(RateLimiter::availableIn($key) / 60));
            $fail("Too many wrong passwords. Nothing was changed. Try again in {$minutes} ".($minutes === 1 ? 'minute.' : 'minutes.'));
        }
        $typed = $request->input(self::FIELD);
        if (! is_string($typed) || $typed === '') {
            $fail('Enter your own password to confirm.');
        }
        if (! Hash::check($typed, $user->getAuthPassword())) {
            $attempt = RateLimiter::hit($key, SecurityPolicy::lockoutMinutes() * 60);
            $this->audit->log($user, "Wrong own password when confirming: {$doing}", $entityType, $entityId, ['attempt' => $attempt, 'limit' => $max]);
            $fail('That is not your password. Nothing was changed.');
        }
        RateLimiter::clear($key);
    }
}
