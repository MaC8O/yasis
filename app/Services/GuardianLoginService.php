<?php

namespace App\Services;

use App\Exceptions\AccountChangeRefused;
use App\Models\Guardian;
use App\Models\User;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Guardian sign-in (online registration R3): give a login to a guardian who has none (added from
 * an application without a usable e-mail), and add, change or remove a guardian's phone login.
 *
 * A phone number is the login of one account only. When it is already someone's, the change is
 * refused and names that guardian, so the Registrar decides who keeps it (on that guardian's page).
 * A new login is activated with a reset code, never an e-mailed link.
 */
class GuardianLoginService
{
    public function __construct(
        private UserProvisioningService $provisioning,
        private ResetCodeService $codes,
        private AuditService $audit,
    ) {}

    /** @return string the reset code to show once */
    public function enable(User $actor, Guardian $guardian, ?string $phone, ?string $email): string
    {
        $phone = $this->checkedPhone($phone, null);
        $email = $email ? trim($email) : null;
        if (! $phone && ! $email) {
            throw ValidationException::withMessages(['login_phone' => 'Give a phone number or an e-mail to sign in with.']);
        }
        if ($email && User::whereRaw('LOWER(email) = ?', [mb_strtolower($email)])->exists()) {
            throw ValidationException::withMessages(['login_email' => 'That e-mail is already used by another account. Use a phone number instead, or another e-mail.']);
        }

        $user = DB::transaction(function () use ($actor, $guardian, $phone, $email) {
            $guardian = Guardian::whereKey($guardian->id)->lockForUpdate()->firstOrFail();
            if ($guardian->user_id) {
                throw new AccountChangeRefused("{$guardian->displayName()} already has a login.");
            }
            $user = $this->provisioning->provisionAccount(
                ['name' => $guardian->displayName(), 'email' => $email, 'login_phone' => $phone, 'phone' => $guardian->phone],
                'guardian', $actor, invite: false, auditAction: null,
            );
            $guardian->update(['user_id' => $user->id]);
            $this->audit->log($actor, 'Enabled guardian login', 'Guardian', $guardian->id, array_filter([
                'user_id' => $user->id, 'login_phone' => $phone ? true : null, 'email' => $email ? true : null,
            ]));

            return $user;
        });

        return $this->codes->issueAtLoginSetup($actor, $user);
    }

    /** Add, change or (with null) remove a guardian's phone login. */
    public function setPhone(User $actor, Guardian $guardian, ?string $phone): void
    {
        $user = $guardian->user ?? throw new AccountChangeRefused("{$guardian->displayName()} has no login yet. Use “Give a login”.");
        $phone = $this->checkedPhone($phone, $user->id);

        if (! $phone && ! $user->email) {
            throw new AccountChangeRefused("{$guardian->displayName()} has no e-mail, so removing the phone login would leave no way to sign in.");
        }
        if ($phone === $user->login_phone) {
            return;
        }

        $from = $user->login_phone;
        $user->forceFill(['login_phone' => $phone])->save();
        $this->audit->log($actor, $phone ? ($from ? 'Changed guardian phone login' : 'Added guardian phone login') : 'Removed guardian phone login', 'Guardian', $guardian->id,
            ['user_id' => $user->id]);
    }

    /** Normalised and free (or held by $ownerId already); null when empty. */
    private function checkedPhone(?string $phone, ?int $ownerId): ?string
    {
        if (blank($phone)) {
            return null;
        }
        if (! PhoneNumber::isValidLogin($phone)) {
            throw ValidationException::withMessages(['login_phone' => 'Enter a mobile number such as 09 400 111 222 (or +95 9 400 111 222).']);
        }
        $normal = PhoneNumber::normalize($phone);
        $holder = User::where('login_phone', $normal)->when($ownerId, fn ($q) => $q->whereKeyNot($ownerId))->first();
        if ($holder) {
            $holderGuardian = Guardian::where('user_id', $holder->id)->first();
            session()->flash('phone_holder', [
                'name' => $holder->name,
                'url' => $holderGuardian ? route('registrar.guardians.show', $holderGuardian) : null,
            ]);
            throw ValidationException::withMessages(['login_phone' => "{$normal} is already the sign-in of {$holder->name}. A number can be the login of one account only: change theirs first if this guardian should have it, or use another number or an e-mail."]);
        }

        return $normal;
    }
}
