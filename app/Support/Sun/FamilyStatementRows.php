<?php

namespace App\Support\Sun;

use Brick\Math\BigDecimal;

/**
 * The rows of a family statement with a running balance worked out from the lines the family sees.
 * Both the Fees page and the statement PDF use it, so a new statement layout (L16, the school's own
 * format) only changes the two templates.
 *
 * - The balance starts at the year's opening balance and adds each row in Sun's order: month, then
 *   the order the lines came in (line id).
 * - Lines the Treasurer hid by hand are one "Adjustments" row (their total), placed where the first
 *   of them falls. With $showHidden (leadership only) they are listed one by one instead, marked.
 * - Sun's own running balance is never used: it jumps where a hidden line is left out.
 *
 * Every row adds up, so the last balance is the year's closing balance (checked when the statement
 * was built at publish).
 *
 * Amounts are strings with 2 decimals. 'charged' holds a positive amount and 'credited' a payment,
 * allowance or other credit (as a positive number); the other is null. 'balance' is signed: owing
 * positive, in credit negative.
 */
class FamilyStatementRows
{
    /**
     * @param  array  $content  a SunFamilyStatement's content
     * @return list<array{kind: string, month: string, date: ?string, reference: ?string, description: string, charged: ?string, credited: ?string, balance: string, hidden: bool}>
     */
    public static function rows(array $content, bool $showHidden = false): array
    {
        $visible = array_map(fn ($l) => $l + ['hidden' => false], $content['lines']);
        $hidden = array_map(fn ($l) => $l + ['hidden' => true], $content['hidden']);
        $all = [...$visible, ...$hidden];
        usort($all, fn ($a, $b) => [$a['month'], $a['id']] <=> [$b['month'], $b['id']]);

        $balance = BigDecimal::of($content['opening'])->toScale(2);
        $rows = [];
        $adjustmentsPlaced = false;
        foreach ($all as $line) {
            if ($line['hidden'] && ! $showHidden) {
                if ($adjustmentsPlaced) {
                    continue;
                }
                $adjustmentsPlaced = true;
                $amount = BigDecimal::of($content['adjustments']);
                if ($amount->isZero()) {
                    continue; // hidden lines that cancel out: nothing to show
                }
                $balance = $balance->plus($amount);
                $rows[] = self::row('adjustments', ['month' => $line['month']], 'Adjustments', $amount, $balance, false);

                continue;
            }
            $amount = BigDecimal::of($line['amount']);
            $balance = $balance->plus($amount);
            $rows[] = self::row('line', $line, self::description($line), $amount, $balance, $line['hidden']);
        }

        return $rows;
    }

    /**
     * The column totals of these rows, so the summary matches what is printed above it:
     * opening + charged − credited = closing.
     *
     * @return array{charged: string, credited: string}
     */
    public static function totals(array $rows): array
    {
        $charged = BigDecimal::zero()->toScale(2);
        $credited = BigDecimal::zero()->toScale(2);
        foreach ($rows as $row) {
            $charged = $charged->plus($row['charged'] ?? '0');
            $credited = $credited->plus($row['credited'] ?? '0');
        }

        return ['charged' => (string) $charged, 'credited' => (string) $credited];
    }

    /** What a line is called: its memo, or its category when the memo is empty (erased). */
    public static function description(array $line): string
    {
        return $line['memo'] !== '' ? $line['memo'] : ucfirst(str_replace('_', ' ', $line['category']));
    }

    /**
     * L16: the date printed on a row, as on the school's Statement of Account: the typed date
     * (statements built before L16 have none, so the month's first day), "d M Y".
     */
    public static function date(array $row): string
    {
        return \Illuminate\Support\Carbon::parse($row['date'] ?? $row['month'])->format('j M Y');
    }

    /** The "Balance brought forward" date: the financial year's first day (1 April). */
    public static function broughtForwardDate(array $content): string
    {
        $start = $content['year_start'] ?? ((int) substr($content['year_label'], 0, 4)).'-04-01';

        return \Illuminate\Support\Carbon::parse($start)->format('j M Y');
    }

    /** "Balance as of": the date Sun printed the listing the statement was built from (else $fallback). */
    public static function asOfDate(array $content, ?\DateTimeInterface $fallback = null): string
    {
        return \Illuminate\Support\Carbon::parse($content['as_of'] ?? $fallback ?? now())->format('j M Y');
    }

    private static function row(string $kind, array $line, string $description, BigDecimal $amount, BigDecimal $balance, bool $hidden): array
    {
        return [
            'kind' => $kind,
            'month' => $line['month'],
            'date' => $line['date'] ?? null,
            'reference' => $line['reference'] ?? null,
            'description' => $description,
            'charged' => $amount->isPositive() ? (string) $amount->toScale(2) : null,
            'credited' => $amount->isNegative() ? (string) $amount->negated()->toScale(2) : null,
            'balance' => (string) $balance->toScale(2),
            'hidden' => $hidden,
        ];
    }
}
