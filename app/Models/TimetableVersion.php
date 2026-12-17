<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One timetable of a class (timetable PR 2): a draft (at most one per class), published from a date
 * (ended the day before the next one starts), or withdrawn (replaced before it took effect).
 */
class TimetableVersion extends Model
{
    protected $fillable = ['section_id', 'status', 'effective_from', 'effective_until', 'copied_from_version_id', 'note', 'created_by', 'published_by', 'published_at'];

    protected function casts(): array
    {
        return ['effective_from' => 'date', 'effective_until' => 'date', 'published_at' => 'datetime'];
    }

    public function section()
    {
        return $this->belongsTo(Section::class);
    }

    public function entries()
    {
        return $this->hasMany(TimetableEntry::class)->orderBy('day')->orderBy('period_number')->orderBy('track');
    }

    public function copiedFrom()
    {
        return $this->belongsTo(self::class, 'copied_from_version_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function publisher()
    {
        return $this->belongsTo(User::class, 'published_by');
    }

    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }

    public function scopePublished($query)
    {
        return $query->where('status', 'published');
    }

    /** Published and in force on the date. */
    public function scopeOn($query, Carbon|string $date)
    {
        $d = Carbon::parse($date)->toDateString();

        return $query->published()->whereDate('effective_from', '<=', $d)
            ->where(fn ($q) => $q->whereNull('effective_until')->orWhereDate('effective_until', '>=', $d));
    }

    /** Published and in force on some day from the date onward. */
    public function scopeInForceFrom($query, Carbon|string $date)
    {
        $d = Carbon::parse($date)->toDateString();

        return $query->published()->where(fn ($q) => $q->whereNull('effective_until')->orWhereDate('effective_until', '>=', $d));
    }

    /** "Published from 3 Mar 2027", "until 31 Mar 2027" added once replaced. */
    public function describe(): string
    {
        return match ($this->status) {
            'draft' => 'Draft',
            'withdrawn' => 'Withdrawn (was to start '.$this->effective_from?->format('j M Y').')',
            default => 'In effect from '.$this->effective_from->format('j M Y').($this->effective_until ? ' until '.$this->effective_until->format('j M Y') : ''),
        };
    }
}
