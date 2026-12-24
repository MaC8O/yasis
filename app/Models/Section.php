<?php

namespace App\Models;

use App\Support\TimeAway;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class Section extends Model
{
    protected $fillable = ['academic_year_id', 'department_id', 'grade_level_id', 'letter', 'name', 'homeroom_teacher_id', 'capacity', 'home_room', 'archived_at'];

    /** Phase 11a: a class's name is its grade level's name and its letter, e.g. "Grade 10-A", "Kindergarten 1-A". */
    public static function buildName(string $levelName, string $letter): string
    {
        return $levelName.'-'.$letter;
    }

    protected function casts(): array
    {
        return ['archived_at' => 'datetime'];
    }

    /** Sections still in use (not archived). */
    public function scopeActive($query)
    {
        return $query->whereNull('archived_at');
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    /**
     * School order: by grade level (KG1, KG2, 1 … 12), sections without a level last, then by
     * name so "Grade 9-A" comes before "Grade 9-B".
     */
    public function scopeOrderByGradeLevel($query)
    {
        $level = '(SELECT grade_levels.sort_order FROM grade_levels WHERE grade_levels.id = sections.grade_level_id)';

        return $query->orderByRaw("{$level} IS NULL")->orderByRaw($level)->orderByRaw('LENGTH(sections.name), sections.name');
    }

    public function gradeLevel()
    {
        return $this->belongsTo(GradeLevel::class);
    }

    public function academicYear()
    {
        return $this->belongsTo(AcademicYear::class);
    }

    public function department()
    {
        return $this->belongsTo(Department::class);
    }

    public function homeroomTeacher()
    {
        return $this->belongsTo(StaffProfile::class, 'homeroom_teacher_id');
    }

    public function enrollments()
    {
        return $this->hasMany(Enrollment::class);
    }

    /**
     * The class list on a day: students in the class, and one who left up to and including their last
     * school day. For the daily register and the lesson lists.
     *
     * @return Collection<int, Student>
     */
    public function rosterOn(CarbonInterface|string $date): Collection
    {
        $rows = $this->enrollments()->whereIn('status', ['Active', 'Left'])->with(['student' => fn ($q) => $q->select(Student::BASIC)])->get()->filter(fn ($e) => $e->student);
        $away = TimeAway::forStudents($rows->pluck('student_id'));
        $last = StudentLeaving::lastDays($rows);
        $day = $date instanceof CarbonInterface ? $date->toDateString() : $date;

        return $rows->reject(fn ($e) => $away->leftBefore($e->student_id, $day) !== null || ($e->status === 'Left' && $day > ($last[$e->id] ?? '')))
            ->pluck('student')->values();
    }

    /** Places of students who left, each with `last_day` (Y-m-d), by name. @return Collection<int, Enrollment> */
    public function leftPlaces(): Collection
    {
        $rows = $this->enrollments()->where('status', 'Left')->with(['student' => fn ($q) => $q->select(Student::BASIC)])->get()->filter(fn ($e) => $e->student);
        $last = StudentLeaving::lastDays($rows);

        return $rows->each(fn ($e) => $e->setAttribute('last_day', $last[$e->id] ?? null))->sortBy(fn ($e) => $e->student->name)->values();
    }

    public function teachingAssignments()
    {
        return $this->hasMany(TeachingAssignment::class);
    }

    public function attendanceRecords()
    {
        return $this->hasMany(AttendanceRecord::class);
    }

    public function assessmentCategories()
    {
        return $this->hasMany(AssessmentCategory::class);
    }
}
