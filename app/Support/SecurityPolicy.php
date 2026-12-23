<?php

namespace App\Support;

use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/**
 * Single source of truth for the admin-configurable security policy
 * (Settings → Security policy). Every enforcement point — login lockout,
 * idle-session timeout, password strength, forced first-login reset — reads
 * its thresholds from here so the settings screen actually governs behaviour.
 */
class SecurityPolicy
{
    /** The idle sign-out's range and default, in minutes: fixed, never taken from the current value. */
    public const IDLE_MIN = 5;

    public const IDLE_MAX = 120;

    public const IDLE_DEFAULT = 30;

    /** Consecutive failed sign-ins before an account is locked. */
    public static function lockoutThreshold(): int
    {
        return max(1, (int) SystemSetting::get('lockout_threshold', '5'));
    }

    /** How long an account stays locked once the threshold is hit (minutes). */
    public static function lockoutMinutes(): int
    {
        return max(1, (int) SystemSetting::get('lockout_minutes', '15'));
    }

    /**
     * Failed sign-in attempts allowed per minute from a single IP address before that
     * IP is throttled. Account lockout ({@see lockoutThreshold()}) stops brute-forcing a
     * single account; this stops password-spraying — one failure each across many
     * accounts from one IP, which never trips any single account's lockout. Only failed
     * attempts are counted, so successful logins (e.g. many staff behind one school NAT
     * IP) are never throttled.
     */
    public static function loginThrottlePerIp(): int
    {
        return max(1, (int) SystemSetting::get('login_throttle_ip_per_min', '20'));
    }

    /** Idle time before a signed-in user is automatically logged out (minutes). */
    public static function sessionTimeoutMinutes(): int
    {
        return min(self::IDLE_MAX, max(self::IDLE_MIN, (int) SystemSetting::get('session_timeout_minutes', (string) self::IDLE_DEFAULT)));
    }

    public static function passwordMinLength(): int
    {
        return max(6, (int) SystemSetting::get('password_min_length', '8'));
    }

    public static function passwordRequiresMixed(): bool
    {
        return SystemSetting::get('password_require_mixed', '1') === '1';
    }

    public static function forceResetNewAccounts(): bool
    {
        return SystemSetting::get('force_reset_new_accounts', '1') === '1';
    }

    /**
     * passwordRule() in words, one line per rule, listed beside every new-password field
     * (x-new-password).
     *
     * @param  bool  $replaces  the account has a password already, which the new one must differ from
     * @return list<string>
     */
    public static function passwordRules(bool $replaces = false): array
    {
        return [
            __('new_password.min', ['min' => self::passwordMinLength()]),
            ...(self::passwordRequiresMixed() ? [__('new_password.mixed'), __('new_password.number')] : []),
            ...($replaces ? [__('new_password.different')] : []),
        ];
    }

    /**
     * A new password must differ from the one the account has now (a temporary one included). Ask
     * only after the person has proved who they are (signed in, or a valid link or code), because the
     * answer tells whether a guess at the current password is right.
     */
    public static function refuseCurrentPassword(User $user, string $new): void
    {
        if (self::isCurrentPassword($user, $new)) {
            throw ValidationException::withMessages(['password' => __('new_password.same')]);
        }
    }

    public static function isCurrentPassword(User $user, string $password): bool
    {
        return Hash::check($password, $user->getAuthPassword());
    }

    /** The validation rule for any new password, built from the configured policy. */
    public static function passwordRule(): Password
    {
        $rule = Password::min(self::passwordMinLength());

        return self::passwordRequiresMixed()
            ? $rule->letters()->mixedCase()->numbers()
            : $rule;
    }
}
