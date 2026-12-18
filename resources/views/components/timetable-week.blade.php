@props(['week', 'empty' => 'No timetable has been published for this week yet.'])
{{--
    Timetable PR 3: one week, as built by App\Services\TimetableWeek. From 640 px wide: a grid, days
    across and the bell rows down. Narrower (phones): one day at a time with day tabs, today first.
--}}
@php
    $days = $week['days'];
    $rows = $week['rows'];
    $cells = $week['cells'];
    $hasAny = collect($cells)->flatten(2)->contains(fn ($i) => is_array($i) && ($i['kind'] ?? null) === 'period');
    $selected = collect($days)->firstWhere('today', true)['date'] ?? ($days[0]['date'] ?? null);
    $item = function (array $i) {
        $time = $i['time'] ? '<span class="block text-xs opacity-80">'.e($i['time']).'</span>' : '';
        if ($i['kind'] === 'break') {
            return '<div class="rounded-md bg-neutral-100 text-neutral-600 px-2 py-1 text-xs" data-break>'.e($i['title']).($i['detail'] ? ' <span class="text-neutral-500">('.e($i['detail']).')</span>' : '').$time.'</div>';
        }

        return '<div class="rounded-md px-2 py-1.5 mb-1 last:mb-0" style="'.e($i['style']).'" data-subject="'.e($i['subject_id'] ?? '').'">'
            .'<p class="font-semibold leading-snug">'.e($i['title']).'</p>'
            .($i['detail'] ? '<p class="text-xs leading-snug">'.e($i['detail']).'</p>' : '').$time
            .(isset($i['href']) ? '<a href="'.e($i['href']).'" class="inline-block mt-0.5 text-xs font-semibold underline" data-take-attendance>Attendance</a>' : '').'</div>';
    };
@endphp

<div data-timetable-week>
    @if (! $hasAny && collect($days)->every(fn ($d) => ! $d['closed']))
        <p class="text-sm text-neutral-500" data-no-timetable>{{ $empty }}</p>
    @endif

    {{-- Phones: day tabs, one day shown. --}}
    <div class="sm:hidden" x-data="{ day: '{{ $selected?->toDateString() }}' }" data-day-tabs>
        <div class="flex flex-wrap gap-1.5 mb-3" role="tablist" aria-label="Day">
            @foreach ($days as $d)
                <button type="button" role="tab" :aria-selected="day === '{{ $d['date']->toDateString() }}' ? 'true' : 'false'" @click="day = '{{ $d['date']->toDateString() }}'"
                    :class="day === '{{ $d['date']->toDateString() }}' ? 'bg-brand text-white border-brand' : 'bg-white text-neutral-700 border-neutral-200'"
                    class="rounded-lg border px-3 py-2 text-sm font-semibold min-h-[44px] min-w-[44px]" data-day-tab="{{ $d['date']->toDateString() }}">
                    {{ $d['name'] }}<span class="block text-xs font-normal">{{ $d['date']->format('j M') }}</span>
                </button>
            @endforeach
        </div>
        @foreach ($days as $d)
            <div role="tabpanel" x-show="day === '{{ $d['date']->toDateString() }}'" @if (! $selected || $d['date']->toDateString() !== $selected->toDateString()) x-cloak @endif data-day-panel="{{ $d['date']->toDateString() }}">
                @if ($d['closed'])
                    <p class="rounded-lg bg-tint-yellow text-tint-yellow-ink px-3 py-2 text-sm font-semibold" data-no-school>No school: {{ $d['closed'] }}</p>
                @else
                    <ul class="space-y-2">
                        @foreach ($rows as $r)
                            @php $list = $cells[$r['key']][$d['date']->toDateString()] ?? null; @endphp
                            @if ($list !== null)
                                <li class="flex gap-3">
                                    <div class="w-20 shrink-0 text-xs text-neutral-500 pt-1">
                                        <span class="block font-semibold text-neutral-700">{{ $r['label'] }}</span>@if ($r['time']){{ $r['time'] }}@endif
                                    </div>
                                    <div class="flex-1 min-w-0">
                                        @forelse ($list as $i){!! $item($i) !!}@empty<span class="text-xs text-neutral-400">Free</span>@endforelse
                                    </div>
                                </li>
                            @endif
                        @endforeach
                    </ul>
                @endif
            </div>
        @endforeach
    </div>

    {{-- From 640 px: the week grid. --}}
    <div class="hidden sm:block overflow-x-auto">
        <table class="w-full text-sm border-collapse table-fixed" data-week-grid>
            <thead>
                <tr>
                    <th class="p-2 text-left text-neutral-500 font-semibold w-24">Time</th>
                    @foreach ($days as $d)
                        <th class="p-2 text-left font-semibold {{ $d['today'] ? 'text-brand' : 'text-neutral-500' }}">{{ $d['name'] }} <span class="font-normal">{{ $d['date']->format('j M') }}</span></th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @if ($rows === [])
                    <tr class="border-t border-neutral-200">
                        <td></td>
                        @foreach ($days as $d)
                            <td class="p-2 align-top">@if ($d['closed'])<span class="rounded-md bg-tint-yellow text-tint-yellow-ink px-2 py-1 text-xs font-semibold" data-no-school>No school: {{ $d['closed'] }}</span>@endif</td>
                        @endforeach
                    </tr>
                @endif
                @foreach ($rows as $ri => $r)
                    <tr class="border-t border-neutral-200 align-top">
                        <th class="p-2 text-left font-semibold">{{ $r['label'] }}@if ($r['time'])<span class="block text-xs font-normal text-neutral-500">{{ $r['time'] }}</span>@endif</th>
                        @foreach ($days as $d)
                            @if ($d['closed'])
                                @if ($ri === 0)
                                    <td class="p-2" rowspan="{{ count($rows) }}"><span class="rounded-md bg-tint-yellow text-tint-yellow-ink px-2 py-1 text-xs font-semibold" data-no-school>No school: {{ $d['closed'] }}</span></td>
                                @endif
                            @else
                                @php $list = $cells[$r['key']][$d['date']->toDateString()] ?? null; @endphp
                                <td class="p-1.5">
                                    @if ($list === null)
                                        <span class="text-neutral-300">—</span>
                                    @else
                                        @foreach ($list as $i){!! $item($i) !!}@endforeach
                                    @endif
                                </td>
                            @endif
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
