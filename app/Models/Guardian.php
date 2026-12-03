<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A parent or guardian. Most have a login (user); one added from an application without a usable
 * e-mail has none until sign-in by phone (online registration R3), so its name is kept here too.
 */
class Guardian extends Model
{
    protected $fillable = ['user_id', 'name', 'relationship', 'phone', 'occupation', 'viber', 'address'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function students()
    {
        return $this->belongsToMany(Student::class, 'student_guardian')
            ->withPivot('is_primary')
            ->withTimestamps();
    }

    public function absenceNotices()
    {
        return $this->hasMany(AbsenceNotice::class);
    }

    public function displayName(): string
    {
        return $this->user?->name ?? $this->name ?? '—';
    }

    public function hasLogin(): bool
    {
        return $this->user_id !== null;
    }

    /** Digits only, with +95 / 95 read as a leading 0: for matching phone numbers. */
    public static function normalizePhone(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);
        if ($digits === '') {
            return null;
        }
        if (str_starts_with($digits, '95') && strlen($digits) >= 9) {
            $digits = '0'.substr($digits, 2);
        }

        return $digits;
    }
}
