<?php

namespace App\Http\Controllers\Student\Concerns;

use App\Models\Student;
use Illuminate\Http\Request;

trait ResolvesOwnStudent
{
    /** The signed-in student's record, only the columns in Student::BASIC: their pages show nothing private. */
    protected function ownStudent(Request $request): Student
    {
        return Student::query()->select(Student::BASIC)->where('user_id', $request->user()->id)->first()
            ?? abort(403, 'No student record linked to this account.');
    }
}
