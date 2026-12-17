<?php

namespace App\Support;

/**
 * Timetable PR 3, suggestion H: a fixed colour per subject, the same in every timetable view.
 *
 * 24 colours, each a light background, a darker edge and dark text (text contrast above 6.9:1, past
 * WCAG AA's 4.5:1). Colour is never the only cue: the subject's name is always shown.
 *
 * A subject's colour differs from every subject it shares a grade with, in every grade it belongs to;
 * a timetable-only subject (Chapel) can be placed in any grade, so it differs from all of them.
 */
class SubjectPalette
{
    /** number => [background, edge, text] */
    public const COLOURS = [
        1 => ['#dbeafe', '#3b82f6', '#1e3a8a'],   // blue
        2 => ['#dcfce7', '#22c55e', '#14532d'],   // green
        3 => ['#fef3c7', '#f59e0b', '#78350f'],   // amber
        4 => ['#fce7f3', '#ec4899', '#831843'],   // pink
        5 => ['#ede9fe', '#8b5cf6', '#4c1d95'],   // violet
        6 => ['#ccfbf1', '#14b8a6', '#134e4a'],   // teal
        7 => ['#ffedd5', '#f97316', '#7c2d12'],   // orange
        8 => ['#e0e7ff', '#6366f1', '#312e81'],   // indigo
        9 => ['#fee2e2', '#ef4444', '#7f1d1d'],   // red
        10 => ['#ecfccb', '#84cc16', '#365314'],  // lime
        11 => ['#cffafe', '#06b6d4', '#164e63'],  // cyan
        12 => ['#fae8ff', '#d946ef', '#701a75'],  // fuchsia
        13 => ['#fef9c3', '#eab308', '#713f12'],  // yellow
        14 => ['#d1fae5', '#10b981', '#064e3b'],  // emerald
        15 => ['#e0f2fe', '#0ea5e9', '#0c4a6e'],  // sky
        16 => ['#ffe4e6', '#f43f5e', '#881337'],  // rose
        17 => ['#f3e8ff', '#a855f7', '#581c87'],  // purple
        18 => ['#e7e5e4', '#78716c', '#1c1917'],  // stone
        19 => ['#bfdbfe', '#1d4ed8', '#1e3a8a'],  // deep blue
        20 => ['#bbf7d0', '#15803d', '#14532d'],  // deep green
        21 => ['#fde68a', '#b45309', '#78350f'],  // deep amber
        22 => ['#fbcfe8', '#be185d', '#831843'],  // deep pink
        23 => ['#ddd6fe', '#6d28d9', '#4c1d95'],  // deep violet
        24 => ['#e2e8f0', '#475569', '#0f172a'],  // slate
    ];

    /** The inline style for a subject's colour (a neutral one when it has none). */
    public static function style(?int $colour): string
    {
        [$bg, $edge, $ink] = self::COLOURS[$colour] ?? ['#f5f5f5', '#a3a3a3', '#262626'];

        return "background-color:{$bg};border-left:4px solid {$edge};color:{$ink}";
    }

    /**
     * Colours for the subjects, in order: each gets the lowest colour no neighbour has yet.
     * Colours already fixed ($fixed) are kept.
     *
     * @param  list<int>  $order  subject ids, in the order colours are handed out
     * @param  array<int, list<int>>  $neighbours  subject id => ids it must differ from
     * @param  array<int, int|null>  $fixed  subject id => colour already given
     * @return array<int, int> subject id => colour
     */
    public static function assign(array $order, array $neighbours, array $fixed = []): array
    {
        $colours = array_filter($fixed);
        foreach ($order as $id) {
            if (isset($colours[$id])) {
                continue;
            }
            $colours[$id] = self::lowestFree(array_map(fn ($n) => $colours[$n] ?? null, $neighbours[$id] ?? []));
        }

        return $colours;
    }

    /** The lowest colour not in $taken; past 24, the least used (so the palette repeats evenly). */
    public static function lowestFree(array $taken): int
    {
        $taken = array_filter($taken);
        for ($c = 1; $c <= count(self::COLOURS); $c++) {
            if (! in_array($c, $taken, true)) {
                return $c;
            }
        }
        $uses = array_count_values($taken);
        asort($uses);

        return (int) array_key_first($uses);
    }

    /**
     * Who each subject must differ from: subjects sharing a grade's curriculum, and for a
     * timetable-only subject, every subject (it can be placed in any grade).
     *
     * @param  array<int, list<int>>  $gradeSubjects  grade id => subject ids
     * @param  list<int>  $timetableOnly
     * @param  list<int>  $all
     * @return array<int, list<int>>
     */
    public static function neighbours(array $gradeSubjects, array $timetableOnly, array $all): array
    {
        $nb = array_fill_keys($all, []);
        foreach ($gradeSubjects as $ids) {
            foreach ($ids as $a) {
                foreach ($ids as $b) {
                    if ($a !== $b) {
                        $nb[$a][$b] = true;
                    }
                }
            }
        }
        foreach ($timetableOnly as $t) {
            foreach ($all as $s) {
                if ($s !== $t) {
                    $nb[$t][$s] = true;
                    $nb[$s][$t] = true;
                }
            }
        }

        return array_map(fn ($set) => array_keys($set), $nb);
    }
}
