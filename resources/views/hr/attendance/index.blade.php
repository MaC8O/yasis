<x-app-layout title="Staff Attendance" subtitle="Daily staff attendance — separate from student attendance. On leave is filled in from approved leave." badge="HR Office" role="hr_office">
    <x-card>
        <form method="GET" class="flex gap-4 items-end">
            <div>
                <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-sm font-semibold mb-1">Date</label>
                <input id="{{ $__fid }}" type="date" name="date" value="{{ $date->toDateString() }}" onchange="this.form.submit()" class="rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
            </div>
        </form>
    </x-card>

    <form method="POST" action="{{ route('hr_office.attendance.store') }}" id="attendance-form">
        @csrf
        <input type="hidden" name="attendance_date" value="{{ $date->toDateString() }}">

        <x-card title="Daily staff attendance" subtitle="{{ $markedCount }}/{{ $staff->count() }} marked.">
            <div class="flex flex-wrap justify-end gap-3 mb-4">
                <button type="button" onclick="document.querySelectorAll('input[data-present]').forEach(r => r.checked = true)"
                    class="bg-neutral-100 text-neutral-800 font-semibold rounded-lg px-4 py-2 text-sm">Mark all present</button>
                <button type="submit" class="bg-brand text-white font-semibold rounded-lg px-4 py-2 text-sm hover:bg-brand-dark transition-colors">Submit attendance</button>
            </div>

            {{-- QA finding 9: on a phone the table scrolls inside its card, not the whole page. --}}
            <div class="relative overflow-x-auto" data-staff-attendance-table>
            <table class="w-full text-sm min-w-[30rem]">
                <thead>
                    <tr class="text-left text-neutral-500 border-b border-neutral-200">
                        <th class="py-2 font-semibold">Staff</th>
                        <th class="py-2 font-semibold">Status</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($staff as $member)
                        @php
                            $leave = $approvedLeave[$member->id] ?? null;
                            $current = $existing[$member->id]->status ?? ($leave ? 'On-Leave' : null);
                        @endphp
                        <tr class="border-b border-neutral-100 last:border-0">
                            <td class="py-2.5">
                                <a href="{{ route('hr_office.attendance.staff', $member) }}" class="font-semibold text-ink hover:text-brand hover:underline" data-staff-attendance-link>{{ $member->user->name }}</a>
                                <div class="text-xs text-neutral-400">
                                    {{ $member->job_title }} · {{ $member->department?->name }}
                                    @if ($leave) · On leave (approved) @endif
                                </div>
                                <input type="hidden" name="statuses[{{ $loop->index }}][staff_id]" value="{{ $member->id }}">
                            </td>
                            <td class="py-2.5">
                                <div class="flex gap-2 whitespace-nowrap">
                                    @foreach (['Present', 'Absent', 'Tardy', 'On-Leave'] as $status)
                                        <label class="cursor-pointer">
                                            <input type="radio" name="statuses[{{ $loop->parent->index }}][status]" value="{{ $status }}"
                                                class="peer sr-only" @checked($current === $status) @if($status === 'Present') data-present @endif
                                                aria-label="Attendance for {{ $member->user->name }}: {{ \App\Support\AttendanceStatus::label($status) }}">
                                            <span class="inline-block px-3 py-1.5 rounded-lg text-xs font-semibold border border-neutral-200 text-neutral-600 peer-checked:bg-brand peer-checked:text-white peer-checked:border-brand">
                                                {{ \App\Support\AttendanceStatus::label($status) }}
                                            </span>
                                        </label>
                                    @endforeach
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            </div>
        </x-card>
    </form>
</x-app-layout>
