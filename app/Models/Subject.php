<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Subject extends Model
{
    protected $fillable = ['code', 'name', 'department_id'];

    /** Timetable-only subjects (Chapel, L26) are placed on timetables but are in no curriculum. */
    protected function casts(): array
    {
        return ['timetable_only' => 'boolean'];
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
