<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One time away from the school: the last school day and, once the student is back, the return date.
 * Recorded with Transfer / Drop or Mark Graduated (StudentLeavingService); a mistake is undone, never deleted.
 */
class StudentLeaving extends Model
{
    protected $fillable = [
        'student_id', 'kind', 'last_day', 'return_date', 'places', 'documents', 'exit_request_id', 'recorded_by',
        'returned_by', 'returned_at', 'undone_by', 'undone_at', 'undo_reason',
    ];

    protected function casts(): array
    {
        return ['last_day' => 'date', 'return_date' => 'date', 'places' => 'array', 'documents' => 'array',
            'returned_at' => 'datetime', 'undone_at' => 'datetime'];
    }

    public function scopeInForce($query)
    {
        return $query->whereNull('undone_at');
    }

    /** The student is still away: not undone and not back. */
    public function scopeOpen($query)
    {
        return $query->inForce()->whereNull('return_date');
    }

    public function student()
    {
        return $this->belongsTo(Student::class)->select(Student::BASIC);
    }

    public function recordedBy()
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
