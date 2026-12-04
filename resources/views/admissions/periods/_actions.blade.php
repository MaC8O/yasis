{{--
    A period's state in words and the buttons for that state (R4b, section 11.5), on the periods list
    and on the period's own page. Times are Yangon time.
      Planned: Open now, Edit dates.   Open: Close now, Extend to ….   Closed: Reopen until ….
--}}
@php
    $status = $p->status();
    $tz = config('app.timezone');
    $field = 'rounded-lg border border-neutral-300 bg-white px-3 py-2 text-sm min-h-[44px]';
    $suggest = fn ($d) => $d->copy()->setTimezone($tz)->format('Y-m-d\TH:i');
@endphp
<div class="space-y-2" data-period-actions="{{ $p->id }}" data-state="{{ $status }}">
    <p class="text-sm font-semibold {{ $status === 'Open' ? 'text-success' : 'text-neutral-700' }}" data-state-label>{{ \App\Services\Admissions\AdmissionPeriodService::stateLabel($p) }} <span class="font-normal text-neutral-500">· Yangon time</span></p>
    <div class="flex flex-wrap items-end gap-2">
        @if ($status === 'Planned')
            <form method="POST" action="{{ route('admissions.periods.open-now', $p) }}">@csrf
                <button class="bg-brand text-white rounded-lg px-4 py-2 text-sm font-semibold min-h-[44px]" data-open-now>Open now</button></form>
            @unless ($onEdit ?? false)
                <a href="{{ route('admissions.periods.edit', $p) }}" class="rounded-lg border border-neutral-300 bg-white px-4 py-2 text-sm font-semibold min-h-[44px] inline-flex items-center" data-edit-dates>Edit dates</a>
            @endunless
        @elseif ($status === 'Open')
            {{-- QA suggestion: closing takes effect at once, so it asks first. --}}
            <form method="POST" action="{{ route('admissions.periods.close', $p) }}"
                  data-confirm="Close registration for {{ $p->academicYear?->year_label }} now? The public form closes at once and families can't send an application until the period is reopened."
                  onsubmit="return confirm(this.dataset.confirm);">@csrf
                <button class="rounded-lg border border-danger-line text-danger bg-white px-4 py-2 text-sm font-semibold min-h-[44px]" data-close-now>Close now</button></form>
            <form method="POST" action="{{ route('admissions.periods.extend', $p) }}" class="flex flex-wrap items-end gap-2" data-extend-form>@csrf
                <label class="text-xs font-semibold text-neutral-600">Extend to <span class="font-normal">(Asia/Yangon)</span>
                    <input type="datetime-local" name="closes_at" required value="{{ $suggest($p->effectiveClose()->copy()->addWeek()) }}" class="{{ $field }} block mt-0.5" aria-label="New closing date and time, Yangon time"></label>
                <button class="rounded-lg border border-neutral-300 bg-white px-4 py-2 text-sm font-semibold min-h-[44px]" data-extend>Extend</button>
            </form>
        @elseif ($status === 'Closed')
            <form method="POST" action="{{ route('admissions.periods.reopen', $p) }}" class="flex flex-wrap items-end gap-2" data-reopen-form>@csrf
                <label class="text-xs font-semibold text-neutral-600">Reopen until <span class="font-normal">(Asia/Yangon)</span>
                    <input type="datetime-local" name="closes_at" required value="{{ $suggest(now()->addWeek()->startOfHour()) }}" class="{{ $field }} block mt-0.5" aria-label="New closing date and time, Yangon time"></label>
                <button class="rounded-lg border border-neutral-300 bg-white px-4 py-2 text-sm font-semibold min-h-[44px]" data-reopen>Reopen</button>
            </form>
        @endif
    </div>
</div>
