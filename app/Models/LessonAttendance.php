<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Lesson attendance PR 1: one student in one timetabled lesson (a class, date, period and subject). */
class LessonAttendance extends Model
{
    protected $table = 'lesson_attendance';

    protected $fillable = ['student_id', 'section_id', 'subject_id', 'term_id', 'lesson_date', 'period_number', 'status', 'remark', 'absence_notice_id', 'teacher_id', 'recorded_by'];

    protected function casts(): array
    {
        return ['lesson_date' => 'date', 'period_number' => 'integer'];
    }

    public function student()
    {
        return $this->belongsTo(Student::class);
    }

    public function section()
    {
        return $this->belongsTo(Section::class);
    }

    public function subject()
    {
        return $this->belongsTo(Subject::class);
    }

    public function term()
    {
        return $this->belongsTo(Term::class);
    }

    public function recordedBy()
    {
        return $this->belongsTo(StaffProfile::class, 'recorded_by');
    }
}
