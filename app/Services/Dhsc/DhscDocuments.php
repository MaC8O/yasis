<?php

namespace App\Services\Dhsc;

use App\Models\AcademicYear;
use App\Models\DhscResultDocument;
use App\Models\User;
use App\Services\AuditService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * MYUM's official DHSC result document (PDF, JPG or PNG), attached for a school year for
 * reference. Checked from its bytes, not its name; kept on the private dhsc_results disk under a
 * random name; read only through DhscUploadController (Registrar, VP, Principal) as a download.
 * Attaching and removing are audited with the file's fingerprint.
 */
class DhscDocuments
{
    public const MAX_BYTES = 10 * 1024 * 1024;

    public const TYPES = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png'];

    public function __construct(private AuditService $audit) {}

    public function store(UploadedFile $file, AcademicYear $year, User $actor): DhscResultDocument
    {
        $path = $file->getRealPath();
        $size = (int) filesize($path);
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path);
        $head = (string) file_get_contents($path, false, null, 0, 8);
        $ok = match ($mime) {
            'application/pdf' => str_starts_with($head, '%PDF-'),
            'image/jpeg', 'image/png' => ($info = @getimagesize($path)) !== false && in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG], true),
            default => false,
        };
        if (! $ok) {
            throw ValidationException::withMessages(['document' => "MYUM's document must be a PDF, JPG or PNG file."]);
        }
        if ($size > self::MAX_BYTES || $size === 0) {
            throw ValidationException::withMessages(['document' => 'The document must be at most 10 MB.']);
        }

        $stored = "documents/{$year->id}/".Str::uuid().'.'.self::TYPES[$mime];
        $sha = hash_file('sha256', $path);
        $name = mb_substr(trim(preg_replace('/[\x00-\x1F\x7F\/\\\\]+/u', ' ', $file->getClientOriginalName())) ?: 'MYUM result.'.self::TYPES[$mime], 0, 200);
        Storage::disk(DhscResultUpload::DISK)->put($stored, file_get_contents($path));

        try {
            return DB::transaction(function () use ($year, $stored, $name, $mime, $size, $sha, $actor) {
                $doc = DhscResultDocument::create(['academic_year_id' => $year->id, 'path' => $stored, 'original_name' => $name,
                    'mime' => $mime, 'size' => $size, 'sha256' => $sha, 'uploaded_by' => $actor->id]);
                $this->audit->log($actor, 'Attached MYUM result document', 'AcademicYear', $year->id, [
                    'document_id' => $doc->id, 'name' => $name, 'type' => $mime, 'bytes' => $size, 'sha256' => $sha,
                ]);

                return $doc;
            });
        } catch (\Throwable $e) {
            Storage::disk(DhscResultUpload::DISK)->delete($stored);
            throw $e;
        }
    }

    public function remove(DhscResultDocument $doc, User $actor): void
    {
        DB::transaction(function () use ($doc, $actor) {
            $this->audit->log($actor, 'Removed MYUM result document', 'AcademicYear', $doc->academic_year_id, [
                'document_id' => $doc->id, 'name' => $doc->original_name, 'sha256' => $doc->sha256,
            ]);
            $doc->delete();
        });
        Storage::disk(DhscResultUpload::DISK)->delete($doc->path);
    }
}
