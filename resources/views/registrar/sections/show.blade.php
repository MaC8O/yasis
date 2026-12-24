<x-app-layout :title="$section->name" :subtitle="($section->gradeLevel?->name ?? 'Grade level not set').' · '.($section->department?->name ?? 'No department').' · '.($section->academicYear?->year_label ?? '').' · Homeroom: '.($section->homeroomTeacher?->user?->name ?? 'unassigned')" badge="Registrar" role="registrar">
    <div x-data="{ tab: @js($tab) }" class="space-y-6">
        <div class="flex flex-wrap items-center gap-3">
            <a href="{{ route('registrar.sections.index', ['academic_year' => $section->academic_year_id]) }}" class="inline-flex items-center min-h-[44px] text-sm font-semibold text-neutral-500 hover:underline">← All sections</a>
            @if ($section->isArchived())
                <x-badge color="neutral">Archived {{ $section->archived_at->format('j M Y') }}</x-badge>
                <form method="POST" action="{{ route('registrar.sections.restore', $section) }}" data-confirm="Restore {{ $section->name }}?" onsubmit="return confirm(this.dataset.confirm);">
                    @csrf
                    <button type="submit" class="min-h-[44px] px-4 rounded-lg border border-neutral-200 text-sm font-semibold text-brand hover:bg-neutral-50">Restore</button>
                </form>
            @else
                <form method="POST" action="{{ route('registrar.sections.archive', $section) }}"
                      data-confirm="Archive {{ $section->name }}? It will be hidden from section lists and pickers; its students, attendance and grades are kept."
                      onsubmit="return confirm(this.dataset.confirm);">
                    @csrf
                    <button type="submit" class="min-h-[44px] px-4 rounded-lg border border-neutral-200 text-sm font-semibold text-warning hover:bg-neutral-50">Archive</button>
                </form>
            @endif
            <form method="POST" action="{{ route('registrar.sections.destroy', $section) }}"
                  data-confirm="Delete {{ $section->name }} permanently?{{ $deleteBlockers ? ' It will be refused: it has '.implode(', ', $deleteBlockers).'.' : '' }}"
                  onsubmit="return confirm(this.dataset.confirm);">
                @csrf @method('DELETE')
                <button type="submit" class="min-h-[44px] px-4 rounded-lg border border-neutral-200 text-sm font-semibold text-danger hover:bg-neutral-50"
                        title="{{ $deleteBlockers ? 'Has '.implode(', ', $deleteBlockers).' — archive instead' : 'Nothing depends on it — can be deleted' }}">Delete</button>
            </form>
        </div>

        @if (session('archiveOffer') === $section->id && ! $section->isArchived())
            <div class="rounded-xl border border-warning-line bg-warning-soft px-4 py-3 text-sm text-warning">
                Use <span class="font-semibold">Archive</span> above instead: it hides the section from day-to-day lists and keeps all of its records.
            </div>
        @endif

        <div role="tablist" class="flex gap-2 border-b border-neutral-200 overflow-x-auto">
            <button type="button" role="tab" :aria-selected="tab === 'assignments'" @click="tab = 'assignments'"
                    :class="tab === 'assignments' ? 'border-brand text-brand' : 'border-transparent text-neutral-500'"
                    class="min-h-[44px] px-4 -mb-px border-b-2 text-sm font-semibold whitespace-nowrap">
                Teaching assignments ({{ $current->count() }})
            </button>
            <button type="button" role="tab" :aria-selected="tab === 'students'" @click="tab = 'students'"
                    :class="tab === 'students' ? 'border-brand text-brand' : 'border-transparent text-neutral-500'"
                    class="min-h-[44px] px-4 -mb-px border-b-2 text-sm font-semibold whitespace-nowrap">
                Students ({{ $roster->where('status', 'Active')->count() }})
            </button>
        </div>

        {{-- Teaching assignments: set several teachers, save once --}}
        <div x-show="tab === 'assignments'" role="tabpanel">
            <x-card title="Subject teachers" subtitle="Pick a teacher for each subject and save once. A new teacher takes over today; the current one's assignment ends and is kept. Setting a subject to “Unassigned” removes its assignment, or ends it if the teacher entered anything.">
                @if ($subjects->isEmpty())
                    <p class="text-sm text-neutral-400">
                        @if ($section->gradeLevel)
                            {{ $section->gradeLevel->name }} has no subjects in its curriculum yet. The Admin sets the curriculum.
                        @else
                            This section has no grade level, so it has no curriculum. Set its grade level on the Sections page.
                        @endif
                    </p>
                @else
                    <form id="bulk-form" method="POST" action="{{ route('registrar.sections.assignments.bulk', $section) }}">
                        @csrf @method('PUT')
                        <div class="divide-y divide-neutral-100">
                            @foreach ($subjects as $subject)
                                @php
                                    $assignment = $current->get($subject->id);
                                    $selected = old('teachers.'.$subject->id, $assignment?->teacher_id);
                                    $done = $entered[$subject->id] ?? [];
                                @endphp
                                <div @class(['py-3 grid grid-cols-1 md:grid-cols-12 gap-2 md:gap-4 md:items-center', 'bg-warning-soft -mx-2 px-2 rounded-lg' => ! $assignment && $expectedIds->contains($subject->id)])
                                     @if (! $assignment) data-unassigned @endif>
                                    <div class="md:col-span-5">
                                        <p class="font-semibold text-sm">{{ $subject->name }}</p>
                                        <p class="text-xs text-neutral-400">
                                            {{ $subject->code }}
                                            @unless ($expectedIds->contains($subject->id)) · not in this grade's curriculum @endunless
                                            @if ($assignment) · since {{ $assignment->starts_on->format('j M Y') }} @else · <span class="font-semibold text-warning">no teacher</span> @endif
                                            @if ($done) · entered: {{ implode(', ', $done) }} @endif
                                        </p>
                                    </div>
                                    <div class="md:col-span-5">
                                        <label class="sr-only" for="t-{{ $subject->id }}">Teacher for {{ $subject->name }}</label>
                                        <select id="t-{{ $subject->id }}" name="teachers[{{ $subject->id }}]" @disabled($section->isArchived())
                                                class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm min-h-[44px]">
                                            <option value="">{{ $done ? 'Unassigned (ends the assignment, kept for the record)' : 'Unassigned' }}</option>
                                            @foreach ($teachers as $teacher)
                                                <option value="{{ $teacher->id }}" @selected((string) $selected === (string) $teacher->id)>{{ $teacher->user->name }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="md:col-span-2 md:text-right">
                                        @if ($assignment && ! $section->isArchived())
                                            <button type="submit" form="remove-{{ $assignment->id }}" data-assignment-removal="{{ ($neverUsed[$assignment->subject_id] ?? false) ? 'remove' : 'end' }}" class="min-h-[44px] text-sm md:text-xs font-semibold text-danger hover:underline">{{ ($neverUsed[$assignment->subject_id] ?? false) ? 'Remove (never used)' : 'End assignment' }}</button>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        </div>
                        @unless ($section->isArchived())
                            <div class="sticky bottom-0 bg-white pt-4 border-t border-neutral-100 mt-2">
                                <button type="submit" class="w-full sm:w-auto bg-brand text-white font-semibold rounded-lg px-6 py-2.5 text-sm min-h-[44px] hover:bg-brand-dark">Save teacher assignments</button>
                            </div>
                        @else
                            <p class="mt-4 text-sm text-neutral-500">This section is archived. Restore it to change its teachers.</p>
                        @endunless
                    </form>

                    {{-- Remove forms live outside the bulk form (forms can't nest); buttons above point at them. --}}
                    @foreach ($current as $assignment)
                        <form id="remove-{{ $assignment->id }}" method="POST" action="{{ route('registrar.teaching-assignments.destroy', $assignment) }}" class="hidden"
                              data-confirm="{{ ($neverUsed[$assignment->subject_id] ?? false) ? 'Remove' : 'End' }} {{ $assignment->teacher?->user?->name }}'s assignment to {{ $assignment->subject?->name }} in {{ $section->name }}?{{ ($neverUsed[$assignment->subject_id] ?? false) ? ' It was made today and nothing was entered for it, so it is deleted.' : (($entered[$assignment->subject_id] ?? []) ? ' They entered '.implode(', ', $entered[$assignment->subject_id]).', so it' : ' It has been in effect since '.$assignment->starts_on->format('j M Y').', so it').' ends today and is kept for the record.' }}"
                              onsubmit="return confirm(this.dataset.confirm);">
                            @csrf @method('DELETE')
                        </form>
                    @endforeach
                @endif
            </x-card>

            @if ($ended->isNotEmpty())
                <x-card title="Ended assignments" subtitle="Kept for the record: the teacher keeps read access to what they entered." class="mt-6" data-ended>
                    <ul class="divide-y divide-neutral-100 text-sm">
                        @foreach ($ended as $a)
                            <li class="py-2 flex flex-col sm:flex-row sm:justify-between gap-1">
                                <span>{{ $a->subject?->name }} · {{ $a->teacher?->user?->name }}</span>
                                <span class="text-neutral-500">{{ $a->starts_on->format('j M Y') }} to {{ $a->ended_on->format('j M Y') }}</span>
                            </li>
                        @endforeach
                    </ul>
                </x-card>
            @endif
        </div>

        {{-- Students: existing roster --}}
        <div x-show="tab === 'students'" x-cloak role="tabpanel">
            <x-card title="Roster" subtitle="Students placed in this section. Place more from the Sections page.">
                @if ($roster->isEmpty())
                    <p class="text-sm text-neutral-400">No students placed in this section yet.</p>
                @else
                    <div class="hidden md:block overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead>
                                <tr class="text-left text-neutral-500 border-b border-neutral-200">
                                    <th class="py-2 font-semibold">Student</th>
                                    <th class="py-2 font-semibold">Student ID</th>
                                    <th class="py-2 font-semibold">Enrollment</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($roster as $enrollment)
                                    <tr class="border-b border-neutral-100 last:border-0">
                                        <td class="py-2.5 font-semibold">
                                            <a href="{{ route('registrar.students.index', ['selected' => $enrollment->student_id]) }}" class="text-brand hover:underline">{{ $enrollment->student?->name }}</a>
                                        </td>
                                        <td class="py-2.5">{{ $enrollment->student?->student_id_number }}</td>
                                        <td class="py-2.5"><x-badge :color="$enrollment->status === 'Active' ? 'green' : 'neutral'">{{ $enrollment->status }}{{ $leftOn->get($enrollment->student_id) && $enrollment->status === 'Left' ? ' on '.\Illuminate\Support\Carbon::parse($leftOn[$enrollment->student_id])->format('j M Y') : '' }}</x-badge></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <ul class="md:hidden divide-y divide-neutral-100">
                        @foreach ($roster as $enrollment)
                            <li class="py-3 flex items-center justify-between gap-3">
                                <div>
                                    <a href="{{ route('registrar.students.index', ['selected' => $enrollment->student_id]) }}" class="font-semibold text-brand">{{ $enrollment->student?->name }}</a>
                                    <p class="text-xs text-neutral-400">{{ $enrollment->student?->student_id_number }}</p>
                                </div>
                                <x-badge :color="$enrollment->status === 'Active' ? 'green' : 'neutral'">{{ $enrollment->status }}{{ $leftOn->get($enrollment->student_id) && $enrollment->status === 'Left' ? ' on '.\Illuminate\Support\Carbon::parse($leftOn[$enrollment->student_id])->format('j M Y') : '' }}</x-badge>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-card>
        </div>
    </div>
</x-app-layout>
