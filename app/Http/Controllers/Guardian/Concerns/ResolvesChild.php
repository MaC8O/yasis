<?php

namespace App\Http\Controllers\Guardian\Concerns;

use App\Models\Student;
use App\Support\FamilyAccess;
use Illuminate\Http\Request;

trait ResolvesChild
{
    /** Who a guardian's pages list (FamilyAccess). $basic: only the columns in Student::BASIC. */
    protected function guardianChildren(Request $request, bool $basic = false)
    {
        return FamilyAccess::children($request->user(), $request->user()->guardian->students()->when($basic, Student::basic())->with('department')->get());
    }

    protected function selectedChild(Request $request): Student
    {
        $children = $this->guardianChildren($request);
        $selected = $children->firstWhere('id', $request->integer('child')) ?? $children->first();

        abort_if(! $selected, 403, 'No linked children.');

        return $selected;
    }

    /** For a report card and for what the guardian does: the child they chose, never another one in their place. */
    protected function chosenChild(Request $request, int $id): Student
    {
        return $this->guardianChildren($request, basic: true)->firstWhere('id', $id) ?? abort(403, 'This child is not on your list. Children who left are listed until their school year ends.');
    }
}
