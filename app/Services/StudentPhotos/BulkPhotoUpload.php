<?php

namespace App\Services\StudentPhotos;

use App\Models\User;
use App\Services\AuditService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use ZipArchive;

/**
 * Bulk student photos (C9): a zip of photos named by student ID (A050.jpg), previewed, then saved.
 *
 * The zip is refused whole, with nothing saved, when it:
 * - isn't a zip, is encrypted, or holds more than MAX_FILES files or more than MAX_TOTAL bytes
 *   unpacked (counted from the bytes actually read, not the sizes the zip claims);
 * - holds a folder or any name with "/" or "\" (also __MACOSX/), a name with "..", a drive letter
 *   or a control character, or another zip (by name or by content).
 * Nothing is ever unpacked to disk by its name: each file is read into memory and only its name's
 * stem is used, to find the student. Saved photos get random names (StudentPhotoService).
 *
 * Each remaining file is then: matched (one file for a student ID that exists), a duplicate (two
 * or more files for the same student, case-insensitive: none of them is used), unmatched (no
 * student holds that ID) or not used (not a .jpg/.jpeg/.png, or not a JPEG or PNG inside).
 * Save checks everything again from the stored zip; the preview's result is never trusted.
 */
class BulkPhotoUpload
{
    public const MAX_FILES = 500;

    public const MAX_TOTAL = 200 * 1024 * 1024;

    /** The file-count limit; config('student_photos.zip_max_files') may lower it (tests). */
    public static function maxFiles(): int
    {
        return (int) config('student_photos.zip_max_files', self::MAX_FILES);
    }

    /** The unpacked-size limit in bytes; config('student_photos.zip_max_bytes') may lower it (tests). */
    public static function maxTotal(): int
    {
        return (int) config('student_photos.zip_max_bytes', self::MAX_TOTAL);
    }

    public const PENDING_MINUTES = 60;

    public const EXTENSIONS = ['jpg', 'jpeg', 'png'];

    public const FOLDER_HINT = 'Zip the photo files themselves, not the folder they are in.';

    public function __construct(private StudentPhotoService $photos, private AuditService $audit) {}

    /** @return array{token: string, preview: array} */
    public function stage(UploadedFile $zip, User $user): array
    {
        $this->purgeExpired();
        $token = (string) Str::uuid();
        $path = $this->pendingPath($user, $token);
        Storage::disk(StudentPhotoService::DISK)->put($path, $zip->get());

        try {
            $preview = $this->inspect(Storage::disk(StudentPhotoService::DISK)->path($path));
        } catch (ValidationException $e) {
            Storage::disk(StudentPhotoService::DISK)->delete($path);
            throw $e;
        }

        return ['token' => $token, 'preview' => $preview];
    }

    /** The preview of a staged zip (checked again from the file). */
    public function preview(string $token, User $user): array
    {
        return $this->inspect($this->stagedFile($token, $user));
    }

    /** Save the matched photos of a staged zip; the zip is then deleted. @return int how many saved */
    public function save(string $token, User $user): int
    {
        $file = $this->stagedFile($token, $user);
        $result = $this->inspect($file, withBytes: true);
        $saved = 0;
        foreach ($result['matched'] as $row) {
            $this->photos->store($user, $row['student'], $row['bytes'], 'bulk zip');
            $saved++;
        }
        $this->audit->log($user, 'Uploaded student photos from a zip', 'Student', null, [
            'saved' => $saved,
            'unmatched' => count($result['unmatched']),
            'duplicates' => count($result['duplicates']),
            'not_used' => count($result['not_used']),
        ]);
        $this->cancel($token, $user);

        return $saved;
    }

    public function cancel(string $token, User $user): void
    {
        Storage::disk(StudentPhotoService::DISK)->delete($this->pendingPath($user, $token));
    }

    public function purgeExpired(): int
    {
        $disk = Storage::disk(StudentPhotoService::DISK);
        $expired = collect($disk->files('pending'))->filter(fn ($f) => $disk->lastModified($f) < now()->subMinutes(self::PENDING_MINUTES)->getTimestamp());
        $expired->each(fn ($f) => $disk->delete($f));

        return $expired->count();
    }

    /**
     * Read the zip: refuse it whole for anything structural, otherwise sort its files.
     *
     * @return array{matched: list<array>, duplicates: list<array>, unmatched: list<array>, not_used: list<array>, files: int}
     */
    public function inspect(string $file, bool $withBytes = false): array
    {
        $zip = new ZipArchive;
        if ($zip->open($file, ZipArchive::RDONLY) !== true) {
            throw $this->refuse("This isn't a zip file that can be opened.");
        }

        try {
            $count = $zip->count();
            if ($count === 0) {
                throw $this->refuse('The zip is empty.');
            }
            if ($count > self::maxFiles()) {
                throw $this->refuse("The zip holds {$count} files; at most ".self::maxFiles().' at a time. Split it into smaller zips.');
            }

            // First pass: names, encryption and the sizes the zip declares.
            $entries = [];
            $declared = 0;
            for ($i = 0; $i < $count; $i++) {
                $stat = $zip->statIndex($i, ZipArchive::FL_UNCHANGED);
                $name = (string) ($stat['name'] ?? '');
                if ($problem = self::nameProblem($name)) {
                    throw $this->refuse($problem);
                }
                if (($stat['encryption_method'] ?? 0) !== 0) {
                    throw $this->refuse('The zip is password-protected. Make a zip without a password.');
                }
                if (in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), ['zip', 'rar', '7z', 'gz', 'tar', 'tgz'], true)) {
                    throw $this->refuse('The zip holds another archive ('.$name.'). Put only photos in it.');
                }
                $declared += (int) ($stat['size'] ?? 0);
                if ($declared > self::maxTotal()) {
                    throw $this->refuse($this->tooBig());
                }
                $entries[$i] = $name;
            }

            // Second pass: the real bytes, each capped, counted toward the total as read.
            $read = 0;
            $rows = [];
            foreach ($entries as $i => $name) {
                $bytes = $zip->getFromIndex($i, StudentPhotoService::MAX_BYTES + 1);
                if ($bytes === false) {
                    throw $this->refuse("A file in the zip ({$name}) can't be read. Make the zip again.");
                }
                $read += strlen($bytes);
                if ($read > self::maxTotal()) {
                    throw $this->refuse($this->tooBig());
                }
                if (str_starts_with($bytes, "PK\x03\x04") || str_starts_with($bytes, "PK\x05\x06")) {
                    throw $this->refuse('The zip holds another zip ('.$name.'). Put only photos in it.');
                }
                $rows[] = ['name' => $name, 'bytes' => $bytes];
            }
        } finally {
            $zip->close();
        }

        return $this->sort($rows, $withBytes, $count);
    }

    /** Why this entry name refuses the whole zip, or null. */
    public static function nameProblem(string $name): ?string
    {
        if ($name === '' || preg_match('/[\x00-\x1F\x7F]/', $name)) {
            return 'The zip holds a file with an unusable name. Rename it and make the zip again.';
        }
        if (str_contains($name, '..')) {
            return 'The zip holds a file whose name points outside the zip ('.$name.'). Rename it and make the zip again.';
        }
        if (str_contains($name, '/') || str_contains($name, '\\') || preg_match('/^[A-Za-z]:/', $name)) {
            return 'The zip holds a folder ('.$name.'). '.self::FOLDER_HINT;
        }

        return null;
    }

    private function sort(array $rows, bool $withBytes, int $count): array
    {
        $result = ['matched' => [], 'duplicates' => [], 'unmatched' => [], 'not_used' => [], 'files' => $count];
        $byStudent = [];
        foreach ($rows as $row) {
            $name = $row['name'];
            if (! in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), self::EXTENSIONS, true)) {
                $result['not_used'][] = ['name' => $name, 'reason' => 'not a .jpg or .png file'];

                continue;
            }
            if ($problem = StudentPhotoService::problem($row['bytes'])) {
                $result['not_used'][] = ['name' => $name, 'reason' => $problem];

                continue;
            }
            $student = StudentPhotoService::studentForFileName($name);
            if (! $student) {
                $result['unmatched'][] = ['name' => $name, 'reason' => 'no student has the ID '.pathinfo($name, PATHINFO_FILENAME)];

                continue;
            }
            $byStudent[$student->id][] = ['name' => $name, 'student' => $student] + ($withBytes ? ['bytes' => $row['bytes']] : []);
        }

        foreach ($byStudent as $files) {
            if (count($files) > 1) {
                $names = implode(', ', array_column($files, 'name'));
                foreach ($files as $f) {
                    $result['duplicates'][] = ['name' => $f['name'], 'student' => $f['student'], 'reason' => "more than one photo for {$f['student']->student_id_number} ({$names}); none of them is used"];
                }

                continue;
            }
            $f = $files[0];
            $result['matched'][] = $f + ['replaces' => $f['student']->photo_path !== null];
        }

        foreach (['matched', 'duplicates', 'unmatched', 'not_used'] as $list) {
            usort($result[$list], fn ($a, $b) => strnatcasecmp($a['name'], $b['name']));
        }

        return $result;
    }

    private function stagedFile(string $token, User $user): string
    {
        $path = $this->pendingPath($user, $token);
        if (! Storage::disk(StudentPhotoService::DISK)->exists($path)) {
            throw $this->refuse('That upload has expired or was already saved. Upload the zip again.');
        }

        return Storage::disk(StudentPhotoService::DISK)->path($path);
    }

    private function pendingPath(User $user, string $token): string
    {
        if (! Str::isUuid($token)) {
            throw $this->refuse('That upload is not valid. Upload the zip again.');
        }

        return "pending/{$user->id}-{$token}.zip";
    }

    private function tooBig(): string
    {
        return 'The photos in the zip add up to more than '.(self::maxTotal() / 1024 / 1024).' MB. Split it into smaller zips.';
    }

    private function refuse(string $message): ValidationException
    {
        return ValidationException::withMessages(['zip' => $message]);
    }
}
