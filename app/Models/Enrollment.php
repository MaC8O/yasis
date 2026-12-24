<?php

namespace App\Models;

use App\Services\YearStartAccounts;
use Illuminate\Database\Eloquent\Model;

/**
 * A student's place in a class: Active; Completed (promoted or graduated at the end of the year); Left (left
 * the school during the year, StudentLeaving has the date); Withdrawn (given up, they were never in the class).
 */
class Enrollment extends Model
{
    protected $fillable = ['student_id', 'section_id', 'status'];

    /**
     * PR E: an enrolment saved by any path (registration, class lists, imports, promotions,
     * online registration, placement) reactivates the accounts the school-year switch archived
     * for the student and their guardians. Withdrawn enrolments don't.
     */
    protected static function booted(): void
    {
        static::saved(function (Enrollment $enrollment) {
            if ($enrollment->wasRecentlyCreated || $enrollment->wasChanged(['section_id', 'status'])) {
                app(YearStartAccounts::class)->reactivateFor($enrollment);
            }
        });
    }

    public function student()
    {
        return $this->belongsTo(Student::class);
    }

    public function section()
    {
        return $this->belongsTo(Section::class);
    }
}
