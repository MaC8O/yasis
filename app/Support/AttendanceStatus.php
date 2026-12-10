<?php

namespace App\Support;

/**
 * Attendance status labels (advisor review, 4 December 2026): the school says "Late", but the value
 * stored in attendance_records and staff_attendance stays "Tardy", so nothing is migrated. Every
 * label, button, report, export and message shows label(), never the stored value.
 */
final class AttendanceStatus
{
    /** Stored value => label. */
    public const LABELS = ['Present' => 'Present', 'Absent' => 'Absent', 'Tardy' => 'Late', 'Excused' => 'Excused', 'On-Leave' => 'On leave'];

    public static function label(?string $status): string
    {
        return $status === null ? '' : (self::LABELS[$status] ?? $status);
    }
}
