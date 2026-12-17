<?php

namespace App\Http\Controllers\VpAcademic;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Subject;
use App\Services\AuditService;
use Illuminate\Http\Request;

/**
 * §3.6 Module 3: the VP Academic owns the subject catalogue. Classes and who teaches what are the
 * Registrar's (phase 11a); the VP reads them on Classes & Teachers (vp_academic.classes.index).
 */
class SubjectCatalogController extends Controller
{
    public function index()
    {
        return view('vp_academic.subjects.index', [
            'subjects' => Subject::with('department')->withCount('teachingAssignments')->orderBy('code')->get(),
            'departments' => Department::whereIn('level', ['Secondary', 'Primary', 'Early Years'])->orderBy('name')->get(),
        ]);
    }

    public function storeSubject(Request $request, AuditService $audit)
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:20', 'unique:subjects,code'],
            'name' => ['required', 'string', 'max:255'],
            'department_id' => ['required', 'exists:departments,id'],
        ]);

        $subject = Subject::create($data);
        $audit->log($request->user(), 'Added subject to catalogue', 'Subject', $subject->id);

        return back()->with('status', "Subject {$subject->code} — {$subject->name} added to the catalogue.");
    }

    public function destroySubject(Request $request, Subject $subject, AuditService $audit)
    {
        if ($subject->teachingAssignments()->exists() || $subject->assessmentCategories()->exists()) {
            return back()->withErrors(['subject' => "{$subject->code} has teaching assignments or gradebook data and cannot be removed. Remove its assignments first."]);
        }
        if ($subject->timetable_only) {
            return back()->withErrors(['subject' => "{$subject->code} is a timetable-only subject the Registrar places on timetables, so it stays in the catalogue."]);
        }
        if (\App\Models\TimetableEntry::where('subject_id', $subject->id)->exists()) {
            return back()->withErrors(['subject' => "{$subject->code} is on a class timetable and cannot be removed."]);
        }
        if ($subject->offerings()->exists()) {
            return back()->withErrors(['subject' => "{$subject->code} is in a grade level's curriculum and cannot be removed. The Admin can retire it from the curriculum instead."]);
        }

        $id = $subject->id;
        $code = $subject->code;
        $subject->delete();
        $audit->log($request->user(), 'Removed subject from catalogue', 'Subject', $id);

        return back()->with('status', "Subject {$code} removed.");
    }
}
