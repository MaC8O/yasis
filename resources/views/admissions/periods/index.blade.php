{{-- Registration periods (R1): the Registrar and the Admin. --}}
@php
    $statusColor = ['Planned' => 'blue', 'Open' => 'green', 'Closed' => 'neutral', 'Archived' => 'neutral'];
@endphp
<x-app-layout title="Registration Periods" subtitle="When the online application form is open, for which school year and grades, and the agreement wording it shows. Only one period can be open at a time. Times are Yangon time (Asia/Yangon)." :badge="ucfirst(str_replace('_', ' ', $role))" :role="$role">
    <div class="flex flex-wrap gap-3">
        <a href="{{ route('admissions.periods.create') }}" class="bg-brand text-white font-semibold rounded-lg px-5 py-3 text-sm min-h-[44px] inline-flex items-center">New period</a>
        <a href="{{ route('apply.create') }}" target="_blank" class="rounded-lg border border-neutral-300 bg-white px-5 py-3 text-sm font-semibold min-h-[44px] inline-flex items-center">Open the public form</a>
        @if ($role === 'registrar')
            <a href="{{ route('admissions.applications.index') }}" class="rounded-lg border border-neutral-300 bg-white px-5 py-3 text-sm font-semibold min-h-[44px] inline-flex items-center">Applications</a>
        @endif
    </div>

    <x-card title="Periods">
        @if ($periods->isEmpty())
            <p class="text-sm text-neutral-500">No period yet. The public form says "Registration is closed. Please contact the school."</p>
        @else
            <ul class="divide-y divide-neutral-200" data-periods>
                @foreach ($periods as $p)
                    @php $status = $p->status(); @endphp
                    <li class="py-3 flex flex-col sm:flex-row sm:items-center gap-3" data-period="{{ $p->id }}">
                        <div class="flex-1 min-w-0">
                            <p class="font-semibold">{{ $p->academicYear->year_label }}{{ in_array($p->academic_year_id, $plannedYearIds, true) ? ' (planned year)' : '' }} <x-badge :color="$statusColor[$status]" class="ml-1 !py-0.5 !text-xs" data-status>{{ $status }}</x-badge></p>
                            <p class="text-sm text-neutral-600">{{ $p->opens_at->format('j M Y, g:i A') }} to {{ $p->effectiveClose()->format('j M Y, g:i A') }}{{ $p->closed_early_at && $p->closed_early_at->lt($p->closes_at) ? ' (closed early)' : '' }}</p>
                            <p class="text-xs text-neutral-500">Grades: {{ $p->gradeLevels->pluck('name')->implode(', ') }} · {{ $p->applications_count }} {{ Str::plural('application', $p->applications_count) }}</p>
                            <div class="mt-2">@include('admissions.periods._actions', ['p' => $p])</div>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            @if ($status !== 'Archived')
                                <a href="{{ route('admissions.periods.edit', $p) }}" class="rounded-lg border border-neutral-300 bg-white px-4 py-2 text-sm font-semibold min-h-[44px] inline-flex items-center" data-edit>Edit</a>
                                <a href="{{ route('admissions.periods.wording.edit', $p) }}" class="rounded-lg border border-neutral-300 bg-white px-4 py-2 text-sm font-semibold min-h-[44px] inline-flex items-center" data-wording>Agreement wording</a>
                            @endif
                            @if (! in_array($status, ['Open', 'Archived'], true))
                                <form method="POST" action="{{ route('admissions.periods.archive', $p) }}">@csrf
                                    <button class="rounded-lg border border-neutral-300 bg-white px-4 py-2 text-sm font-semibold min-h-[44px]">Archive</button></form>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-card>
</x-app-layout>
