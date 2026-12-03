<?php

namespace App\Support\Admissions;

use Illuminate\Http\Request;

/**
 * A date entered as three drop-downs (day, month, year), as on the public pages: the browser's
 * own date box shows mm/dd/yyyy, which parents misread. The parts arrive as <name>_day,
 * <name>_month and <name>_year and are put together into <name> (Y-m-d) before validation. A
 * date that doesn't exist (31 February) becomes a value the "date" rule refuses.
 */
final class DateParts
{
    public const INVALID = 'not-a-date';

    public static function merge(Request $request, string $name): void
    {
        $parts = [$request->input("{$name}_day"), $request->input("{$name}_month"), $request->input("{$name}_year")];
        if (collect($parts)->every(fn ($p) => blank($p))) {
            return; // nothing chosen: whatever was sent as <name> itself stays (or stays empty)
        }
        [$day, $month, $year] = array_map(fn ($p) => is_numeric($p) ? (int) $p : 0, $parts);
        $request->merge([$name => $day && $month && $year && checkdate($month, $day, $year)
            ? sprintf('%04d-%02d-%02d', $year, $month, $day)
            : self::INVALID]);
    }

    /** @return array{0: ?int, 1: ?int, 2: ?int} day, month, year of a Y-m-d value, for the form */
    public static function split(?string $value): array
    {
        if ($value && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m)) {
            return [(int) $m[3], (int) $m[2], (int) $m[1]];
        }

        return [null, null, null];
    }
}
