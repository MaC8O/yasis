<?php

namespace App\Models;

use App\Support\DecidedText;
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

    /** For someone who decides a transcript second: what already happened (TwoKeyApprovalService). */
    public function decidedText(): string
    {
        if ($this->status === 'Pending Approval') {
            return 'This transcript was already submitted for approval.';
        }
        $did = $this->status === 'Returned' ? 'returned' : 'approved';

        return $this->principal_approved_at !== null
            ? DecidedText::for('This transcript', $did, 'Principal', $this->principalApprovedBy, $this->principal_approved_at)
            : DecidedText::for('This transcript', $did, 'VP', $this->approvedBy, $this->approved_at);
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
