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
                            <p class="text-xs text-neutral-500">{{ $notice->from_date->format('j M') }} – {{ $notice->to_date->format('j M') }} · {{ $notice->reason ?? 'No reason given' }}</p>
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

    @if ($lessons !== [])
        {{-- Lesson attendance PR 1: the class's lessons that day, each taken or not. --}}
        <x-card :title="'Lessons on '.$date->format('j M')" subtitle="Attendance taken in each lesson, separate from this daily register." data-day-lessons>
            <ul class="divide-y divide-neutral-100 text-sm">
                @foreach ($lessons as $l)
                    <li class="py-2 flex flex-wrap items-center gap-x-3 gap-y-1">
                        <span class="w-24 shrink-0 text-neutral-500">Period {{ implode(' and ', $l['periods']) }}</span>
                        <span class="flex-1 min-w-[8rem]">{{ $l['subject'] }} <span class="text-xs text-neutral-500">· {{ $l['teacher'] ?? 'No teacher assigned' }}</span></span>
                        @if (($lessonsTaken[$l['periods'][0].'-'.$l['subject_id']] ?? 0) > 0)<x-badge color="green">Taken</x-badge>@elseif ($date->isFuture())<span class="text-xs text-neutral-400">Still to come</span>@else<x-badge color="yellow">Not taken</x-badge>@endif
                        <a href="{{ route('teacher.lesson-attendance.index', ['section' => $section->id, 'date' => $date->toDateString(), 'period' => $l['periods'][0], 'subject' => $l['subject_id']]) }}" class="tap text-xs font-semibold text-brand hover:underline">Open</a>
                    </li>
                @endforeach
            </ul>
        </x-card>
    @endif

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
            {{-- Usability review TCH-1: "All present" leaves Excused students (a notice or a saved Excused day) as they are. --}}
            <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                <p class="text-xs text-neutral-500">{{ $roster->count() }} {{ Str::plural('student', $roster->count()) }}</p>
                <button type="button" data-all-present
                    onclick="document.querySelectorAll('[data-attendance-row]').forEach(row => { if (! row.querySelector('input[value=Excused]:checked')) row.querySelector('input[value=Present]').checked = true; })"
                    class="bg-neutral-100 text-neutral-800 font-semibold rounded-lg px-4 py-2 text-sm min-h-[44px] hover:bg-neutral-200">All present</button>
            </div>
            {{-- QA suggestion: say when more columns are off to the side (wide screens only now: phones get one card per student). --}}
            <div x-data="{ more: false, check() { const el = this.$refs.scroller; this.more = el.scrollLeft + el.clientWidth < el.scrollWidth - 4; } }"
                 x-init="$nextTick(() => check())" @resize.window="check()">
            <p x-show="more" x-cloak class="mb-2 text-xs font-semibold text-neutral-500" data-scroll-hint>Scroll sideways for the Remark column →</p>
            <div x-ref="scroller" @scroll="check()" class="sm:overflow-x-auto" data-attendance-scroller>
            <table class="w-full text-sm">
                <thead class="hidden sm:table-header-group">
                    <tr class="text-left text-neutral-500 border-b border-neutral-200">
                        <th class="py-2 pr-3 font-semibold">Student ID</th>
                        <th class="py-2 pr-3 font-semibold">Name</th>
                        <th class="py-2 pr-3 font-semibold">Attendance</th>
                        <th class="py-2 font-semibold">Remark</th>
                    </tr>
                </thead>
                @php
                    // After a refused save: what was typed, for the same class and day.
                    $typed = (int) old('section_id') === $section->id && old('attendance_date') === $date->toDateString()
                        ? collect(old('statuses', []))->filter(fn ($row) => is_array($row))->keyBy('student_id') : collect();
                @endphp
                <tbody class="block sm:table-row-group">
                    @foreach ($roster as $student)
                        @php
                            $currentStatus = $existing->get($student->id)?->status ?? ($activeNotices->has($student->id) ? 'Excused' : 'Present');
                            $currentRemark = $existing->get($student->id)?->remark ?? ($activeNotices->has($student->id) ? 'Excused notice on file' : '');
                            if ($row = $typed->get($student->id)) {
                                [$currentStatus, $currentRemark] = [$row['status'] ?? $currentStatus, $row['remark'] ?? ''];
                            }
                        @endphp
                        <tr class="block sm:table-row border-b border-neutral-100 last:border-0 py-3 sm:py-0" data-attendance-row>
                            <td class="hidden sm:table-cell py-2.5 pr-3 whitespace-nowrap">{{ $student->student_id_number }}</td>
                            <td class="block sm:table-cell sm:py-2.5 pr-3 font-semibold">
                                {{ $student->name }}<span class="sm:hidden ml-2 text-xs font-normal text-neutral-500">{{ $student->student_id_number }}</span>
                            </td>
                            <td class="block sm:table-cell mt-2 sm:mt-0 sm:py-2.5 pr-3">
                                <input type="hidden" name="statuses[{{ $loop->index }}][student_id]" value="{{ $student->id }}">
                                <div class="grid grid-cols-4 sm:flex gap-1.5" role="radiogroup" aria-label="Attendance for {{ $student->name }}">
                                    @foreach (['Present', 'Absent', 'Tardy', 'Excused'] as $status)
                                        <label class="cursor-pointer">
                                            <input type="radio" name="statuses[{{ $loop->parent->index }}][status]" value="{{ $status }}" @checked($currentStatus === $status) class="peer sr-only"
                                                aria-label="Attendance for {{ $student->name }}: {{ \App\Support\AttendanceStatus::label($status) }}">
                                            <span class="flex items-center justify-center min-h-[44px] px-2 sm:px-3 rounded-lg text-xs font-semibold border border-neutral-200 text-neutral-600 peer-checked:bg-brand peer-checked:text-white peer-checked:border-brand peer-focus-visible:ring-2 peer-focus-visible:ring-brand peer-focus-visible:ring-offset-1">{{ \App\Support\AttendanceStatus::label($status) }}</span>
                                        </label>
                                    @endforeach
                                </div>
                            </td>
                            <td class="block sm:table-cell mt-2 sm:mt-0 sm:py-2.5">
                                <input type="text" name="statuses[{{ $loop->index }}][remark]" value="{{ $currentRemark }}" placeholder="Remark (optional)" aria-label="Remark for {{ $student->name }}"
                                    class="w-full sm:min-w-[10rem] rounded-lg border border-neutral-200 bg-neutral-50 px-2 py-2 text-sm sm:text-xs">
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            </div>
            </div>

            @if ($registerClosed)
                <p class="mt-4 rounded-lg bg-tint-yellow text-tint-yellow-ink px-3 py-2 text-sm font-semibold" data-register-closed>{{ $registerClosed }}</p>
            @else
                <button type="submit" class="mt-4 bg-brand text-white font-semibold rounded-lg px-6 py-3 text-sm hover:bg-brand-dark transition-colors">Save Attendance</button>
                <p class="text-xs text-neutral-400 mt-2">Every save is recorded with your name.</p>
            @endif
        </x-card>
    </form>
</x-app-layout>
