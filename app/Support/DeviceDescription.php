<?php

namespace App\Support;

/**
 * A short browser and device description from a User-Agent, for the audit log: "Chrome on
 * Android", "Safari on iPhone", "Edge on Windows". Only the browser text the visitor sends is
 * read; nothing is looked up, and no location is worked out from the IP address. The text can be
 * made up by the sender, like any header, so it describes rather than proves.
 */
class DeviceDescription
{
    public const MAX = 60;

    public static function from(?string $agent): ?string
    {
        $agent = trim((string) $agent);
        if ($agent === '') {
            return null;
        }

        $browser = self::browser($agent);
        $system = self::system($agent);
        $text = $system !== null ? "{$browser} on {$system}" : $browser;

        return mb_substr($text, 0, self::MAX);
    }

    private static function browser(string $a): string
    {
        return match (true) {
            str_contains($a, 'HeadlessChrome') => 'Headless Chrome',
            (bool) preg_match('/\bEdg(e|A|iOS)?\//', $a) => 'Edge',
            (bool) preg_match('/\b(OPR|Opera)\//', $a) => 'Opera',
            str_contains($a, 'SamsungBrowser/') => 'Samsung Internet',
            str_contains($a, 'Viber') => 'Viber',
            (bool) preg_match('/\b(Firefox|FxiOS)\//', $a) => 'Firefox',
            (bool) preg_match('/\b(Chrome|CriOS|Chromium)\//', $a) => 'Chrome',
            str_contains($a, 'Safari/') && str_contains($a, 'Version/') => 'Safari',
            ! str_starts_with($a, 'Mozilla/') && preg_match('/^([A-Za-z][\w.-]{0,30})/', $a, $m) === 1 => $m[1],
            default => 'Unknown browser',
        };
    }

    private static function system(string $a): ?string
    {
        return match (true) {
            str_contains($a, 'Android') => 'Android',
            str_contains($a, 'iPhone') => 'iPhone',
            str_contains($a, 'iPad') => 'iPad',
            str_contains($a, 'CrOS') => 'Chrome OS',
            str_contains($a, 'Windows') => 'Windows',
            str_contains($a, 'Macintosh') || str_contains($a, 'Mac OS X') => 'Mac',
            str_contains($a, 'Linux') => 'Linux',
            default => null,
        };
    }
}
