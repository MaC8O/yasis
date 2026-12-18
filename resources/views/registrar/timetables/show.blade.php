@php
    $dayNames = \App\Models\BellSlot::DAY_NAMES;
    $teacherOf = collect($periods)->mapWithKeys(fn ($p) => [$p['entry']->id => $p['teacher']]);
    $label = fn ($e) => ($e->subject?->name ?? 'Subject').($e->track ? ' ('.$e->track.')' : '');
    $shareable = \App\Models\TimetableRule::allows('track_subjects_share_period');
    $only = $offerings->filter(fn ($o) => $o->timetable_only)->pluck('subject_id')->all();
    $teacherText = fn ($e) => in_array($e->subject_id, $only, true) ? 'No teacher needed' : (($isDraft ? $teachers[$e->subject_id] ?? null : $teacherOf[$e->id] ?? null) ?? 'No teacher assigned');
    $roomBox = fn (?string $track) => $rooms && (! $homeRooms || $track);
    $joinsNext = fn ($e) => $entries->contains(fn ($o) => $o->day === $e->day && $o->period_number === $e->period_number + 1 && $o->subject_id === $e->subject_id && $o->joins_previous);
@endphp
<x-app-layout :title="'Timetable: '.$section->name" :subtitle="$section->academicYear?->year_label.' · Days across, the bell schedule\'s rows down. Teachers come from the class\'s teacher assignments on the day shown.'" badge="Registrar" role="registrar">

    <div class="mb-4 flex flex-wrap items-center gap-2 text-sm">
        <a href="{{ route('registrar.timetables.index', ['year' => $section->academic_year_id]) }}" class="font-semibold text-info hover:underline">← All classes</a>
        <span class="text-neutral-300">|</span>
        @if ($draft)
            <a href="{{ route('registrar.timetables.show', $section) }}" class="rounded-full px-3 py-1 {{ $isDraft ? 'bg-brand text-white' : 'border border-neutral-200' }}">Draft</a>
        @endif
        @if ($live)
            <a href="{{ route('registrar.timetables.show', [$section, 'version' => $live->id]) }}" class="rounded-full px-3 py-1 {{ ! $on && $shown?->id === $live->id ? 'bg-brand text-white' : 'border border-neutral-200' }}">Live</a>
        @endif
        @if ($live)
            <a href="{{ route('registrar.timetables.pdf', [$section, 'week' => ($on ?? today())->toDateString()]) }}" target="_blank" rel="noopener" class="rounded-full px-3 py-1 border border-neutral-200 font-semibold hover:bg-neutral-50" data-timetable-pdf>Download PDF{{ $on ? ' (week of '.\App\Services\TimetableWeek::weekOf($on)->format('j M').')' : '' }}</a>
        @endif
        <form method="GET" class="flex items-center gap-2 ml-auto">
            <label for="tt-on" class="font-semibold">Timetable on</label>
            <input id="tt-on" type="date" name="on" value="{{ $on?->toDateString() }}" class="rounded-lg border border-neutral-200 px-3 py-2 text-sm">
            <button type="submit" class="rounded-lg border border-neutral-200 px-3 py-2 font-semibold">Show</button>
        </form>
    </div>

    <x-card>
        <div class="flex flex-wrap items-start justify-between gap-3 mb-3">
            <div>
                <h2 class="text-lg font-bold" data-timetable-shown>
                    @if ($on)
                        {{ $shown ? 'In force on '.$on->format('j M Y').' · '.$shown->describe() : 'No timetable was in force on '.$on->format('j M Y').'.' }}
                    @elseif ($shown)
                        {{ $shown->describe() }}
                    @else
                        No timetable yet
                    @endif
                </h2>
                @if ($section->home_room)
                    <p class="text-sm" data-home-room>Home room: <span class="font-semibold">{{ $section->home_room }}</span></p>
                @endif
                @if ($shown)
                    <p class="text-xs text-neutral-500">
                        Bell times and teachers as on {{ $date->format('j M Y') }}{{ $isDraft ? ' (the earliest day the draft could take effect)' : '' }}.
                        @if ($shown->note) Note: {{ $shown->note }} @endif
                    </p>
                @endif
            </div>
            @if ($moving)
                <p class="text-sm rounded-lg bg-tint-blue text-tint-blue-ink px-3 py-2">Moving {{ $label($moving) }} from {{ $moving->cell() }}: choose "Move here" in another cell. A filled cell swaps. <a href="{{ route('registrar.timetables.show', $section) }}" class="font-semibold underline">Cancel</a></p>
            @endif
        </div>

        @if (! $shown && ! $draft)
            <p class="text-sm text-neutral-500">{{ $section->name }} has no timetable yet.</p>
        @elseif (! $schedule)
            <p class="text-sm text-neutral-500">{{ $section->academicYear?->year_label }} has no bell schedule on {{ $date->format('j M Y') }}. Set one up on <a href="{{ route('registrar.timetable-settings.index', ['year' => $section->academic_year_id]) }}" class="text-info underline">Timetable Settings</a>.</p>
        @elseif ($shown)
            <div class="overflow-x-auto">
                <table class="w-full text-sm border-collapse" data-timetable-grid>
                    <thead>
                        <tr>
                            <th class="p-2 text-left text-neutral-500 font-semibold w-28">Time</th>
                            @foreach ($days as $d)
                                <th class="p-2 text-left text-neutral-500 font-semibold">{{ $dayNames[$d] }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($schedule->slots as $row)
                            @php $rowDays = $row->days ? array_map('intval', $row->days) : null; @endphp
                            <tr class="border-t border-neutral-200 align-top">
                                <th class="p-2 text-left font-semibold">
                                    {{ $row->name() }}
                                    <span class="block text-xs font-normal text-neutral-500">{{ $row->start() }}-{{ $row->end() }}</span>
                                </th>
                                @foreach ($days as $d)
                                    @if ($rowDays && ! in_array($d, $rowDays, true))
                                        <td class="p-2 text-neutral-300">—</td>
                                    @elseif ($row->kind !== 'period')
                                        <td class="p-2 bg-neutral-100 text-neutral-500 text-xs">{{ $row->name() }}</td>
                                    @else
                                        @php
                                            $cell = $entries->filter(fn ($e) => $e->day === $d && $e->period_number === $row->period_number)->values();
                                            $open = $canEdit && ! $moving && ($cell->isEmpty() || ($shareable && $cell->every(fn ($e) => $e->track)));
                                        @endphp
                                        <td class="p-1.5 min-w-36" data-cell="{{ $d }}-{{ $row->period_number }}">
                                            @foreach ($cell as $e)
                                                <div class="rounded-lg px-2 py-1.5 mb-1 {{ $e->joins_previous ? 'border-t-4 border-brand' : '' }}" style="{{ $e->subject?->colourStyle() }}" data-entry="{{ $e->id }}">
                                                    <p class="font-semibold">{{ $label($e) }}</p>
                                                    <p class="text-xs text-neutral-600">{{ $teacherText($e) }}@if ($e->room) · {{ $e->room }}@elseif ($section->home_room) · {{ $section->home_room }}@endif</p>
                                                    @if ($e->joins_previous)<p class="text-xs text-brand">Double, second half</p>@elseif ($joinsNext($e))<p class="text-xs text-brand">Double, first half</p>@endif
                                                    @if ($canEdit && ! $moving)
                                                        <details class="mt-1 text-xs">
                                                            <summary class="cursor-pointer text-info font-semibold">Change</summary>
                                                            <div class="mt-1 space-y-1">
                                                                <a href="{{ route('registrar.timetables.show', [$section, 'move' => $e->id]) }}" class="block text-info hover:underline">Move or swap</a>
                                                                @if ($e->joins_previous || $joinsNext($e))
                                                                    <form method="POST" action="{{ route('registrar.timetables.entries.split', $e) }}">@csrf<button type="submit" class="text-info hover:underline">Split double</button></form>
                                                                @else
                                                                    <form method="POST" action="{{ route('registrar.timetables.entries.double', $e) }}">@csrf<button type="submit" class="text-info hover:underline">Make double</button></form>
                                                                @endif
                                                                @if ($roomBox($e->track))
                                                                    <form method="POST" action="{{ route('registrar.timetables.entries.room', $e) }}" class="flex gap-1">@csrf @method('PUT')
                                                                        <input name="room" value="{{ $e->room }}" maxlength="40" placeholder="Room" aria-label="Room" class="w-20 rounded border border-neutral-200 px-1 py-0.5">
                                                                        <button type="submit" class="text-info hover:underline">Save</button>
                                                                    </form>
                                                                @endif
                                                                <form method="POST" action="{{ route('registrar.timetables.entries.destroy', $e) }}">@csrf @method('DELETE')<button type="submit" class="text-danger hover:underline">Remove</button></form>
                                                            </div>
                                                        </details>
                                                    @endif
                                                </div>
                                            @endforeach
                                            @if ($moving && ! ($moving->day === $d && $moving->period_number === $row->period_number))
                                                <form method="POST" action="{{ route('registrar.timetables.entries.move', $moving) }}">@csrf @method('PUT')
                                                    <input type="hidden" name="day" value="{{ $d }}"><input type="hidden" name="period" value="{{ $row->period_number }}">
                                                    <button type="submit" class="w-full rounded-lg border border-dashed border-info text-info text-xs font-semibold py-1.5">{{ $cell->isEmpty() ? 'Move here' : 'Move here (swap)' }}</button>
                                                </form>
                                            @endif
                                            @if ($open)
                                                <details class="text-xs">
                                                    <summary class="cursor-pointer text-neutral-500 hover:text-info">{{ $cell->isEmpty() ? '+ Place' : '+ Other track' }}</summary>
                                                    <form method="POST" action="{{ route('registrar.timetables.entries.store', $section) }}" class="mt-1 space-y-1">@csrf
                                                        <input type="hidden" name="day" value="{{ $d }}"><input type="hidden" name="period" value="{{ $row->period_number }}">
                                                        <select name="subject_id" aria-label="Subject" class="w-full rounded border border-neutral-200 px-1 py-1" required>
                                                            <option value="">Subject…</option>
                                                            @foreach ($offerings as $o)
                                                                @if ($cell->isEmpty() || ($o->track && ! $cell->contains('track', $o->track)))
                                                                    <option value="{{ $o->subject_id }}">{{ $o->subject?->name }}{{ $o->track ? ' ('.$o->track.')' : '' }} · {{ $o->timetable_only ? 'no teacher needed' : ($teachers[$o->subject_id] ?? 'no teacher') }} · {{ $placed[$o->subject_id] ?? 0 }}{{ $o->timetable_only ? ' placed' : ' of '.($planned[$o->subject_id] ?? '?') }}</option>
                                                                @endif
                                                            @endforeach
                                                        </select>
                                                        @if ($rooms)<input name="room" maxlength="40" placeholder="{{ $homeRooms ? 'Room (track subjects only)' : 'Room (optional)' }}" aria-label="Room" class="w-full rounded border border-neutral-200 px-1 py-1">@endif
                                                        <button type="submit" class="rounded bg-brand text-white font-semibold px-2 py-1">Place</button>
                                                    </form>
                                                </details>
                                            @endif
                                        </td>
                                    @endif
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @php
                $offGrid = $entries->filter(fn ($e) => ! in_array($e->day, $days, true) || ! \App\Services\TimetableClock::slot($schedule, $e->day, $e->period_number));
            @endphp
            @if ($offGrid->isNotEmpty())
                <p class="mt-3 text-sm text-warning">Not shown: {{ $offGrid->map(fn ($e) => $e->cell().' '.$label($e))->implode(', ') }}. The bell schedule or school week no longer has that day or period.</p>
            @endif
        @endif
    </x-card>

    @if ($isDraft && $check)
        <x-card title="Before publishing" class="mt-4">
            @if ($check['problems'])
                <p class="text-sm font-semibold text-danger">{{ count($check['problems']) }} {{ Str::plural('problem', count($check['problems'])) }} to fix, checked from {{ $earliest->format('j M Y') }}:</p>
                <ul class="mt-1 list-disc list-inside text-sm space-y-0.5" data-timetable-problems>
                    @foreach ($check['problems'] as $p)<li>{{ $p }}</li>@endforeach
                </ul>
            @else
                <p class="text-sm text-success font-semibold">No problems found from {{ $earliest->format('j M Y') }}.</p>
            @endif
            @if ($check['notes'])
                <ul class="mt-2 text-xs text-neutral-500 space-y-0.5">@foreach ($check['notes'] as $n)<li>{{ $n }}</li>@endforeach</ul>
            @endif
            @if ($canEdit)
                <div class="mt-4 flex flex-wrap items-end gap-4">
                    <form method="POST" action="{{ route('registrar.timetables.publish', $section) }}" class="flex flex-wrap items-end gap-3">@csrf
                        <div>
                            <label for="tt-from" class="block text-sm font-semibold mb-1">Takes effect from</label>
                            <input id="tt-from" type="date" name="effective_from" value="{{ old('effective_from', $earliest->toDateString()) }}" required class="rounded-lg border border-neutral-200 px-3 py-2.5 text-sm">
                        </div>
                        <div>
                            <label for="tt-note" class="block text-sm font-semibold mb-1">Note (optional)</label>
                            <input id="tt-note" name="note" maxlength="255" value="{{ old('note') }}" class="rounded-lg border border-neutral-200 px-3 py-2.5 text-sm">
                        </div>
                        <button type="submit" class="bg-brand text-white font-semibold rounded-lg px-5 py-2.5 text-sm min-h-[44px] hover:bg-brand-dark">Publish</button>
                    </form>
                    <form method="POST" action="{{ route('registrar.timetables.discard', $section) }}">@csrf @method('DELETE')
                        <button type="submit" class="rounded-lg border border-danger-line text-danger font-semibold px-4 py-2.5 text-sm min-h-[44px]">Discard draft</button>
                    </form>
                </div>
                <p class="mt-2 text-xs text-neutral-500">The timetable in force before that day ends the day before; families, students and teachers never see a draft.</p>
            @endif
        </x-card>
    @endif

    @if ($editable && ! $draft)
        <x-card title="Change the timetable" subtitle="Changes are made in a draft and take effect from the day you publish it." class="mt-4">
            <div class="flex flex-wrap items-end gap-6">
                <form method="POST" action="{{ route('registrar.timetables.draft', $section) }}">@csrf
                    <button type="submit" class="bg-brand text-white font-semibold rounded-lg px-5 py-2.5 text-sm min-h-[44px] hover:bg-brand-dark">{{ $live ? 'Start a draft from the live timetable' : 'Start an empty draft' }}</button>
                </form>
                @if ($sources->isNotEmpty())
                    <form method="POST" action="{{ route('registrar.timetables.copy', $section) }}" class="flex flex-wrap items-end gap-2">@csrf
                        <div>
                            <label for="tt-source" class="block text-sm font-semibold mb-1">Or copy from</label>
                            <select id="tt-source" name="source_version_id" class="rounded-lg border border-neutral-200 bg-white px-3 py-2.5 text-sm">
                                @foreach ($sources as $src)
                                    <option value="{{ $src['version']->id }}" @selected($loop->first && $src['match'])>{{ $src['section']->name }}{{ $src['last_year'] ? ', '.$src['section']->academicYear?->year_label : ' (this year)' }}</option>
                                @endforeach
                            </select>
                        </div>
                        <button type="submit" class="rounded-lg border border-neutral-200 px-4 py-2.5 text-sm font-semibold min-h-[44px]">Copy as a draft</button>
                    </form>
                @endif
            </div>
        </x-card>
    @endif

    <x-card title="Subjects" :subtitle="'Placed against the periods a week planned on Timetable Settings. Teachers as on '.$date->format('j M Y').'.'" class="mt-4">
        <table class="rt w-full text-sm">
            <thead><tr class="text-left text-neutral-500 border-b border-neutral-200"><th class="py-2 font-semibold">Subject</th><th class="py-2 font-semibold">Teacher</th><th class="py-2 font-semibold">Placed</th><th class="py-2 font-semibold">Planned a week</th></tr></thead>
            <tbody>
                @foreach ($offerings as $o)
                    <tr class="border-b border-neutral-100">
                        <td class="py-2">{{ $o->subject?->name }}{{ $o->track ? ' ('.$o->track.')' : '' }}</td>
                        <td class="py-2">{{ $o->timetable_only ? 'No teacher needed' : ($teachers[$o->subject_id] ?? 'No teacher assigned') }}</td>
                        <td class="py-2">{{ $placed[$o->subject_id] ?? 0 }}</td>
                        <td class="py-2">
                            @if ($o->timetable_only)
                                <span class="text-neutral-400">Not counted</span>
                            @elseif ($planned[$o->subject_id] === null)
                                <span class="text-xs rounded-full bg-tint-yellow text-tint-yellow-ink px-2 py-0.5 font-semibold">Not planned yet (L25)</span>
                            @else
                                {{ $planned[$o->subject_id] }}{{ $o->periods_per_week === null ? ' (the grade\'s number)' : '' }}
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </x-card>

    @if ($history->isNotEmpty())
        <x-card title="History" class="mt-4">
            <ul class="text-sm space-y-1">
                @foreach ($history as $v)
                    <li>
                        <a href="{{ route('registrar.timetables.show', [$section, 'version' => $v->id]) }}" class="text-info hover:underline">{{ $v->describe() }}</a>
                        <span class="text-neutral-500">· published {{ $v->published_at?->format('j M Y') }}{{ $v->publisher ? ' by '.$v->publisher->name : '' }}{{ $v->note ? ' · '.$v->note : '' }}</span>
                    </li>
                @endforeach
            </ul>
        </x-card>
    @endif
</x-app-layout>
