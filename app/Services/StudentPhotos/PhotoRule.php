<?php

namespace App\Services\StudentPhotos;

use Closure;

/** The validation rule for one uploaded student photo: JPEG or PNG by content, within the limits. */
class PhotoRule
{
    public static function make(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            if (! $value instanceof \Illuminate\Http\UploadedFile || ! $value->isValid()) {
                $fail('The photo could not be uploaded. Try again.');

                return;
            }
            if ($value->getSize() > StudentPhotoService::MAX_BYTES) {
                $fail('The photo is larger than '.(StudentPhotoService::MAX_BYTES / 1024 / 1024).' MB.');

                return;
            }
            if ($problem = StudentPhotoService::problem($value->get())) {
                $fail("The photo can't be used: it is {$problem}.");
            }
        };
    }
}
