<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One period placed in a timetable version: an ISO day (1 Mon ... 7 Sun), the bell schedule's period
 * number and a subject. `track` is the subject's track when it was placed (two entries can share a cell
 * only when their tracks differ, L30); `joins_previous` makes it the second half of a double.
 */
class TimetableEntry extends Model
{
    protected $fillable = ['timetable_version_id', 'day', 'period_number', 'subject_id', 'track', 'joins_previous', 'room'];

    protected function casts(): array
    {
        return ['day' => 'integer', 'period_number' => 'integer', 'joins_previous' => 'boolean'];
    }

    public function version()
    {
        return $this->belongsTo(TimetableVersion::class, 'timetable_version_id');
    }

    public function subject()
    {
        return $this->belongsTo(Subject::class);
    }

    /** "Tue period 3" */
    public function cell(): string
    {
        return (BellSlot::DAY_NAMES[$this->day] ?? $this->day).' period '.$this->period_number;
    }
}
