<x-app-layout title="Timetables" subtitle="Each class's weekly timetable. Build a draft, check it, and publish it from a date; the earlier timetable stays in the history." badge="Registrar" role="registrar">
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
        </form>

        @if ($teachers->isNotEmpty())
            {{-- Timetable PR 4: a teacher's week as a PDF. --}}
            <form method="GET" action="{{ route('registrar.timetables.index') }}" target="_blank" class="mb-4 flex flex-wrap items-end gap-3" data-teacher-pdf>
                <div>
                    <label for="tt-teacher" class="block text-sm font-semibold mb-1">Print a teacher's week</label>
                    <select id="tt-teacher" name="teacher" required class="rounded-lg border border-neutral-200 bg-white px-3 py-2.5 text-sm">
                        <option value="">Teacher…</option>
                        @foreach ($teachers as $t)
                            <option value="{{ $t->id }}">{{ $t->user?->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="tt-teacher-week" class="block text-sm font-semibold mb-1">Week of</label>
                    <input id="tt-teacher-week" type="date" name="week" value="{{ today()->toDateString() }}" class="rounded-lg border border-neutral-200 px-3 py-2.5 text-sm">
                </div>
                <button type="submit" class="rounded-lg border border-neutral-200 bg-white px-4 py-2.5 text-sm font-semibold hover:bg-neutral-50">Download PDF</button>
            </form>
        @endif

        <x-card>
            @if ($rows->isEmpty())
                <p class="text-sm text-neutral-500">{{ $year->year_label }} has no classes yet.</p>
            @else
                <table class="rt w-full text-sm">
                    <thead><tr class="text-left text-neutral-500 border-b border-neutral-200"><th class="py-2 font-semibold">Class</th><th class="py-2 font-semibold">Timetable</th><th class="py-2 font-semibold">Draft</th><th class="py-2"></th></tr></thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr class="border-b border-neutral-100" data-timetable-class="{{ $row['section']->id }}">
                                <td class="py-2 font-semibold">{{ $row['section']->name }}</td>
                                <td class="py-2">{{ $row['live'] ? ($row['live']->effective_until && $row['live']->effective_until->lt(today()) ? 'Ended '.$row['live']->effective_until->format('j M Y') : 'Published from '.$row['live']->effective_from->format('j M Y')) : 'No timetable' }}</td>
                                <td class="py-2">
                                    @if ($row['draft'])
                                        Draft waiting ·
                                        @if ($row['problems'])
                                            <span class="text-danger font-semibold">{{ $row['problems'] }} {{ Str::plural('problem', $row['problems']) }} to fix</span>
                                        @else
                                            <span class="text-success font-semibold">ready to publish</span>
                                        @endif
                                    @else
                                        <span class="text-neutral-400">—</span>
                                    @endif
                                </td>
                                <td class="py-2 text-right"><a href="{{ route('registrar.timetables.show', $row['section']) }}" class="font-semibold text-info hover:underline">Open</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </x-card>
    @endif
</x-app-layout>
