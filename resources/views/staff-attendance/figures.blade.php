{{--
    A staff member's attendance (PR D): the same layout as the student and guardian page. A tab for
    the school year and one per term that has started, a summary, a month calendar, the recorded
    days with a filter. $page from StaffAttendanceSummary::page(), $tabRoute(?termId) the tab's
    address. $hideRemarks (the Principal's read-only view): HR's remarks are left out, not blanked.
--}}
@php
    $figures = $page['figures'];
    $term = $page['term'];
    $period = $term?->name ?? ($page['year']?->year_label ?? 'This school year');
    $statusColor = ['Present' => 'bg-[#2E8B57] text-white', 'Tardy' => 'bg-[#E5C04B] text-ink', 'On-Leave' => 'bg-[#2E5AAC] text-white', 'Absent' => 'bg-[#B0392B] text-white'];
    $kinds = ['Present' => 'present', 'Tardy' => 'late', 'Absent' => 'absent', 'On-Leave' => 'leave'];
    $hideRemarks = $hideRemarks ?? false;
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

@if (($figures['recorded'] ?? 0) === 0)
    {{-- TCH-5: say why everything is empty. --}}
    <p class="rounded-xl border border-neutral-200 bg-neutral-50 px-4 py-3 text-sm text-neutral-700" data-attendance-empty>
        {{ ($own ?? false) ? 'HR hasn\'t recorded your attendance' : 'HR hasn\'t recorded any attendance' }} for {{ $term ? $term->name : 'this school year' }} yet.
    </p>
@endif
<div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-4" data-staff-figures>
    <x-stat-tile label="Attendance rate" color="blue"><span data-rate>{{ $figures['rate'] !== null ? $figures['rate'].'%' : '—' }}</span></x-stat-tile>
    <x-stat-tile label="Present" color="green">{{ $figures['present'] }}</x-stat-tile>
    <x-stat-tile label="Late" color="yellow"><span data-late>{{ $figures['late'] }}</span></x-stat-tile>
    <x-stat-tile label="Absent" color="pink">{{ $figures['absent'] }}</x-stat-tile>
    <x-stat-tile label="On leave" color="blue">{{ $figures['on_leave'] }}</x-stat-tile>
    <x-stat-tile label="Days recorded" color="green">{{ $figures['recorded'] }}</x-stat-tile>
</div>
<p class="text-xs text-neutral-500" data-rate-rule>
    {{ $period }}{{ $term ? '' : ' so far' }}: the rate is the days present or late out of the days recorded, with days on leave left out. Late is also counted on its own. Only days up to today are counted.
</p>
@if (($page['upcoming'] ?? 0) > 0)
    {{-- TCH-5: a day HR has already entered for later (approved leave) is shown but not counted yet. --}}
    <p class="text-sm text-neutral-700" data-attendance-upcoming>
        {{ $page['upcoming'] === 1 ? '1 day still to come is' : $page['upcoming'].' days still to come are' }} in the calendar and the list, not in the figures yet.
    </p>
@endif

<x-attendance-calendar :months="$page['months']" :colors="$statusColor" :title="'Calendar, '.$period" :labels="['On-Leave' => 'On leave']" />

<x-card :title="'Recorded days, '.$period" data-attendance-days>
    <div x-data="{ show: 'all' }">
        <div class="flex flex-wrap gap-2 mb-3" role="group" aria-label="Show">
            @foreach (['all' => 'All days', 'absent' => 'Absent', 'late' => 'Late', 'leave' => 'On leave'] as $key => $text)
                <button type="button" class="min-h-11 px-3 rounded-lg border text-sm font-semibold" @click="show = '{{ $key }}'"
                    :class="show === '{{ $key }}' ? 'bg-ink text-white border-ink' : 'bg-white border-neutral-200 text-neutral-700'" :aria-pressed="show === '{{ $key }}'" data-filter="{{ $key }}">{{ $text }}</button>
            @endforeach
        </div>
        <table class="w-full text-sm">
            <thead>
                <tr class="text-left text-neutral-500 border-b border-neutral-200">
                    <th class="py-2 pr-3 font-semibold">Date</th>
                    <th class="py-2 pr-3 font-semibold">Status</th>
                    @unless ($hideRemarks)<th class="py-2 font-semibold">Remark</th>@endunless
                </tr>
            </thead>
            <tbody>
                @forelse ($page['records'] as $record)
                    @php $kind = $kinds[$record->status] ?? 'present'; @endphp
                    <tr class="kind-{{ $kind }} border-b border-neutral-100 last:border-0 align-top" x-show="show === 'all' || show === '{{ $kind }}'" data-kind="{{ $kind }}">
                        <td class="py-2 pr-3 whitespace-nowrap">{{ $record->attendance_date->format('j M Y') }}@if ($record->attendance_date->isAfter(today())) <span class="block text-xs text-neutral-500" data-still-to-come>still to come</span>@endif</td>
                        <td class="py-2 pr-3"><x-badge :color="$record->status === 'Present' ? 'green' : ($record->status === 'Absent' ? 'pink' : ($record->status === 'On-Leave' ? 'blue' : 'yellow'))">{{ $record->status === 'On-Leave' ? 'On leave' : \App\Support\AttendanceStatus::label($record->status) }}</x-badge></td>
                        @unless ($hideRemarks)<td class="py-2 text-neutral-500 break-words">{{ $record->remark ?? '—' }}</td>@endunless
                    </tr>
                @empty
                    <tr><td colspan="{{ $hideRemarks ? 2 : 3 }}" class="py-4 text-neutral-400">No attendance recorded {{ $term ? 'in '.$term->name : 'this school year' }} yet.</td></tr>
                @endforelse
            </tbody>
        </table>
        @if ($page['records']->isNotEmpty())
            <p class="text-sm text-neutral-400 py-3" x-show="show !== 'all' && ! $el.closest('[data-attendance-days]').querySelector('tr.kind-' + show)" x-cloak>None in {{ $term?->name ?? 'this school year' }}.</p>
        @endif
    </div>
</x-card>
