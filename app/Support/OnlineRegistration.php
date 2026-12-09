<?php

namespace App\Support;

use App\Models\SystemSetting;
use App\Models\User;
use App\Services\AuditService;

/**
 * The online registration switch (school answers, round 3, PR C2). The school isn't using online
 * registration yet, so it is off unless the Principal turns it on (Setup & Controls).
 *
 * Off: the Admissions menus and the Registrar's registration panel are hidden for every role, the
 * staff admission addresses answer 404, and the public /apply pages show "Online registration is
 * not available". On: everything works as before. Periods, applications and their files are kept
 * either way; adding a single student by hand doesn't depend on it.
 */
class OnlineRegistration
{
    public const SETTING = 'online_registration_enabled';

    public static function enabled(): bool
    {
        return SystemSetting::get(self::SETTING, '0') === '1';
    }

    /** Turns the switch on or off, audited. Returns false when nothing changed. */
    public static function set(bool $on, User $actor, AuditService $audit): bool
    {
        if (self::enabled() === $on) {
            return false;
        }
        SystemSetting::set(self::SETTING, $on ? '1' : '0');
        $audit->log($actor, $on ? 'Turned online registration on' : 'Turned online registration off', 'SystemSetting', null,
            ['setting' => self::SETTING, 'from' => $on ? 'off' : 'on', 'to' => $on ? 'on' : 'off']);

        return true;
    }

    /** Whether a menu item belongs to online registration (hidden while it is off). */
    public static function isAdmissionsRoute(string $route): bool
    {
        return str_starts_with($route, 'admissions.') || str_starts_with($route, 'apply.');
    }
}
