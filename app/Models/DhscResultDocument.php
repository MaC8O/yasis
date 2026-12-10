<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** MYUM's official DHSC result document for a school year (PDF or picture), kept for reference. */
class DhscResultDocument extends Model
{
    protected $fillable = ['academic_year_id', 'path', 'original_name', 'mime', 'size', 'sha256', 'uploaded_by'];

    public function academicYear()
    {
        return $this->belongsTo(AcademicYear::class);
    }

    public function uploadedBy()
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /** "1.2 MB" */
    public function sizeText(): string
    {
        return $this->size >= 1048576 ? round($this->size / 1048576, 1).' MB' : max(1, (int) round($this->size / 1024)).' KB';
    }
}
