@php
    $flag = fn (?string $q) => $q
        ? '<span class="ml-1 inline-block rounded-full bg-tint-yellow text-tint-yellow-ink px-2.5 py-0.5 text-xs font-semibold" title="Question '.e($q).' in the rules file">Needs confirmation ('.e($q).')</span>'
        : '';
    $dayNames = \App\Models\BellSlot::DAY_NAMES;
    $canEdit = ! $readOnly && $editable;
@endphp
<x-app-layout title="Timetable Settings" :subtitle="$readOnly
        ? 'The bell times, periods a week and timetable rules. Set by the Registrar; shown here read-only.'
        : 'The bell times, periods a week and timetable rules behind the class timetables. Each default awaiting the school is flagged.'"
    :badge="$readOnly ? ($portal === 'principal' ? 'Principal' : 'VP Academic') : 'Registrar'" :role="$portal">

    @if ($years->isEmpty())
        <x-card><p class="text-sm text-neutral-500">No school year yet.</p></x-card>
    @else
        <form method="GET" class="mb-4 flex flex-wrap items-end gap-3">
            <div>
                <label for="tt-year" class="block text-sm font-semibold mb-1">School year</label>
                <select id="tt-year" name="year" class="rounded-lg border border-neutral-200 bg-white px-3 py-2.5 text-sm" onchange="this.form.submit()">
                    @foreach ($years as $y)
                        <option value="{{ $y->id }}" @selected($y->id === $year->id)>{{ $y->year_label }}{{ $y->is_active ? ' (active)' : '' }}</option>
                    @endforeach
                </select>
            </div>
            <noscript><button type="submit" class="rounded-lg border border-neutral-200 px-4 py-2.5 text-sm font-semibold">Show</button></noscript>
            @if (! $readOnly && ! $editable)
                <p class="text-xs text-neutral-500 pb-3">{{ $year->year_label }} is over, so its settings are shown read-only.</p>
            @endif
        </form>

        <x-card title="School days">
            <p class="text-sm">
                The school meets <span class="font-semibold">{{ implode(', ', array_map(fn ($d) => $dayNames[$d], $schoolDays)) }}</span>.
                {!! $flag($schoolWeek?->pending_question) !!}
            </p>
            <p class="mt-1 text-xs text-neutral-500">Set by the Admin on Report Card Rules, where it also counts school days for attendance.</p>
        </x-card>

        <x-card title="Divisions" subtitle="Named groups of grades. A division can have its own bell times; a grade in no division follows the whole-school times. Which grades are in each waits for the school.">
            <div class="space-y-4">
                @foreach ($divisions as $division)
                    <section class="rounded-xl border border-neutral-200 p-4" data-division="{{ $division->id }}">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <h3 class="font-semibold">{{ $division->name }} {!! $flag($division->pending_question) !!}</h3>
                                <p class="text-sm text-neutral-600">{{ $division->gradeLevels->isEmpty() ? 'No grades yet.' : $division->gradeLevels->pluck('name')->implode(', ') }}</p>
                                <p class="text-xs text-neutral-500">{{ $division->bell_schedules_count ? $division->bell_schedules_count.' bell schedule version(s), in any year' : 'Follows the whole-school times' }}</p>
                            </div>
                            @if (! $readOnly && $division->gradeLevels->isEmpty() && ! $division->bell_schedules_count)
                                <form method="POST" action="{{ route('registrar.timetable-settings.divisions.destroy', $division) }}" onsubmit="return confirm('Delete {{ $division->name }}?');">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="text-sm font-semibold text-danger hover:underline min-h-[44px]">Delete</button>
                                </form>
                            @endif
                        </div>
                        @unless ($readOnly)
                            <details class="mt-2">
                                <summary class="text-sm font-semibold text-info cursor-pointer">Change {{ $division->name }}</summary>
                                <form method="POST" action="{{ route('registrar.timetable-settings.divisions.update', $division) }}" class="mt-3 flex flex-wrap items-end gap-3">
                                    @csrf @method('PUT')
                                    <div>
                                        <label for="dv-name-{{ $division->id }}" class="block text-xs text-neutral-500 mb-0.5">Name</label>
                                        <input id="dv-name-{{ $division->id }}" type="text" name="name" maxlength="60" required value="{{ $division->name }}" class="rounded-lg border border-neutral-200 bg-white px-3 py-2 text-sm">
                                    </div>
                                    @if ($division->pending_question)
                                        <label class="inline-flex items-center gap-2 text-sm min-h-[44px]"><input type="checkbox" name="confirmed" value="1" class="rounded border-neutral-300 text-brand">Confirmed by the school ({{ $division->pending_question }})</label>
                                    @endif
                                    <button type="submit" class="rounded-lg border border-neutral-200 px-4 py-2 text-sm font-semibold min-h-[44px]">Save</button>
                                </form>
                                <form method="POST" action="{{ route('registrar.timetable-settings.divisions.grades', $division) }}" class="mt-3 space-y-2">
                                    @csrf @method('PUT')
                                    <fieldset>
                                        <legend class="text-sm font-semibold mb-1">Grades</legend>
                                        <div class="flex flex-wrap gap-x-4">
                                            @foreach ($grades as $g)
                                                <label class="inline-flex items-center gap-2 text-sm min-h-[44px]"><input type="checkbox" name="grades[]" value="{{ $g->id }}" @checked($g->division_id === $division->id) class="rounded border-neutral-300 text-brand">{{ $g->name }}@if ($g->division_id && $g->division_id !== $division->id)<span class="text-xs text-neutral-500">({{ $divisions->firstWhere('id', $g->division_id)?->name }})</span>@endif</label>
                                            @endforeach
                                        </div>
                                    </fieldset>
                                    <div>
                                        <label for="dv-from-{{ $division->id }}" class="block text-xs text-neutral-500 mb-0.5">From (needed when a division involved has its own bell times)</label>
                                        <input id="dv-from-{{ $division->id }}" type="date" name="effective_from" value="{{ $defaultFrom }}" class="rounded-lg border border-neutral-200 bg-white px-3 py-2 text-sm">
                                    </div>
                                    <p class="text-xs text-neutral-500">A grade ticked here leaves its other division. The divisions' own bell times follow from that day; earlier days keep the times they had.</p>
                                    <button type="submit" class="rounded-lg border border-neutral-200 px-4 py-2 text-sm font-semibold min-h-[44px]">Save the grades</button>
                                </form>
                            </details>
                        @endunless
                    </section>
                @endforeach
            </div>
            @unless ($readOnly)
                <form method="POST" action="{{ route('registrar.timetable-settings.divisions.store') }}" class="mt-4 flex flex-wrap items-end gap-3">
                    @csrf
                    <div>
                        <label for="dv-new" class="block text-sm font-semibold mb-1">Add a division</label>
                        <input id="dv-new" type="text" name="name" maxlength="60" required placeholder="Name" class="rounded-lg border border-neutral-200 bg-white px-3 py-2.5 text-sm">
                    </div>
                    <button type="submit" class="rounded-lg border border-neutral-200 px-4 py-2.5 text-sm font-semibold min-h-[44px]">Add</button>
                </form>
            @endunless
        </x-card>

        <x-card title="Bell schedules" subtitle="The day's periods, breaks and lunch. One for the whole school; a division (or a grade) can have its own. A change to a schedule already in effect starts from a date, and the earlier times stay in the history.">
            @if ($current->isEmpty() && $earlier->isEmpty())
                <p class="text-sm text-neutral-500">{{ $year->year_label }} has no bell schedule yet.</p>
                @if ($canEdit)
                    <form method="POST" action="{{ route('registrar.timetable-settings.defaults', $year) }}" class="mt-3">
                        @csrf
                        <p class="text-xs text-neutral-500 mb-2">The defaults, from the school's timetable copy: 7 periods of 45 minutes from 09:00, lunch 11:15-11:45 after period 3, the day ending at 14:45, and Friday with 6 periods (ending at 14:00). They wait for the school to confirm which schedule is official (L23, L24, L26).</p>
                        <button type="submit" class="bg-brand text-white font-semibold rounded-lg px-5 py-2.5 text-sm min-h-[44px] hover:bg-brand-dark">Start from the defaults</button>
                    </form>
                @endif
            @endif

            <div class="space-y-6">
                @foreach ($current as $schedule)
                    @php
                        $rows = $schedule->slots->map(fn ($s) => ['kind' => $s->kind, 'period_number' => $s->period_number, 'label' => $s->label, 'starts_at' => $s->start(), 'ends_at' => $s->end(), 'days' => array_map('strval', $s->days ?? [])])->values()->all();
                        if ((int) old('_schedule') === $schedule->id && is_array(old('slots'))) {
                            $rows = array_values(array_map(fn ($r) => ['kind' => $r['kind'] ?? 'period', 'period_number' => $r['period_number'] ?? '', 'label' => $r['label'] ?? '', 'starts_at' => $r['starts_at'] ?? '', 'ends_at' => $r['ends_at'] ?? '', 'days' => array_values((array) ($r['days'] ?? []))], old('slots')));
                        }
                        $upcoming = $schedule->effective_from->gt(today());
                    @endphp
                    <section class="rounded-xl border border-neutral-200 p-4" data-bell-schedule="{{ $schedule->id }}" x-data="{ editing: {{ (int) old('_schedule') === $schedule->id ? 'true' : 'false' }} }">
                        <div class="flex flex-wrap items-start justify-between gap-3 mb-3">
                            <div>
                                <h3 class="font-semibold">{{ $schedule->name }}
                                    <span class="font-normal text-neutral-500">· {{ $schedule->isWholeSchool() ? 'Whole school' : ($schedule->division ? 'Division: ' : '').($schedule->gradeLevels->pluck('name')->implode(', ') ?: 'no grades') }}</span>
                                </h3>
                                <p class="text-xs text-neutral-500">
                                    {{ $upcoming ? 'Starts' : 'In effect from' }} {{ $schedule->effective_from->format('j M Y') }}@if ($schedule->effective_until), until {{ $schedule->effective_until->format('j M Y') }}@endif
                                    {!! $flag($schedule->pending_question) !!}
                                </p>
                            </div>
                            @if ($canEdit && ! $schedule->effective_until)
                                <button type="button" @click="editing = !editing" class="text-sm font-semibold text-info hover:underline min-h-[44px]">
                                    <span x-text="editing ? 'Close editor' : 'Change times'"></span>
                                </button>
                            @endif
                        </div>

                        <table class="rt w-full text-sm">
                            <thead><tr class="text-left text-neutral-500 border-b border-neutral-200"><th class="py-2 font-semibold">Row</th><th class="py-2 font-semibold">Time</th><th class="py-2 font-semibold">Days</th></tr></thead>
                            <tbody>
                                @foreach ($schedule->slots as $slot)
                                    <tr class="border-b border-neutral-100 last:border-0 {{ $slot->kind === 'period' ? '' : 'bg-neutral-50 text-neutral-500' }}">
                                        <td data-label="Row" class="py-2 {{ $slot->kind === 'period' ? 'font-semibold' : '' }}">{{ $slot->name() }}</td>
                                        <td data-label="Time" class="py-2">{{ $slot->start() }}-{{ $slot->end() }}</td>
                                        <td data-label="Days" class="py-2">{{ $slot->days ? implode(', ', array_map(fn ($d) => $dayNames[$d] ?? $d, $slot->days)) : 'Every school day' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>

                        @if ($canEdit && ! $schedule->effective_until)
                            <form x-show="editing" x-cloak method="POST" action="{{ route('registrar.timetable-settings.schedules.update', $schedule) }}"
                                class="mt-4 rounded-xl border border-neutral-200 bg-neutral-50 p-4 space-y-3"
                                x-data="{ rows: @js($rows), blank() { return { kind: 'period', period_number: '', label: '', starts_at: '', ends_at: '', days: [] } } }">
                                @csrf @method('PUT')
                                <input type="hidden" name="_schedule" value="{{ $schedule->id }}">
                                <p class="text-xs text-neutral-500">Rows are put in time order when saved. Leave the period numbers empty to number them in order. Tick days only for a row that isn't on every school day (for example a shorter Friday); a day's periods must be numbered 1, 2, 3... in time order.</p>
                                <template x-for="(row, i) in rows" :key="i">
                                    <div class="grid grid-cols-2 sm:grid-cols-12 gap-2 items-end border-b border-neutral-200 pb-3">
                                        <div class="sm:col-span-2">
                                            <label class="block text-xs text-neutral-500 mb-0.5" :for="`sl-{{ $schedule->id }}-${i}-k`">Kind</label>
                                            <select :id="`sl-{{ $schedule->id }}-${i}-k`" :name="`slots[${i}][kind]`" x-model="row.kind" class="w-full rounded-lg border border-neutral-200 bg-white px-2 py-2 text-sm">
                                                @foreach (\App\Models\BellSchedule::KINDS as $k => $kLabel)<option value="{{ $k }}">{{ $kLabel }}</option>@endforeach
                                            </select>
                                        </div>
                                        <div class="sm:col-span-1">
                                            <label class="block text-xs text-neutral-500 mb-0.5" :for="`sl-{{ $schedule->id }}-${i}-n`">No.</label>
                                            <input :id="`sl-{{ $schedule->id }}-${i}-n`" type="number" min="1" max="20" :name="`slots[${i}][period_number]`" x-model="row.period_number" :disabled="row.kind !== 'period'" class="w-full rounded-lg border border-neutral-200 bg-white px-2 py-2 text-sm">
                                        </div>
                                        <div class="sm:col-span-2">
                                            <label class="block text-xs text-neutral-500 mb-0.5" :for="`sl-{{ $schedule->id }}-${i}-l`">Label (optional)</label>
                                            <input :id="`sl-{{ $schedule->id }}-${i}-l`" type="text" maxlength="40" :name="`slots[${i}][label]`" x-model="row.label" class="w-full rounded-lg border border-neutral-200 bg-white px-2 py-2 text-sm">
                                        </div>
                                        <div class="sm:col-span-2">
                                            <label class="block text-xs text-neutral-500 mb-0.5" :for="`sl-{{ $schedule->id }}-${i}-s`">Starts</label>
                                            <input :id="`sl-{{ $schedule->id }}-${i}-s`" type="time" :name="`slots[${i}][starts_at]`" x-model="row.starts_at" class="w-full rounded-lg border border-neutral-200 bg-white px-2 py-2 text-sm">
                                        </div>
                                        <div class="sm:col-span-2">
                                            <label class="block text-xs text-neutral-500 mb-0.5" :for="`sl-{{ $schedule->id }}-${i}-e`">Ends</label>
                                            <input :id="`sl-{{ $schedule->id }}-${i}-e`" type="time" :name="`slots[${i}][ends_at]`" x-model="row.ends_at" class="w-full rounded-lg border border-neutral-200 bg-white px-2 py-2 text-sm">
                                        </div>
                                        <fieldset class="col-span-2 sm:col-span-2">
                                            <legend class="block text-xs text-neutral-500 mb-0.5">Only on</legend>
                                            <div class="flex flex-wrap gap-x-2">
                                                @foreach ($schoolDays as $d)
                                                    <label class="inline-flex items-center gap-1 text-xs min-h-[32px]"><input type="checkbox" :name="`slots[${i}][days][]`" value="{{ $d }}" x-model="row.days" class="rounded border-neutral-300 text-brand">{{ $dayNames[$d] }}</label>
                                                @endforeach
                                            </div>
                                        </fieldset>
                                        <div class="sm:col-span-1">
                                            <button type="button" @click="rows.splice(i, 1)" class="text-sm font-semibold text-danger hover:underline min-h-[44px]">Remove</button>
                                        </div>
                                    </div>
                                </template>
                                <button type="button" @click="rows.push(blank())" class="text-sm font-semibold text-info hover:underline min-h-[44px]">Add a row</button>
                                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 items-end">
                                    <div>
                                        <label for="sl-{{ $schedule->id }}-from" class="block text-sm font-semibold mb-1">Takes effect from</label>
                                        <input id="sl-{{ $schedule->id }}-from" type="date" name="effective_from" required value="{{ (int) old('_schedule') === $schedule->id ? old('effective_from') : max($defaultFrom, $schedule->effective_from->toDateString()) }}" class="w-full rounded-lg border border-neutral-200 bg-white px-3 py-2.5 text-sm">
                                    </div>
                                    <p class="sm:col-span-2 text-xs text-neutral-500">On {{ $schedule->effective_from->format('j M Y') }}, the day it starts, the schedule is changed in place. From a later day, the current times end the day before and stay in the history.</p>
                                </div>
                                @if ($schedule->pending_question)
                                    <label class="flex items-center gap-2 text-sm min-h-[44px]">
                                        <input type="hidden" name="confirmed" value="0">
                                        <input type="checkbox" name="confirmed" value="1" class="rounded border-neutral-300 text-brand">
                                        Confirmed by the school (clears the {{ $schedule->pending_question }} flag)
                                    </label>
                                @endif
                                <button type="submit" class="w-full sm:w-auto bg-brand text-white font-semibold rounded-lg px-5 py-2.5 text-sm min-h-[44px] hover:bg-brand-dark">Save the schedule</button>
                            </form>

                            @if (! $schedule->isWholeSchool() || $schedule->replaces_id)
                                <form method="POST" action="{{ route('registrar.timetable-settings.schedules.end', $schedule) }}" class="mt-3 flex flex-wrap items-end gap-2">
                                    @csrf
                                    <div>
                                        <label for="end-{{ $schedule->id }}" class="block text-xs text-neutral-500 mb-0.5">{{ $schedule->isWholeSchool() ? 'Cancel this upcoming change' : 'Stop using it from' }}</label>
                                        <input id="end-{{ $schedule->id }}" type="date" name="effective_from" required value="{{ max($defaultFrom, $schedule->effective_from->toDateString()) }}" class="rounded-lg border border-neutral-200 bg-white px-3 py-2 text-sm">
                                    </div>
                                    <button type="submit" class="text-sm font-semibold text-danger hover:underline min-h-[44px]">{{ $upcoming ? 'Cancel it' : 'Stop' }}</button>
                                    <p class="w-full text-xs text-neutral-500">{{ $schedule->isWholeSchool() ? 'The times it replaced stay in effect.' : 'Its grades go back to the whole-school times. Not started by that day: it is removed.' }}</p>
                                </form>
                            @endif
                        @endif
                    </section>
                @endforeach
            </div>

            @if ($canEdit && $current->contains(fn ($s) => $s->isWholeSchool()) && $divisions->isNotEmpty())
                <details class="mt-6 rounded-xl border border-neutral-200 p-4" @if (old('division_id')) open @endif>
                    <summary class="text-sm font-semibold text-info cursor-pointer">Give a division its own times</summary>
                    <form method="POST" action="{{ route('registrar.timetable-settings.division-schedules.store', $year) }}" class="mt-3 space-y-3">
                        @csrf
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label for="ds-division" class="block text-sm font-semibold mb-1">Division</label>
                                <select id="ds-division" name="division_id" required class="w-full rounded-lg border border-neutral-200 bg-white px-3 py-2.5 text-sm">
                                    @foreach ($divisions as $division)
                                        <option value="{{ $division->id }}" @selected((int) old('division_id') === $division->id)>{{ $division->name }} ({{ $division->gradeLevels->pluck('name')->implode(', ') ?: 'no grades' }})</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label for="ds-from" class="block text-sm font-semibold mb-1">From</label>
                                <input id="ds-from" type="date" name="effective_from" required value="{{ old('effective_from', $defaultFrom) }}" class="w-full rounded-lg border border-neutral-200 bg-white px-3 py-2.5 text-sm">
                            </div>
                        </div>
                        <p class="text-xs text-neutral-500">It covers the division's grades and starts as a copy of the whole-school times; change its rows after adding it. Classes in different divisions are checked for teacher clashes by clock time.</p>
                        <button type="submit" class="bg-brand text-white font-semibold rounded-lg px-5 py-2.5 text-sm min-h-[44px] hover:bg-brand-dark">Add the division's times</button>
                    </form>
                </details>
            @endif

            @if ($canEdit && $current->contains(fn ($s) => $s->isWholeSchool()))
                <details class="mt-6 rounded-xl border border-neutral-200 p-4" @if (old('name')) open @endif>
                    <summary class="text-sm font-semibold text-info cursor-pointer">Give some grades their own times</summary>
                    <form method="POST" action="{{ route('registrar.timetable-settings.grade-schedules.store', $year) }}" class="mt-3 space-y-3">
                        @csrf
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label for="gs-name" class="block text-sm font-semibold mb-1">Name</label>
                                <input id="gs-name" type="text" name="name" maxlength="80" required value="{{ old('name') }}" placeholder="Middle School" class="w-full rounded-lg border border-neutral-200 bg-white px-3 py-2.5 text-sm">
                            </div>
                            <div>
                                <label for="gs-from" class="block text-sm font-semibold mb-1">From</label>
                                <input id="gs-from" type="date" name="effective_from" required value="{{ old('effective_from', $defaultFrom) }}" class="w-full rounded-lg border border-neutral-200 bg-white px-3 py-2.5 text-sm">
                            </div>
                        </div>
                        <fieldset>
                            <legend class="text-sm font-semibold mb-1">Grades</legend>
                            <div class="flex flex-wrap gap-x-4">
                                @foreach ($grades as $g)
                                    <label class="inline-flex items-center gap-2 text-sm min-h-[44px]"><input type="checkbox" name="grades[]" value="{{ $g->id }}" @checked(in_array($g->id, (array) old('grades', []))) class="rounded border-neutral-300 text-brand">{{ $g->name }}</label>
                                @endforeach
                            </div>
                        </fieldset>
                        <p class="text-xs text-neutral-500">It starts as a copy of the whole-school times; change its rows after adding it.</p>
                        <button type="submit" class="bg-brand text-white font-semibold rounded-lg px-5 py-2.5 text-sm min-h-[44px] hover:bg-brand-dark">Add the schedule</button>
                    </form>
                </details>
            @endif

            @if ($earlier->isNotEmpty())
                <details class="mt-6">
                    <summary class="text-sm font-semibold text-neutral-600 cursor-pointer">Earlier times ({{ $earlier->count() }})</summary>
                    <ul class="mt-2 space-y-2 text-sm">
                        @foreach ($earlier as $old)
                            <li data-earlier-schedule="{{ $old->id }}">
                                <span class="font-semibold">{{ $old->name }}</span>, {{ $old->effective_from->format('j M Y') }} to {{ $old->effective_until->format('j M Y') }}:
                                <span class="text-neutral-500">{{ $old->slots->map(fn ($s) => $s->name().' '.$s->start().'-'.$s->end())->implode(' · ') }}</span>
                            </li>
                        @endforeach
                    </ul>
                </details>
            @endif
        </x-card>

        <x-card title="Periods a week" subtitle="Every subject in a grade has the same number of periods a week: set it once per grade. A subject can still have its own number. The timetable checks it before publishing; a subject with no number isn't checked.">
            @php $basis = $rules->firstWhere('key', 'periods_per_week_basis'); @endphp
            @if ($basis?->pending_question)<p class="mb-3 text-sm">The numbers wait for the school's confirmation. {!! $flag($basis->pending_question) !!}</p>@endif
            <div class="space-y-3">
                @foreach ($grades as $g)
                    @php
                        $own = fn ($o) => $o->periods_per_week ?? $g->periods_per_week;
                        $unplanned = $g->offerings->filter(fn ($o) => $own($o) === null)->count();
                    @endphp
                    <details class="rounded-xl border border-neutral-200 p-4" data-periods-grade="{{ $g->id }}">
                        <summary class="cursor-pointer text-sm"><span class="font-semibold">{{ $g->name }}</span>
                            <span class="text-neutral-500">· {{ $g->offerings->count() }} subject(s){{ $g->periods_per_week !== null ? ', '.$g->periods_per_week.' a week each' : '' }}, {{ $g->offerings->sum(fn ($o) => (int) $own($o)) }} period(s) a week planned</span>
                            @if ($unplanned) {!! $flag('L25') !!} <span class="text-xs text-neutral-500">{{ $unplanned }} not planned</span> @endif
                        </summary>
                        @if ($g->offerings->isEmpty())
                            <p class="mt-2 text-sm text-neutral-500">No subjects in this grade's curriculum yet.</p>
                        @else
                            @unless ($readOnly)
                            <form method="POST" action="{{ route('registrar.timetable-settings.periods.update', $g) }}" class="mt-3">
                                @csrf @method('PUT')
                            @else
                            <div class="mt-3">
                            @endunless
                                <div class="mb-3 flex flex-wrap items-center gap-2 text-sm">
                                    <label for="ppw-grade-{{ $g->id }}" class="font-semibold">Every subject in {{ $g->name }}:</label>
                                    @if ($readOnly)
                                        <span>{{ $g->periods_per_week ?? '—' }}</span>
                                    @else
                                        <input id="ppw-grade-{{ $g->id }}" type="number" min="0" max="40" name="grade_periods" value="{{ old('grade_periods', $g->periods_per_week) }}" class="w-24 rounded-lg border border-neutral-200 bg-white px-3 py-2 text-sm">
                                    @endif
                                    <span class="text-xs text-neutral-500">periods a week</span>
                                </div>
                                <table class="rt w-full text-sm">
                                    <thead><tr class="text-left text-neutral-500 border-b border-neutral-200"><th class="py-2 font-semibold">Subject</th><th class="py-2 font-semibold">Its own number (empty: the grade's)</th></tr></thead>
                                    <tbody>
                                        @foreach ($g->offerings as $o)
                                            <tr class="border-b border-neutral-100 last:border-0">
                                                <td data-label="Subject" class="py-2">{{ $o->report_label ?: $o->subject?->name }}@if ($o->track) <span class="text-xs text-neutral-500">({{ $o->track }} track)</span>@endif</td>
                                                <td data-label="Periods a week" class="py-2">
                                                    @if ($readOnly)
                                                        {{ $o->periods_per_week ?? ($g->periods_per_week !== null ? $g->periods_per_week." (the grade's)" : '—') }}
                                                    @else
                                                        <label for="ppw-{{ $o->id }}" class="sr-only">Periods a week for {{ $o->report_label ?: $o->subject?->name }}</label>
                                                        <input id="ppw-{{ $o->id }}" type="number" min="0" max="40" name="periods[{{ $o->id }}]" value="{{ old('periods.'.$o->id, $o->periods_per_week) }}" class="w-24 rounded-lg border border-neutral-200 bg-white px-3 py-2 text-sm">
                                                    @endif
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                                @unless ($readOnly)
                                    <button type="submit" class="mt-3 w-full sm:w-auto bg-brand text-white font-semibold rounded-lg px-5 py-2.5 text-sm min-h-[44px] hover:bg-brand-dark">Save {{ $g->name }}</button>
                                @endunless
                            @if ($readOnly)</div>@else</form>@endif
                        @endif
                    </details>
                @endforeach
            </div>
        </x-card>

        <x-card title="Timetable rules" subtitle="Each one waits for the school's answer; it says which part of the timetable uses it.">
            @if ($readOnly)
                <dl class="divide-y divide-neutral-100 text-sm">
                    @foreach ($rules as $rule)
                        @php [$label, $options, $usedBy] = \App\Models\TimetableRule::RULES[$rule->key] ?? [$rule->key, [], '']; @endphp
                        <div class="py-3">
                            <dt class="text-neutral-500">{{ $label }}</dt>
                            <dd class="font-semibold">{{ $options[$rule->value] ?? $rule->value }} {!! $flag($rule->pending_question) !!}</dd>
                            <dd class="text-xs text-neutral-500">Used by {{ $usedBy }}.</dd>
                        </div>
                    @endforeach
                </dl>
            @else
                <form method="POST" action="{{ route('registrar.timetable-settings.rules.update') }}" class="space-y-4">
                    @csrf @method('PUT')
                    @foreach ($rules as $rule)
                        @php [$label, $options, $usedBy] = \App\Models\TimetableRule::RULES[$rule->key] ?? [$rule->key, [], '']; @endphp
                        <div class="rounded-xl border border-neutral-200 p-4" data-timetable-rule="{{ $rule->key }}">
                            <label for="tr-{{ $rule->key }}" class="block text-sm font-semibold mb-1">{{ $label }}</label>
                            <select id="tr-{{ $rule->key }}" name="values[{{ $rule->key }}]" class="w-full rounded-lg border border-neutral-200 bg-white px-3 py-2.5 text-sm">
                                @foreach ($options as $value => $text)
                                    <option value="{{ $value }}" @selected(old('values.'.$rule->key, $rule->value) === $value)>{{ $text }}</option>
                                @endforeach
                            </select>
                            <p class="mt-1 text-xs text-neutral-500">Used by {{ $usedBy }}.</p>
                            @if ($rule->pending_question)
                                <p class="mt-2 text-xs">{!! $flag($rule->pending_question) !!}</p>
                                <label class="mt-1 flex items-center gap-2 text-sm min-h-[44px]">
                                    <input type="checkbox" name="confirmed[]" value="{{ $rule->key }}" class="rounded border-neutral-300 text-brand">
                                    Confirmed by the school (clears the {{ $rule->pending_question }} flag)
                                </label>
                            @endif
                        </div>
                    @endforeach
                    <button type="submit" class="w-full sm:w-auto bg-brand text-white font-semibold rounded-lg px-5 py-2.5 text-sm min-h-[44px] hover:bg-brand-dark">Save rules</button>
                </form>
            @endif
        </x-card>
    @endif
</x-app-layout>
