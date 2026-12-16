<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Controller;
use App\Mail\LeaveDecisionMail;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\StaffAttendance;
use App\Models\StaffProfile;
use App\Services\AuditService;
use App\Services\LeaveEntitlementService;
use App\Services\LeaveRequestService;
use App\Services\NotificationService;
use App\Support\LeaveYear;
use Carbon\CarbonPeriod;
use Illuminate\Http\Request;

class HrLeaveManagementController extends Controller
{
    public function index(Request $request)
    {
        $tab = $request->string('tab')->value() ?: 'Pending';
        $requests = LeaveRequest::where('status', $tab)->with(['staff.user.roles', 'leaveType', 'submittedBy.user', 'splitOf.leaveType', 'splitPart.leaveType'])->latest('created_at')->get();

        // HR-2: each waiting request shows the balance of its own leave type and leave year.
        $requestBalances = $tab === 'Pending' ? $requests->mapWithKeys(fn (LeaveRequest $r) => [$r->id => LeaveBalance::where([
            'staff_id' => $r->staff_id, 'leave_type_id' => $r->leave_type_id, 'year' => LeaveYear::of($r->from_date),
        ])->first()]) : collect();

        return view('hr.leave.index', [
            'tab' => $tab,
            'requests' => $requests,
            'requestBalances' => $requestBalances,
            'counts' => [
                'Pending' => LeaveRequest::where('status', 'Pending')->count(),
                'Approved' => LeaveRequest::where('status', 'Approved')->count(),
                'Rejected' => LeaveRequest::where('status', 'Rejected')->count(),
            ],
            'balances' => LeaveBalance::where('year', LeaveYear::current())->with(['staff.user', 'leaveType'])->get()->groupBy('staff_id'),
            // HR-3: alphabetical, like every other list.
            'staffList' => StaffProfile::with('user')->whereIn('status', ['Active', 'On Leave', 'Probation'])->get()->sortBy(fn ($m) => mb_strtolower($m->user->name))->values(),
            // Switched-off types (Unpaid until turned on, L20) can't be entered.
            'leaveTypes' => LeaveType::enabled()->orderBy('id')->get(),
            'splitOffer' => session(LeaveRequestService::SPLIT_OFFER),
        ]);
    }

    public function submitOnBehalf(Request $request, LeaveRequestService $requests)
    {
        $data = $request->validate([
            'staff_id' => ['required', 'exists:staff_profiles,id'],
            'leave_type_id' => ['required', 'exists:leave_types,id'],
            'from_date' => ['required', 'date'],
            'to_date' => ['required', 'date', 'after_or_equal:from_date'],
            'reason' => ['nullable', 'string', 'max:255'],
            'split' => ['nullable', 'boolean'],
        ]);

        $made = $requests->submit((int) $data['staff_id'], LeaveType::findOrFail($data['leave_type_id']), $data, $request->user()->staffProfile->id,
            $request->user(), $request->boolean('split'), 'Submitted leave on behalf of staff');

        return back()->with('status', count($made) > 1
            ? 'Two leave requests entered on behalf of staff ('.$made[0]->leaveType->name.' and '.$made[1]->leaveType->name.').'
            : 'Leave request entered on behalf of staff.');
    }

    public function approve(Request $request, LeaveRequest $leaveRequest, AuditService $audit, NotificationService $notifier, LeaveEntitlementService $entitlements)
    {
        abort_unless($leaveRequest->status === 'Pending', 403);

        $hr = $request->user()->staffProfile;

        // Phase 10c: the leave year of the request's start date (even across the year end).
        $balance = null;
        if ($leaveRequest->leaveType->keepsBalance()) {
            $balance = $entitlements->balance($leaveRequest->staff_id, $leaveRequest->leaveType, LeaveYear::of($leaveRequest->from_date));
            $balanceQuery = LeaveBalance::whereKey($balance->id);
            $balanceQuery->decrement('pending', $leaveRequest->days);
            $balanceQuery->increment('used', $leaveRequest->days);
        }

        $leaveRequest->update(['status' => 'Approved', 'decided_by' => $hr->id, 'decided_at' => now()]);

        foreach (CarbonPeriod::create($leaveRequest->from_date, $leaveRequest->to_date) as $date) {
            StaffAttendance::updateOrCreate(
                ['staff_id' => $leaveRequest->staff_id, 'attendance_date' => $date->toDateString()],
                ['status' => 'On-Leave', 'leave_request_id' => $leaveRequest->id, 'recorded_by' => $hr->id]
            );
        }

        $audit->log($request->user(), 'Approved leave request', 'LeaveRequest', $leaveRequest->id);

        $leaveRequest->load(['staff.user', 'leaveType', 'decidedBy.user']);
        $notifier->sendEmail($leaveRequest->staff->user->email, new LeaveDecisionMail($leaveRequest));
        // Phase 10c: one reminder when this approval leaves the low-balance number of days or fewer.
        if ($balance) {
            $entitlements->afterApproval($balance);
        }

        return back()->with('status', 'Leave request approved.');
    }

    public function reject(Request $request, LeaveRequest $leaveRequest, AuditService $audit, NotificationService $notifier)
    {
        abort_unless($leaveRequest->status === 'Pending', 403);
        // Usability review HR-2 (owner's decision, 11 December 2026): an optional reason, shown to
        // the staff member (their leave page and the e-mail) and kept in the audit entry.
        $reason = trim((string) ($request->validate(['reason' => ['nullable', 'string', 'max:500']])['reason'] ?? ''));
        $reason = $reason === '' ? null : $reason;

        $hr = $request->user()->staffProfile;

        if ($leaveRequest->leaveType->keepsBalance()) {
            LeaveBalance::where('staff_id', $leaveRequest->staff_id)
                ->where('leave_type_id', $leaveRequest->leave_type_id)->where('year', LeaveYear::of($leaveRequest->from_date))
                ->decrement('pending', $leaveRequest->days);
        }

        $leaveRequest->update(['status' => 'Rejected', 'decided_by' => $hr->id, 'decided_at' => now(), 'rejection_reason' => $reason]);
        $audit->log($request->user(), 'Rejected leave request', 'LeaveRequest', $leaveRequest->id, $reason !== null ? ['reason' => $reason] : null);

        $leaveRequest->load(['staff.user', 'leaveType', 'decidedBy.user']);
        $notifier->sendEmail($leaveRequest->staff->user->email, new LeaveDecisionMail($leaveRequest));

        return back()->with('status', 'Leave request rejected.');
    }
}
