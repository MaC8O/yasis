<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * §10: tuition instalments, stored one row per instalment (number, amount, due month). The default
 * for a school year is four instalments due in June, August, October and January (the school's
 * payment table), with the year's tuition split equally in whole kyats and any remainder on the
 * last. For 2026-2027 the school gave its own amounts (L12, SCHOOL_2026). Plain values, so
 * migrations can use it.
 */
final class FeeInstalments
{
    /** Due months of the default four instalments: [month, years after the school year's start]. */
    public const DUE = [[6, 0], [8, 0], [10, 0], [1, 1]];

    /**
     * L12 (the school's answer of 3 December 2026): the 2026-2027 tuition instalments by grade
     * code, June / August / October / January. Tuition is charged as ten months: one month in the
     * first instalment (paid on registration day with the yearly fee), three in each of the others.
     */
    public const SCHOOL_2026 = [
        'KG1' => ['240000', '720000', '720000', '720000'], 'KG2' => ['240000', '720000', '720000', '720000'],
        '1' => ['240000', '720000', '720000', '720000'], '2' => ['240000', '720000', '720000', '720000'],
        '3' => ['240000', '720000', '720000', '720000'], '4' => ['240000', '720000', '720000', '720000'],
        '5' => ['255000', '765000', '765000', '765000'], '6' => ['255000', '765000', '765000', '765000'],
        '7' => ['255000', '765000', '765000', '765000'], '8' => ['255000', '765000', '765000', '765000'],
        '9' => ['260000', '780000', '780000', '780000'], '10' => ['250000', '750000', '750000', '750000'],
        '11' => ['260000', '780000', '780000', '780000'], '12' => ['260000', '780000', '780000', '780000'],
    ];

    /**
     * The school's 2026-2027 instalments for a grade, if its tuition total is the one they add up
     * to (else null: the equal split stays).
     *
     * @return list<array{number: int, amount: string, due_month: string}>|null
     */
    public static function school2026(string $gradeCode, string $tuition): ?array
    {
        $amounts = self::SCHOOL_2026[$gradeCode] ?? null;
        if (! $amounts || ! BigDecimal::of($tuition)->isEqualTo(array_sum(array_map('intval', $amounts)))) {
            return null;
        }

        return array_map(fn ($i) => ['number' => $i + 1, 'amount' => $amounts[$i], 'due_month' => self::dueDate('2026-2027', self::DUE[$i])], array_keys($amounts));
    }

    /** The yearly fee is due with the first instalment. */
    public const YEARLY_DUE = [6, 0];

    public const PAYMENT_NOTE = 'Fees are payable between the 1st and the 15th of the month.';

    /** From the school's Tuition Discount Schemes document; the Treasurer edits it on the schedule. */
    public const DISCOUNT_NOTES = "Second child: 5% off tuition.\n"
        ."Third child: 10% off tuition.\n"
        ."Fourth child: no tuition.\n"
        ."Tuition paid in full on registration day: 10% off.\n"
        ."Six months' tuition paid on registration day: 5% off.";

    /** The school year's first calendar year: 2026 for "2026-2027". */
    public static function startYear(string $yearLabel): int
    {
        return (int) substr($yearLabel, 0, 4);
    }

    /** "2026-06-01" for [6, 0] in 2026-2027. */
    public static function dueDate(string $yearLabel, array $due): string
    {
        return sprintf('%04d-%02d-01', self::startYear($yearLabel) + $due[1], $due[0]);
    }

    /**
     * The default instalments for an amount: [number, amount, due_month].
     *
     * @return list<array{number: int, amount: string, due_month: string}>
     */
    public static function defaults(string $yearLabel, string $amount, int $count = 4): array
    {
        $parts = self::split($amount, $count);
        $rows = [];
        foreach ($parts as $i => $part) {
            // Four instalments use the school's months; any other count runs every two months from June.
            $due = $count === 4 ? self::DUE[$i] : [((6 + 2 * $i - 1) % 12) + 1, intdiv(6 + 2 * $i - 1, 12)];
            $rows[] = ['number' => $i + 1, 'amount' => $part, 'due_month' => self::dueDate($yearLabel, $due)];
        }

        return $rows;
    }

    /**
     * Split an amount into whole-kyat parts: each is the amount divided by the count, rounded down,
     * and the last takes the remainder (2,550,001 in 4 is 637,500 × 3 and 637,501).
     *
     * @return list<string>
     */
    public static function split(string $amount, int $count): array
    {
        $total = BigDecimal::of($amount)->toScale(0, RoundingMode::DOWN);
        $count = max(1, $count);
        $each = $total->dividedBy($count, 0, RoundingMode::DOWN);
        $last = $total->minus($each->multipliedBy($count - 1));

        return [...array_fill(0, $count - 1, (string) $each), (string) $last];
    }
}
