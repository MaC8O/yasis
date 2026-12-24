<?php

namespace App\Http\Controllers\Registrar;

use App\Exceptions\ActionRefused;
use App\Http\Controllers\Controller;
use App\Models\AbsenceNotice;
use App\Models\AttendanceRecord;
use App\Models\Section;
use App\Services\AuditService;
use App\Support\TimeAway;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Registrar's senior correction path for attendance classifications (§3.6 Module 4):
 * the homeroom teacher classifies the day when taking attendance; the Registrar may
 * correct a classification afterwards (e.g. Absent → Excused when a notice was missed).
 */
class AttendanceCorrectionController extends Controller
{
    public function index(Request $request)
    {
        $query = AttendanceRecord::with(['student', 'section', 'absenceNotice', 'recordedBy.user', 'term'])
            ->orderByDesc('attendance_date');

        $from = $request->date('from') ?? today()->subDays(14);
        $to = $request->date('to') ?? today();
        $query->whereBetween('attendance_date', [$from->toDateString(), $to->toDateString()]);

        if ($sectionId = $request->integer('section')) {
            $query->where('section_id', $sectionId);
        }

        if ($status = $request->string('status')->value()) {
            $query->where('status', $status);
        }

        // "Needs review": marked Absent although a submitted/acknowledged notice covers the day —
        // the classification the guardian's notice should have produced is Excused.
        // Days after a student left don't count, so there is nothing to correct.
        $needsReview = TimeAway::excludeAll(AttendanceRecord::with(['student', 'section']), 'attendance_records.attendance_date', 'attendance_records.student_id')
            ->where('status', 'Absent')
            ->whereExists(fn ($q) => $q->selectRaw('1')
                ->from('absence_notices')
                ->whereColumn('absence_notices.student_id', 'attendance_records.student_id')
                ->whereColumn('absence_notices.from_date', '<=', 'attendance_records.attendance_date')
                ->whereColumn('absence_notices.to_date', '>=', 'attendance_records.attendance_date')
                ->whereIn('absence_notices.status', ['Submitted', 'Acknowledged']))
            ->orderByDesc('attendance_date')
            ->get();

        return view('registrar.attendance.index', [
            'records' => $query->paginate(\App\Support\PerPage::resolve($request, 20))->withQueryString(),
            'needsReview' => $needsReview,
            'sections' => Section::whereHas('academicYear', fn ($q) => $q->where('is_active', true))->orderBy('name')->get(),
            'filters' => ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'section' => $request->integer('section') ?: null, 'status' => $status ?? null],
        ]);
    }

    public function update(Request $request, AttendanceRecord $attendanceRecord, AuditService $audit)
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['Present', 'Absent', 'Tardy', 'Excused'])],
        ]);

        // A locked term keeps who had left when it was locked, so its days can still be corrected.
        if (! $attendanceRecord->term?->is_locked && $last = TimeAway::forStudents([$attendanceRecord->student_id])->leftBefore($attendanceRecord->student_id, $attendanceRecord->attendance_date)) {
            throw new ActionRefused("{$attendanceRecord->student->name} left the school. Their last school day was ".Carbon::parse($last)->format('j M Y').", so this day doesn't count. Nothing was changed.");
        }

        $original = $attendanceRecord->status;

        // Keep the notice link truthful: an Excused day points at the covering notice if one
        // exists; any other classification must not reference a notice.
        $notice = $data['status'] === 'Excused'
            ? AbsenceNotice::where('student_id', $attendanceRecord->student_id)
                ->whereIn('status', ['Submitted', 'Acknowledged'])
                ->where('from_date', '<=', $attendanceRecord->attendance_date)
                ->where('to_date', '>=', $attendanceRecord->attendance_date)
                ->first()
            : null;

        $attendanceRecord->update([
            'status' => $data['status'],
            'absence_notice_id' => $notice?->id,
        ]);

        $audit->log(
            $request->user(),
            "Corrected absence classification ({$original} → {$data['status']})",
            'AttendanceRecord',
            $attendanceRecord->id
        );

        $response = back()->with('status', "Classification corrected: {$attendanceRecord->student->name}, {$attendanceRecord->attendance_date->format('j M')} — {$original} → {$data['status']}.");
        $term = $attendanceRecord->term;
        if ($term?->is_locked) {
            // Decision 4 (defence follow-up): allowed, but the days absent frozen with the term don't change.
            $response->with('warning', "{$term->name} is locked, so the report card keeps the days absent frozen with the term until the class's results are frozen again.");
        }

        return $response;
    }
}
