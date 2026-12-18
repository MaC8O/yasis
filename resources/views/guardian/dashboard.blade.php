<x-app-layout title="Guardian Dashboard" subtitle="View linked child attendance, grades, imported fee status, and school notices." badge="Guardian · Read-only access" role="guardian">
    <x-child-switcher :children="$children" :child="$child" route="guardian.dashboard" />

    <div class="grid grid-cols-2 sm:grid-cols-3 gap-4">
        <x-stat-tile label="Present or late" :href="route('guardian.attendance.index', ['child' => $child->id])" color="blue">{{ $attendanceRate !== null ? $attendanceRate.'%' : '—' }}</x-stat-tile>
        <x-stat-tile :label="'Latest '.(($report?->resultLabel() ?? 'Result') === 'GPA' ? 'GPA' : mb_strtolower($report?->resultLabel() ?? 'result'))" :href="route('guardian.grades.index', ['child' => $child->id, 'term' => $term?->id])" color="green">{{ $report?->resultDisplay() ?? '—' }}</x-stat-tile>
        <x-stat-tile label="Fee status" :href="route('guardian.fees.index', ['child' => $child->id])" color="yellow">{{ $feeStatus }}</x-stat-tile>
    </div>

    @if ($todays->isNotEmpty())
        <div class="grid grid-cols-1 {{ $todays->count() > 1 ? 'lg:grid-cols-2' : '' }} gap-6">
            @foreach ($todays as $t)
                <x-timetable-today :card="$t['card']" :title="'Today · '.$t['child']->name" :href="route('guardian.schedule.index', ['child' => $t['child']->id])" :link-text="'See '.$t['child']->name.'’s whole week'" />
            @endforeach
        </div>
    @endif

    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        @foreach ([
            [route('guardian.attendance.index', ['child' => $child->id]), 'Attendance', 'clipboard'],
            [route('guardian.grades.index', ['child' => $child->id, 'term' => $term?->id]), 'Grades & Reports', 'book'],
            [route('guardian.fees.index', ['child' => $child->id]), 'Fees', 'money'],
            [route('guardian.notices.index'), 'Notices', 'bell'],
        ] as [$href, $label, $icon])
            <a href="{{ $href }}" class="group flex items-center gap-3 bg-white border border-neutral-200 rounded-2xl px-5 py-4 font-semibold text-sm hover:border-brand hover:bg-brand-soft transition-colors">
                <span class="w-8 h-8 rounded-lg bg-brand-soft text-brand flex items-center justify-center group-hover:bg-white">
                    <x-icon :name="$icon" class="w-4 h-4" />
                </span>
                <span class="flex-1">{{ $label }}</span>
                <x-icon name="chevron-right" class="w-4 h-4 text-neutral-300 group-hover:text-brand" />
            </a>
        @endforeach
    </div>

    <x-card :title="'Grade snapshot'.($term ? ' · '.$term->name : '')" :subtitle="$report ? $report->statusNote() : 'No results for this school year yet.'">
        <table class="rt w-full text-sm">
            <thead>
                <tr class="text-left text-neutral-500 border-b border-neutral-200">
                    <th class="py-2 font-semibold">Subject</th>
                    <th class="py-2 font-semibold">Mark</th>
                    <th class="py-2 font-semibold">Letter</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($snapshot as $row)
                    <tr class="border-b border-neutral-100 last:border-0">
                        <td data-label="Subject" class="py-2.5">{{ $row->label }}</td>
                        <td data-label="Mark" class="py-2.5">{{ $row->roundedMark ?? '—' }}</td>
                        <td data-label="Letter" class="py-2.5">{{ $report->bandText($row) ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="3" class="py-4 text-neutral-400">No grades recorded yet.</td></tr>
                @endforelse
            </tbody>
        </table>
        <a href="{{ route('guardian.grades.index', ['child' => $child->id, 'term' => $term?->id]) }}" class="inline-block mt-4 bg-brand text-white font-semibold rounded-lg px-5 py-2.5 text-sm hover:bg-brand-dark transition-colors">Open grades &amp; reports</a>
    </x-card>

    <x-card :title="$child->name.'’s attendance, '.($attendance['year']?->year_label ?? 'this year')" subtitle="Every school day recorded this year, by status.">
        <x-chart.donut :segments="$attendanceSegments" center-label="days recorded" />
        <p class="mt-3 text-sm text-neutral-600" data-dashboard-days-absent>{{ $attendance['days_absent'] }} {{ Str::plural('day', $attendance['days_absent']) }} absent so far, counted as on the report card: {{ \App\Support\AttendanceWording::rules() }}.</p>
    </x-card>

    <x-card title="Notify Absence" subtitle="Let the school know in advance when your child will be away.">
        <a href="{{ route('guardian.absence-notices.index', ['child' => $child->id]) }}" class="inline-block bg-brand text-white font-semibold rounded-lg px-5 py-2.5 text-sm hover:bg-brand-dark transition-colors">Notify Absence</a>
    </x-card>
</x-app-layout>
