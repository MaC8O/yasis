<?php

namespace App\Models;

use App\Support\SubjectPalette;
use Illuminate\Database\Eloquent\Model;

class Subject extends Model
{
    protected $fillable = ['code', 'name', 'department_id'];

    /** Timetable-only subjects (Chapel, L26) are placed on timetables but are in no curriculum. */
    protected function casts(): array
    {
        return ['timetable_only' => 'boolean', 'colour' => 'integer'];
    }

    protected static function booted(): void
    {
        // Suggestion H: a new subject takes a colour no other subject has, while the palette lasts.
        static::created(function (self $subject) {
            if ($subject->colour === null) {
                $subject->forceFill(['colour' => SubjectPalette::lowestFree(self::whereKeyNot($subject->id)->pluck('colour')->all())])->saveQuietly();
            }
        });
    }

    /**
     * The subjects this one must differ from in colour: every subject in a grade it is in, and the
     * timetable-only ones (any subject, for a timetable-only subject).
     *
     * @return list<int>
     */
    public function colourNeighbours(): array
    {
        if ($this->timetable_only) {
            return self::whereKeyNot($this->id)->pluck('id')->all();
        }
        $grades = SubjectOffering::where('subject_id', $this->id)->pluck('grade_level_id');

        return SubjectOffering::whereIn('grade_level_id', $grades)->where('subject_id', '!=', $this->id)->pluck('subject_id')
            ->merge(self::where('timetable_only', true)->whereKeyNot($this->id)->pluck('id'))->unique()->values()->all();
    }

    /** Gives the subject a new colour if a neighbour has the same one (after it joins a grade). */
    public function keepColourDistinct(): void
    {
        $taken = self::whereIn('id', $this->colourNeighbours())->pluck('colour')->filter()->all();
        if ($this->colour === null || in_array($this->colour, $taken, true)) {
            $this->forceFill(['colour' => SubjectPalette::lowestFree($taken)])->saveQuietly();
        }
    }

    /** The inline style of the subject's colour. */
    public function colourStyle(): string
    {
        return SubjectPalette::style($this->colour);
    }

    public function department()
    {
        return $this->belongsTo(Department::class);
    }

    public function teachingAssignments()
    {
        return $this->hasMany(TeachingAssignment::class);
    }

    public function offerings()
    {
        return $this->hasMany(SubjectOffering::class);
    }

    public function assessmentCategories()
    {
        return $this->hasMany(AssessmentCategory::class);
    }
}
