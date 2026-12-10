<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A student or guardian account the school-year switch deactivated (PR E). */
class ArchivedAccount extends Model
{
    public const STUDENT = 'student';

    public const GUARDIAN = 'guardian';

    protected $fillable = ['user_id', 'academic_year_id', 'kind', 'status_before', 'archived_by', 'archived_at',
        'reactivated_at', 'reactivated_how', 'reactivated_enrollment_id'];

    protected function casts(): array
    {
        return ['archived_at' => 'datetime', 'reactivated_at' => 'datetime'];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function academicYear()
    {
        return $this->belongsTo(AcademicYear::class);
    }

    public function archivedBy()
    {
        return $this->belongsTo(User::class, 'archived_by');
    }

    public function isOpen(): bool
    {
        return $this->reactivated_at === null;
    }
}
