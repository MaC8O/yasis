<?php

namespace App\Services;

use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\StaffProfile;
use App\Models\User;
use App\Support\LeaveYear;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A new leave request, by the teacher or by HR on someone's behalf.
 *
 * A request over the balance is still refused. While Unpaid leave is on (L20), the refusal offers
 * the rest as Unpaid ("You can request 2 days as Sick leave and 3 days as Unpaid leave.") and the
 * form can send both in one step (`split`): the first days go to the limited type, the rest to
 * Unpaid, so the two requests never cover the same day. The Unpaid half points at the other
 * (`split_of_id`). Each half is then decided, edited or cancelled on its own.
 *
 * A request whose days overlap another of the person's Pending or Approved requests is refused
 * (new, edited, or entered by HR). The two halves of a split never overlap: their dates are split.
 */
class LeaveRequestService
{
    /** The flash key the pages read to show the "request both" button. */
    public const SPLIT_OFFER = 'leave_split_offer';

    public function __construct(private AuditService $audit, private LeaveEntitlementService $entitlements) {}

    public static function days(string $from, string $to): int
    {
        return Carbon::parse($from)->diffInDays(Carbon::parse($to)) + 1;
    }

    /**
     * @param  array{from_date: string, to_date: string, reason?: ?string}  $data
     * @return list<LeaveRequest> one request, or two for a split
     */
    public function submit(int $staffId, LeaveType $type, array $data, int $submittedBy, User $actor, bool $split, string $auditAction): array
    {
        if (! $type->enabled) {
            throw ValidationException::withMessages(['leave_type_id' => "{$type->name} leave is switched off. HR or the Admin can turn it on in Leave Settings."]);
        }
        $days = self::days($data['from_date'], $data['to_date']);

        return DB::transaction(function () use ($staffId, $type, $data, $submittedBy, $actor, $split, $auditAction, $days) {
            // One request at a time per person: the staff row is locked while the overlap is checked.
            StaffProfile::whereKey($staffId)->lockForUpdate()->first();
            $this->assertNoOverlap($staffId, $data['from_date'], $data['to_date']);
            if (! $type->keepsBalance()) {
                $request = $this->create($staffId, $type, $data['from_date'], $data['to_date'], $days, $data, $submittedBy);
                $this->audit->log($actor, $auditAction, 'LeaveRequest', $request->id);

                return [$request];
            }

            $balance = $this->entitlements->balance($staffId, $type, LeaveYear::of($data['from_date']));
            $balance = LeaveBalance::lockForUpdate()->findOrFail($balance->id);
            $left = $balance->remaining;
            if ($left >= $days) {
                $balance->increment('pending', $days);
                $request = $this->create($staffId, $type, $data['from_date'], $data['to_date'], $days, $data, $submittedBy);
                $this->audit->log($actor, $auditAction, 'LeaveRequest', $request->id);

                return [$request];
            }

            $unpaid = LeaveType::unpaidOption();
            $left = max(0, $left);
            if (! $split || ! $unpaid) {
                $message = $type->shortfallMessage($left, $days);
                if ($unpaid) {
                    $message .= ' '.$this->offer($type, $unpaid, $left, $days - $left);
                    session()->flash(self::SPLIT_OFFER, ['staff_id' => $staffId, 'leave_type_id' => $type->id, 'from_date' => $data['from_date'], 'to_date' => $data['to_date'],
                        'reason' => $data['reason'] ?? null, 'limited_days' => $left, 'unpaid_days' => $days - $left, 'limited_name' => $type->name, 'unpaid_name' => $unpaid->name]);
                }
                throw ValidationException::withMessages(['from_date' => $message]);
            }

            // The split: the days still left as the limited type, the rest as Unpaid, on the following dates.
            $from = Carbon::parse($data['from_date'])->startOfDay();
            $first = null;
            if ($left > 0) {
                $balance->increment('pending', $left);
                $first = $this->create($staffId, $type, $from->toDateString(), $from->copy()->addDays($left - 1)->toDateString(), $left, $data, $submittedBy);
            }
            $second = $this->create($staffId, $unpaid, $from->copy()->addDays($left)->toDateString(), $data['to_date'], $days - $left, $data, $submittedBy, $first?->id);
            $this->audit->log($actor, 'Submitted split leave request', 'LeaveRequest', $second->id, array_filter([
                'staff_id' => $staffId, 'requested' => $days, 'from_date' => $data['from_date'], 'to_date' => $data['to_date'],
                $type->name => $first ? ['request' => $first->id, 'days' => $left] : null,
                $unpaid->name => ['request' => $second->id, 'days' => $days - $left],
                'entered_by_hr' => $submittedBy !== $staffId ?: null,
            ], fn ($v) => $v !== null));

            return array_values(array_filter([$first, $second]));
        });
    }

    /**
     * Refuses dates that share a day with another of the person's Pending or Approved requests
     * (Cancelled and Rejected ones don't count). $ignoreId: the request being edited. The message
     * names the other request's type and dates.
     */
    public function assertNoOverlap(int $staffId, string $from, string $to, ?int $ignoreId = null): void
    {
        $other = LeaveRequest::with('leaveType')->where('staff_id', $staffId)->whereIn('status', ['Pending', 'Approved'])
            ->whereDate('from_date', '<=', $to)->whereDate('to_date', '>=', $from)
            ->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))
            ->orderBy('from_date')->first();
        if ($other) {
            $dates = $other->from_date->equalTo($other->to_date)
                ? $other->from_date->format('j M Y')
                : $other->from_date->format('j M Y').' to '.$other->to_date->format('j M Y');
            throw ValidationException::withMessages(['from_date' => "These dates overlap another leave request: {$other->leaveType->name} leave, {$dates} ({$other->status}). Choose other dates, or have that request cancelled first."]);
        }
    }

    /** "You can request 2 days as Sick leave and 3 days as Unpaid leave." */
    public function offer(LeaveType $type, LeaveType $unpaid, int $limitedDays, int $unpaidDays): string
    {
        $d = fn (int $n) => $n.' '.($n === 1 ? 'day' : 'days');

        return $limitedDays > 0
            ? "You can request {$d($limitedDays)} as {$type->name} leave and {$d($unpaidDays)} as {$unpaid->name} leave."
            : "You can request {$d($unpaidDays)} as {$unpaid->name} leave.";
    }

    private function create(int $staffId, LeaveType $type, string $from, string $to, int $days, array $data, int $submittedBy, ?int $splitOf = null): LeaveRequest
    {
        return LeaveRequest::create([
            'staff_id' => $staffId,
            'leave_type_id' => $type->id,
            'split_of_id' => $splitOf,
            'from_date' => $from,
            'to_date' => $to,
            'days' => $days,
            'reason' => $data['reason'] ?? null,
            'status' => 'Pending',
            'submitted_by' => $submittedBy,
        ]);
    }
}
