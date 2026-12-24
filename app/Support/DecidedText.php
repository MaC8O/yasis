<?php

namespace App\Support;

use App\Models\StaffProfile;
use Carbon\CarbonInterface;

/** "This batch was already returned by the Principal (Daw Example) on 24 Dec 2026 at 10:32.", for someone who decides second. */
class DecidedText
{
    public static function for(string $what, string $did, string $role, ?StaffProfile $who, ?CarbonInterface $at): string
    {
        return "{$what} was already {$did} by the {$role}".($who?->user ? " ({$who->user->name})" : '')
            .($at ? ' on '.$at->format('j M Y').' at '.$at->format('H:i') : '').'.';
    }
}
