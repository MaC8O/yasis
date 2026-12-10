{{--
    A student's attendance for the student and their guardians (advisor review, 4 December 2026;
    PR C): this school year only, the same figures as the dashboard and the report card. A tab for
    the year and one per term that has started; a summary with the minimum-attendance rule; a month
    calendar; the recorded days with a filter. Attendance is taken once a day, so there is no
    subject view. $page from FamilyAttendanceService::page(), $tabRoute(?termId) the tab's address.
--}}
@php
    $figures = $page['figures'];
    $rule = $page['rule'];
    $term = $page['term'];
    $period = $term?->name ?? ($page['year']?->year_label ?? 'This school year');
    $statusColor = ['Present' => 'bg-[#2E8B57] text-white', 'Tardy' => 'bg-[#E5C04B] text-ink', 'Excused' => 'bg-[#2E5AAC] text-white', 'Absent' => 'bg-[#B0392B] text-white'];
    $months = $page['months'];
    // Opens on this month when it is in the period, otherwise on the last month with a record.
    $start = collect($months)->search(fn ($m) => $m['key'] === now()->format('Y-m'));
    if ($start === false) {
        $withRecords = collect($months)->filter(fn ($m) => collect($m['weeks'])->flatten(1)->contains(fn ($d) => $d && $d['status']));
        $start = $withRecords->keys()->last() ?? max(0, count($months) - 1);
    }
@endphp

<nav aria-label="Attendance period" class="flex flex-wrap gap-2" data-attendance-tabs>
    @foreach (collect([null])->merge($page['terms']) as $t)
        @php $active = ($t?->id) === ($term?->id); @endphp
        <a href="{{ $tabRoute($t?->id) }}" @if ($active) aria-current="page" @endif
            class="inline-flex items-center min-h-11 px-4 rounded-lg text-sm font-semibold border {{ $active ? 'bg-brand text-white border-brand' : 'bg-white border-neutral-200 text-neutral-700 hover:border-brand hover:text-brand' }}">
            {{ $t?->name ?? 'This year' }}
        </a>
    @endforeach
</nav>

<div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-4" data-attendance-figures>
    <x-stat-tile label="Attendance rate" color="blue">{{ $figures['rate'] !== null ? $figures['rate'].'%' : '—' }}</x-stat-tile>
    <x-stat-tile label="Days absent" color="pink"><span data-days-absent>{{ $figures['days_absent'] }}</span></x-stat-tile>
    <x-stat-tile label="Present" color="green">{{ $figures['present'] }}</x-stat-tile>
    <x-stat-tile label="Late" color="yellow">{{ $figures['late'] }}</x-stat-tile>
    <x-stat-tile label="Excused" color="blue">{{ $figures['excused'] }}</x-stat-tile>
    <x-stat-tile label="Absent" color="pink">{{ $figures['absent'] }}</x-stat-tile>
</div>
<p class="text-xs text-neutral-500" data-attendance-rule>
    {{ $period }}{{ $term ? '' : ' so far' }}, counted as on the report card: an excused day counts as an absence, and every 3 late arrivals count as one absence.
</p>

@if ($rule)
    <div @class(['rounded-xl border px-4 py-3 text-sm', 'border-danger/40 bg-danger-soft' => $rule['flagged'], 'border-info-line bg-info-soft' => ! $rule['flagged']]) role="note" data-minimum-rule="{{ $rule['flagged'] ? 'below' : 'ok' }}">
        <p class="font-semibold">
            @if ($rule['flagged'])
                Below the {{ $rule['minimum'] }}% attendance rule{{ $rule['whole_period'] ? ': '.$rule['minimum'].'% can no longer be reached '.($rule['yearly'] ? 'this school year' : 'this term').'.' : ' so far.' }}
            @elseif ($rule['whole_period'])
                Can still meet the {{ $rule['minimum'] }}% attendance rule {{ $rule['yearly'] ? 'this school year' : 'this term' }}.
            @else
                Meets the {{ $rule['minimum'] }}% attendance rule so far.
            @endif
        </p>
        <p class="mt-1">
            The school's rule: at least {{ $rule['minimum'] }}% attendance {{ $rule['yearly'] ? 'over the school year' : 'in each term' }} to sit the examinations.
            @if ($rule['pct'] !== null) Attendance counted so far: {{ $rule['pct'] }}%. @endif
            @if ($rule['allowed'] !== null)
                Absences so far: {{ $rule['absences'] }}, out of at most {{ $rule['allowed'] }} in the {{ $rule['period_days'] }} school days of the {{ $rule['yearly'] ? 'year' : 'term' }}.
            @endif
            The school decides what happens; nothing is blocked automatically.
        </p>
    </div>
@endif

@if ($months !== [])
    <x-card :title="'Calendar, '.$period" data-attendance-calendar>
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
                                                $label = $day['status'] ? \App\Support\AttendanceStatus::label($day['status']) : ($day['school_day'] && $day['in_period'] ? 'Not recorded' : 'No school');
                                                $cls = $day['status'] ? $statusColor[$day['status']] ?? '' : ($day['school_day'] && $day['in_period'] ? 'bg-white border border-neutral-200 text-neutral-500' : 'bg-neutral-100 text-neutral-400');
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
                @foreach (['Present', 'Tardy', 'Excused', 'Absent'] as $s)
                    <li class="flex items-center gap-1.5"><span class="inline-block w-4 h-4 rounded {{ $statusColor[$s] }}"></span>{{ \App\Support\AttendanceStatus::label($s) }}</li>
                @endforeach
                <li class="flex items-center gap-1.5"><span class="inline-block w-4 h-4 rounded bg-white border border-neutral-300"></span>Not recorded</li>
                <li class="flex items-center gap-1.5"><span class="inline-block w-4 h-4 rounded bg-neutral-100"></span>No school</li>
            </ul>
        </div>
    </x-card>
@endif

<x-card :title="'Recorded days, '.$period" data-attendance-days>
    <div x-data="{ show: 'all' }">
        <div class="flex flex-wrap gap-2 mb-3" role="group" aria-label="Show">
            @foreach (['all' => 'All days', 'absent' => 'Absent or excused', 'late' => 'Late'] as $key => $text)
                <button type="button" class="min-h-11 px-3 rounded-lg border text-sm font-semibold" @click="show = '{{ $key }}'"
                    :class="show === '{{ $key }}' ? 'bg-ink text-white border-ink' : 'bg-white border-neutral-200 text-neutral-700'" :aria-pressed="show === '{{ $key }}'" data-filter="{{ $key }}">{{ $text }}</button>
            @endforeach
        </div>
        {{-- One line a day, also on a phone: a whole year is over a hundred rows. --}}
        <table class="w-full text-sm">
            <thead>
                <tr class="text-left text-neutral-500 border-b border-neutral-200">
                    <th class="py-2 pr-3 font-semibold">Date</th>
                    <th class="py-2 pr-3 font-semibold">Status</th>
                    <th class="py-2 pr-3 font-semibold hidden sm:table-cell">Section</th>
                    <th class="py-2 font-semibold">Remark</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($page['records'] as $record)
                    @php $kind = in_array($record->status, ['Absent', 'Excused'], true) ? 'absent' : ($record->status === 'Tardy' ? 'late' : 'present'); @endphp
                    <tr class="kind-{{ $kind }} border-b border-neutral-100 last:border-0 align-top" x-show="show === 'all' || show === '{{ $kind }}'" data-kind="{{ $kind }}">
                        <td class="py-2 pr-3 whitespace-nowrap">{{ $record->attendance_date->format('j M Y') }}<span class="block text-xs text-neutral-500 sm:hidden">{{ $record->section->name }}</span></td>
                        <td class="py-2 pr-3"><x-badge :color="$record->status === 'Present' ? 'green' : ($record->status === 'Absent' ? 'pink' : ($record->status === 'Excused' ? 'blue' : 'yellow'))">{{ \App\Support\AttendanceStatus::label($record->status) }}</x-badge></td>
                        <td class="py-2 pr-3 text-neutral-500 hidden sm:table-cell">{{ $record->section->name }}</td>
                        <td class="py-2 text-neutral-500 break-words">{{ $record->remark ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="py-4 text-neutral-400">No attendance recorded {{ $term ? 'in '.$term->name : 'this school year' }} yet.</td></tr>
                @endforelse
            </tbody>
        </table>
        @if ($page['records']->isNotEmpty())
            <p class="text-sm text-neutral-400 py-3" x-show="show !== 'all' && ! $el.closest('[data-attendance-days]').querySelector('tr.kind-' + show)" x-cloak>None in {{ $term?->name ?? 'this school year' }}.</p>
        @endif
    </div>
</x-card>
