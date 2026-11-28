<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Who teaches a subject in a class (phase 11a). An assignment runs from starts_on until ended_on;
 * a change of teacher ends one row and opens another, so the history stays. One open assignment
 * per class and subject (the open_key unique index).
 */
class TeachingAssignment extends Model
{
    protected $fillable = ['section_id', 'subject_id', 'teacher_id', 'starts_on', 'ended_on'];

    protected static function booted(): void
    {
        // Rows written without a start (older code, tests) start with their school year.
        static::creating(function (TeachingAssignment $assignment) {
            $assignment->starts_on ??= static::yearStart($assignment->section_id);
        });
    }

    /** The first day of the class's school year (its first term's start), or today if it has no terms. */
    public static function yearStart(int $sectionId): string
    {
        $start = Term::where('academic_year_id', Section::whereKey($sectionId)->value('academic_year_id'))->min('start_date');

        return $start ? substr((string) $start, 0, 10) : now()->toDateString();
    }

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ended_on' => 'date'];
    }

    /** Assignments still running (not ended). */
    public function scopeCurrent($query)
    {
        return $query->whereNull('teaching_assignments.ended_on');
    }

    public function scopeEnded($query)
    {
        return $query->whereNotNull('teaching_assignments.ended_on');
    }

    public function isEnded(): bool
    {
        return $this->ended_on !== null;
    }

    public function section()
    {
        return $this->belongsTo(Section::class);
    }

    public function subject()
    {
        return $this->belongsTo(Subject::class);
    }

    public function teacher()
    {
        return $this->belongsTo(StaffProfile::class, 'teacher_id');
    }
}
