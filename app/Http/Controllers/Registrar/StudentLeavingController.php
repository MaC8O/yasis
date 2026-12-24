<?php

namespace App\Http\Controllers\Registrar;

use App\Http\Controllers\Controller;
use App\Http\Requests\Registrar\LeaveStudentRequest;
use App\Models\Section;
use App\Models\Student;
use App\Services\StudentLeavingService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** Transfer / Drop and Mark Graduated: the page that shows what leaving does, the leaving itself, its undo, and coming back in the same school year. */
class StudentLeavingController extends Controller
{
    public function __construct(private StudentLeavingService $leavings) {}

    /** The last school day first, then what leaving on that day does; only then can it be confirmed. */
    public function create(Request $request, string $student, string $kind)
    {
        $student = Student::query()->select([...Student::BASIC, 'admission_date'])->whereKey($student)->firstOrFail();
        if ($student->enrollment_status !== 'Enrolled') {
            return redirect()->route('registrar.students.show', $student)->with('warning', "{$student->name} is already marked {$student->enrollment_status}.");
        }
        $request->validate(['last_day' => ['nullable', 'date_format:Y-m-d']], ['last_day.date_format' => 'Enter the last school day as a date.']);
        $lastDay = $request->filled('last_day') ? Carbon::parse($request->input('last_day'))->startOfDay() : today();
        $status = $kind === 'graduate' ? 'Graduated' : 'Transferred';
        $problem = $this->leavings->dateProblem($student, $lastDay);

        return view('registrar.students.leave', [
            'student' => $student, 'kind' => $kind, 'status' => $status, 'lastDay' => $lastDay, 'problem' => $problem,
            'preview' => $problem ? null : $this->leavings->preview($student, $status, $lastDay),
            'pendingExitRequests' => $kind === 'transfer' ? $student->exitRequests()->pending()->latest('id')->get() : collect(),
        ]);
    }

    public function transfer(LeaveStudentRequest $request, string $student)
    {
        $student = Student::findBasic($student);
        $exitRequestId = $request->validated('exit_request_id');
        $this->leavings->leave($request->user(), $student, 'Transferred', Carbon::parse($request->validated('last_day'))->startOfDay(), $exitRequestId ? (int) $exitRequestId : null);

        return redirect()->route('registrar.students.show', $student)
            ->with('status', "{$student->name} marked Transferred. A Transfer/Leaving Certificate draft was created."
                .($exitRequestId ? ' The pending exit request was marked processed.' : ''));
    }

    public function graduate(LeaveStudentRequest $request, string $student)
    {
        $student = Student::findBasic($student);
        $this->leavings->leave($request->user(), $student, 'Graduated', Carbon::parse($request->validated('last_day'))->startOfDay());

        return redirect()->route('registrar.students.show', $student)
            ->with('status', "{$student->name} marked Graduated. Completion Certificate and final transcript drafts were created.");
    }

    /** Back in the same school year (not a mistake): the first day back and the class. */
    public function comeBack(Request $request, string $student)
    {
        $student = Student::findBasic($student);
        $data = $request->validate([
            'first_day' => ['required', 'date_format:Y-m-d'],
            'section_id' => ['required', 'integer', 'exists:sections,id'],
        ], ['first_day.required' => 'Enter the first day back.', 'first_day.date_format' => 'Enter the first day back as a date.', 'section_id.required' => 'Choose the class.']);
        $section = Section::findOrFail($data['section_id']);
        $notes = $this->leavings->comeBack($request->user(), $student, Carbon::parse($data['first_day'])->startOfDay(), $section);

        return redirect()->route('registrar.students.show', $student)
            ->with('status', "{$student->name} is Enrolled again in {$section->name}.")->with('warning', $notes === [] ? null : implode(' ', $notes));
    }

    /** For a student marked as left before last school days were recorded. */
    public function lastDay(Request $request, string $student)
    {
        $student = Student::findBasic($student);
        $data = $request->validate(['last_day' => ['required', 'date_format:Y-m-d']],
            ['last_day.required' => 'Enter the last school day.', 'last_day.date_format' => 'Enter the last school day as a date.']);
        $leaving = $this->leavings->recordLastDay($request->user(), $student, Carbon::parse($data['last_day'])->startOfDay());

        return redirect()->route('registrar.students.show', $student)->with('status', "{$student->name}'s last school day is {$leaving->last_day->format('j M Y')}.");
    }

    public function undo(Request $request, string $student)
    {
        $student = Student::findBasic($student);
        $data = $request->validate(['undo_reason' => ['required', 'string', 'max:255']], ['undo_reason.required' => 'Say why the leaving is undone.'], ['undo_reason' => 'reason']);
        $notes = $this->leavings->undo($request->user(), $student, $data['undo_reason']);

        return redirect()->route('registrar.students.show', $student)
            ->with('status', "{$student->name} is Enrolled again.")->with('warning', $notes === [] ? null : implode(' ', $notes));
    }
}
