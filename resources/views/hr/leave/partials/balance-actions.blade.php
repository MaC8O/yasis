{{-- Adjust one allocation (a reason is required) and remind by hand (in-app, staff with a login). $r, $c, $prefix, $year. --}}
@php $id = $prefix.'-'.$r['staff']->id.'-'.$c['type']->id; @endphp
<div class="flex flex-wrap items-start gap-2">
    <details class="text-xs" data-adjust>
        <summary class="cursor-pointer font-semibold text-brand min-h-[32px] inline-flex items-center">Adjust</summary>
        <form method="POST" action="{{ route('hr_office.leave.balances.adjust') }}" class="mt-1 space-y-1.5 w-56">
            @csrf
            <input type="hidden" name="staff_id" value="{{ $r['staff']->id }}">
            <input type="hidden" name="leave_type_id" value="{{ $c['type']->id }}">
            <input type="hidden" name="year" value="{{ $year }}">
            <label for="{{ $id }}-days" class="block text-neutral-500">Days allocated (at least {{ $c['used'] + $c['pending'] }})</label>
            <input id="{{ $id }}-days" type="number" name="allocated" min="{{ $c['used'] + $c['pending'] }}" max="366" value="{{ $c['allocated'] }}" required class="w-full rounded-lg border border-neutral-200 px-2 py-1.5 text-sm">
            <label for="{{ $id }}-reason" class="block text-neutral-500">Reason (required)</label>
            <input id="{{ $id }}-reason" type="text" name="reason" maxlength="255" required class="w-full rounded-lg border border-neutral-200 px-2 py-1.5 text-sm">
            <button type="submit" class="bg-brand text-white font-semibold rounded-lg px-3 py-1.5 text-xs min-h-[34px]">Save</button>
        </form>
    </details>
    @if ($r['hasLogin'])
        <form method="POST" action="{{ route('hr_office.leave.balances.remind') }}">
            @csrf
            <input type="hidden" name="staff_id" value="{{ $r['staff']->id }}">
            <input type="hidden" name="leave_type_id" value="{{ $c['type']->id }}">
            <input type="hidden" name="year" value="{{ $year }}">
            <button type="submit" class="text-xs font-semibold text-brand hover:underline min-h-[32px]" data-remind>Remind</button>
        </form>
    @endif
</div>
