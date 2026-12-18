@props(['card', 'href', 'title' => 'Today', 'linkText' => 'See the whole week', 'attendance' => false])
{{--
    Timetable PR 4: today's periods and breaks, in time order, with subject colours. The server marks
    the state (before, during or after school) and the current period from the school's clock; the
    todayCard script (resources/js/app.js) marks them again every minute while the page stays open.
--}}
@php
    use App\Services\TimetableToday;
    $state = $card['state'];
    $first = TimetableToday::clock($card['first']);
@endphp
<x-card :title="$title" :subtitle="$card['date']->format('l j F')">
    <div x-data="todayCard(@js($card['date']->toDateString()), @js(config('app.timezone')))" data-today-card data-state="{{ $state }}">
        @if ($state === 'closed')
            <p class="rounded-lg bg-tint-yellow text-tint-yellow-ink px-3 py-2 text-sm font-semibold" data-today-closed>No school today: {{ $card['closed'] }}</p>
        @elseif ($state === 'none')
            <p class="text-sm text-neutral-500" data-today-none>{{ $card['empty'] }}</p>
        @else
            <p class="text-sm font-semibold mb-3" data-today-status>
                <span data-state-text="before" @if ($state !== 'before') hidden @endif>First period at {{ $first }}</span>
                <span data-state-text="during" class="text-brand" @if ($state !== 'during') hidden @endif>School is in session</span>
                <span data-state-text="after" class="text-neutral-500" @if ($state !== 'after') hidden @endif>Done for today</span>
            </p>
            <ul class="space-y-1.5">
                @foreach ($card['items'] as $n => $i)
                    @php $now = $card['current'] === $n; @endphp
                    <li class="flex gap-3 items-start rounded-lg {{ $now ? 'ring-2 ring-brand ring-offset-1' : '' }}" data-today-item data-start="{{ $i['start'] }}" data-end="{{ $i['end'] }}" @if ($now) data-current @endif>
                        <span class="w-24 shrink-0 text-xs text-neutral-500 pt-1.5">{{ TimetableToday::clock($i['start']) }}–{{ TimetableToday::clock($i['end']) }}</span>
                        @if ($i['kind'] === 'break')
                            <span class="flex-1 rounded-md bg-neutral-100 text-neutral-600 px-2 py-1 text-xs" data-break>{{ $i['title'] }}@if ($i['detail']) <span class="text-neutral-500">({{ $i['detail'] }})</span>@endif</span>
                        @else
                            <span class="flex-1 min-w-0 rounded-md px-2 py-1.5" style="{{ $i['style'] }}" data-today-period>
                                <span class="block font-semibold leading-snug text-sm">{{ $i['title'] }}</span>
                                @if ($i['label'] || $i['detail'])<span class="block text-xs leading-snug">{{ implode(' · ', array_filter([$i['label'], $i['detail']])) }}</span>@endif
                                @if ($attendance && $i['section_id'] && $i['period'])
                                    <a href="{{ route('teacher.lesson-attendance.index', ['section' => $i['section_id'], 'date' => $card['date']->toDateString(), 'period' => $i['period'], 'subject' => $i['subject_id']]) }}"
                                       class="inline-block mt-1 text-xs font-semibold underline" data-take-attendance>Take attendance</a>
                                @endif
                            </span>
                        @endif
                        <span class="shrink-0 rounded-full bg-brand text-white text-xs font-semibold px-2 py-0.5 mt-1" data-now-badge @if (! $now) hidden @endif>Now</span>
                    </li>
                @endforeach
            </ul>
        @endif
        <a href="{{ $href }}" class="inline-block mt-4 text-sm font-semibold text-brand hover:underline" data-today-week-link>{{ $linkText }}</a>
    </div>
</x-card>
