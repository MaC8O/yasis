<?php

namespace App\Services;

use App\Exceptions\AccountChangeRefused;
use App\Models\PasswordResetCode;
use App\Models\User;
use App\Support\LoginLookup;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * One-time reset codes (online registration R3, section 5) for guardian and student accounts:
 * for people without e-mail, and for everyone while mail isn't set up. The Registrar or the Admin
 * issues one and reads it out by phone or Viber; the person enters it on "I have a reset code".
 *
 * - 8 characters without look-alikes, shown once as XXXX-XXXX, only the hash kept, 24 hours.
 * - A new code cancels the previous one. Never for a staff account, an erased or an inactive one.
 * - Entering: limited per identifier and per IP, the same answer for any wrong detail, and the
 *   code is cancelled at the 5th wrong try.
 */
class ResetCodeService
{
    public const VALID_HOURS = 24;

    public const MAX_WRONG_TRIES = 5;

    public const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public const PER_IDENTIFIER = 5;

    public const PER_IP = 20;

    public const WINDOW_SECONDS = 900;

    /** The English wording of the one answer for any wrong detail (lang/<locale>/reset_code.php "wrong"). */
    public const WRONG = 'This code does not work for that e-mail, phone number or student ID. Check both and try again, or ask the school office for a new code.';

    public function __construct(private AuditService $audit, private UserAccountService $accounts) {}

    /** @return string the code, formatted XXXX-XXXX, to show once */
    public function issue(User $actor, User $user): string
    {
        $this->accounts->assertCanManage($actor, $user);
        if (! $user->isFamilyAccount()) {
            abort(403, 'Reset codes are for guardian and student accounts only.');
        }
        if ($user->isErased()) {
            throw new AccountChangeRefused('This account was erased under a data-erasure request; no code can be issued.');
        }
        if (! in_array($user->status, ['Active', 'Pending'], true)) {
            throw new AccountChangeRefused("{$user->name}'s account is {$user->status}. Reactivate it before issuing a reset code.");
        }
        if (! $user->email && ! $user->login_phone) {
            throw new AccountChangeRefused("{$user->name} has no e-mail or phone login to use a code with. Add a phone login first.");
        }

        $code = '';
        for ($i = 0; $i < 8; $i++) {
            $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        DB::transaction(function () use ($actor, $user, $code) {
            $cancelled = PasswordResetCode::where('user_id', $user->id)->whereNull('used_at')->whereNull('cancelled_at')->update(['cancelled_at' => now()]);
            PasswordResetCode::create([
                'user_id' => $user->id,
                'code_hash' => Hash::make($code),
                'issued_by' => $actor->id,
                'expires_at' => now()->addHours(self::VALID_HOURS),
            ]);
            $this->audit->log($actor, 'Issued reset code', 'User', $user->id, array_filter(['valid_hours' => self::VALID_HOURS, 'previous_code_cancelled' => $cancelled > 0 ?: null]));
        });

        return substr($code, 0, 4).'-'.substr($code, 4);
    }

    /** Set a new password with a code. Throws a ValidationException (on "code") for anything wrong. */
    public function redeem(string $identifier, string $code, string $password, string $ip): User
    {
        $idKey = LoginLookup::throttleKey('reset-code-id', $identifier);
        $ipKey = 'reset-code-ip:'.$ip;
        foreach ([[$idKey, self::PER_IDENTIFIER], [$ipKey, self::PER_IP]] as [$key, $max]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                throw ValidationException::withMessages(['code' => __('reset_code.too_many', ['minutes' => ceil(RateLimiter::availableIn($key) / 60)])]);
            }
        }

        $wrong = function () use ($idKey, $ipKey) {
            RateLimiter::hit($idKey, self::WINDOW_SECONDS);
            RateLimiter::hit($ipKey, self::WINDOW_SECONDS);

            return ValidationException::withMessages(['code' => __('reset_code.wrong')]);
        };

        $user = LoginLookup::find($identifier);
        if (! $user || ! $user->isFamilyAccount() || ! in_array($user->status, ['Active', 'Pending'], true)) {
            throw $wrong();
        }

        $clean = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code));

        // The transaction answers true (password set) or false (wrong code); a wrong try is counted
        // and committed before the refusal is thrown.
        $ok = DB::transaction(function () use ($user, $clean, $password) {
            $row = PasswordResetCode::where('user_id', $user->id)->live()->lockForUpdate()->latest('id')->first();
            if (! $row) {
                return false;
            }
            if (strlen($clean) !== 8 || ! Hash::check($clean, $row->code_hash)) {
                $row->failed_attempts++;
                if ($row->failed_attempts >= self::MAX_WRONG_TRIES) {
                    $row->cancelled_at = now();
                    $this->audit->log($user, 'Reset code cancelled after '.self::MAX_WRONG_TRIES.' wrong tries', 'User', $user->id);
                }
                $row->save();

                return false;
            }

            $row->update(['used_at' => now()]);
            $user->forceFill([
                'password' => $password,
                'password_set_at' => now(),
                'status' => $user->status === 'Pending' ? 'Active' : $user->status,
                'must_reset_password' => false,
                'failed_login_attempts' => 0,
                'locked_until' => null,
                'remember_token' => Str::random(60),
            ])->save();
            if ($user->email) {
                DB::table(config('auth.passwords.users.table', 'password_reset_tokens'))->where('email', $user->email)->delete();
            }
            \App\Support\LoginLookup::clearThrottle($user);
            $this->audit->log($user, 'Reset password with a code', 'User', $user->id);

            return true;
        });

        if (! $ok) {
            throw $wrong();
        }

        return $user->fresh();
    }
}
