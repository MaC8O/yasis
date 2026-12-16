<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class LeaveType extends Model
{
    /** Leave beyond the rules: no-limit leave (Unpaid) waits on the school (L20). */
    public const UNPAID_QUESTION = 'L20';

    /** Carry-over waits on the school (L21) until confirmed on Leave Settings. */
    public const CARRY_OVER_QUESTION = 'L21';

    public const CARRY_OVER_CONFIRMED = 'leave_carry_over_confirmed';

    protected $fillable = ['name', 'is_paid', 'limited', 'enabled', 'default_days', 'carry_over_days', 'pending_question'];

    protected $attributes = ['limited' => true, 'enabled' => true, 'carry_over_days' => 0];

    protected function casts(): array
    {
        return ['is_paid' => 'boolean', 'limited' => 'boolean', 'enabled' => 'boolean', 'default_days' => 'integer', 'carry_over_days' => 'integer'];
    }

    /** Whether a balance is kept for this type: a limited type (a yearly number of days). No-limit types (Unpaid) keep none. */
    public function keepsBalance(): bool
    {
        return (bool) $this->limited;
    }

    /** Types staff can ask for now: switched on. */
    public function scopeEnabled(Builder $query): Builder
    {
        return $query->where('enabled', true);
    }

    /** The no-limit type a request over the balance can be split into, while it is switched on (L20). */
    public static function unpaidOption(): ?self
    {
        return static::where('limited', false)->where('enabled', true)->orderByRaw("name = 'Unpaid' desc")->orderBy('id')->first();
    }

    public static function carryOverConfirmed(): bool
    {
        return SystemSetting::get(self::CARRY_OVER_CONFIRMED, '0') === '1';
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
