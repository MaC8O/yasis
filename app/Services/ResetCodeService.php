<?php

namespace App\Services;

use App\Exceptions\AccountChangeRefused;
use App\Models\PasswordResetCode;
use App\Models\User;
use App\Support\LoginLookup;
use App\Support\SecurityPolicy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * One-time reset codes (online registration R3, section 5): for people without e-mail, and for
 * everyone while mail isn't set up. A staff member checks who is asking, issues a code and reads
 * it out by phone or Viber; the person enters it on "I have a reset code" (or "Forgot password").
 *
 * - Who issues: the Registrar for guardian and student accounts; the Admin for every account
 *   with a sign-in except their own (reset codes, 10 December 2026; R3 had no codes for staff).
 * - Before a code appears, the staff member ticks every item of the identity checklist for that
 *   kind of account ({@see self::CHECKS}); the server refuses a code with any item missing. The
 *   audit entry names the issuer and the ticked items. The one exception is the code shown when
 *   the Registrar gives a guardian a phone login ({@see self::issueAtLoginSetup()}).
 * - 8 characters without look-alikes, shown once as XXXX-XXXX, only the hash kept, 24 hours.
 * - A new code cancels the previous one. Never for an erased, inactive or sign-in-less account.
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
    public const WRONG = 'This code does not work for that student ID, phone number or staff email. Check both and try again, or ask the school office for a new code.';

    /**
     * The identity checklist per kind of account. Every item must be ticked before a code is
     * issued; the keys are what the form posts and what the audit entry records.
     */
    public const CHECKS = [
        'guardian' => [
            'child_name' => "The caller named their child, and the name matches a child linked to this account.",
            'child_id_and_birth' => "The caller gave that child's student ID and date of birth, and both match.",
            'phone' => 'The phone the caller is using matches the phone on this account.',
        ],
        'student' => [
            'name' => "The student gave their full name, and it matches this account.",
            'id_and_birth' => "The student gave their student ID and date of birth, and both match.",
        ],
        'staff' => [
            'known_or_called_back' => 'I know this person, or I called them back on the phone on file.',
            'email' => 'The email they gave matches this account.',
        ],
    ];

    public function __construct(private AuditService $audit, private UserAccountService $accounts) {}

    /** guardian, student or staff: which checklist applies. */
    public static function kind(User $user): string
    {
        if (! $user->isFamilyAccount()) {
            return 'staff';
        }

        return $user->hasRole('student') ? 'student' : 'guardian';
    }

    /** @return array<string, string> the checklist for this account, key => label */
    public static function checksFor(User $user): array
    {
        return self::CHECKS[self::kind($user)];
    }

    /**
     * May $actor issue codes for $user at all? The Registrar: guardian and student accounts only
     * (403 otherwise). The Admin: any account with a sign-in role, but not their own.
     */
    public function assertMayIssueFor(User $actor, User $user): void
    {
        $this->accounts->assertCanManage($actor, $user);
        if (! $actor->hasRole('admin') && ! $user->isFamilyAccount()) {
            abort(403, 'The Registrar issues reset codes for guardian and student accounts only.');
        }
        if (! $user->hasPortalAccess()) {
            abort(403, 'This record has no sign-in, so a reset code has no use.');
        }
        if ($actor->is($user)) {
            throw new AccountChangeRefused('You cannot issue a reset code for your own account. Ask another Admin, or change your password under your profile.');
        }
    }

    /** Why no code can be issued for $user now, or null when one can. */
    public function refusal(User $user): ?string
    {
        if ($user->isErased()) {
            return 'This account was erased under a data-erasure request; no code can be issued.';
        }
        if (! in_array($user->status, ['Active', 'Pending'], true)) {
            return "{$user->name}'s account is {$user->status}. Reactivate it before issuing a reset code.";
        }
        if (! $this->signInFor($user)) {
            return "{$user->name} has no sign-in to use a code with (no student ID, phone login or e-mail). Add one first.";
        }

        return null;
    }

    /**
     * What the holder types with the code: their student ID, phone or e-mail, for the pages.
     *
     * @return array{0: string, 1: string}|null [kind, value]
     */
    public function signInFor(User $user): ?array
    {
        $studentId = $user->hasRole('student') ? $user->basicStudent()?->student_id_number : null;

        return match (true) {
            filled($studentId) => ['student ID', $studentId],
            filled($user->login_phone) => ['phone number', $user->login_phone],
            filled($user->email) => ['email', $user->email],
            default => null,
        };
    }

    /**
     * Issue a code after the identity checklist. $checked holds the ticked keys; every item of
     * the account's checklist must be there, or nothing is issued.
     *
     * @param  list<string>  $checked
     * @return string the code, formatted XXXX-XXXX, to show once
     */
    public function issue(User $actor, User $user, array $checked): string
    {
        $this->assertMayIssueFor($actor, $user);
        $required = array_keys(self::checksFor($user));
        $missing = array_diff($required, $checked);
        if ($missing !== []) {
            throw ValidationException::withMessages(['checks' => 'Tick every check before a code is issued. Still to check: '.count($missing).'.']);
        }

        return $this->create($actor, $user, 'Issued reset code', ['account_kind' => self::kind($user), 'identity_checks' => $required]);
    }

    /**
     * The code shown when the Registrar gives a guardian a phone login ({@see GuardianLoginService}):
     * no checklist (the Registrar is creating that login for a guardian already on file), and an
     * audit entry of its own so it can be told apart from a reset.
     */
    public function issueAtLoginSetup(User $actor, User $user): string
    {
        $this->assertMayIssueFor($actor, $user);

        return $this->create($actor, $user, 'Issued reset code at phone-login setup', []);
    }

    private function create(User $actor, User $user, string $auditAction, array $details): string
    {
        if ($refusal = $this->refusal($user)) {
            throw new AccountChangeRefused($refusal);
        }

        $code = '';
        for ($i = 0; $i < 8; $i++) {
            $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        DB::transaction(function () use ($actor, $user, $code, $auditAction, $details) {
            $cancelled = PasswordResetCode::where('user_id', $user->id)->whereNull('used_at')->whereNull('cancelled_at')->update(['cancelled_at' => now()]);
            PasswordResetCode::create([
                'user_id' => $user->id,
                'code_hash' => Hash::make($code),
                'issued_by' => $actor->id,
                'expires_at' => now()->addHours(self::VALID_HOURS),
            ]);
            $this->audit->log($actor, $auditAction, 'User', $user->id, array_filter($details + ['valid_hours' => self::VALID_HOURS, 'previous_code_cancelled' => $cancelled > 0 ?: null]));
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
        if (! $user || ! $user->hasPortalAccess() || $user->isErased() || ! in_array($user->status, ['Active', 'Pending'], true)) {
            throw $wrong();
        }

        $clean = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code));

        // The transaction answers true (password set) or false (wrong code); a wrong try is counted
        // and committed before the refusal is thrown. The account's present password is refused only
        // once the code is right, and the code stays usable for another try.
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

            SecurityPolicy::refuseCurrentPassword($user, $password);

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
