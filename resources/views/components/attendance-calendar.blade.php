{{--
    One month at a time of a period's days, coloured by status (PR C, shared with staff
    attendance in PR D). $months from App\Support\MonthGrid::build(); $colors stored status =>
    classes, in legend order. Opens on this month when it is in the period, otherwise on the last
    month with a record.
--}}
@props(['months', 'colors', 'title', 'labels' => []])
@php
    $start = collect($months)->search(fn ($m) => $m['key'] === now()->format('Y-m'));
    if ($start === false) {
        $withRecords = collect($months)->filter(fn ($m) => collect($m['weeks'])->flatten(1)->contains(fn ($d) => $d && $d['status']));
        $start = $withRecords->keys()->last() ?? max(0, count($months) - 1);
    }
@endphp
@if ($months !== [])
    <x-card :title="$title" data-attendance-calendar>
        <div x-data="{ m: {{ $start }}, last: {{ count($months) - 1 }} }">
            <div class="flex items-center justify-between gap-3 mb-3">
                <button type="button" class="min-h-11 min-w-11 rounded-lg border border-neutral-200 font-semibold disabled:opacity-40" @click="m--" :disabled="m === 0" aria-label="Previous month">‹</button>
                @foreach ($months as $i => $month)
                    <h3 class="font-bold text-ink" x-show="m === {{ $i }}" @if ($i !== $start) x-cloak @endif>{{ $month['label'] }}</h3>
                @endforeach
                <button type="button" class="min-h-11 min-w-11 rounded-lg border border-neutral-200 font-semibold disabled:opacity-40" @click="m++" :disabled="m === last" aria-label="Next month">›</button>
            </div>
            @foreach ($months as $i => $month)
                <table class="w-full table-fixed text-center text-sm" x-show="m === {{ $i }}" @if ($i !== $start) x-cloak @endif data-month="{{ $month['key'] }}">
                    <caption class="sr-only">{{ $month['label'] }}</caption>
                    <thead><tr class="text-xs text-neutral-500">@foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $d)<th class="py-1 font-semibold">{{ $d }}</th>@endforeach</tr></thead>
                    <tbody>
                        @foreach ($month['weeks'] as $week)
                            <tr>
                                @foreach ($week as $day)
                                    <td class="p-0.5">
                                        @if ($day)
                                            @php
                                                $label = $day['status'] ? ($labels[$day['status']] ?? \App\Support\AttendanceStatus::label($day['status'])) : ($day['school_day'] && $day['in_period'] ? 'Not recorded' : 'No school');
                                                $cls = $day['status'] ? $colors[$day['status']] ?? '' : ($day['school_day'] && $day['in_period'] ? 'bg-white border border-neutral-200 text-neutral-500' : 'bg-neutral-100 text-neutral-400');
                                            @endphp
                                            <span @class(['flex items-center justify-center h-10 rounded-lg text-sm', $cls, 'ring-2 ring-brand ring-offset-1' => $day['today']])
                                                title="{{ \Illuminate\Support\Carbon::parse($day['date'])->format('j M Y') }}: {{ $label }}" data-day="{{ $day['date'] }}" data-status="{{ $day['status'] ?? '' }}">
                                                {{ $day['day'] }}<span class="sr-only">: {{ $label }}</span>
                                            </span>
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endforeach
            <ul class="mt-3 flex flex-wrap gap-x-4 gap-y-2 text-xs text-neutral-600" aria-label="Colours">
                @foreach (array_keys($colors) as $s)
                    <li class="flex items-center gap-1.5"><span class="inline-block w-4 h-4 rounded {{ $colors[$s] }}"></span>{{ $labels[$s] ?? \App\Support\AttendanceStatus::label($s) }}</li>
                @endforeach
                <li class="flex items-center gap-1.5"><span class="inline-block w-4 h-4 rounded bg-white border border-neutral-300"></span>Not recorded</li>
                <li class="flex items-center gap-1.5"><span class="inline-block w-4 h-4 rounded bg-neutral-100"></span>No school</li>
            </ul>
        </div>
    </x-card>
@endif
