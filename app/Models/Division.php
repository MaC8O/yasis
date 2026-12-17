<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A division of the school (timetable PR B): a named group of grades, such as Middle School, that can
 * have its own bell schedule. Which grades are in each waits for the school (L33).
 */
class Division extends Model
{
    protected $fillable = ['name', 'sort_order', 'pending_question'];

    public function gradeLevels()
    {
        return $this->hasMany(GradeLevel::class)->orderBy('sort_order');
    }

    public function bellSchedules()
    {
        return $this->hasMany(BellSchedule::class);
    }

    public function scopeOrdered($query)
    {
        return $query->orderBy('sort_order')->orderBy('name');
    }
}
