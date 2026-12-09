<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A parent or guardian. Most have a login (user); one added from an application without a usable
 * e-mail has none until sign-in by phone (online registration R3), so its name is kept here too.
 */
class Guardian extends Model
{
    protected $fillable = ['user_id', 'name', 'relationship', 'phone', 'occupation', 'viber', 'address', 'contact_email', 'other_phones', 'contact_to_check'];

    /** C8: contact_to_check is set by the student list import (which parent's phone or e-mail is unknown). */
    protected $casts = ['contact_to_check' => 'boolean'];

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
        return \App\Support\PhoneNumber::normalize($phone);
    }
}
