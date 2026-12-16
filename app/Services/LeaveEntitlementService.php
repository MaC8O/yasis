<?php

namespace App\Services;

use App\Exceptions\ActionRefused;
use App\Models\LeaveBalance;
use App\Models\LeaveType;
use App\Models\StaffProfile;
use App\Models\SystemSetting;
use App\Models\User;
use App\Notifications\LeaveBalanceNotice;
use App\Support\LeaveYear;
use Illuminate\Support\Facades\DB;

/**
 * Phase 10c: leave entitlements and low-balance reminders.
 *
 * - A balance row starts from its type's default yearly entitlement (leave_types.default_days,
 *   flagged L18), wherever one is first needed: a new staff member, a request, an approval.
 * - HR adjusts one staff member's allocation for a year with a reason; the Admin and HR set the
 *   defaults, the leave year and the low-balance number. All audited.
 * - When an approval leaves a staff member with the low-balance number of days or fewer of a type,
 *   they get one in-app notice (e-mailed too when mail is configured). Staff without a login get
 *   nothing (L19): the HR page marks them instead. HR can also remind by hand, in-app only.
 */
class LeaveEntitlementService
{
    public const LOW_BALANCE_SETTING = 'leave_low_balance_days';

    public const LEAVE_YEAR_CONFIRMED = 'leave_year_confirmed';

    public function __construct(private AuditService $audit) {}

    public static function lowBalanceDays(): int
    {
        return max(0, (int) SystemSetting::get(self::LOW_BALANCE_SETTING, '2'));
    }

    /** Mail goes out only when real mail is set up ({@see \App\Support\MailSetup::configured()}). */
    public static function mailConfigured(): bool
    {
        return \App\Support\MailSetup::configured();
    }

    /**
     * The balance row for a staff member, type and leave year, created from the type's default the
     * first time, plus the days carried in from the leave year before (L21, up to the type's
     * carry_over_days, default 0). A row made before its leave year starts (a request ahead of
     * time) carries nothing yet: `carried` stays null and the carry is added once the year starts.
     */
    public function balance(int $staffId, LeaveType $type, int $year): LeaveBalance
    {
        $key = ['staff_id' => $staffId, 'leave_type_id' => $type->id, 'year' => $year];
        $started = $year <= LeaveYear::current();
        $balance = LeaveBalance::where($key)->first();
        if ($balance === null) {
            $carried = $started ? $this->carryFor($staffId, $type, $year) : 0;

            return LeaveBalance::firstOrCreate($key, ['allocated' => (int) ($type->default_days ?? 0) + $carried, 'carried' => $started ? $carried : null, 'pending' => 0, 'used' => 0]);
        }
        if ($balance->carried === null && $started) {
            $balance = DB::transaction(function () use ($balance, $staffId, $type, $year) {
                $row = LeaveBalance::lockForUpdate()->findOrFail($balance->id);
                if ($row->carried === null) {
                    $carried = $this->carryFor($staffId, $type, $year);
                    $row->update(['carried' => $carried, 'allocated' => $row->allocated + $carried]);
                }

                return $row;
            });
        }

        return $balance;
    }

    /** The days a new balance for this leave year would carry in from the leave year before. */
    public function carryFor(int $staffId, LeaveType $type, int $year): int
    {
        if (! $type->keepsBalance() || (int) $type->carry_over_days <= 0 || ($previous = LeaveYear::previous($year)) === null) {
            return 0;
        }

        return $this->carryFrom(LeaveBalance::where(['staff_id' => $staffId, 'leave_type_id' => $type->id, 'year' => $previous])->first(), $type);
    }

    /** The unused days of last year's balance (allocated − used − pending), up to the type's carry-over number. */
    public function carryFrom(?LeaveBalance $previous, LeaveType $type): int
    {
        if ($previous === null || ! $type->keepsBalance()) {
            return 0;
        }

        return max(0, min($previous->remaining, (int) $type->carry_over_days));
    }

    /** A new staff member: every type with a default gets its balance for the current leave year. */
    public function applyDefaults(int $staffId, ?int $year = null): void
    {
        $year ??= LeaveYear::current();
        foreach (LeaveType::whereNotNull('default_days')->get() as $type) {
            if ($type->keepsBalance()) {
                $this->balance($staffId, $type, $year);
            }
        }
    }

    /** HR sets one staff member's allocation for a year. A reason is required; never below what is used or pending. */
    public function adjust(StaffProfile $staff, LeaveType $type, int $year, int $allocated, string $reason, User $actor): LeaveBalance
    {
        if (! $type->keepsBalance()) {
            throw new ActionRefused("No balance is kept for {$type->name} leave.");
        }

        return DB::transaction(function () use ($staff, $type, $year, $allocated, $reason, $actor) {
            $balance = $this->balance($staff->id, $type, $year);
            $balance = LeaveBalance::lockForUpdate()->findOrFail($balance->id);
            $taken = $balance->used + $balance->pending;
            if ($allocated < $taken) {
                throw new ActionRefused("{$staff->user->name} has already used or asked for {$taken} days of {$type->name} leave in ".LeaveYear::label($year).", so the allocation can't be lower than that.");
            }
            $from = $balance->allocated;
            if ($from === $allocated) {
                throw new ActionRefused('Nothing was changed.');
            }
            $balance->allocated = $allocated;
            // Carried days are part of the allocation: an allocation below them leaves only what is allocated.
            if ($balance->carried !== null && $balance->carried > $allocated) {
                $balance->carried = $allocated;
            }
            // Back above the low-balance number: the next drop reminds again.
            if ($balance->remaining > self::lowBalanceDays()) {
                $balance->low_balance_notified_at = null;
            }
            $balance->save();
            $this->audit->log($actor, 'Adjusted leave allocation', 'StaffProfile', $staff->id, [
                'leave_type' => $type->name, 'year' => LeaveYear::label($year), 'from' => $from, 'to' => $allocated, 'reason' => $reason,
            ]);

            return $balance;
        });
    }

    /**
     * After an approval: one reminder when the remaining days fall to the low-balance number or
     * below. Not again for the same type and year (until an adjustment lifts it back above).
     */
    public function afterApproval(LeaveBalance $balance): bool
    {
        $balance = $balance->fresh(['staff.user', 'leaveType']);
        if ($balance->low_balance_notified_at || $balance->remaining > self::lowBalanceDays()) {
            return false;
        }
        $user = $balance->staff->user;
        if (! $user || ! $user->hasPortalAccess()) {
            return false; // L19: no login, so nothing to send; the HR page marks them.
        }
        $user->notify($this->notice($balance, byHand: false, email: self::mailConfigured()));
        $balance->update(['low_balance_notified_at' => now()]);

        return true;
    }

    /** HR reminds a staff member by hand (in-app only). */
    public function remind(StaffProfile $staff, LeaveType $type, int $year, User $actor): void
    {
        $user = $staff->user;
        if (! $user || ! $user->hasPortalAccess()) {
            throw new ActionRefused("{$user?->name} has no login, so a reminder can't reach them. Tell them in person.");
        }
        if (! $type->keepsBalance()) {
            throw new ActionRefused("No balance is kept for {$type->name} leave.");
        }
        $balance = $this->balance($staff->id, $type, $year)->load(['staff.user', 'leaveType']);
        if ($balance->remaining > self::lowBalanceDays()) {
            throw new ActionRefused("{$user->name} has {$balance->remaining} days of {$type->name} leave left, more than the low-balance number (".self::lowBalanceDays().'), so no reminder is needed.');
        }
        $user->notify($this->notice($balance, byHand: true, email: false));
        $this->audit->log($actor, 'Sent leave balance reminder', 'StaffProfile', $staff->id,
            ['leave_type' => $type->name, 'year' => LeaveYear::label($year), 'remaining' => $balance->remaining]);
    }

    private function notice(LeaveBalance $balance, bool $byHand, bool $email): LeaveBalanceNotice
    {
        $user = $balance->staff->user;
        $url = $user->hasRole('teacher') ? route('teacher.leave.index') : route('notifications.index');

        return new LeaveBalanceNotice($balance->leaveType->name, $balance->remaining, LeaveYear::label($balance->year), $url, $byHand, $email);
    }

    /**
     * The Admin or HR saves the defaults, the leave year and the low-balance number, and (leave
     * beyond the rules) Unpaid leave on or off (L20) and each type's carry-over (L21).
     *
     * @param  array<int, ?int>  $defaults  leave type id => days (null: no default)
     * @param  list<int>  $confirmed  leave type ids whose question the school has answered (clears L18, or L20 on Unpaid)
     * @param  ?bool  $unpaidEnabled  null: not on the form, left as it is
     * @param  array<int, int>  $carryOver  leave type id => days carried into the next leave year
     */
    public function saveSettings(array $defaults, string $leaveYear, int $lowBalanceDays, array $confirmed, bool $leaveYearConfirmed, User $actor,
        ?bool $unpaidEnabled = null, array $carryOver = [], bool $carryOverConfirmed = false): array
    {
        // C3: switching the leave year moves requests between leave years, so it goes through the leave guard.
        return app(LeaveYearSwitch::class)->guard(function () use ($defaults, $leaveYear, $lowBalanceDays, $confirmed, $leaveYearConfirmed, $actor, $unpaidEnabled, $carryOver, $carryOverConfirmed) {
            $changes = [];
            $carryChanges = [];
            foreach (LeaveType::all() as $type) {
                if (! $type->keepsBalance()) {
                    // L20: a no-limit type is switched on or off, and its question confirmed.
                    $flag = in_array($type->id, $confirmed, true) ? null : $type->pending_question;
                    if ($unpaidEnabled !== null && $type->enabled !== $unpaidEnabled) {
                        $type->update(['enabled' => $unpaidEnabled]);
                        $changes["{$type->name} on"] = ['from' => ! $unpaidEnabled, 'to' => $unpaidEnabled];
                        $this->audit->log($actor, $unpaidEnabled ? "Turned {$type->name} leave on" : "Turned {$type->name} leave off", 'LeaveType', $type->id,
                            ['leave_type' => $type->name, 'flag' => $flag]);
                    }
                    if ($type->pending_question !== $flag) {
                        $changes["{$type->name} question"] = ['from' => $type->pending_question, 'to' => $flag];
                        $type->update(['pending_question' => $flag]);
                    }

                    continue;
                }
                if (array_key_exists($type->id, $carryOver) && (int) $type->carry_over_days !== $carryOver[$type->id]) {
                    $carryChanges[$type->name] = ['from' => (int) $type->carry_over_days, 'to' => $carryOver[$type->id]];
                    $type->update(['carry_over_days' => $carryOver[$type->id]]);
                }
                if (! array_key_exists($type->id, $defaults)) {
                    continue;
                }
                $days = $defaults[$type->id];
                $flag = in_array($type->id, $confirmed, true) ? null : $type->pending_question;
                if ($type->default_days !== $days || $type->pending_question !== $flag) {
                    $changes["{$type->name} default"] = ['from' => $type->default_days, 'to' => $days, 'flag' => $flag];
                    $type->update(['default_days' => $days, 'pending_question' => $flag]);
                }
            }
            // L21: carry-over is audited on its own, with its question flag.
            $carryWas = SystemSetting::get(LeaveType::CARRY_OVER_CONFIRMED, '0');
            $carryNow = $carryWas === '1' || $carryOverConfirmed ? '1' : '0';
            if ($carryChanges || $carryWas !== $carryNow) {
                SystemSetting::set(LeaveType::CARRY_OVER_CONFIRMED, $carryNow);
                $details = ['changes' => $carryChanges, 'flag' => $carryNow === '1' ? null : LeaveType::CARRY_OVER_QUESTION];
                if ($carryWas !== $carryNow) {
                    $details['confirmed'] = true;
                }
                $this->audit->log($actor, 'Changed leave carry-over', 'LeaveType', null, $details);
                $changes['carry_over'] = $details;
            }
            foreach ([LeaveYear::SETTING => [LeaveYear::mode(), $leaveYear], self::LOW_BALANCE_SETTING => [(string) self::lowBalanceDays(), (string) $lowBalanceDays],
                self::LEAVE_YEAR_CONFIRMED => [$was = SystemSetting::get(self::LEAVE_YEAR_CONFIRMED, '0'), $was === '1' || $leaveYearConfirmed ? '1' : '0']] as $key => [$from, $to]) {
                if ($from !== $to) {
                    $changes[$key] = ['from' => $from, 'to' => $to];
                    SystemSetting::set($key, $to);
                }
            }
            // On/off and carry-over have their own audit entries; the rest goes in one.
            $logged = array_filter($changes, fn ($v, $k) => $k !== 'carry_over' && ! str_ends_with($k, ' on'), ARRAY_FILTER_USE_BOTH);
            if ($logged) {
                $this->audit->log($actor, 'Updated leave settings', 'LeaveType', null, ['changes' => $logged]);
            }

            return $changes;
        });
    }
}
