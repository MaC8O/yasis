<?php

namespace App\Models;

use App\Support\Admissions\ApplicationForm;
use Illuminate\Database\Eloquent\Model;

/** A file uploaded with an application, on the private "applications" disk. */
class AdmissionApplicationDocument extends Model
{
    public const DISK = 'applications';

    protected $fillable = ['admission_application_id', 'item_code', 'stored_path', 'original_name', 'mime', 'size', 'uploaded_at', 'removed_at'];

    protected function casts(): array
    {
        return ['uploaded_at' => 'datetime', 'removed_at' => 'datetime'];
    }

    public function application()
    {
        return $this->belongsTo(AdmissionApplication::class, 'admission_application_id');
    }

    public function isSensitive(): bool
    {
        return in_array($this->item_code, ApplicationForm::SENSITIVE_DOCUMENTS, true);
    }

    public function sizeText(): string
    {
        return $this->size >= 1048576 ? number_format($this->size / 1048576, 1).' MB' : max(1, (int) round($this->size / 1024)).' KB';
    }
}
