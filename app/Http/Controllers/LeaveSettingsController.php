<?php

namespace App\Http\Controllers;

use App\Models\LeaveType;
use App\Models\SystemSetting;
use App\Services\LeaveEntitlementService;
use App\Support\LeaveYear;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Phase 10c: the leave settings, for HR and the Admin: each type's default yearly entitlement, the
 * leave year (calendar or school) and the low-balance number. The defaults and the leave year wait
 * on the school (L18) until confirmed here. Individual allocations are HR's, on the balances page.
 */
class LeaveSettingsController extends Controller
{
    public function edit(Request $request)
    {
        return view('leave-settings.edit', [
            'role' => $request->user()->getRoleNames()->first(),
            'types' => LeaveType::orderBy('id')->get()->filter->keepsBalance()->values(),
            'leaveYear' => LeaveYear::mode(),
            'leaveYearConfirmed' => SystemSetting::get(LeaveEntitlementService::LEAVE_YEAR_CONFIRMED, '0') === '1',
            'lowDays' => LeaveEntitlementService::lowBalanceDays(),
        ]);
    }

    public function update(Request $request, LeaveEntitlementService $entitlements)
    {
        $data = $request->validate([
            'defaults' => ['array'],
            'defaults.*' => ['nullable', 'integer', 'min:0', 'max:366'],
            'confirmed' => ['array'],
            'confirmed.*' => ['integer', 'exists:leave_types,id'],
            'leave_year' => ['required', Rule::in(array_keys(LeaveYear::MODES))],
            'leave_year_confirmed' => ['nullable', 'boolean'],
            'low_balance_days' => ['required', 'integer', 'min:0', 'max:60'],
        ]);
        $defaults = collect($data['defaults'] ?? [])->mapWithKeys(fn ($v, $id) => [(int) $id => $v === null || $v === '' ? null : (int) $v])->all();
        $changes = $entitlements->saveSettings($defaults, $data['leave_year'], (int) $data['low_balance_days'],
            array_map('intval', $data['confirmed'] ?? []), $request->boolean('leave_year_confirmed'), $request->user());

        return back()->with('status', $changes ? 'Leave settings saved.' : 'Nothing was changed.');
    }
}
