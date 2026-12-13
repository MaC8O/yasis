<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DocumentRequest extends Model
{
    /** §7.2: the Statement of Marks type; its details are in statements_of_marks. */
    public const STATEMENT_OF_MARKS = 'Statement of Marks';

    protected $fillable = [
        'student_id', 'type', 'status', 'prepared_by', 'approved_by', 'approved_at',
        'principal_approved_by', 'principal_approved_at', 'generated_at', 'notes', 'return_reason',
    ];

    protected function casts(): array
    {
        return ['approved_at' => 'datetime', 'principal_approved_at' => 'datetime', 'generated_at' => 'datetime'];
    }

    /**
     * The status in words, the same everywhere (acceptance test 4): a transcript the VP approved
     * still waits for the Principal, so it isn't shown as "Approved".
     */
    public function statusLabel(): string
    {
        return match ($this->status) {
            'Pending Approval' => 'Awaiting VP approval',
            'Approved' => $this->type === 'Transcript' ? 'Awaiting Principal approval' : 'Approved',
            default => (string) $this->status,
        };
    }

    public function student()
    {
        return $this->belongsTo(Student::class);
    }

    public function preparedBy()
    {
        return $this->belongsTo(StaffProfile::class, 'prepared_by');
    }

    public function approvedBy()
    {
        return $this->belongsTo(StaffProfile::class, 'approved_by');
    }

    public function statement()
    {
        return $this->hasOne(StatementOfMarks::class);
    }

    public function principalApprovedBy()
    {
        return $this->belongsTo(StaffProfile::class, 'principal_approved_by');
    }
}
