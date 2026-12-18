<?php

namespace App\Support;

/**
 * Sidebar PR A: which menu item is the current page. Exactly one item at most is lit.
 *
 * An item matches the page when the page's route is the item's own route (the best match), a
 * route under it ("x.y" covers "x.y.*"), or, for an item pointing at a list ("x.index"), any
 * route of that family ("x.*": Edit user under User Management, a class's timetable under
 * Timetables). Of several matches the most specific wins: the exact route, then the longest name.
 */
class NavActive
{
    /**
     * The current item's look, the same for every portal: the brand green a little lighter than the
     * button colour so it stands out from the sidebar, a gold marker on the left edge, white bold text
     * (the icon turns gold in the link itself).
     */
    public const CURRENT = 'relative bg-[color-mix(in_srgb,var(--color-brand)_85%,white)] text-white font-semibold shadow-sm shadow-black/20 '
        .'before:absolute before:left-0 before:inset-y-1.5 before:w-[3px] before:rounded-r-full before:bg-gold';

    /** @param  list<array{route: string}>  $items  @return ?string the route of the current item */
    public static function pick(array $items, ?string $current): ?string
    {
        if (! $current) {
            return null;
        }
        $best = null;
        $bestScore = -1;
        foreach ($items as $item) {
            $score = self::score($item['route'], $current);
            if ($score > $bestScore) {
                [$best, $bestScore] = [$item['route'], $score];
            }
        }

        return $bestScore > 0 ? $best : null;
    }

    /** 0: no match; higher is more specific. */
    public static function score(string $route, string $current): int
    {
        if ($route === $current) {
            return 10000;
        }
        if (str_starts_with($current, $route.'.')) {
            return 5000 + strlen($route);
        }
        if (str_ends_with($route, '.index')) {
            $family = substr($route, 0, -strlen('.index'));
            if (str_starts_with($current, $family.'.')) {
                return strlen($family);
            }
        }

        return 0;
    }
}
