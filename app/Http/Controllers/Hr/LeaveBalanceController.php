<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\LeaveBalance;
use App\Models\LeaveType;
use App\Models\StaffProfile;
use App\Services\AuditService;
use App\Services\LeaveEntitlementService;
use App\Support\LeaveYear;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Phase 10c: every staff member's leave for a leave year, teaching and non-teaching: allocated,
 * taken, pending and remaining per type. Filters, CSV export, adjusting one allocation (with a
 * reason) and reminding by hand. HR only.
 */
class LeaveBalanceController extends Controller
{
    public function __construct(private LeaveEntitlementService $entitlements) {}

    private function filters(Request $request): array
    {
        $current = LeaveYear::current();
        $years = LeaveBalance::distinct()->orderByDesc('year')->pluck('year')->push($current)->unique()->sortDesc()->values();
        $year = $years->contains($request->integer('year')) ? $request->integer('year') : $current;
        $types = LeaveType::orderBy('id')->get()->filter->keepsBalance()->values();
        $type = $types->firstWhere('id', $request->integer('type'));
        $department = $request->filled('department') ? $request->input('department') : null;

        return compact('years', 'year', 'types', 'type', 'department');
    }

    /**
     * One row per staff member: per type, the balance row, or the type's default when the year has none yet
     * (shown, not written).
     */
    private function rows(array $f): Collection
    {
        $types = $f['type'] ? collect([$f['type']]) : $f['types'];
        $staff = StaffProfile::with(['user.roles', 'department'])->whereIn('status', ['Active', 'On Leave', 'Probation'])
            ->when($f['department'] === 'none', fn ($q) => $q->whereNull('department_id'))
            ->when($f['department'] !== null && $f['department'] !== 'none', fn ($q) => $q->where('department_id', (int) $f['department']))
            ->get()->sortBy(fn ($s) => $s->user?->name)->values();
        $balances = LeaveBalance::where('year', $f['year'])->whereIn('staff_id', $staff->pluck('id'))->get()->groupBy('staff_id');
        // L21: where the year has no row yet (or its carry isn't worked out), show what it would carry in.
        $started = $f['year'] <= LeaveYear::current();
        $previousYear = LeaveYear::previous($f['year']);
        $previous = $started && $previousYear !== null
            ? LeaveBalance::where('year', $previousYear)->whereIn('staff_id', $staff->pluck('id'))->get()->groupBy('staff_id') : collect();
        // Unpaid (no-limit) days taken: Approved requests counted in this leave year (the year of their first day).
        $unpaid = $this->unpaidDays($staff->pluck('id')->all(), $f['year']);
        $low = LeaveEntitlementService::lowBalanceDays();
        // QA suggestion: a second reminder the same day asks first (from the audit log of reminders).
        $remindedToday = \App\Models\AuditLog::where('action', 'Sent leave balance reminder')->where('created_at', '>=', today())
            ->whereIn('entity_id', $staff->pluck('id'))->get()
            ->map(fn ($a) => $a->entity_id.'|'.($a->details['leave_type'] ?? '').'|'.($a->details['year'] ?? ''))->flip();
        $yearLabel = LeaveYear::label($f['year']);

        return $staff->map(function (StaffProfile $s) use ($types, $balances, $low, $remindedToday, $yearLabel, $started, $previous, $unpaid) {
            $cells = $types->map(function (LeaveType $t) use ($s, $balances, $low, $remindedToday, $yearLabel, $started, $previous) {
                $b = ($balances[$s->id] ?? collect())->firstWhere('leave_type_id', $t->id);
                $wouldCarry = $started && ($b === null || $b->carried === null)
                    ? $this->entitlements->carryFrom(($previous[$s->id] ?? collect())->firstWhere('leave_type_id', $t->id), $t) : 0;
                $carried = $b ? (int) $b->carried + $wouldCarry : $wouldCarry;
                $allocated = ($b ? $b->allocated : (int) ($t->default_days ?? 0)) + $wouldCarry;
                $used = $b?->used ?? 0;
                $pending = $b?->pending ?? 0;
                $remaining = $allocated - $used - $pending;

                return ['type' => $t, 'allocated' => $allocated, 'carried' => $carried, 'used' => $used, 'pending' => $pending, 'remaining' => $remaining,
                    'low' => $remaining <= $low, 'default' => $b === null, 'notified' => $b?->low_balance_notified_at,
                    'remindedToday' => $remindedToday->has($s->id.'|'.$t->name.'|'.$yearLabel)];
            });

            return ['staff' => $s, 'name' => $s->user?->name ?? '—', 'hasLogin' => (bool) $s->user?->hasPortalAccess(), 'cells' => $cells,
                'unpaid' => $unpaid[$s->id] ?? 0,
                'low' => $cells->contains('low', true)];
        });
    }

    /**
     * Approved days of no-limit leave (Unpaid) per staff member in a leave year, by the leave year
     * of each request's first day, as balances are counted.
     *
     * @return array<int, int> staff id => days
     */
    private function unpaidDays(array $staffIds, int $year): array
    {
        $totals = [];
        \App\Models\LeaveRequest::where('status', 'Approved')->whereIn('staff_id', $staffIds)
            ->whereHas('leaveType', fn ($q) => $q->where('limited', false))
            ->get(['staff_id', 'from_date', 'days'])
            ->each(function ($r) use (&$totals, $year) {
                if (LeaveYear::of($r->from_date) === $year) {
                    $totals[$r->staff_id] = ($totals[$r->staff_id] ?? 0) + (int) $r->days;
                }
            });

        return $totals;
    }

    public function index(Request $request)
    {
        $f = $this->filters($request);
        $rows = $this->rows($f);

        return view('hr.leave.balances', $f + [
            'rows' => $request->boolean('low') ? $rows->where('low', true)->values() : $rows,
            'allRows' => $rows,
            'departments' => Department::orderBy('name')->get(),
            'lowDays' => LeaveEntitlementService::lowBalanceDays(),
            'onlyLow' => $request->boolean('low'),
            'hasNoLimitType' => LeaveType::where('limited', false)->exists(),
        ]);
    }

    public function csv(Request $request, AuditService $audit): StreamedResponse
    {
        $f = $this->filters($request);
        $rows = $this->rows($f);
        if ($request->boolean('low')) {
            $rows = $rows->where('low', true)->values();
        }
        $audit->log($request->user(), 'Exported leave balances', 'LeaveBalance', null, ['year' => LeaveYear::label($f['year']), 'rows' => $rows->count()]);

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Staff ID', 'Name', 'Job title', 'Department', 'Login', 'Leave type', 'Allocated', 'Taken', 'Pending', 'Remaining', 'Low balance', 'Carried', 'Unpaid days taken']);
            foreach ($rows as $r) {
                foreach ($r['cells'] as $c) {
                    fputcsv($out, [$r['staff']->staff_id_number, $r['name'], $r['staff']->job_title, $r['staff']->department?->name ?? '',
                        $r['hasLogin'] ? 'yes' : 'no', $c['type']->name, $c['allocated'], $c['used'], $c['pending'], $c['remaining'], $c['low'] ? 'yes' : 'no', $c['carried'], $r['unpaid']]);
                }
            }
            fclose($out);
        }, 'leave-balances-'.LeaveYear::label($f['year']).'.csv', ['Content-Type' => 'text/csv']);
    }

    public function adjust(Request $request)
    {
        $data = $request->validate([
            'staff_id' => ['required', 'exists:staff_profiles,id'],
            'leave_type_id' => ['required', 'exists:leave_types,id'],
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'allocated' => ['required', 'integer', 'min:0', 'max:366'],
            'reason' => ['required', 'string', 'max:255'],
        ]);
        $staff = StaffProfile::with('user')->findOrFail($data['staff_id']);
        $type = LeaveType::findOrFail($data['leave_type_id']);
        $this->entitlements->adjust($staff, $type, (int) $data['year'], (int) $data['allocated'], $data['reason'], $request->user());

        return back()->with('status', "{$staff->user->name}'s {$type->name} leave for ".LeaveYear::label((int) $data['year'])." is now {$data['allocated']} days.");
    }

    public function remind(Request $request)
    {
        $data = $request->validate([
            'staff_id' => ['required', 'exists:staff_profiles,id'],
            'leave_type_id' => ['required', 'exists:leave_types,id'],
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
        ]);
        $staff = StaffProfile::with('user')->findOrFail($data['staff_id']);
        $type = LeaveType::findOrFail($data['leave_type_id']);
        $this->entitlements->remind($staff, $type, (int) $data['year'], $request->user());

        return back()->with('status', "Reminder sent to {$staff->user->name} ({$type->name} leave).");
    }
}
