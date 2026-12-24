<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RenameGradeLevelRequest;
use App\Http\Requests\Admin\StoreGradeLevelRequest;
use App\Models\GradeLevel;
use App\Services\GradeLevelService;
use Illuminate\Http\Request;

class GradeLevelController extends Controller
{
    public function __construct(private GradeLevelService $levels)
    {
    }

    public function index()
    {
        return view('admin.grade-levels.index', [
            // The classes that keep a level in use, per school year (newest first), for the links.
            'levels' => GradeLevel::ordered()->withCount('sections')
                ->with(['sections' => fn ($q) => $q->select('id', 'grade_level_id', 'academic_year_id', 'archived_at')->with('academicYear:id,year_label')])->get(),
        ]);
    }

    public function store(StoreGradeLevelRequest $request)
    {
        $level = $this->levels->create($request->validated(), $request->user());

        $before = GradeLevel::where('sort_order', '<', $level->sort_order)->ordered()->get()->last();
        $last = ! GradeLevel::where('sort_order', '>', $level->sort_order)->exists();

        return back()->with('status', "{$level->name} added ".($last ? 'at the end of the list.' : ($before ? "after {$before->name}." : 'as the first level.')));
    }

    public function update(RenameGradeLevelRequest $request, GradeLevel $gradeLevel)
    {
        $this->levels->rename($gradeLevel, $request->validated('name'), $request->user());

        return back()->with('status', "Renamed to {$gradeLevel->name}.");
    }

    public function move(Request $request, GradeLevel $gradeLevel, string $direction)
    {
        $this->levels->move($gradeLevel, $direction, $request->user());

        return back()->with('status', "{$gradeLevel->name} moved {$direction}.");
    }

    public function retire(Request $request, GradeLevel $gradeLevel)
    {
        $this->levels->retire($gradeLevel, $request->user());

        return back()->with('status', "{$gradeLevel->name} retired. It can no longer be chosen for a section.");
    }

    public function restore(Request $request, GradeLevel $gradeLevel)
    {
        $this->levels->restore($gradeLevel, $request->user());

        return back()->with('status', "{$gradeLevel->name} restored.");
    }
}
