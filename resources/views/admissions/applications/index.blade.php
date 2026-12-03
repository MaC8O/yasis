{{-- Applications (R1): the Registrar's list, read-only for the Principal and the VP. --}}
@php
    use App\Models\AdmissionApplication;
    $input = 'rounded-lg border border-neutral-200 bg-white px-3 py-2 text-sm min-h-[44px]';
    $statusColor = ['Submitted' => 'blue', 'Under review' => 'yellow', 'Granted' => 'green', 'Withheld' => 'purple', 'Denied' => 'pink'];
@endphp
<x-app-layout title="Admissions" subtitle="Applications sent through the online form. Open one to see everything, with its documents." :badge="ucfirst(str_replace('_', ' ', $role))" :role="$role">
    <div class="flex flex-wrap gap-3">
        @if ($canManagePeriods)
            <a href="{{ route('admissions.periods.index') }}" class="rounded-lg border border-neutral-300 bg-white px-5 py-3 text-sm font-semibold min-h-[44px] inline-flex items-center">Registration periods</a>
        @endif
        @if ($period && ! auth()->user()->hasRole('treasurer'))
            <a href="{{ route('admissions.applications.export', $period) }}" class="rounded-lg border border-neutral-300 bg-white px-5 py-3 text-sm font-semibold min-h-[44px] inline-flex items-center" data-export>Download CSV</a>
        @endif
    </div>

    @if (! $period)
        <x-card><p class="text-sm text-neutral-500">No registration period yet.@if ($canManagePeriods) Create one on Registration periods.@endif</p></x-card>
    @else
        <x-card>
            <form method="GET" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 items-end">
                <div>
                    <label for="period" class="block text-sm font-semibold mb-1">Period</label>
                    <select id="period" name="period" class="{{ $input }} w-full" onchange="this.form.submit()">
                        @foreach ($periods as $p)<option value="{{ $p->id }}" @selected($p->id === $period->id)>{{ $p->academicYear->year_label }} · {{ $p->status() }} · {{ $p->opens_at->format('j M') }}</option>@endforeach
                    </select>
                </div>
                <div>
                    <label for="grade" class="block text-sm font-semibold mb-1">Grade</label>
                    <select id="grade" name="grade" class="{{ $input }} w-full">
                        <option value="">All grades</option>
                        @foreach ($perGrade as $row)<option value="{{ $row['grade']->id }}" @selected((int) $filters['grade'] === $row['grade']->id)>{{ $row['grade']->name }}</option>@endforeach
                    </select>
                </div>
                <div>
                    <label for="status" class="block text-sm font-semibold mb-1">Status</label>
                    <select id="status" name="status" class="{{ $input }} w-full">
                        <option value="">All statuses</option>
                        @foreach (AdmissionApplication::STATUSES as $s)<option @selected($filters['status'] === $s)>{{ $s }}</option>@endforeach
                    </select>
                </div>
                <div>
                    <label for="q" class="block text-sm font-semibold mb-1">Name or reference</label>
                    <div class="flex gap-2">
                        <input id="q" name="q" value="{{ $filters['q'] }}" class="{{ $input }} w-full">
                        <button class="bg-brand text-white font-semibold rounded-lg px-4 text-sm min-h-[44px]">Show</button>
                    </div>
                </div>
            </form>
        </x-card>

        <x-card title="Applications per grade" :subtitle="$total.' '.Str::plural('application', $total).' in this period. No limit on places (M9).'">
            @if ($perGrade->isEmpty())
                <p class="text-sm text-neutral-500">No applications yet.</p>
            @else
                <ul class="flex flex-wrap gap-2" data-per-grade>
                    @foreach ($perGrade as $row)
                        <li class="rounded-lg bg-neutral-100 px-3 py-1.5 text-sm"><span class="font-semibold">{{ $row['grade']->name }}</span> {{ $row['count'] }}</li>
                    @endforeach
                </ul>
            @endif
        </x-card>

        <x-card>
            @if ($applications->isEmpty())
                <p class="text-sm text-neutral-500">No applications match.</p>
            @else
                <div class="hidden md:block overflow-x-auto" data-applications-table>
                    <table class="w-full text-sm">
                        <thead><tr class="text-left text-xs text-neutral-500 border-b border-neutral-200">
                            <th class="py-2 pr-3 font-semibold">Reference</th><th class="py-2 px-2 font-semibold">Student</th><th class="py-2 px-2 font-semibold">Grade</th>
                            <th class="py-2 px-2 font-semibold">Main contact</th><th class="py-2 px-2 font-semibold">Sent</th><th class="py-2 pl-2 font-semibold">Status</th>
                        </tr></thead>
                        <tbody>
                            @foreach ($applications as $a)
                                @php $main = $a->contacts->firstWhere('is_main', true); @endphp
                                <tr class="border-b border-neutral-100 align-top" data-application="{{ $a->reference }}">
                                    <td class="py-2 pr-3 whitespace-nowrap"><a href="{{ route('admissions.applications.show', $a) }}" class="font-semibold text-brand hover:underline">{{ $a->reference }}</a></td>
                                    <td class="py-2 px-2">{{ $a->student_name }}<span class="block text-xs text-neutral-500">{{ $a->student_name_my }} · born {{ $a->date_of_birth->format('j M Y') }}</span>
                                        @if ($duplicates->contains($a->id))<span class="block text-xs font-semibold text-warning" data-duplicate>Possible duplicate: same name and date of birth</span>@endif</td>
                                    <td class="py-2 px-2 whitespace-nowrap">{{ $a->gradeLevel->name }}</td>
                                    <td class="py-2 px-2">{{ $main?->name }}<span class="block text-xs text-neutral-500">{{ $main?->phone }}</span></td>
                                    <td class="py-2 px-2 whitespace-nowrap">{{ $a->submitted_at->format('j M Y') }}</td>
                                    <td class="py-2 pl-2"><x-badge :color="$statusColor[$a->status]" class="!py-0.5 !text-xs">{{ $a->status }}</x-badge></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <ul class="md:hidden space-y-2" data-applications-cards>
                    @foreach ($applications as $a)
                        @php $main = $a->contacts->firstWhere('is_main', true); @endphp
                        <li class="rounded-xl border border-neutral-200 p-3" data-application="{{ $a->reference }}">
                            <div class="flex justify-between gap-2">
                                <a href="{{ route('admissions.applications.show', $a) }}" class="font-semibold text-brand">{{ $a->reference }}</a>
                                <x-badge :color="$statusColor[$a->status]" class="!py-0.5 !text-xs">{{ $a->status }}</x-badge>
                            </div>
                            <p class="mt-1 font-semibold">{{ $a->student_name }}</p>
                            <p class="text-xs text-neutral-500">{{ $a->student_name_my }} · {{ $a->gradeLevel->name }} · born {{ $a->date_of_birth->format('j M Y') }}</p>
                            <p class="text-xs text-neutral-600 mt-1">{{ $main?->name }} {{ $main?->phone }}</p>
                            @if ($duplicates->contains($a->id))<p class="text-xs font-semibold text-warning mt-1" data-duplicate>Possible duplicate: same name and date of birth</p>@endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-card>
    @endif
</x-app-layout>
