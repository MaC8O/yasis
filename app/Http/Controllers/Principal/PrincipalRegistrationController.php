<?php

namespace App\Http\Controllers\Principal;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Student;
use App\Services\AuditService;
use Illuminate\Http\Request;

class PrincipalRegistrationController extends Controller
{
    public function create()
    {
        return view('principal.registration.create', [
            'departments' => Department::academic()->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request, AuditService $audit)
    {
        $data = $request->validate([
            'student_id_number' => ['required', 'string', 'max:30', \App\Support\StudentId::rule()],
            'name' => ['required', 'string', 'max:255'],
            'department_id' => ['required', 'exists:departments,id'],
            'admission_date' => ['required', 'date'],
        ]);
        $data['enrollment_status'] = 'Enrolled';

        // The record, its reserved ID (C5) and the audit entry commit together.
        $student = \Illuminate\Support\Facades\DB::transaction(function () use ($data, $request, $audit) {
            $student = Student::create($data);
            $audit->log($request->user(), 'Assisted student registration', 'Student', $student->id);

            return $student;
        });

        return redirect()->route('principal.dashboard')
            ->with('status', "{$student->name} registered ({$student->student_id_number}). The Registrar can complete guardian linking and section placement.")
            ->with('warning', \App\Support\StudentId::formatWarning($student->student_id_number));
    }
}
