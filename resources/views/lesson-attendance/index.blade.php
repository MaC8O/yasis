<x-app-layout title="Lesson Attendance" :subtitle="$portal === 'registrar'
        ? 'Attendance in each lesson of the timetable. The Registrar can record or correct any lesson up to today, also in a locked term.'
        : 'Attendance in each lesson you teach, separate from the daily register. Open a lesson from your timetable or the Today card, or choose a class and a day here.'"
    :badge="$portal === 'registrar' ? 'Registrar' : 'Teacher'" :role="$portal">

    @if ($portal === 'teacher')
        @include('lesson-attendance.partials.tabs', ['active' => 'take'])
        {{-- Lesson attendance PR 2: the teacher's own lessons this term with no attendance yet. --}}
        <x-card :title="'Lessons still to take ('.count($toTake).')'" subtitle="Your timetabled lessons this term, up to now, with no attendance recorded. Oldest first." data-still-to-take>
            @if ($toTake === [])
                <p class="text-sm text-neutral-500">None: every lesson of yours so far has its attendance.</p>
            @else
                <ul class="divide-y divide-neutral-100 text-sm max-h-80 overflow-y-auto">
                    @foreach ($toTake as $m)
                        <li class="py-2 flex flex-wrap items-center gap-x-3 gap-y-0.5" data-to-take>
                            <span class="w-24 shrink-0 text-neutral-500">{{ \Illuminate\Support\Carbon::parse($m['date'])->format('D j M') }}</span>
                            <span class="flex-1 min-w-[8rem]">{{ $m['section']->name }} · {{ $m['lesson']['subject'] }}<span class="block text-xs text-neutral-500">Period {{ implode(' and ', $m['lesson']['periods']) }}, {{ $m['lesson']['start'] }}</span></span>
                            @if ($m['open'])
                                <a href="{{ route('teacher.lesson-attendance.index', ['section' => $m['section']->id, 'date' => $m['date'], 'period' => $m['lesson']['periods'][0], 'subject' => $m['lesson']['subject_id']]) }}" class="tap text-xs font-semibold text-brand hover:underline" data-to-take-open>Open</a>
                            @else
                                <span class="text-xs text-neutral-500" data-ask-registrar>Ask the Registrar</span>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-card>
    @endif

    <x-card>
        @if ($sections->isEmpty())
            <p class="text-sm text-neutral-500">No classes this school year.</p>
        @else
            <form method="GET" class="grid grid-cols-1 sm:grid-cols-3 gap-4 items-end">
                <div>
                    <label for="la-section" class="block text-sm font-semibold mb-1">Class</label>
                    <select id="la-section" name="section" onchange="this.form.submit()" class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
                        @foreach ($sections as $s)
                            <option value="{{ $s->id }}" @selected($s->id === $section?->id)>{{ $s->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="la-date" class="block text-sm font-semibold mb-1">Day</label>
                    <input id="la-date" type="date" name="date" value="{{ $date->toDateString() }}" max="{{ today()->toDateString() }}" onchange="this.form.submit()" class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
                </div>
                <noscript><button type="submit" class="rounded-lg border border-neutral-200 px-4 py-2.5 text-sm font-semibold">Show</button></noscript>
            </form>
        @endif
    </x-card>

    @if ($section)
        <x-card :title="'Lessons: '.$section->name.', '.$date->format('l j M Y')" subtitle="From the timetable in force that day. A double period is one lesson.">
            @if ($lessons === [])
                <p class="text-sm text-neutral-500" data-no-lessons>No lessons on the timetable that day (no timetable published, a day the school doesn't meet, or a holiday).</p>
            @else
                <ul class="divide-y divide-neutral-100" data-lessons>
                    @foreach ($lessons as $l)
                        @php
                            $n = $taken[$l['periods'][0].'-'.$l['subject_id']] ?? 0;
                            $open = $lesson && $lesson['key'] === $l['key'];
                        @endphp
                        <li class="py-2.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm {{ $open ? 'font-semibold' : '' }}" data-lesson="{{ $l['key'] }}">
                            <span class="w-28 shrink-0 text-neutral-500">Period {{ implode(' and ', $l['periods']) }}<span class="block text-xs">{{ $l['start'] }}-{{ $l['end'] }}</span></span>
                            <span class="flex-1 min-w-[8rem]">{{ $l['subject'] }}<span class="block text-xs font-normal text-neutral-500">{{ $l['teacher'] ?? 'No teacher assigned' }}</span></span>
                            @if ($n > 0)
                                <x-badge color="green">Taken</x-badge>
                            @elseif ($date->isFuture())
                                <span class="text-xs text-neutral-400">Still to come</span>
                            @else
                                <x-badge color="yellow">Not taken</x-badge>
                            @endif
                            <a href="{{ route($portal.'.lesson-attendance.index', ['section' => $section->id, 'date' => $date->toDateString(), 'period' => $l['periods'][0], 'subject' => $l['subject_id']]) }}"
                               class="tap text-xs font-semibold text-brand hover:underline" data-open-lesson>{{ $open ? 'Shown below' : 'Open' }}</a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-card>
    @endif

    @if ($lesson && $sheet)
        @php $check = $sheet['check']; @endphp
        <form method="POST" action="{{ route($portal.'.lesson-attendance.store') }}">
            @csrf
            <input type="hidden" name="section_id" value="{{ $section->id }}">
            <input type="hidden" name="date" value="{{ $date->toDateString() }}">
            <input type="hidden" name="period" value="{{ $lesson['periods'][0] }}">
            <input type="hidden" name="subject_id" value="{{ $lesson['subject_id'] }}">
            <x-card :title="$lesson['subject'].' · Period '.implode(' and ', $lesson['periods'])" :subtitle="$section->name.', '.$date->format('j M Y').' · '.($lesson['teacher'] ?? 'No teacher assigned').(count($lesson['periods']) > 1 ? ' · a double period: saved for both periods' : '')">
                @if (! $check['allowed'])
                    <p class="mb-3 rounded-lg bg-tint-yellow text-tint-yellow-ink px-3 py-2 text-sm font-semibold" data-lesson-refused>{{ $check['reason'] }}</p>
                @elseif ($check['warning'])
                    <p class="mb-3 rounded-lg bg-tint-yellow text-tint-yellow-ink px-3 py-2 text-sm font-semibold" data-lesson-warning>{{ $check['warning'] }}</p>
                @endif
                <p class="text-xs text-neutral-500 mb-3">Filled in from the daily register: a student absent for the day is marked Absent, an excused day or a guardian's notice Excused. Saving here doesn't change the daily register.</p>
                <div class="flex flex-wrap items-center justify-between gap-3 mb-3">
                    <p class="text-xs text-neutral-500">{{ $sheet['roster']->count() }} {{ Str::plural('student', $sheet['roster']->count()) }}</p>
                    @if ($check['allowed'])
                        <button type="button" data-all-present
                            onclick="document.querySelectorAll('[data-lesson-row]').forEach(row => { if (! row.querySelector('input[value=Excused]:checked') && ! row.querySelector('input[value=Absent]:checked[data-from=daily]')) row.querySelector('input[value=Present]').checked = true; })"
                            class="bg-neutral-100 text-neutral-800 font-semibold rounded-lg px-4 py-2 text-sm min-h-[44px] hover:bg-neutral-200">All present</button>
                    @endif
                </div>
                @php
                    // After a refused save: what was typed, for the same lesson.
                    $typed = (int) old('section_id') === $section->id && old('date') === $date->toDateString() && (int) old('period') === $lesson['periods'][0]
                        && (int) old('subject_id') === $lesson['subject_id'] ? old('statuses', []) : [];
                @endphp
                <table class="w-full text-sm">
                    <thead class="hidden sm:table-header-group">
                        <tr class="text-left text-neutral-500 border-b border-neutral-200">
                            <th class="py-2 pr-3 font-semibold">Name</th>
                            <th class="py-2 pr-3 font-semibold">Attendance</th>
                            <th class="py-2 font-semibold">Remark</th>
                        </tr>
                    </thead>
                    <tbody class="block sm:table-row-group">
                        @foreach ($sheet['roster'] as $student)
                            @php
                                $row = $sheet['rows'][$student->id];
                                if ($check['allowed'] && isset($typed[$student->id]['status'])) {
                                    $row = ['status' => $typed[$student->id]['status'], 'remark' => $typed[$student->id]['remark'] ?? null] + $row;
                                }
                            @endphp
                            <tr class="block sm:table-row border-b border-neutral-100 last:border-0 py-3 sm:py-0" data-lesson-row="{{ $student->id }}" data-from="{{ $row['from'] }}">
                                <td class="block sm:table-cell sm:py-2.5 pr-3 font-semibold">
                                    {{ $student->name }}
                                    @if ($student->no_track)<span class="ml-1 text-xs font-normal text-neutral-500" data-no-track>· no track yet</span>@endif
                                    @if ($row['from'] === 'daily')<span class="block text-xs font-normal text-neutral-500">{{ \App\Support\AttendanceStatus::label($sheet['rows'][$student->id]['status']) }} in the daily register</span>
                                    @elseif ($row['from'] === 'notice')<span class="block text-xs font-normal text-neutral-500">Guardian's absence notice</span>@endif
                                </td>
                                <td class="block sm:table-cell mt-2 sm:mt-0 sm:py-2.5 pr-3">
                                    <div class="grid grid-cols-4 sm:flex gap-1.5" role="radiogroup" aria-label="Attendance for {{ $student->name }}">
                                        @foreach (\App\Services\LessonAttendanceService::STATUSES as $status)
                                            <label class="cursor-pointer">
                                                <input type="radio" name="statuses[{{ $student->id }}][status]" value="{{ $status }}" @checked($row['status'] === $status) @disabled(! $check['allowed'])
                                                    data-from="{{ $row['from'] }}" class="peer sr-only" aria-label="Attendance for {{ $student->name }}: {{ \App\Support\AttendanceStatus::label($status) }}">
                                                <span class="flex items-center justify-center min-h-[44px] px-2 sm:px-3 rounded-lg text-xs font-semibold border border-neutral-200 text-neutral-600 peer-checked:bg-brand peer-checked:text-white peer-checked:border-brand peer-disabled:opacity-60 peer-focus-visible:ring-2 peer-focus-visible:ring-brand peer-focus-visible:ring-offset-1">{{ \App\Support\AttendanceStatus::label($status) }}</span>
                                            </label>
                                        @endforeach
                                    </div>
                                </td>
                                <td class="block sm:table-cell mt-2 sm:mt-0 sm:py-2.5">
                                    <input type="text" name="statuses[{{ $student->id }}][remark]" value="{{ $row['remark'] }}" maxlength="150" placeholder="Remark (optional)" aria-label="Remark for {{ $student->name }}" @disabled(! $check['allowed'])
                                        class="w-full sm:min-w-[10rem] rounded-lg border border-neutral-200 bg-neutral-50 px-2 py-2 text-sm sm:text-xs">
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                @if ($check['allowed'])
                    <button type="submit" class="mt-4 bg-brand text-white font-semibold rounded-lg px-6 py-3 text-sm min-h-[44px] hover:bg-brand-dark">Save lesson attendance</button>
                    <p class="text-xs text-neutral-400 mt-2">Every save is recorded with your name.</p>
                @endif
            </x-card>
        </form>
    @endif
</x-app-layout>
