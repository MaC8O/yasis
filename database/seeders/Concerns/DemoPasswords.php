<?php

namespace Database\Seeders\Concerns;

use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Passwords for seeded accounts. By default each seeder gives its accounts the demo password
 * "password" (or a random one for accounts that never sign in). When DEMO_PASSWORDS_FILE points to a
 * readable CSV (email and password columns), an account listed there gets that password instead, so
 * a fresh local seed keeps the passwords the owner already uses. Empty or missing file: nothing
 * changes. The file is read once per process; passwords are never printed or logged.
 */
final class DemoPasswords
{
    /** @var array<string, string>|null */
    private static ?array $map = null;

    private static ?string $loadedFrom = null;

    /** The hashed password for $email: from the CSV if listed there, else $default (random when null). */
    public static function hashFor(string $email, ?string $default = null): string
    {
        $listed = self::map()[Str::lower(trim($email))] ?? null;

        return Hash::make($listed ?? $default ?? Str::password(16));
    }

    /** Forget what was read (for tests that change the setting). */
    public static function reset(): void
    {
        self::$map = null;
        self::$loadedFrom = null;
    }

    /** @return array<string, string> lower-cased email => plain password */
    private static function map(): array
    {
        $path = trim((string) config('seeding.demo_passwords_file'));
        if (self::$map !== null && self::$loadedFrom === $path) {
            return self::$map;
        }
        self::$loadedFrom = $path;
        self::$map = [];

        if ($path === '' || ! is_file($path) || ! is_readable($path) || ($handle = fopen($path, 'r')) === false) {
            return self::$map;
        }
        $head = fgetcsv($handle) ?: [];
        $head = array_map(fn ($h) => Str::lower(trim((string) preg_replace('/^\xEF\xBB\xBF/', '', (string) $h))), $head);
        $emailAt = array_search('email', $head, true);
        $passwordAt = array_search('password', $head, true);
        if ($emailAt === false) {
            fclose($handle);

            return self::$map;
        }
        $passwordAt = $passwordAt === false ? count($head) - 1 : $passwordAt;
        while (($row = fgetcsv($handle)) !== false) {
            $email = Str::lower(trim((string) ($row[$emailAt] ?? '')));
            $password = (string) ($row[$passwordAt] ?? '');
            if ($email !== '' && $password !== '') {
                self::$map[$email] = $password;
            }
        }
        fclose($handle);

        return self::$map;
    }
}
