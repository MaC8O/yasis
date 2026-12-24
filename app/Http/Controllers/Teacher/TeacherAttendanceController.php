<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use App\Mail\AbsenceAlertMail;
use App\Models\AbsenceNotice;
use App\Models\AcademicYear;
use App\Models\AttendanceRecord;
use App\Models\Section;
use App\Services\AttendanceScoreService;
use App\Services\AuditService;
use App\Services\ClassCheck;
use App\Services\NotificationService;
use App\Services\TeacherScope;
use App\Support\AttendanceRowMessages;
use App\Support\TimeAway;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class TeacherAttendanceController extends Controller
{
    /** The classes the teacher takes attendance for: taught or homeroom, this school year (phase 11b). */
    protected function accessibleSections(\App\Models\StaffProfile $teacher)
    {
        return app(TeacherScope::class)->sections($teacher);
    }

    public function index(Request $request, AttendanceScoreService $attendanceScores)
    {
        $teacher = $request->user()->staffProfile;
        $sections = $this->accessibleSections($teacher);

        $section = $sections->firstWhere('id', $request->integer('section')) ?? $sections->first();
        abort_if(! $section, 403, 'No classes assigned.');

        $date = $request->date('date') ?? today();
        $activeYear = AcademicYear::where('is_active', true)->first();
        $term = $activeYear?->terms()->where('start_date', '<=', $date)->where('end_date', '>=', $date)->first()
            ?? $activeYear?->terms()->orderBy('sequence')->first();

        $roster = $section->rosterOn($date);

        $existing = AttendanceRecord::where('section_id', $section->id)
            ->where('attendance_date', $date->toDateString())
            ->get()->keyBy('student_id');

        $activeNotices = AbsenceNotice::whereIn('student_id', $roster->pluck('id'))
            ->whereIn('status', ['Submitted', 'Acknowledged'])
            ->where('from_date', '<=', $date->toDateString())
            ->where('to_date', '>=', $date->toDateString())
            ->get()->keyBy('student_id');

        // Only the homeroom teacher acknowledges, for the students who are or were in the class when they left.
        $pendingAcknowledgement = app(TeacherScope::class)->isHomeroom($teacher, $section->id)
            ? AbsenceNotice::whereIn('student_id', $section->enrollments()->whereIn('status', ['Active', 'Left'])->pluck('student_id'))
                ->where('status', 'Submitted')->with('student')->get()
            : collect();
        // A notice for days after the student left has nothing to excuse.
        $away = TimeAway::forStudents($pendingAcknowledgement->pluck('student_id'));
        $pendingAcknowledgement = $pendingAcknowledgement->filter(fn ($n) => $away->leftBefore($n->student_id, $n->from_date) === null)->values();

        $counts = ['Present' => 0, 'Absent' => 0, 'Tardy' => 0, 'Excused' => 0, 'Unmarked' => 0];
        foreach ($roster as $student) {
            $status = $existing->get($student->id)?->status ?? ($activeNotices->has($student->id) ? 'Excused' : null);
            $counts[$status ?? 'Unmarked']++;
        }

        $lessons = app(\App\Services\LessonAttendanceService::class);

        return view('teacher.attendance.index', [
            // Lesson attendance PR 1: the class's lessons that day, taken or not.
            'lessons' => $lessons->lessons($section, $date),
            'lessonsTaken' => $lessons->taken($section, $date),
            'registerClosed' => $date->isAfter(today()) ? 'Attendance can only be taken for today or an earlier day.'
                : ($term?->is_locked ? "{$term->name} is locked. Ask the Registrar to correct its attendance." : null),
            'sections' => $sections,
            'section' => $section,
            'date' => $date,
            'roster' => $roster,
            'existing' => $existing,
            'activeNotices' => $activeNotices,
            'pendingAcknowledgement' => $pendingAcknowledgement,
            'counts' => $counts,
            'term' => $term,
            // Students with section school days this term that have no record for them (only their own
            // recorded days count towards the gradebook's Attendance category).
            'missingAttendance' => $term ? collect($attendanceScores->forSectionTerm($section, $term)['students'])
                ->filter(fn ($row) => $row['missing'] > 0)
                ->map(fn ($row, $studentId) => ['name' => $roster->firstWhere('id', $studentId)?->name, 'missing' => $row['missing']])
                ->filter(fn ($row) => $row['name'] !== null)->values() : collect(),
        ]);
    }

    public function store(Request $request, AuditService $audit, NotificationService $notifier, ClassCheck $check)
    {
        $teacher = $request->user()->staffProfile;
        $sections = $this->accessibleSections($teacher);

        $data = $request->validate([
            'section_id' => ['required', 'exists:sections,id'],
            // Lesson attendance PR 1: no register for a day still to come.
            'attendance_date' => ['required', 'date', 'before_or_equal:today'],
            'term_id' => ['required', 'exists:terms,id'],
            'statuses' => ['required', 'array'],
            'statuses.*.student_id' => ['required', 'exists:students,id'],
            'statuses.*.status' => ['required', Rule::in(['Present', 'Absent', 'Tardy', 'Excused'])],
            'statuses.*.remark' => ['nullable', 'string', 'max:150'],
        ], AttendanceRowMessages::for($request->input('statuses'), 'student_id', \App\Models\Student::query()
            // Names of the class's own students only, whatever ids are sent.
            ->whereHas('enrollments', fn ($q) => $q->whereIn('section_id', $sections->pluck('id'))->where('section_id', $request->integer('section_id')))
            ->whereKey(AttendanceRowMessages::ids($request->input('statuses'), 'student_id'))->get()
            ->mapWithKeys(fn (\App\Models\Student $s) => [$s->id => $s->name])->all(),
            'Present, Absent, Late or Excused', 'student') + ['attendance_date.before_or_equal' => 'Attendance can only be taken for today or an earlier day.']);

        $data['attendance_date'] = \Carbon\Carbon::parse($data['attendance_date'])->toDateString();
        $check->guard($request->user(), 'Daily register', fn () => abort_unless($sections->contains('id', (int) $data['section_id']), 403, 'You can only take attendance for your classes this school year.'),
            (int) $data['section_id'], array_column($data['statuses'], 'student_id'));
        // The term must be one of the class's own school year.
        $section = $sections->firstWhere('id', (int) $data['section_id']);
        abort_unless(\App\Models\Term::whereKey($data['term_id'])->value('academic_year_id') === $section->academic_year_id, 403,
            'That term is not in this class\'s school year.');
        // Lesson attendance PR 1: a locked term's register is corrected by the Registrar only (Absence Corrections).
        $lockedTerm = \App\Models\Term::whereKey($data['term_id'])->where('is_locked', true)->value('name');
        if ($lockedTerm) {
            throw new \App\Exceptions\ActionRefused("{$lockedTerm} is locked. Ask the Registrar to correct its attendance.");
        }

        // Only the students on the class's list for that day (an open page can still show one who left or moved).
        // Before anything is saved, so no family is e-mailed about a register that was refused.
        $date = \Carbon\Carbon::parse($data['attendance_date']);
        $check->assertOnList($request->user(), 'Daily register', $section, collect($data['statuses'])
            ->mapWithKeys(fn ($row) => [$row['student_id'] => \App\Support\AttendanceStatus::label($row['status']).(($row['remark'] ?? '') !== '' ? ' · '.$row['remark'] : '')])->all(),
            $section->rosterOn($date)->pluck('id'), $date);

        foreach ($data['statuses'] as $row) {
            $notice = AbsenceNotice::where('student_id', $row['student_id'])
                ->whereIn('status', ['Submitted', 'Acknowledged'])
                ->where('from_date', '<=', $data['attendance_date'])
                ->where('to_date', '>=', $data['attendance_date'])
                ->first();

            $existing = AttendanceRecord::where([
                'student_id' => $row['student_id'],
                'section_id' => $data['section_id'],
                'attendance_date' => $data['attendance_date'],
            ])->first();
            $wasAlreadyAbsent = $existing?->status === 'Absent';

            $record = AttendanceRecord::updateOrCreate(
                [
                    'student_id' => $row['student_id'],
                    'section_id' => $data['section_id'],
                    'attendance_date' => $data['attendance_date'],
                ],
                [
                    'term_id' => $data['term_id'],
                    'status' => $row['status'],
                    'remark' => $row['remark'] ?? null,
                    'absence_notice_id' => $row['status'] === 'Excused' ? $notice?->id : null,
                    'recorded_by' => $teacher->id,
                ]
            );

            // §3.6 Module 4: "Absence records trigger an automated notification to the linked guardian."
            // Only fire on the transition into Absent, not on every re-save of an already-Absent day.
            if ($row['status'] === 'Absent' && ! $wasAlreadyAbsent) {
                $record->load(['student.guardians.user', 'section']);
                $guardianUser = $record->student->guardians->firstWhere('pivot.is_primary', true)?->user
                    ?? $record->student->guardians->first()?->user;

                if ($guardianUser) {
                    $notifier->sendEmail($guardianUser->email, new AbsenceAlertMail($record));
                }
            }
        }

        $audit->log($request->user(), 'Recorded attendance', 'Section', $data['section_id']);

        return back()->with('status', 'Attendance saved for '.\Carbon\Carbon::parse($data['attendance_date'])->format('j M Y').'.');
    }

    /** The homeroom classes this notice's student is in, for this teacher; 403 if none. */
    private function noticeSections(Request $request, AbsenceNotice $absenceNotice, string $what)
    {
        $teacher = $request->user()->staffProfile;
        $homeroomSectionIds = app(TeacherScope::class)->homerooms($teacher)->pluck('id');
        $sectionIds = \App\Models\Enrollment::where('student_id', $absenceNotice->student_id)
            ->whereIn('section_id', $homeroomSectionIds)->whereIn('status', ['Active', 'Left'])->pluck('section_id');
        app(ClassCheck::class)->guard($request->user(), $what, fn () => abort_if($sectionIds->isEmpty(), 403, 'Only the class teacher of the student\'s class, this school year, can do this.'),
            null, [$absenceNotice->student_id], ClassCheck::NOT_IN_CLASS, ['absence_notice' => $absenceNotice->id]);

        return $sectionIds;
    }

    /**
     * Days of the notice whose attendance was already saved as something other than Excused, in this
     * teacher's homeroom and in a term that isn't locked (QA suggestion, 4 December 2026).
     */
    private function daysToExcuse(AbsenceNotice $absenceNotice, $sectionIds)
    {
        return TimeAway::forStudents([$absenceNotice->student_id])->exclude(AttendanceRecord::with('term')->where('student_id', $absenceNotice->student_id), 'attendance_date')
            ->whereIn('section_id', $sectionIds)
            ->whereBetween('attendance_date', [$absenceNotice->from_date->toDateString(), $absenceNotice->to_date->toDateString()])
            ->where('status', '!=', 'Excused')->orderBy('attendance_date')->get()
            ->reject(fn (AttendanceRecord $r) => (bool) $r->term?->is_locked)->values();
    }

    public function acknowledge(Request $request, AbsenceNotice $absenceNotice, AuditService $audit)
    {
        $teacher = $request->user()->staffProfile;
        $sectionIds = $this->noticeSections($request, $absenceNotice, 'Acknowledge an absence notice');

        $absenceNotice->update([
            'status' => 'Acknowledged',
            'acknowledged_by' => $teacher->id,
            'acknowledged_at' => now(),
        ]);

        $audit->log($request->user(), 'Acknowledged absence notice', 'AbsenceNotice', $absenceNotice->id);

        // The notice came after the day's attendance was saved: offer to change it to Excused.
        $days = $this->daysToExcuse($absenceNotice, $sectionIds);
        $offer = $days->isEmpty() ? [] : ['excuse_offer' => [
            'notice' => $absenceNotice->id, 'student' => $absenceNotice->student?->name,
            'days' => $days->map(fn ($r) => $r->attendance_date->format('j M Y').' ('.$r->status.')')->all(),
        ]];

        return back()->with('status', 'Absence notice acknowledged.')->with($offer);
    }

    /** Change the notice's already-saved days to Excused, linked to the notice, as re-saving the sheet would. */
    public function excuse(Request $request, AbsenceNotice $absenceNotice, AuditService $audit)
    {
        $sectionIds = $this->noticeSections($request, $absenceNotice, 'Excuse days from an absence notice');
        abort_unless($absenceNotice->status === 'Acknowledged', 403, 'Acknowledge the notice first.');
        $days = $this->daysToExcuse($absenceNotice, $sectionIds);
        if ($days->isEmpty()) {
            return back()->with('status', 'Nothing to change: those days are already Excused or in a locked term.');
        }

        \Illuminate\Support\Facades\DB::transaction(function () use ($days, $absenceNotice, $request, $audit) {
            foreach ($days as $record) {
                $from = $record->status;
                $record->update(['status' => 'Excused', 'absence_notice_id' => $absenceNotice->id, 'recorded_by' => $request->user()->staffProfile->id]);
                $audit->log($request->user(), "Changed attendance to Excused from an absence notice ({$from} → Excused)", 'AttendanceRecord', $record->id,
                    ['student' => $absenceNotice->student?->name, 'date' => $record->attendance_date->toDateString(), 'from' => $from, 'absence_notice_id' => $absenceNotice->id]);
            }
        });

        return back()->with('status', $days->count() === 1
            ? 'Attendance for '.$days->first()->attendance_date->format('j M Y').' is now Excused.'
            : 'Attendance for '.$days->count().' days is now Excused.');
    }
}
