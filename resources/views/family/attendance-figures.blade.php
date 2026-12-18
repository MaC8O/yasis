{{--
    A student's attendance for the student and their guardians (advisor review, 4 December 2026;
    PR C): this school year only, the same figures as the dashboard and the report card. A tab for
    the year and one per term that has started; a summary with the minimum-attendance rule; a month
    calendar; the recorded days with a filter. All of that is the daily register. Below it, lesson
    attendance by subject (PR 2), a summary only, for the same period as the tab, labelled so it
    isn't taken for the report card's figures. $page from FamilyAttendanceService::page(),
    $tabRoute(?termId) the tab's address.
--}}
@php
    $figures = $page['figures'];
    $rule = $page['rule'];
    $term = $page['term'];
    $period = $term?->name ?? ($page['year']?->year_label ?? 'This school year');
    // Acceptance test 3: every figure says which period it counts (the rule box may count the year on a term tab).
    $span = $term ? 'this term' : 'this school year';
    $statusColor = ['Present' => 'bg-[#2E8B57] text-white', 'Tardy' => 'bg-[#E5C04B] text-ink', 'Excused' => 'bg-[#2E5AAC] text-white', 'Absent' => 'bg-[#B0392B] text-white'];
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
    <x-stat-tile :label="'Attendance rate, '.$span" color="blue">{{ $figures['rate'] !== null ? $figures['rate'].'%' : '—' }}</x-stat-tile>
    <x-stat-tile :label="'Days absent, '.$span" color="pink"><span data-days-absent>{{ $figures['days_absent'] }}</span></x-stat-tile>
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
            @php $ruleSpan = $rule['yearly'] ? 'this school year' : 'this term'; @endphp
            @if ($rule['pct'] !== null) Attendance counted so far {{ $ruleSpan }}: {{ $rule['pct'] }}%. @endif
            @if ($rule['allowed'] !== null)
                Absences so far {{ $ruleSpan }}: {{ $rule['absences'] }}, out of at most {{ $rule['allowed'] }} in the {{ $rule['period_days'] }} school days of the {{ $rule['yearly'] ? 'year' : 'term' }}.
            @endif
            The school decides what happens; nothing is blocked automatically.
        </p>
        @if ($term && $rule['yearly'])
            <p class="mt-1" data-rule-counts-year>The rule counts the whole school year, so these figures differ from {{ $term->name }}'s figures above.</p>
        @endif
    </div>
@endif

<x-attendance-calendar :months="$page['months']" :colors="$statusColor" :title="'Calendar, '.$period" />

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

{{-- Lesson attendance PR 2: by subject, one block per subject (no table), so it fits a phone without sideways scrolling. --}}
<x-card :title="'Lesson attendance by subject, '.$period" subtitle="Taken by the teacher in each lesson." data-lesson-family>
    @include('lesson-attendance.partials.note', ['family' => true])
    @if ($page['lessons'] === [])
        <p class="mt-3 text-sm text-neutral-500">No lesson attendance recorded {{ $span }} yet.</p>
    @else
        <ul class="mt-3 divide-y divide-neutral-100" data-lesson-family-list>
            @foreach ($page['lessons'] as $subject => $f)
                <li class="py-2.5 min-w-0" data-lesson-family-row>
                    <div class="flex items-baseline justify-between gap-3">
                        <span class="font-semibold text-sm min-w-0 break-words">{{ $subject }}</span>
                        <span class="font-semibold text-sm shrink-0">{{ $f['pct'] !== null ? $f['pct'].'%' : '—' }}</span>
                    </div>
                    <p class="text-xs text-neutral-500 mt-0.5">{{ $f['recorded'] }} {{ Str::plural('lesson', $f['recorded']) }} recorded: {{ $f['Present'] }} present, {{ $f['Tardy'] }} late, {{ $f['Absent'] }} absent, {{ $f['Excused'] }} excused</p>
                </li>
            @endforeach
        </ul>
        <p class="mt-2 text-xs text-neutral-500">Percentage: lessons attended (present or late) out of the lessons recorded.</p>
    @endif
</x-card>
