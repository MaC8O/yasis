<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LeaveType extends Model
{
    protected $fillable = ['name', 'is_paid', 'default_days', 'pending_question'];

    protected function casts(): array
    {
        return ['is_paid' => 'boolean', 'default_days' => 'integer'];
    }

    /** Whether a balance is kept for this type (not for Unpaid, as before phase 10c). */
    public function keepsBalance(): bool
    {
        return $this->name !== 'Unpaid';
    }

    public function leaveRequests()
    {
        return $this->hasMany(LeaveRequest::class);
    }

    public function leaveBalances()
    {
        return $this->hasMany(LeaveBalance::class);
    }
}
