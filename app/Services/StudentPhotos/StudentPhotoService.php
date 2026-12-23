<?php

namespace App\Services\StudentPhotos;

use App\Models\IssuedStudentId;
use App\Models\Student;
use App\Models\User;
use App\Services\AuditService;
use App\Services\Behavior\BehaviorAccess;
use App\Support\StudentId;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Student photos (C9): one per student, on the private `student_photos` disk, never public.
 *
 * - Accepted: JPEG or PNG, checked by content (not the name or the browser's type), at most
 *   MAX_BYTES and MAX_PIXELS before decoding, so a small file can't unpack into a huge image.
 * - Stored: turned upright (EXIF), scaled down to fit MAX_SIDE × MAX_SIDE (never up, never
 *   cropped) and saved again as JPEG. Saving again drops the camera's metadata (GPS, device).
 * - Who sees it: the same rule as the student's record ({@see BehaviorAccess::canViewStudent}):
 *   the VP, the Principal, the Admin, the Registrar, teachers of the student this school year,
 *   the student, and the student's own guardians. Other staff (Treasurer, HR) don't.
 */
class StudentPhotoService
{
    public const DISK = 'student_photos';

    public const MAX_BYTES = 10 * 1024 * 1024;

    public const MAX_PIXELS = 40_000_000;

    public const MAX_SIDE = 600;

    public const TYPES = ['image/jpeg' => 'JPEG', 'image/png' => 'PNG'];

    public function __construct(private AuditService $audit, private BehaviorAccess $access) {}

    public function canView(User $user, Student $student): bool
    {
        return $this->access->canViewStudent($user, $student);
    }

    /** "JPEG" / "PNG" when the bytes are one of those images, otherwise null. */
    public static function imageType(string $bytes): ?string
    {
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        if (! isset(self::TYPES[$mime])) {
            return null;
        }
        $info = @getimagesizefromstring($bytes);
        if ($info === false || ($info['mime'] ?? null) !== $mime) {
            return null;
        }

        return self::TYPES[$mime];
    }

    /**
     * Why these bytes can't be a student photo, or null when they can.
     */
    public static function problem(string $bytes): ?string
    {
        if (strlen($bytes) > self::MAX_BYTES) {
            return 'larger than '.(self::MAX_BYTES / 1024 / 1024).' MB';
        }
        if (! self::imageType($bytes)) {
            return 'not a JPEG or PNG image';
        }
        [$width, $height] = getimagesizefromstring($bytes);
        if ($width < 1 || $height < 1 || $width * $height > self::MAX_PIXELS) {
            return 'too many pixels (more than '.(self::MAX_PIXELS / 1_000_000).' megapixels)';
        }

        return null;
    }

    /**
     * Save $bytes as the student's photo, replacing any earlier one. The earlier file is deleted
     * only after the database change is committed.
     */
    public function store(User $actor, Student $student, string $bytes, string $via = 'profile'): void
    {
        if ($problem = self::problem($bytes)) {
            throw ValidationException::withMessages(['photo' => "The photo can't be used: it is {$problem}."]);
        }

        $path = Str::random(40).'.jpg';
        Storage::disk(self::DISK)->put($path, $this->normalise($bytes));

        try {
            $old = DB::transaction(function () use ($actor, $student, $path, $via) {
                $old = $student->photo_path;
                $student->forceFill(['photo_path' => $path])->save();
                $this->audit->log($actor, $old ? 'Replaced student photo' : 'Uploaded student photo', 'Student', $student->id, ['via' => $via]);

                return $old;
            });
        } catch (\Throwable $e) {
            Storage::disk(self::DISK)->delete($path);
            throw $e;
        }

        if ($old) {
            $this->deleteFile($old);
        }
    }

    public function remove(User $actor, Student $student): void
    {
        $old = $student->photo_path;
        if (! $old) {
            return;
        }
        DB::transaction(function () use ($actor, $student) {
            $student->forceFill(['photo_path' => null])->save();
            $this->audit->log($actor, 'Removed student photo', 'Student', $student->id);
        });
        $this->deleteFile($old);
    }

    /** Delete a stored photo file (used by erasure too). Only plain file names on this disk. */
    public function deleteFile(?string $path): void
    {
        if ($path && ! str_contains($path, '/') && ! str_contains($path, '\\') && ! str_contains($path, '..')) {
            Storage::disk(self::DISK)->delete($path);
        }
    }

    /** The student whose current ID is the file name's stem ("a050.jpg" → A050), or null. */
    public static function studentForFileName(string $name): ?Student
    {
        $stem = pathinfo($name, PATHINFO_FILENAME);
        $key = StudentId::normalize($stem);
        if ($key === '' || StudentId::isErased($key)) {
            return null;
        }
        $student = IssuedStudentId::with(['student' => Student::basic()])->where('key', $key)->first()?->student;

        return $student && StudentId::normalize($student->student_id_number) === $key ? $student : null;
    }

    /** Upright, at most MAX_SIDE on each side, JPEG at quality 85, without metadata. */
    private function normalise(string $bytes): string
    {
        $image = @imagecreatefromstring($bytes);
        if ($image === false) {
            throw ValidationException::withMessages(['photo' => "The photo can't be used: it could not be read as an image."]);
        }
        $image = $this->upright($image, $bytes);

        $width = imagesx($image);
        $height = imagesy($image);
        $scale = min(1, self::MAX_SIDE / max($width, $height));
        $newWidth = max(1, (int) round($width * $scale));
        $newHeight = max(1, (int) round($height * $scale));

        $out = imagecreatetruecolor($newWidth, $newHeight);
        // Transparent PNG areas become white rather than black in the JPEG.
        imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
        imagecopyresampled($out, $image, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

        ob_start();
        imagejpeg($out, null, 85);
        $data = ob_get_clean();
        imagedestroy($image);
        imagedestroy($out);

        return $data;
    }

    private function upright(\GdImage $image, string $bytes): \GdImage
    {
        if (! function_exists('exif_read_data') || self::imageType($bytes) !== 'JPEG') {
            return $image;
        }
        $exif = @exif_read_data('data://image/jpeg;base64,'.base64_encode($bytes));
        $rotated = match ($exif['Orientation'] ?? 1) {
            3 => imagerotate($image, 180, 0),
            6 => imagerotate($image, -90, 0),
            8 => imagerotate($image, 90, 0),
            default => null,
        };
        if ($rotated) {
            imagedestroy($image);

            return $rotated;
        }

        return $image;
    }
}
