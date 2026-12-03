<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * T3: a linked code printed under a different name, until the Treasurer says whether it is the
 * same student (a rename) or a different one. `pending` holds the account's lines for that year
 * (they match nobody); `warning` (L15, the default name check) leaves them matched.
 */
class SunAccountReview extends Model
{
    public const PENDING = 'pending';

    public const SAME = 'same';

    public const RELINKED = 'relinked';

    /** L15: a name change shown as a warning; the lines stay matched. */
    public const WARNING = 'warning';

    protected $fillable = ['sun_account_id', 'fiscal_year', 'previous_name', 'printed_name', 'status', 'resolved_by', 'resolved_at'];

    protected function casts(): array
    {
        return ['resolved_at' => 'datetime'];
    }

    public function account()
    {
        return $this->belongsTo(SunAccount::class, 'sun_account_id');
    }

    /** Holding: the account's lines for the year match nobody. */
    public function scopePending($query)
    {
        return $query->where('status', self::PENDING);
    }

    /** Waiting for the Treasurer: held or a warning. */
    public function scopeOpen($query)
    {
        return $query->whereIn('status', [self::PENDING, self::WARNING]);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, [self::PENDING, self::WARNING], true);
    }
}
