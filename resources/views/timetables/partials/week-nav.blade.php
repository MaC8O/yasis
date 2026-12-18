{{-- Previous / this / next week. Needs $monday, $route and optional $params (e.g. the child) and $pdf (the week's PDF route, timetable PR 4). --}}
@php $params = $params ?? []; @endphp
<nav class="mb-4 flex flex-wrap items-center gap-2 text-sm" aria-label="Week" data-week-nav>
    <a href="{{ route($route, $params + ['week' => $monday->copy()->subWeek()->toDateString()]) }}" class="rounded-lg border border-neutral-200 bg-white px-3 py-2 font-semibold min-h-[44px] inline-flex items-center hover:bg-neutral-50">&larr; Previous week</a>
    @unless ($monday->isSameDay(today()->startOfWeek(\Illuminate\Support\Carbon::MONDAY)))
        <a href="{{ route($route, $params) }}" class="rounded-lg border border-neutral-200 bg-white px-3 py-2 font-semibold min-h-[44px] inline-flex items-center hover:bg-neutral-50">This week</a>
    @endunless
    <a href="{{ route($route, $params + ['week' => $monday->copy()->addWeek()->toDateString()]) }}" class="rounded-lg border border-neutral-200 bg-white px-3 py-2 font-semibold min-h-[44px] inline-flex items-center hover:bg-neutral-50">Next week &rarr;</a>
    <span class="text-neutral-500">Week of {{ $monday->format('j M Y') }}</span>
    @isset($pdf)
        <a href="{{ route($pdf, $params + ['week' => $monday->toDateString()]) }}" target="_blank" rel="noopener" class="rounded-lg border border-neutral-200 bg-white px-3 py-2 font-semibold min-h-[44px] sm:ml-auto inline-flex items-center hover:bg-neutral-50" data-timetable-pdf>Download PDF</a>
    @endisset
</nav>
