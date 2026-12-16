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
            // Leave beyond the rules: no-limit types (Unpaid, L20) and carry-over (L21).
            'noLimitTypes' => LeaveType::where('limited', false)->orderBy('id')->get(),
            'carryOverConfirmed' => LeaveType::carryOverConfirmed(),
            'leaveYear' => LeaveYear::mode(),
            'leaveYearConfirmed' => SystemSetting::get(LeaveEntitlementService::LEAVE_YEAR_CONFIRMED, '0') === '1',
            'lowDays' => LeaveEntitlementService::lowBalanceDays(),
            // C3: each school year's leave year, whichever mode is chosen, so the choice can be seen first.
            'schoolYears' => ($starts = LeaveYear::schoolYearStarts())->map(fn (array $y, int $i) => $y + [
                'end' => $starts->get($i + 1)['start'] ?? null ? $starts->get($i + 1)['start']->copy()->subDay() : $y['ends_on'],
            ]),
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
            'unpaid_on_form' => ['nullable', 'boolean'],
            'unpaid_enabled' => ['nullable', 'boolean'],
            'carry_over' => ['array'],
            'carry_over.*' => ['required', 'integer', 'min:0', 'max:366'],
            'carry_over_confirmed' => ['nullable', 'boolean'],
        ]);
        $defaults = collect($data['defaults'] ?? [])->mapWithKeys(fn ($v, $id) => [(int) $id => $v === null || $v === '' ? null : (int) $v])->all();
        $changes = $entitlements->saveSettings($defaults, $data['leave_year'], (int) $data['low_balance_days'],
            array_map('intval', $data['confirmed'] ?? []), $request->boolean('leave_year_confirmed'), $request->user(),
            // The on/off box only counts when the form showed it (an unticked box isn't sent).
            $request->boolean('unpaid_on_form') ? $request->boolean('unpaid_enabled') : null,
            collect($data['carry_over'] ?? [])->mapWithKeys(fn ($v, $id) => [(int) $id => (int) $v])->all(),
            $request->boolean('carry_over_confirmed'));

        return back()->with('status', $changes ? 'Leave settings saved.' : 'Nothing was changed.');
    }
}
