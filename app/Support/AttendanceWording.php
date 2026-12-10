<?php

namespace App\Support;

use App\Services\AttendanceScoreService;

/**
 * The attendance rules in words for families (usability review PAR-2): "an excused day counts as an
 * absence, and 3 lates in the same term count as one absence", from the rules in force.
 */
class AttendanceWording
{
    public static function rules(): string
    {
        $rules = AttendanceScoreService::rules();
        $parts = [$rules['excused_in_days_absent'] ? 'an excused day counts as an absence' : 'excused days are not counted'];
        if ($rules['lates_per_absence'] > 0) {
            $parts[] = $rules['lates_per_absence'].' lates in the same term count as one absence';
        }

        return implode(', and ', $parts);
    }
}
