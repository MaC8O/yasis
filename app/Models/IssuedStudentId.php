<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * A student ID the school has issued (C5). `key` is the ID normalised by
 * {@see \App\Support\StudentId::normalize()}; `student_id_number` is how it was first written.
 * Never deleted: an ID stays reserved after its student leaves, changes ID or is erased.
 */
class IssuedStudentId extends Model
{
    protected $fillable = ['key', 'student_id_number', 'student_id'];

    public function student()
    {
        return $this->belongsTo(Student::class);
    }

    public function delete(): ?bool
    {
        throw new LogicException('Issued student IDs are never deleted: the ID must stay reserved.');
    }
}
