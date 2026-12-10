{{--
    Class placement (C6): one grade of one school year. The classes with their counts, then the
    students with a box each. A student with attendance, marks, results or SUPW in their class this
    year can't move: the box is off and the reason is shown. "Select all" ticks every student who can
    move (in the current filter). The server checks everything again (ClassPlacementService::move).
    Above that, students with no class yet this year (usability review REG-2), placed into one of
    this grade's classes; ClassPlacementService::place() refuses another department's class.
--}}
<x-app-layout title="Class Placement" subtitle="Place students who have no class yet, and move students between classes of the same grade before anything is recorded for them." badge="Registrar" role="registrar">
    <div class="space-y-6">
        <x-card>
            <form method="GET" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 items-end" data-placement-filters>
                <div>
                    <label for="p-year" class="block text-sm font-semibold mb-1">School year</label>
                    <select id="p-year" name="academic_year" onchange="this.form.grade.value=''; this.form.class.value=''; this.form.submit()" class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm min-h-[44px]">
                        @foreach ($years as $y)
                            <option value="{{ $y->id }}" @selected($y->id === $year?->id)>{{ $y->is_active ? $y->year_label.' (active)' : $y->listLabel() }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="p-grade" class="block text-sm font-semibold mb-1">Grade</label>
                    <select id="p-grade" name="grade" onchange="this.form.class.value=''; this.form.submit()" class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm min-h-[44px]">
                        @forelse ($grades as $g)
                            <option value="{{ $g->id }}" @selected($g->id === $grade?->id)>{{ $g->name }}</option>
                        @empty
                            <option value="">No classes this year</option>
                        @endforelse
                    </select>
                </div>
                <div>
                    <label for="p-class" class="block text-sm font-semibold mb-1">Now in</label>
                    <select id="p-class" name="class" onchange="this.form.submit()" class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm min-h-[44px]">
                        <option value="">All classes of this grade</option>
                        @foreach ($sections as $s)
                            <option value="{{ $s->id }}" @selected($s->id === $classFilter?->id)>{{ $s->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="p-search" class="block text-sm font-semibold mb-1">Search</label>
                    <div class="flex gap-2">
                        <input id="p-search" type="search" name="search" value="{{ $search }}" placeholder="Name or ID"
                               class="min-w-0 flex-1 rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm min-h-[44px]">
                        <button type="submit" class="bg-brand text-white font-semibold rounded-lg px-4 py-2.5 text-sm min-h-[44px] hover:bg-brand-dark">Search</button>
                    </div>
                </div>
            </form>

            @if ($sections->isNotEmpty())
                <div class="mt-5 flex flex-wrap gap-2" data-class-counts>
                    @foreach ($sections as $s)
                        <span class="inline-flex items-center gap-2 rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2 text-sm" data-class-count="{{ $s->id }}">
                            <span class="font-semibold text-ink">{{ $s->name }}</span>
                            <span class="text-neutral-600">{{ $s->active_count }} / {{ $s->capacity }}</span>
                        </span>
                    @endforeach
                </div>
            @endif
        </x-card>

        @if ($year?->is_active)
            <x-card :title="'Not yet placed ('.$unplaced->count().')'" subtitle="Active students with no class this school year. Choose a class of the grade above, tick the students and press Place." data-unplaced>
                @if ($unplaced->isEmpty())
                    <p class="text-sm text-neutral-600" data-all-placed>{{ $search !== '' ? 'No unplaced student matches “'.$search.'”.' : 'Every active student has a class this school year.' }}</p>
                @elseif ($sections->isEmpty())
                    <p class="text-sm text-neutral-600">{{ $grade?->name ?? 'This grade' }} has no class this year. Create one on Sections first.</p>
                @else
                    <form method="POST" action="{{ route('registrar.placement.place') }}" x-data="{ picked: [] }" class="space-y-4" data-place-form>
                        @csrf
                        <div class="flex flex-col sm:flex-row gap-3 sm:items-end">
                            <div>
                                <label for="p-place-target" class="block text-sm font-semibold mb-1">Place selected in</label>
                                <select id="p-place-target" name="section_id" required class="w-full sm:w-72 rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm min-h-[44px]">
                                    <option value="">Choose a class…</option>
                                    @foreach ($sections as $s)
                                        <option value="{{ $s->id }}" @selected(old('section_id') == $s->id)>{{ $s->name }}{{ $s->department ? ' · '.$s->department->name : '' }} ({{ $s->capacity - $s->active_count }} open)</option>
                                    @endforeach
                                </select>
                            </div>
                            <button type="submit" class="bg-brand text-white font-semibold rounded-lg px-5 py-2.5 text-sm min-h-[44px] hover:bg-brand-dark disabled:opacity-50" :disabled="picked.length === 0" data-place>Place</button>
                            <p class="text-sm text-neutral-600 sm:pb-3"><span x-text="picked.length">0</span> selected</p>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2 max-h-80 overflow-y-auto rounded-lg border border-neutral-100 p-2">
                            @foreach ($unplaced as $student)
                                <label class="flex items-center gap-3 rounded-lg px-2 py-2 min-h-[44px] hover:bg-neutral-50 cursor-pointer" data-unplaced-student="{{ $student->id }}">
                                    <input type="checkbox" name="student_ids[]" value="{{ $student->id }}" x-model="picked" class="w-4 h-4 accent-brand">
                                    <span class="min-w-0">
                                        <span class="block text-sm font-semibold text-ink">{{ $student->name }}</span>
                                        <span class="block text-xs text-neutral-500">{{ $student->student_id_number ?: 'No ID' }} · {{ $student->department?->name ?? 'No department' }}</span>
                                    </span>
                                </label>
                            @endforeach
                        </div>
                        <p class="text-xs text-neutral-500">A student can only go into a class of their own department. To place a student in another grade, choose that grade at the top first.</p>
                    </form>
                @endif
            </x-card>
        @endif

        @if (! $grade)
            <x-card><p class="text-sm text-neutral-600">There are no classes with a grade level in this school year yet. Create them on Sections.</p></x-card>
        @elseif ($sections->count() < 2)
            <x-card><p class="text-sm text-neutral-600" data-one-class>{{ $grade->name }} has one class this year, so there is nowhere to move students to. Create another class of this grade on Sections first.</p></x-card>
        @else
            @php($movable = $enrollments->filter(fn ($e) => ($blockers[$e->student_id] ?? []) === [])->count())
            <form method="POST" action="{{ route('registrar.placement.move') }}" x-data="{ picked: [] }" data-placement-form>
                @csrf
                <x-card>
                    <div class="flex flex-col lg:flex-row lg:items-end gap-4">
                        <div class="flex-1">
                            <p class="text-sm text-neutral-600" data-placement-summary>
                                {{ $enrollments->count() }} student(s) shown · {{ $movable }} can move · <span x-text="picked.length">0</span> selected
                            </p>
                        </div>
                        <div class="flex flex-col sm:flex-row gap-3 sm:items-end">
                            <div>
                                <label for="p-target" class="block text-sm font-semibold mb-1">Move selected to</label>
                                <select id="p-target" name="target_section_id" required class="w-full sm:w-56 rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm min-h-[44px]">
                                    <option value="">Choose a class</option>
                                    @foreach ($sections as $s)
                                        <option value="{{ $s->id }}" @selected(old('target_section_id') == $s->id)>{{ $s->name }} ({{ $s->capacity - $s->active_count }} open)</option>
                                    @endforeach
                                </select>
                            </div>
                            <button type="submit" class="bg-brand text-white font-semibold rounded-lg px-5 py-2.5 text-sm min-h-[44px] hover:bg-brand-dark disabled:opacity-50" :disabled="picked.length === 0" data-move>Move</button>
                        </div>
                    </div>
                </x-card>

                <x-card class="mt-4 overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="text-left text-xs font-bold uppercase tracking-wider text-neutral-500 border-b border-neutral-200">
                                <th class="py-2 pr-3 w-10">
                                    <input type="checkbox" aria-label="Select all students who can move" class="w-4 h-4 accent-brand" data-select-all
                                           @disabled($movable === 0)
                                           @change="picked = $event.target.checked ? [...$el.closest('form').querySelectorAll('input[data-student]:not(:disabled)')].map(i => i.value) : []">
                                </th>
                                <th class="py-2 pr-3">Student</th>
                                <th class="py-2 pr-3">Student ID</th>
                                <th class="py-2 pr-3">Now in</th>
                                <th class="py-2">Can move?</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($enrollments as $e)
                                @php($kinds = $blockers[$e->student_id] ?? [])
                                <tr class="border-b border-neutral-100" data-row="{{ $e->student_id }}">
                                    <td class="py-2 pr-3">
                                        <input type="checkbox" name="student_ids[]" value="{{ $e->student_id }}" x-model="picked" class="w-4 h-4 accent-brand"
                                               aria-label="Select {{ $e->student->name }}" data-student @disabled($kinds !== [])>
                                    </td>
                                    <td class="py-2 pr-3 font-medium text-ink">{{ $e->student->name }}</td>
                                    <td class="py-2 pr-3 text-neutral-600">{{ $e->student->student_id_number ?: '—' }}</td>
                                    <td class="py-2 pr-3 text-neutral-600">{{ $e->section->name }}</td>
                                    <td class="py-2">
                                        @if ($kinds === [])
                                            <span class="text-success font-semibold" data-can-move>Yes</span>
                                        @else
                                            <span class="text-neutral-600" data-blocked>No: has {{ \App\Services\ClassPlacementService::describe($kinds) }} in {{ $e->section->name }}</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="py-6 text-center text-neutral-500">No students match.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </x-card>
            </form>
        @endif
    </div>
</x-app-layout>
