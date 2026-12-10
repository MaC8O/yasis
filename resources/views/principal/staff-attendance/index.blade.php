{{-- The Principal's read-only staff attendance list (usability review): the period's figures for everyone. --}}
@php
    $term = $period['term'];
    $label = $term?->name ?? ($period['year']?->year_label ?? 'This school year');
    $link = fn ($member) => route('principal.staff-attendance.show', array_filter(['staffProfile' => $member->id, 'term' => $term?->id]));
@endphp
<x-app-layout title="Staff attendance" subtitle="Each staff member's attendance as HR recorded it (read-only)." badge="Read-only" role="principal">
    <nav aria-label="Attendance period" class="flex flex-wrap gap-2" data-attendance-tabs>
        @foreach (collect([null])->merge($period['terms']) as $t)
            @php $active = ($t?->id) === ($term?->id); @endphp
            <a href="{{ $tabRoute($t?->id) }}" @if ($active) aria-current="page" @endif
                class="inline-flex items-center min-h-11 px-4 rounded-lg text-sm font-semibold border {{ $active ? 'bg-brand text-white border-brand' : 'bg-white border-neutral-200 text-neutral-700 hover:border-brand hover:text-brand' }}">
                {{ $t?->name ?? 'This year' }}
            </a>
        @endforeach
    </nav>

    <x-card :title="'Staff, '.$label" :subtitle="$staff->count().' '.Str::plural('person', $staff->count()).'. The rate is the days present or late out of the days recorded, with days on leave left out.'" data-staff-attendance-list>
        {{-- Phones: one card per person. --}}
        <div class="sm:hidden divide-y divide-neutral-100">
            @foreach ($staff as $member)
                @php $f = $figures->get($member->id, $empty); @endphp
                <a href="{{ $link($member) }}" class="block py-3 min-h-11" data-staff-card="{{ $member->id }}">
                    <span class="flex items-baseline justify-between gap-3">
                        <span class="font-semibold text-brand">{{ $member->user->name }}</span>
                        <span class="font-bold tabular-nums">{{ $f['rate'] !== null ? $f['rate'].'%' : '—' }}</span>
                    </span>
                    <span class="block text-xs text-neutral-500">{{ trim($member->job_title.' · '.($member->department?->name ?? ''), ' ·') }}</span>
                    <span class="block text-xs text-neutral-600 mt-1">{{ $f['present'] }} present · {{ $f['late'] }} late · {{ $f['absent'] }} absent · {{ $f['on_leave'] }} on leave</span>
                </a>
            @endforeach
        </div>
        <div class="hidden sm:block overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-left text-neutral-500 border-b border-neutral-200">
                        <th class="py-2 pr-3 font-semibold">Name</th>
                        <th class="py-2 pr-3 font-semibold">Role</th>
                        <th class="py-2 pr-3 font-semibold text-right">Rate</th>
                        <th class="py-2 pr-3 font-semibold text-right">Present</th>
                        <th class="py-2 pr-3 font-semibold text-right">Late</th>
                        <th class="py-2 pr-3 font-semibold text-right">Absent</th>
                        <th class="py-2 pr-3 font-semibold text-right">On leave</th>
                        <th class="py-2 font-semibold text-right">Days recorded</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($staff as $member)
                        @php $f = $figures->get($member->id, $empty); @endphp
                        <tr class="border-b border-neutral-100 last:border-0" data-staff-row="{{ $member->id }}">
                            <td class="py-2.5 pr-3"><a href="{{ $link($member) }}" class="font-semibold text-brand hover:underline">{{ $member->user->name }}</a></td>
                            <td class="py-2.5 pr-3 text-neutral-500">{{ trim($member->job_title.' · '.($member->department?->name ?? ''), ' ·') }}</td>
                            <td class="py-2.5 pr-3 text-right font-bold tabular-nums">{{ $f['rate'] !== null ? $f['rate'].'%' : '—' }}</td>
                            <td class="py-2.5 pr-3 text-right tabular-nums">{{ $f['present'] }}</td>
                            <td class="py-2.5 pr-3 text-right tabular-nums">{{ $f['late'] }}</td>
                            <td class="py-2.5 pr-3 text-right tabular-nums">{{ $f['absent'] }}</td>
                            <td class="py-2.5 pr-3 text-right tabular-nums">{{ $f['on_leave'] }}</td>
                            <td class="py-2.5 text-right tabular-nums">{{ $f['recorded'] }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="py-4 text-neutral-400">No current staff.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-card>
</x-app-layout>
