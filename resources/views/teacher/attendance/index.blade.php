<x-app-layout title="Class Attendance" subtitle="Collect and edit attendance for classes assigned to the teacher." badge="Teacher · Assigned classes only" role="teacher">
    {{-- QA suggestion: a notice acknowledged after the day's attendance was saved. --}}
    @if ($offer = session('excuse_offer'))
        <div class="rounded-xl border border-warning-line bg-warning-soft px-4 py-3 text-sm text-warning" role="alert" data-excuse-offer>
            <p class="font-semibold">Attendance for {{ count($offer['days']) === 1 ? 'this day' : 'these days' }} is already saved for {{ $offer['student'] }}: change it to Excused?</p>
            <p class="text-xs mt-1">{{ implode(', ', $offer['days']) }}</p>
            <form method="POST" action="{{ route('teacher.attendance.excuse', $offer['notice']) }}" class="mt-2">
                @csrf
                <button type="submit" class="bg-brand text-white font-semibold rounded-lg px-4 py-2 text-sm min-h-[44px]" data-excuse>Change to Excused</button>
            </form>
        </div>
    @endif
    @if ($pendingAcknowledgement->isNotEmpty())
        <x-card title="Absence notices" subtitle="Notifications from guardians for your homeroom. Acknowledge below — Excused is applied when you take attendance, and a day already saved can be changed to Excused when you acknowledge.">
            <div class="space-y-3">
                @foreach ($pendingAcknowledgement as $notice)
                    <div class="flex items-center justify-between bg-neutral-50 border border-neutral-200 rounded-xl px-4 py-3">
                        <div>
                            <p class="font-semibold text-sm">{{ $notice->student->name }}</p>
                            <p class="text-xs text-neutral-500">{{ $notice->from_date->format('M j') }} – {{ $notice->to_date->format('M j') }} · {{ $notice->reason ?? 'No reason given' }}</p>
                        </div>
                        <form method="POST" action="{{ route('teacher.attendance.acknowledge', $notice) }}">
                            @csrf
                            <button type="submit" class="bg-brand text-white font-semibold rounded-lg px-4 py-2 text-sm hover:bg-brand-dark transition-colors">Acknowledge</button>
                        </form>
                    </div>
                @endforeach
            </div>
        </x-card>
    @endif

    <x-card>
        <form method="GET" class="grid grid-cols-1 sm:grid-cols-3 gap-4 items-end">
            <div>
                <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-sm font-semibold mb-1">Class</label>
                <select id="{{ $__fid }}" name="section" onchange="this.form.submit()" class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
                    @foreach ($sections as $s)
                        <option value="{{ $s->id }}" @selected($s->id === $section->id)>{{ $s->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-sm font-semibold mb-1">Date</label>
                <input id="{{ $__fid }}" type="date" name="date" value="{{ $date->toDateString() }}" onchange="this.form.submit()" class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
            </div>
        </form>
    </x-card>

    <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
        <x-stat-tile label="Present" color="green">{{ $counts['Present'] }}</x-stat-tile>
        <x-stat-tile label="Absent" color="pink">{{ $counts['Absent'] }}</x-stat-tile>
        <x-stat-tile label="Late" color="yellow">{{ $counts['Tardy'] }}</x-stat-tile>
        <x-stat-tile label="Excused" color="blue">{{ $counts['Excused'] }}</x-stat-tile>
    </div>

    <form method="POST" action="{{ route('teacher.attendance.store') }}">
        @csrf
        <input type="hidden" name="section_id" value="{{ $section->id }}">
        <input type="hidden" name="attendance_date" value="{{ $date->toDateString() }}">
        <input type="hidden" name="term_id" value="{{ $term?->id }}">

        @if ($missingAttendance->isNotEmpty())
            <div class="rounded-xl border border-warning-line bg-warning-soft px-5 py-3 text-sm text-warning" data-missing-attendance>
                <p class="font-semibold">Attendance records missing in {{ $term?->name }}</p>
                <p class="mt-0.5">These students have school days with no record for them. Only recorded days count towards the gradebook's Attendance category.</p>
                <ul class="mt-1 list-disc pl-5">
                    @foreach ($missingAttendance as $row)
                        <li>{{ $row['name'] }}: {{ $row['missing'] }} {{ Str::plural('day', $row['missing']) }} with no record</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <x-card title="Attendance sheet: {{ $section->name }}" subtitle="Mark present, absent, late or excused, add remarks, and save.">
            {{-- QA suggestion: on a phone, say when more columns are off to the side. --}}
            <div x-data="{ more: false, check() { const el = this.$refs.scroller; this.more = el.scrollLeft + el.clientWidth < el.scrollWidth - 4; } }"
                 x-init="$nextTick(() => check())" @resize.window="check()">
            <p x-show="more" x-cloak class="mb-2 text-xs font-semibold text-neutral-500" data-scroll-hint>Scroll sideways for more columns (Late, Excused, Remark) →</p>
            <div x-ref="scroller" @scroll="check()" class="overflow-x-auto" data-attendance-scroller>
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-left text-neutral-500 border-b border-neutral-200">
                        <th class="py-2 font-semibold">Student ID</th>
                        <th class="py-2 font-semibold">Name</th>
                        <th class="py-2 font-semibold text-center">Present</th>
                        <th class="py-2 font-semibold text-center">Absent</th>
                        <th class="py-2 font-semibold text-center">Late</th>
                        <th class="py-2 font-semibold text-center">Excused</th>
                        <th class="py-2 font-semibold">Remark</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($roster as $student)
                        @php
                            $currentStatus = $existing->get($student->id)?->status ?? ($activeNotices->has($student->id) ? 'Excused' : 'Present');
                            $currentRemark = $existing->get($student->id)?->remark ?? ($activeNotices->has($student->id) ? 'Excused notice on file' : '');
                        @endphp
                        <tr class="border-b border-neutral-100 last:border-0">
                            <td class="py-2.5">{{ $student->student_id_number }}</td>
                            <td class="py-2.5 font-semibold">{{ $student->name }}</td>
                            <input type="hidden" name="statuses[{{ $loop->index }}][student_id]" value="{{ $student->id }}">
                            @foreach (['Present', 'Absent', 'Tardy', 'Excused'] as $status)
                                <td class="py-2.5 text-center">
                                    <input type="radio" name="statuses[{{ $loop->parent->index }}][status]" value="{{ $status }}" @checked($currentStatus === $status)
                                        aria-label="Attendance for {{ $student->name }}: {{ \App\Support\AttendanceStatus::label($status) }}">
                                </td>
                            @endforeach
                            <td class="py-2.5">
                                <input type="text" name="statuses[{{ $loop->index }}][remark]" value="{{ $currentRemark }}" placeholder="—" aria-label="Remark for {{ $student->name }}"
                                    class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-2 py-1.5 text-xs">
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            </div>
            </div>

            <button type="submit" class="mt-4 bg-brand text-white font-semibold rounded-lg px-6 py-3 text-sm hover:bg-brand-dark transition-colors">Save Attendance</button>
            <p class="text-xs text-neutral-400 mt-2">Every save is written to the audit log for non-repudiation.</p>
        </x-card>
    </form>
</x-app-layout>
