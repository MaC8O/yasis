<?php

namespace App\Models;

use App\Support\DecidedText;
use Illuminate\Database\Eloquent\Model;

class GradeChangeRequest extends Model
{
    protected $fillable = [
        'assessment_id', 'student_id', 'term_id', 'old_score', 'new_score', 'reason', 'status',
        'requested_by', 'vp_approved_by', 'vp_approved_at',
        'principal_approved_by', 'principal_approved_at', 'applied_at',
    ];

    protected function casts(): array
    {
        return [
            'old_score' => 'decimal:2',
            'new_score' => 'decimal:2',
            'vp_approved_at' => 'datetime',
            'principal_approved_at' => 'datetime',
            'applied_at' => 'datetime',
        ];
    }

    /** For someone who decides second: what already happened (TwoKeyApprovalService). */
    public function decidedText(): string
    {
        // Only the teacher who asked can cancel, and a cancelled request is never touched again.
        if ($this->status === 'Cancelled') {
            return DecidedText::for('This grade change request', 'cancelled', 'teacher who asked for it', $this->requestedBy, $this->updated_at);
        }
        $did = ['VP_Approved' => 'approved', 'Applied' => 'approved and applied', 'Rejected' => 'rejected'][$this->status] ?? 'decided';

        return $this->principal_approved_at !== null
            ? DecidedText::for('This grade change request', $did, 'Principal', $this->principalApprovedBy, $this->principal_approved_at)
            : DecidedText::for('This grade change request', $did, 'VP', $this->vpApprovedBy, $this->vp_approved_at);
    }

    public function assessment()
    {
        return $this->belongsTo(Assessment::class);
    }

    public function student()
    {
        return $this->belongsTo(Student::class);
    }

    public function term()
    {
        return $this->belongsTo(Term::class);
    }

    public function requestedBy()
    {
        return $this->belongsTo(StaffProfile::class, 'requested_by');
    }

    public function vpApprovedBy()
    {
        return $this->belongsTo(StaffProfile::class, 'vp_approved_by');
    }

    public function principalApprovedBy()
    {
        return $this->belongsTo(StaffProfile::class, 'principal_approved_by');
    }
}
