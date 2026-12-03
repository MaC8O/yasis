<?php

namespace App\Services\Admissions;

use App\Support\Admissions\ApplicationForm;
use Illuminate\Http\UploadedFile;

/**
 * Decides what an application document really is from its content, never from its name or the
 * browser's declared type. Accepted: JPG, PNG and PDF, at most 5 MB. The extension must match
 * what the content is (.jpeg is fine for a JPG). Images must also decode as images.
 */
class DocumentInspector
{
    public const TYPES = [
        'jpg' => ['mime' => 'image/jpeg', 'label' => 'JPG'],
        'png' => ['mime' => 'image/png', 'label' => 'PNG'],
        'pdf' => ['mime' => 'application/pdf', 'label' => 'PDF'],
    ];

    /**
     * @return array{extension: string, mime: string, label: string}|string the detected type, or
     *                                                                      the reason it is refused
     */
    public function inspect(UploadedFile $file): array|string
    {
        $name = $file->getClientOriginalName();
        $path = $file->getRealPath();
        if (! $file->isValid() || ! $path || ! is_readable($path) || filesize($path) === 0) {
            return "{$name} is empty or could not be read.";
        }
        if (filesize($path) > ApplicationForm::MAX_FILE_BYTES) {
            return "{$name} is larger than 5 MB. Take the photo again at a lower size, or scan the document at a lower resolution.";
        }

        $detected = $this->detect($path);
        if ($detected === null) {
            return "{$name} is not a JPG, PNG or PDF file.";
        }

        $extension = strtolower($file->getClientOriginalExtension());
        $extension = $extension === 'jpeg' ? 'jpg' : $extension;
        if ($extension !== $detected) {
            return "{$name} ends in .".($extension ?: '(nothing)').' but the file is a '.self::TYPES[$detected]['label'].'. Rename it and attach it again.';
        }

        return ['extension' => $detected] + self::TYPES[$detected];
    }

    /** 'jpg' | 'png' | 'pdf' | null */
    private function detect(string $path): ?string
    {
        $head = (string) file_get_contents($path, false, null, 0, 8);

        if (str_starts_with($head, '%PDF-')) {
            return 'pdf';
        }

        $image = match (true) {
            str_starts_with($head, "\xFF\xD8\xFF") => ['jpg', IMAGETYPE_JPEG],
            str_starts_with($head, "\x89PNG\r\n\x1A\n") => ['png', IMAGETYPE_PNG],
            default => null,
        };
        if (! $image) {
            return null;
        }

        $info = @getimagesize($path);

        return $info && $info[2] === $image[1] && $info[0] > 0 && $info[1] > 0 ? $image[0] : null;
    }
}
