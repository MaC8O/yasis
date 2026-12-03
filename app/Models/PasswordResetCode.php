<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A one-time reset code (hash only), see {@see \App\Services\ResetCodeService}. */
class PasswordResetCode extends Model
{
    protected $fillable = ['user_id', 'code_hash', 'issued_by', 'expires_at', 'failed_attempts', 'used_at', 'cancelled_at'];

    protected $hidden = ['code_hash'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'used_at' => 'datetime', 'cancelled_at' => 'datetime'];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function issuer()
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    /** Not used, not cancelled, not expired. */
    public function scopeLive($query)
    {
        return $query->whereNull('used_at')->whereNull('cancelled_at')->where('expires_at', '>', now());
    }
}
