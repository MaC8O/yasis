<?php

namespace App\Http\Controllers\Guardian\Concerns;

use App\Models\Student;
use Illuminate\Http\Request;

trait ResolvesChild
{
    /** $basic: only the columns in Student::BASIC. */
    protected function guardianChildren(Request $request, bool $basic = false)
    {
        return $request->user()->guardian->students()->when($basic, Student::basic())->with('department')->get();
    }

    protected function selectedChild(Request $request): Student
    {
        $children = $this->guardianChildren($request);
        $selected = $children->firstWhere('id', $request->integer('child')) ?? $children->first();

        abort_if(! $selected, 403, 'No linked children.');

        return $selected;
    }
}
