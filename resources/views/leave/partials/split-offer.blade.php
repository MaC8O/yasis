{{-- Leave beyond the rules (L20): a request over the balance, offered as two requests in one step. $offer (flashed by LeaveRequestService), $action, $withStaff. --}}
@if ($offer)
    @php
        $d = fn (int $n) => $n.' '.($n === 1 ? 'day' : 'days');
        $label = $offer['limited_days'] > 0
            ? 'Request '.$d($offer['limited_days']).' as '.$offer['limited_name'].' and '.$d($offer['unpaid_days']).' as '.$offer['unpaid_name']
            : 'Request '.$d($offer['unpaid_days']).' as '.$offer['unpaid_name'];
    @endphp
    <form method="POST" action="{{ $action }}" class="mb-4 rounded-xl border border-neutral-200 bg-tint-yellow px-4 py-3" data-split-offer>
        @csrf
        <p class="text-sm font-semibold text-tint-yellow-ink">In one step:</p>
        @if ($withStaff)<input type="hidden" name="staff_id" value="{{ $offer['staff_id'] }}">@endif
        <input type="hidden" name="leave_type_id" value="{{ $offer['leave_type_id'] }}">
        <input type="hidden" name="from_date" value="{{ $offer['from_date'] }}">
        <input type="hidden" name="to_date" value="{{ $offer['to_date'] }}">
        <input type="hidden" name="reason" value="{{ $offer['reason'] }}">
        <input type="hidden" name="split" value="1">
        <div class="mt-2 flex flex-wrap gap-2">
            <button type="submit" class="tap bg-brand text-white font-semibold rounded-lg px-4 py-2 text-sm min-h-[44px]">{{ $label }}</button>
        </div>
        <p class="mt-1 text-xs text-neutral-600">The first days are {{ mb_strtolower($offer['limited_name']) }} leave and the rest {{ mb_strtolower($offer['unpaid_name']) }} leave. HR decides each request on its own.</p>
    </form>
@endif
