<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LeaveBalance extends Model
{
    protected $fillable = ['staff_id', 'leave_type_id', 'year', 'allocated', 'pending', 'used', 'low_balance_notified_at'];

    protected function casts(): array
    {
        return ['low_balance_notified_at' => 'datetime'];
    }

    public function staff()
    {
        return $this->belongsTo(StaffProfile::class, 'staff_id');
    }

    public function leaveType()
    {
        return $this->belongsTo(LeaveType::class);
    }

    public function getRemainingAttribute(): int
    {
        return $this->allocated - $this->used - $this->pending;
    }
}
