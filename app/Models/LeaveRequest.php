<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LeaveRequest extends Model
{
    protected $fillable = [
        'staff_id', 'leave_type_id', 'split_of_id', 'from_date', 'to_date', 'days',
        'reason', 'status', 'submitted_by', 'decided_by', 'decided_at', 'rejection_reason',
    ];

    protected function casts(): array
    {
        return ['from_date' => 'date', 'to_date' => 'date', 'decided_at' => 'datetime'];
    }

    public function staff()
    {
        return $this->belongsTo(StaffProfile::class, 'staff_id');
    }

    public function leaveType()
    {
        return $this->belongsTo(LeaveType::class);
    }

    public function submittedBy()
    {
        return $this->belongsTo(StaffProfile::class, 'submitted_by');
    }

    public function decidedBy()
    {
        return $this->belongsTo(StaffProfile::class, 'decided_by');
    }

    /** Split request: the Unpaid half points at the half kept against the balance. */
    public function splitOf()
    {
        return $this->belongsTo(LeaveRequest::class, 'split_of_id');
    }

    public function splitPart()
    {
        return $this->hasOne(LeaveRequest::class, 'split_of_id');
    }

    /** The other half of a split request, if this is one. */
    public function splitPartner(): ?LeaveRequest
    {
        return $this->split_of_id ? $this->splitOf : $this->splitPart;
    }

    public function staffAttendances()
    {
        return $this->hasMany(StaffAttendance::class);
    }
}
