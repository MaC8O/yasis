<?php

namespace App\Http\Controllers\Registrar;

use App\Http\Controllers\Controller;
use App\Http\Requests\Registrar\BulkTeachingAssignmentRequest;
use App\Http\Requests\Registrar\TeachingAssignmentRequest;
use App\Models\Section;
use App\Models\StaffProfile;
use App\Models\TeachingAssignment;
use App\Services\ClassesOverview;
use App\Services\TeachingAssignmentService;
use Illuminate\Http\Request;

/**
 * Subject-teacher assignments within the Registrar's classes (phase 11a): by class (every
 * curriculum subject and its teacher, unassigned ones highlighted) and by teacher. Only the
 * Registrar changes them; Admin, Principal and VP read the same overview on Classes & Teachers.
 */
class TeachingAssignmentController extends Controller
{
    public function __construct(private TeachingAssignmentService $service) {}

    public function index(Request $request, ClassesOverview $overview)
    {
        $year = $overview->year($request->integer('academic_year') ?: null);
        $data = $year ? $overview->forYear($year) : ['classes' => collect(), 'teachers' => collect(), 'unassigned' => 0];

        return view('registrar.teaching-assignments.index', [
            'years' => $overview->years(),
            'year' => $year,
            'overview' => $data,
            'subjectsByClass' => $overview->subjectsByClass($data['classes']),
            'teachers' => StaffProfile::where('role_type', 'Teacher')->whereIn('status', ['Active', 'Probation'])
                ->with('user')->get()->sortBy('user.name')->values(),
            'tab' => $request->query('tab') === 'teachers' ? 'teachers' : 'classes',
        ]);
    }

    public function store(TeachingAssignmentRequest $request)
    {
        $data = $request->validated();
        $this->service->assign((int) $data['section_id'], (int) $data['subject_id'], (int) $data['teacher_id'], $request->user());

        return back()->with('status', 'Teaching assignment saved.')->with('open_class', (int) $data['section_id']);
    }

    /** A new teacher from today; the old one's assignment ends today and is kept. */
    public function update(TeachingAssignmentRequest $request, TeachingAssignment $teachingAssignment)
    {
        $teacherId = (int) $request->validated()['teacher_id'];

        if ($teachingAssignment->teacher_id === $teacherId && ! $teachingAssignment->isEnded()) {
            return back()->with('status', 'No change.')->with('open_class', $teachingAssignment->section_id);
        }

        $this->service->changeTeacher($teachingAssignment, $teacherId, $request->user());

        return back()->with('status', "Teacher changed for {$teachingAssignment->subject->name} in {$teachingAssignment->section->name}, from today.")
            ->with('open_class', $teachingAssignment->section_id);
    }

    public function destroy(Request $request, TeachingAssignment $teachingAssignment)
    {
        $outcome = $this->service->remove($teachingAssignment, $request->user());
        $what = "{$teachingAssignment->subject->name} in {$teachingAssignment->section->name}";

        // REG-9: the class just changed opens again.
        return back()->with('open_class', $teachingAssignment->section_id)->with('status', $outcome === 'deleted'
            ? "Teaching assignment removed ({$what}): it was never used."
            : "Teaching assignment ended today ({$what}). It is kept for the record.");
    }

    /** Section detail page: set teachers for several subjects in one save. */
    public function bulk(BulkTeachingAssignmentRequest $request, Section $section)
    {
        $counts = $this->service->bulkSave($section, $request->validated()['teachers'], $request->user());
        $changed = array_sum($counts);

        $message = $changed === 0
            ? 'No changes to save.'
            : "Saved: {$counts['assigned']} assigned, {$counts['reassigned']} changed, {$counts['removed']} removed or ended.";

        return redirect()->route('registrar.sections.show', ['section' => $section, 'tab' => 'assignments'])->with('status', $message);
    }
}
