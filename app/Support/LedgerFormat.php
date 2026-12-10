<?php

namespace App\Support;

use App\Services\Sun\SunPeriods;
use Illuminate\Support\Carbon;

/**
 * How ledger amounts are shown (usability review ALL-2, one money format): thousands separators and
 * no ".00"; a fraction Sun actually has is kept, never rounded away. On the Treasurer's screens a
 * credit keeps Sun's "Cr" (so a line reads as on the printout); families read "in credit" instead.
 * Standalone amounts carry "Ks"; in a table, the column heading says "(Ks)".
 */
final class LedgerFormat
{
    /** 1250000 → "1,250,000"; 1250.5 → "1,250.50" (the absolute value). */
    public static function number(string|float|int|null $amount): string
    {
        $value = abs((float) $amount);

        return number_format($value, fmod(round($value * 100), 100) == 0 ? 0 : 2);
    }

    /** Treasurer table cells: "1,250" or "1,250 Cr". */
    public static function money(string|float|int|null $amount): string
    {
        return self::number($amount).((float) $amount < 0 ? ' Cr' : '');
    }

    /** Treasurer, standalone: "1,250 Ks" or "1,250 Ks Cr". */
    public static function ks(string|float|int|null $amount): string
    {
        return self::number($amount).' Ks'.((float) $amount < 0 ? ' Cr' : '');
    }

    /** Families and leadership, standalone: "1,250 Ks" or "1,250 Ks in credit". */
    public static function family(string|float|int|null $amount): string
    {
        return self::number($amount).' Ks'.((float) $amount < 0 ? ' in credit' : '');
    }

    /** Families, a balance cell (the heading says Ks): "1,250" or "1,250 in credit". */
    public static function familyCell(string|float|int|null $amount): string
    {
        return self::number($amount).((float) $amount < 0 ? ' in credit' : '');
    }

    /** Sun's "printed" stamp ("10/12/2026 14:05") as "10 Dec 2026, 14:05"; anything else as printed. */
    public static function printed(?string $text): string
    {
        if (! preg_match('#^(\d{2})/(\d{2})/(\d{4})(?:\s+(\d{1,2}:\d{2}))?#', (string) $text, $m) || ! checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
            return $text ?: '—';
        }
        $date = Carbon::create((int) $m[3], (int) $m[2], (int) $m[1]);

        return $date->format('j M Y').(isset($m[4]) ? ', '.$m[4] : '');
    }

    /** Sun's period range ("01/2027" to "12/2027") as months: "Apr 2026 to Mar 2027 (periods 1 to 12)". */
    public static function periods(?string $from, ?string $to): string
    {
        $month = fn (?string $p) => preg_match('#^0*(\d{1,3})/(\d{4})$#', (string) $p, $m) && (int) $m[1] >= 1 && (int) $m[1] <= 12
            ? [(int) $m[1], Carbon::parse(SunPeriods::month((int) $m[1], (int) $m[2]))->format('M Y')] : null;
        [$a, $b] = [$month($from), $month($to)];

        return $a && $b ? "{$a[1]} to {$b[1]} (periods {$a[0]} to {$b[0]})" : 'periods '.($from ?? '—').' to '.($to ?? '—');
    }

    public static function year(int $fiscalYear): string
    {
        return SunPeriods::label($fiscalYear);
    }

    /** Owing, Settled or In credit (§9, T6). */
    public static function status(string|float|null $closing): string
    {
        return match ((float) $closing <=> 0.0) {
            1 => 'Owing',
            0 => 'Settled',
            default => 'In credit',
        };
    }
}
