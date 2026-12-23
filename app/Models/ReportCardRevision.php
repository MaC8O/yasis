<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A released report card that changed: by a reopening frozen again or by an applied grade change.
 * The card shows "Revised on …"; `changes` lists what changed (label, from, to).
 */
class ReportCardRevision extends Model
{
    protected $fillable = [
        'term_id', 'student_id', 'section_id', 'result_freeze_id', 'term_reopening_id', 'grade_change_request_id',
        'changes', 'revised_by', 'revised_at',
    ];

    /** Corrections made while the card's release is withdrawn: not shown anywhere until published. */
    public function scopeWaiting($query)
    {
        return $query->whereNull('result_freeze_id');
    }

    protected function casts(): array
    {
        return ['changes' => 'array', 'revised_at' => 'datetime'];
    }

    public function term()
    {
        return $this->belongsTo(Term::class);
    }

    public function student()
    {
        return $this->belongsTo(Student::class);
    }
}
