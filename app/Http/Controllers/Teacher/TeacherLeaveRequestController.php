<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Services\AuditService;
use App\Services\LeaveEntitlementService;
use App\Support\LeaveYear;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * A teacher's own leave. Balances are kept per leave year (phase 10c: LeaveYear, calendar by
 * default); a request counts in the leave year of its start date, even across the year end.
 */
class TeacherLeaveRequestController extends Controller
{
    public function __construct(private LeaveEntitlementService $entitlements) {}

    public function index(Request $request)
    {
        $teacher = $request->user()->staffProfile;
        $year = LeaveYear::current();

        $leaveTypes = LeaveType::all();
        $balances = $leaveTypes->mapWithKeys(fn ($type) => [$type->id => $this->entitlements->balance($teacher->id, $type, $year)]);

        return view('teacher.leave.index', [
            'leaveTypes' => $leaveTypes,
            'balances' => $balances,
            'requests' => LeaveRequest::where('staff_id', $teacher->id)->with('leaveType')->latest()->get(),
        ]);
    }

    protected function days(string $from, string $to): int
    {
        return Carbon::parse($from)->diffInDays(Carbon::parse($to)) + 1;
    }

    public function store(Request $request, AuditService $audit)
    {
        $data = $request->validate([
            'leave_type_id' => ['required', 'exists:leave_types,id'],
            'from_date' => ['required', 'date'],
            'to_date' => ['required', 'date', 'after_or_equal:from_date'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $teacher = $request->user()->staffProfile;
        $leaveType = LeaveType::findOrFail($data['leave_type_id']);
        $days = $this->days($data['from_date'], $data['to_date']);

        if ($leaveType->keepsBalance()) {
            $balance = $this->entitlements->balance($teacher->id, $leaveType, LeaveYear::of($data['from_date']));

            if ($balance->allocated - $balance->used - $balance->pending < $days) {
                throw ValidationException::withMessages(['from_date' => $leaveType->shortfallMessage($balance->allocated - $balance->used - $balance->pending, $days)]);
            }

            $balance->increment('pending', $days);
        }

        $leaveRequest = LeaveRequest::create([
            'staff_id' => $teacher->id,
            'leave_type_id' => $leaveType->id,
            'from_date' => $data['from_date'],
            'to_date' => $data['to_date'],
            'days' => $days,
            'reason' => $data['reason'] ?? null,
            'status' => 'Pending',
            'submitted_by' => $teacher->id,
        ]);

        $audit->log($request->user(), 'Submitted leave request', 'LeaveRequest', $leaveRequest->id);

        return redirect()->route('teacher.leave.index')->with('status', 'Leave request submitted — routed to HR.');
    }

    public function update(Request $request, LeaveRequest $leaveRequest, AuditService $audit)
    {
        $teacher = $request->user()->staffProfile;
        abort_unless($leaveRequest->staff_id === $teacher->id && $leaveRequest->status === 'Pending', 403);

        $data = $request->validate([
            'from_date' => ['required', 'date'],
            'to_date' => ['required', 'date', 'after_or_equal:from_date'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $newDays = $this->days($data['from_date'], $data['to_date']);

        if ($leaveRequest->leaveType->keepsBalance()) {
            $oldYear = LeaveYear::of($leaveRequest->from_date);
            $newYear = LeaveYear::of($data['from_date']);
            $old = $this->entitlements->balance($teacher->id, $leaveRequest->leaveType, $oldYear);
            $new = $newYear === $oldYear ? $old : $this->entitlements->balance($teacher->id, $leaveRequest->leaveType, $newYear);
            // The days asked for now, in the new start date's year, beside what this request already holds there.
            $already = $newYear === $oldYear ? $leaveRequest->days : 0;
            if ($newDays > $already && ($new->allocated - $new->used - $new->pending) < $newDays - $already) {
                throw ValidationException::withMessages(['from_date' => $leaveRequest->leaveType->shortfallMessage($new->allocated - $new->used - $new->pending + $already, $newDays)]);
            }
            $old->decrement('pending', $leaveRequest->days);
            $new->refresh()->increment('pending', $newDays);
        }

        $leaveRequest->update(array_merge($data, ['days' => $newDays]));
        $audit->log($request->user(), 'Edited leave request', 'LeaveRequest', $leaveRequest->id);

        return redirect()->route('teacher.leave.index')->with('status', 'Leave request updated.');
    }

    public function cancel(Request $request, LeaveRequest $leaveRequest, AuditService $audit)
    {
        $teacher = $request->user()->staffProfile;
        abort_unless($leaveRequest->staff_id === $teacher->id && $leaveRequest->status === 'Pending', 403);

        if ($leaveRequest->leaveType->keepsBalance()) {
            LeaveBalance::where('staff_id', $teacher->id)
                ->where('leave_type_id', $leaveRequest->leave_type_id)->where('year', LeaveYear::of($leaveRequest->from_date))
                ->decrement('pending', $leaveRequest->days);
        }

        $leaveRequest->update(['status' => 'Cancelled']);
        $audit->log($request->user(), 'Cancelled leave request', 'LeaveRequest', $leaveRequest->id);

        return back()->with('status', 'Leave request cancelled.');
    }
}
