<?php

namespace App\Support;

/**
 * A role as people read it (usability review ALL-3): "HR Office" and "VP Academic", not "Hr Office"
 * and "Vp Academic" from the role's slug. Any other role reads as its slug in words.
 */
class RoleName
{
    private const NAMES = [
        'hr_office' => 'HR Office',
        'vp_academic' => 'VP Academic',
        'HR_Office' => 'HR Office',
        'VP_Academic' => 'VP Academic',
    ];

    public static function label(?string $role): string
    {
        if ($role === null || $role === '') {
            return '—';
        }

        return self::NAMES[$role] ?? ucwords(str_replace('_', ' ', $role));
    }
}
