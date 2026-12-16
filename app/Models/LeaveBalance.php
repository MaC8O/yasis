<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LeaveBalance extends Model
{
    protected $fillable = ['staff_id', 'leave_type_id', 'year', 'allocated', 'carried', 'pending', 'used', 'low_balance_notified_at'];

    protected function casts(): array
    {
        return ['low_balance_notified_at' => 'datetime', 'carried' => 'integer'];
    }

    public function staff()
    {
        return $this->belongsTo(StaffProfile::class, 'staff_id');
    }

    public function leaveType()
    {
        return $this->belongsTo(LeaveType::class);
    }

    /** The type's own days, without what was carried in: the "5" of "5 + 2 carried". */
    public function getOwnDaysAttribute(): int
    {
        return $this->allocated - (int) $this->carried;
    }

    public function getRemainingAttribute(): int
    {
        return $this->allocated - $this->used - $this->pending;
    }
}
