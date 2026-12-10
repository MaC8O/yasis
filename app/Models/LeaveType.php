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

    /** TCH-4: "You have 1 sick-leave day left; this request is 3 days." */
    public function shortfallMessage(int $left, int $days): string
    {
        $left = max(0, $left);

        return 'You have '.$left.' '.mb_strtolower($this->name).'-leave '.($left === 1 ? 'day' : 'days').' left; this request is '
            .$days.' '.($days === 1 ? 'day' : 'days').'.';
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
