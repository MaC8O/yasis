<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/** When the app was last deployed and at which commit: written by `php artisan deploy:record`. */
class DeployRecord
{
    public static function path(): string
    {
        return storage_path('app/private/deploy.json');
    }

    public static function write(): array
    {
        $record = ['commit' => GitInfo::head()['commit'] ?? null, 'recorded_at' => now()->toIso8601String()];
        @mkdir(dirname(self::path()), 0750, true);
        file_put_contents(self::path(), json_encode($record, JSON_PRETTY_PRINT));

        return $record;
    }

    /** @return array{commit: ?string, at: CarbonImmutable}|null */
    public static function last(): ?array
    {
        $data = is_file(self::path()) ? json_decode((string) file_get_contents(self::path()), true) : null;
        if (! is_array($data) || empty($data['recorded_at'])) {
            return null;
        }

        return ['commit' => $data['commit'] ?? null, 'at' => CarbonImmutable::parse($data['recorded_at'])];
    }
}
