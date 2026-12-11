<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;

/**
 * The school logo and the icons made from it (System Settings › School profile).
 *
 * - An upload must really be a PNG or JPEG (checked from its bytes, not its name), at most 4 MB
 *   and 4,000 px a side (checked before it is decoded). It is decoded and saved again with GD,
 *   which drops anything else the file carried, metadata included.
 * - Kept in the private storage folder (storage/app/private/branding) and served by the app
 *   (BrandingController), so no public link is needed. Not in the repository.
 * - Without an upload, the plain default icon in resources/branding is used. The files are read
 *   from disk, not the database, so an error page can show the logo while the database is down.
 */
class SchoolLogo
{
    public const MAX_BYTES = 4 * 1024 * 1024;

    public const MAX_SIDE = 4000;

    /** Served file => [size in px, square icon?, background (null = transparent)]. */
    public const FILES = [
        'logo.png' => [512, false, null],
        'icon-16.png' => [16, true, null],
        'icon-32.png' => [32, true, null],
        'apple-touch-icon.png' => [180, true, [255, 255, 255]], // iOS would fill transparency with black
        'icon-192.png' => [192, true, null],
        'icon-512.png' => [512, true, null],
    ];

    public function __construct(private AuditService $audit) {}

    public static function uploadedDir(): string
    {
        return (string) config('app.branding_dir', storage_path('app/private/branding'));
    }

    public static function defaultDir(): string
    {
        return resource_path('branding');
    }

    public static function hasUpload(): bool
    {
        return is_file(self::uploadedDir().'/logo.png');
    }

    /** The file to serve: the uploaded one, else the default. Null for a name that isn't ours. */
    public static function path(string $file): ?string
    {
        if ($file !== 'favicon.ico' && ! array_key_exists($file, self::FILES)) {
            return null;
        }
        $uploaded = self::uploadedDir().'/'.$file;

        return self::hasUpload() && is_file($uploaded) ? $uploaded : self::defaultDir().'/'.$file;
    }

    /** Changes with each upload, for long browser caching. */
    public static function version(): string
    {
        return self::hasUpload() ? substr((string) @file_get_contents(self::uploadedDir().'/version'), 0, 12) ?: 'u' : 'default';
    }

    public static function url(string $file): string
    {
        return $file === 'favicon.ico'
            ? url('/favicon.ico').'?v='.self::version()
            : route('branding.file', ['file' => $file, 'v' => self::version()]);
    }

    /** The logo for a PDF, embedded in the file (dompdf reads no remote images). */
    public static function dataUri(): string
    {
        return 'data:image/png;base64,'.base64_encode((string) file_get_contents(self::path('logo.png')));
    }

    /** Checks, converts and stores an upload. Throws a validation error on field "logo". */
    public function store(UploadedFile $upload, User $actor): void
    {
        $image = self::decode((string) $upload->getRealPath(), (int) $upload->getSize());
        $width = imagesx($image);
        $height = imagesy($image);

        $old = self::hasUpload() ? hash_file('sha256', self::uploadedDir().'/logo.png') : null;
        $work = self::uploadedDir().'.new';
        File::deleteDirectory($work);
        File::ensureDirectoryExists($work, 0700); // private, like the other upload folders
        self::writeAll($image, $work);
        imagedestroy($image);
        $new = hash_file('sha256', $work.'/logo.png');
        file_put_contents($work.'/version', substr($new, 0, 12));

        File::deleteDirectory(self::uploadedDir());
        File::moveDirectory($work, self::uploadedDir());

        $this->audit->log($actor, 'Uploaded school logo', 'SystemSetting', null, [
            'uploaded' => ['type' => $upload->getMimeType(), 'bytes' => (int) $upload->getSize(), 'width' => $width, 'height' => $height],
            'logo_sha256' => ['from' => $old, 'to' => $new],
        ]);
    }

    public function remove(User $actor): bool
    {
        if (! self::hasUpload()) {
            return false;
        }
        $old = hash_file('sha256', self::uploadedDir().'/logo.png');
        File::deleteDirectory(self::uploadedDir());
        $this->audit->log($actor, 'Removed school logo', 'SystemSetting', null, ['logo_sha256' => ['from' => $old, 'to' => null], 'now' => 'the default icon']);

        return true;
    }

    /** @return \GdImage */
    private static function decode(string $path, int $bytes)
    {
        $refuse = fn (string $message) => ValidationException::withMessages(['logo' => $message]);
        if ($bytes > self::MAX_BYTES) {
            throw $refuse('The logo may not be larger than 4 MB.');
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path);
        $info = @getimagesize($path);
        if (! in_array($mime, ['image/png', 'image/jpeg'], true) || ! $info || ! in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG], true)) {
            throw $refuse('The logo must be a PNG or JPG image.');
        }
        if ($info[0] > self::MAX_SIDE || $info[1] > self::MAX_SIDE) {
            throw $refuse('The logo may be at most '.number_format(self::MAX_SIDE).' pixels wide and high.');
        }
        if ($info[0] < 16 || $info[1] < 16) {
            throw $refuse('The logo must be at least 16 pixels wide and high.');
        }
        $image = @imagecreatefromstring((string) file_get_contents($path));
        if (! $image) {
            throw $refuse('The logo could not be read as an image.');
        }

        return $image;
    }

    /** The logo, the icons and favicon.ico from one image, into $dir. */
    public static function writeAll($image, string $dir): void
    {
        foreach (self::FILES as $file => [$size, $square, $background]) {
            $out = self::fit($image, $size, $square, $background);
            imagepng($out, $dir.'/'.$file, 9);
            imagedestroy($out);
        }
        self::writeIco([$dir.'/icon-16.png', $dir.'/icon-32.png'], $dir.'/favicon.ico');
    }

    /** Scaled to fit $size (never enlarged for the logo); square icons are centred on a canvas. */
    private static function fit($image, int $size, bool $square, ?array $background)
    {
        $w = imagesx($image);
        $h = imagesy($image);
        $scale = min($size / $w, $size / $h, $square ? INF : 1);
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));
        [$cw, $ch] = $square ? [$size, $size] : [$nw, $nh];

        $out = imagecreatetruecolor($cw, $ch);
        imagealphablending($out, false);
        imagesavealpha($out, true);
        $fill = $background ? imagecolorallocatealpha($out, ...[...$background, 0]) : imagecolorallocatealpha($out, 0, 0, 0, 127);
        imagefilledrectangle($out, 0, 0, $cw, $ch, $fill);
        imagealphablending($out, $background !== null);
        imagecopyresampled($out, $image, intdiv($cw - $nw, 2), intdiv($ch - $nh, 2), 0, 0, $nw, $nh, $w, $h);

        return $out;
    }

    /** An .ico holding PNG images (read by every current browser). */
    private static function writeIco(array $pngs, string $target): void
    {
        $images = array_map(fn ($p) => [(string) file_get_contents($p), getimagesize($p)], $pngs);
        $header = pack('vvv', 0, 1, count($images));
        $offset = 6 + 16 * count($images);
        $entries = '';
        $data = '';
        foreach ($images as [$png, $info]) {
            $entries .= pack('CCCCvvVV', $info[0] % 256, $info[1] % 256, 0, 0, 1, 32, strlen($png), $offset);
            $offset += strlen($png);
            $data .= $png;
        }
        file_put_contents($target, $header.$entries.$data);
    }
}
