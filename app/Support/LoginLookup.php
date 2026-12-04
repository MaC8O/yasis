<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Finds the account for what someone typed in "Email or phone number": an e-mail address first,
 * otherwise a phone number (normalised). A phone number finds only a guardian or student account,
 * so staff can sign in by e-mail only.
 */
class LoginLookup
{
    public static function find(string $identifier): ?User
    {
        $identifier = trim($identifier);
        if ($identifier === '') {
            return null;
        }

        if (str_contains($identifier, '@')) {
            return User::whereRaw('LOWER(email) = ?', [mb_strtolower($identifier)])->first();
        }

        $phone = PhoneNumber::normalize($identifier);
        if (! $phone) {
            return null;
        }
        $user = User::where('login_phone', $phone)->first();

        return $user && $user->isFamilyAccount() ? $user : null;
    }

    /**
     * Lift the per-login sign-in limit for this account's e-mail and phone login (QA finding 1): an
     * Admin unlock or a new password lets the person sign in at once. The per-IP limit is left alone.
     */
    public static function clearThrottle(User $user): void
    {
        foreach (array_filter([$user->email, $user->login_phone]) as $identifier) {
            RateLimiter::clear(self::throttleKey('login-id', $identifier));
        }
    }

    /** A stable key for rate limits on this identifier, whether or not an account has it. */
    public static function throttleKey(string $prefix, string $identifier): string
    {
        $identifier = trim($identifier);
        $normal = str_contains($identifier, '@') ? mb_strtolower($identifier) : (PhoneNumber::normalize($identifier) ?? mb_strtolower($identifier));

        return $prefix.':'.sha1($normal);
    }
}
