<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * The newest database dump in the backups folder beside the app (`~/isms-backups` on staging, where
 * each deploy's backup goes; config app.backup_dir). The app only reads the folder's file list.
 * Hostinger's own backups are made in hPanel, which the app can't see.
 */
class BackupStatus
{
    public static function dir(): string
    {
        return (string) config('app.backup_dir');
    }

    /** @return array{file: string, at: CarbonImmutable, bytes: int, count: int}|null */
    public static function latest(): ?array
    {
        $dir = self::dir();
        $files = is_dir($dir) ? (glob($dir.'/*.sql.gz') ?: []) : [];
        if ($files === []) {
            return null;
        }
        usort($files, fn ($a, $b) => filemtime($b) <=> filemtime($a));

        return ['file' => basename($files[0]), 'at' => CarbonImmutable::createFromTimestamp(filemtime($files[0]))->setTimezone(config('app.timezone')),
            'bytes' => (int) filesize($files[0]), 'count' => count($files)];
    }
}
