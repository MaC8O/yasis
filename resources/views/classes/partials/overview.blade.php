{{--
    Phase 11a: a school year's classes and teachers, by class and by teacher. $overview from
    ClassesOverview::forYear(); $manage = the Registrar's page (change / remove buttons, which open
    the change-teacher dialog of the page around this partial: Alpine open/action/label/teacher).
--}}
@php
    $manage = $manage ?? false;
    $classes = $overview['classes'];
    $teachersList = $overview['teachers'];
@endphp
<div x-data="{ view: @js($tab) }" class="space-y-4" data-classes-overview>
    <div role="tablist" class="flex gap-2 border-b border-neutral-200 overflow-x-auto">
        <button type="button" role="tab" :aria-selected="view === 'classes'" @click="view = 'classes'"
                :class="view === 'classes' ? 'border-brand text-brand' : 'border-transparent text-neutral-500'"
                class="min-h-[44px] px-4 -mb-px border-b-2 text-sm font-semibold whitespace-nowrap">By class ({{ $classes->count() }})</button>
        <button type="button" role="tab" :aria-selected="view === 'teachers'" @click="view = 'teachers'"
                :class="view === 'teachers' ? 'border-brand text-brand' : 'border-transparent text-neutral-500'"
                class="min-h-[44px] px-4 -mb-px border-b-2 text-sm font-semibold whitespace-nowrap">By teacher ({{ $teachersList->count() }})</button>
    </div>

    {{-- By class --}}
    <div x-show="view === 'classes'" role="tabpanel" class="space-y-4" data-by-class>
        @if ($overview['unassigned'] > 0)
            <p class="rounded-xl border border-warning-line bg-warning-soft px-4 py-3 text-sm text-warning">
                {{ $overview['unassigned'] }} curriculum {{ Str::plural('subject', $overview['unassigned']) }} without a teacher this year, highlighted below.
            </p>
        @endif
        @if ($classes->count() > 1)
            <p class="text-xs text-neutral-500" data-fold-note>Tap a class to open it. Classes with a subject still to assign are open.</p>
        @endif
        @forelse ($classes as $class)
            @php
                $section = $class['section'];
                // LEAD-5, REG-9: one fold per class; open where a subject has no teacher, and the class just changed.
                $openClass = $class['assigned'] < $class['expected'] || (int) session('open_class') === $section->id;
            @endphp
            <x-card>
                <details class="group" data-class-fold @if ($openClass) open @endif>
                <summary class="cursor-pointer list-none min-h-[44px] [&::-webkit-details-marker]:hidden">
                <div class="flex flex-wrap items-baseline justify-between gap-2" data-class="{{ $section->name }}">
                    <div>
                        <h3 class="text-base font-bold">
                            @if ($manage)
                                <a href="{{ route('registrar.sections.show', $section) }}" class="text-brand hover:underline">{{ $section->name }}</a>
                            @else
                                {{ $section->name }}
                            @endif
                        </h3>
                        <p class="text-xs text-neutral-500">
                            {{ $section->gradeLevel?->name ?? 'No grade level' }} · {{ $section->department?->name ?? 'No department' }}
                            · Homeroom: {{ $section->homeroomTeacher?->user?->name ?? 'none' }}
                        </p>
                    </div>
                    <span class="flex items-center gap-2">
                        <x-badge :color="$class['assigned'] === $class['expected'] ? 'green' : 'yellow'">{{ $class['assigned'] }} of {{ $class['expected'] }} subjects assigned</x-badge>
                        <x-icon name="chevron-right" class="w-4 h-4 text-neutral-400 transition group-open:rotate-90" />
                    </span>
                </div>
                </summary>

                @if ($class['rows']->isEmpty())
                    <p class="mt-3 text-sm text-neutral-400">{{ $section->gradeLevel ? $section->gradeLevel->name.' has no subjects in its curriculum yet.' : 'No grade level, so no curriculum.' }}</p>
                @else
                    <ul class="mt-3 divide-y divide-neutral-100 text-sm">
                        @foreach ($class['rows'] as $row)
                            @php $a = $row['assignment']; @endphp
                            <li @class(['py-2 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-1 sm:gap-3', 'bg-warning-soft -mx-2 px-2 rounded-lg' => ! $a])
                                @if (! $a) data-unassigned @endif>
                                <span class="font-medium">{{ $row['subject']->name }}</span>
                                <span class="flex flex-wrap items-center gap-3 sm:justify-end">
                                    @if ($a)
                                        <span>{{ $a->teacher?->user?->name }}</span>
                                        @if ($manage)
                                            <button type="button" class="min-h-[44px] sm:min-h-0 text-xs font-semibold text-brand hover:underline"
                                                    @click="open = true; action = @js(route('registrar.teaching-assignments.update', $a)); label = @js($row['subject']->name.' — '.$section->name.'. The new teacher takes over today; the current one keeps read access to what they entered.'); teacher = '{{ $a->teacher_id }}'">Change teacher</button>
                                            @php($aNeverUsed = app(\App\Services\TeachingAssignmentService::class)->neverUsed($a))
                                            <form method="POST" action="{{ route('registrar.teaching-assignments.destroy', $a) }}" class="inline"
                                                  data-confirm="{{ $aNeverUsed ? 'Remove '.$a->teacher?->user?->name.' from '.$row['subject']->name.' in '.$section->name.'? It was made today and nothing was entered for it, so it is deleted.' : 'End '.$a->teacher?->user?->name.'’s assignment to '.$row['subject']->name.' in '.$section->name.'? It ends today and is kept for the record.' }}"
                                                  onsubmit="return confirm(this.dataset.confirm);">
                                                @csrf @method('DELETE')
                                                <button type="submit" class="min-h-[44px] sm:min-h-0 text-xs font-semibold text-danger hover:underline" data-assignment-removal="{{ $aNeverUsed ? 'remove' : 'end' }}">{{ $aNeverUsed ? 'Remove (never used)' : 'End assignment' }}</button>
                                            </form>
                                        @endif
                                    @else
                                        <span class="font-semibold text-warning">Unassigned</span>
                                        @if ($manage)
                                            <a href="{{ route('registrar.sections.show', $section) }}" class="min-h-[44px] sm:min-h-0 inline-flex items-center text-xs font-semibold text-brand hover:underline">Assign</a>
                                        @endif
                                    @endif
                                </span>
                            </li>
                        @endforeach
                        @foreach ($class['outside'] as $a)
                            <li class="py-2 flex flex-col sm:flex-row sm:justify-between gap-1 text-neutral-500" data-outside-curriculum>
                                <span>{{ $a->subject?->name }} <span class="text-xs">· not in this grade's curriculum</span></span>
                                <span>{{ $a->teacher?->user?->name }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif

                @if ($class['ended']->isNotEmpty())
                    <details class="mt-3 text-sm" data-ended>
                        <summary class="cursor-pointer min-h-[44px] sm:min-h-0 py-1 text-xs font-semibold text-neutral-500">Ended assignments ({{ $class['ended']->count() }})</summary>
                        <ul class="mt-1 space-y-1 text-xs text-neutral-500">
                            @foreach ($class['ended'] as $a)
                                <li>{{ $a->subject?->name }} · {{ $a->teacher?->user?->name }} · {{ $a->starts_on->format('j M Y') }} to {{ $a->ended_on->format('j M Y') }}</li>
                            @endforeach
                        </ul>
                    </details>
                @endif
                </details>
            </x-card>
        @empty
            <x-card><p class="text-sm text-neutral-400">No classes in this school year yet.</p></x-card>
        @endforelse
    </div>

    {{-- By teacher --}}
    <div x-show="view === 'teachers'" x-cloak role="tabpanel" data-by-teacher>
        <x-card>
            <ul class="divide-y divide-neutral-100">
                @foreach ($teachersList as $t)
                    <li class="py-3" data-teacher="{{ $t['teacher']->user?->name }}">
                        <div class="flex flex-wrap items-baseline justify-between gap-2">
                            <p class="font-semibold">{{ $t['teacher']->user?->name }}</p>
                            <p class="text-xs text-neutral-500">
                                {{ $t['current']->count() }} {{ Str::plural('subject', $t['current']->count()) }}
                                @if ($t['homerooms']->isNotEmpty()) · Homeroom: {{ $t['homerooms']->pluck('name')->implode(', ') }} @endif
                            </p>
                        </div>
                        @if ($t['current']->isEmpty() && $t['homerooms']->isEmpty())
                            <p class="text-xs text-neutral-400 mt-1">No classes this year.</p>
                        @else
                            <ul class="mt-1 flex flex-wrap gap-x-4 gap-y-1 text-sm">
                                @foreach ($t['current']->sortBy(fn ($a) => [$a->section?->name, $a->subject?->name]) as $a)
                                    <li>{{ $a->section?->name }} · {{ $a->subject?->name }}</li>
                                @endforeach
                            </ul>
                        @endif
                        @if ($t['ended']->isNotEmpty())
                            <ul class="mt-1 flex flex-wrap gap-x-4 gap-y-1 text-xs text-neutral-400">
                                @foreach ($t['ended'] as $a)
                                    <li>{{ $a->section?->name }} · {{ $a->subject?->name }} (ended {{ $a->ended_on->format('j M Y') }})</li>
                                @endforeach
                            </ul>
                        @endif
                    </li>
                @endforeach
            </ul>
        </x-card>
    </div>
</div>
