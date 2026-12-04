{{--
    This school year's attendance for a student or guardian (advisor review, 4 December 2026): the
    same figures as the dashboard and the report card's "Days absent". $figures from
    FamilyAttendanceService::forStudent(), $records its records().
--}}
<div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-4" data-attendance-figures>
    <x-stat-tile label="Attendance rate" color="blue">{{ $figures['rate'] !== null ? $figures['rate'].'%' : '—' }}</x-stat-tile>
    <x-stat-tile label="Days absent" color="pink"><span data-days-absent>{{ $figures['days_absent'] }}</span></x-stat-tile>
    <x-stat-tile label="Present" color="green">{{ $figures['present'] }}</x-stat-tile>
    <x-stat-tile label="Late" color="yellow">{{ $figures['late'] }}</x-stat-tile>
    <x-stat-tile label="Excused" color="blue">{{ $figures['excused'] }}</x-stat-tile>
    <x-stat-tile label="Absent" color="pink">{{ $figures['absent'] }}</x-stat-tile>
</div>
<p class="text-xs text-neutral-500" data-attendance-rule>
    {{ $figures['year']?->year_label ?? 'This school year' }} so far, counted as on the report card: an excused day counts as an absence, and every 3 late arrivals count as one absence.
</p>

<x-card :title="'Daily attendance, '.($figures['year']?->year_label ?? 'this school year')">
    <table class="rt w-full text-sm">
        <thead>
            <tr class="text-left text-neutral-500 border-b border-neutral-200">
                <th class="py-2 font-semibold">Date</th>
                <th class="py-2 font-semibold">Status</th>
                <th class="py-2 font-semibold">Section</th>
                <th class="py-2 font-semibold">Remark</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($records as $record)
                <tr class="border-b border-neutral-100 last:border-0">
                    <td data-label="Date" class="py-2.5">{{ $record->attendance_date->format('Y-m-d') }}</td>
                    <td data-label="Status" class="py-2.5"><x-badge :color="$record->status === 'Present' ? 'green' : ($record->status === 'Absent' ? 'pink' : ($record->status === 'Excused' ? 'blue' : 'yellow'))">{{ \App\Support\AttendanceStatus::label($record->status) }}</x-badge></td>
                    <td data-label="Section" class="py-2.5 text-neutral-500">{{ $record->section->name }}</td>
                    <td data-label="Remark" class="py-2.5 text-neutral-500">{{ $record->remark ?? '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="4" class="py-4 text-neutral-400">No attendance recorded this school year yet.</td></tr>
            @endforelse
        </tbody>
    </table>
</x-card>
