{{--
    Phase 11a: the Registrar's subject-teacher assignments for a school year, by class and by
    teacher. A class's subject list is its grade level's curriculum. To set several subjects at
    once, open the class.
--}}
<x-app-layout title="Teacher Assignment" subtitle="Who teaches each subject in each class. Subjects come from each grade level's curriculum. To set several at once, open a class." badge="Registrar" role="registrar">
    <div x-data="{ open: false, action: '', label: '', teacher: '' }" @keydown.escape.window="open = false" class="space-y-6">
        <x-card>
            <form method="GET" class="flex flex-wrap items-end gap-3">
                <div>
                    <label for="ta-year" class="block text-sm font-semibold mb-1">School year</label>
                    <select id="ta-year" name="academic_year" onchange="this.form.submit()" class="rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm min-h-[44px]">
                        @foreach ($years as $y)
                            <option value="{{ $y->id }}" @selected($year?->id === $y->id)>{{ $y->year_label }}{{ $y->is_active ? ' (current)' : '' }}</option>
                        @endforeach
                    </select>
                </div>
                <noscript><button type="submit" class="min-h-[44px] px-4 rounded-lg border border-neutral-200 text-sm font-semibold">Show</button></noscript>
            </form>
        </x-card>

        @if ($overview['classes']->isNotEmpty())
            <x-card title="Assign a teacher" subtitle="Only the class's curriculum subjects are listed. A subject that already has a teacher is changed with “Change teacher” below.">
                <form method="POST" action="{{ route('registrar.teaching-assignments.store') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 items-end"
                      x-data="{ subjects: @js($subjectsByClass), section: '{{ old('section_id', $overview['classes']->first()['section']->id) }}', subject: '{{ old('subject_id') }}' }">
                    @csrf
                    <div>
                        <label for="a-section" class="block text-sm font-semibold mb-1">Class</label>
                        <select id="a-section" name="section_id" x-model="section" required class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm min-h-[44px]">
                            @foreach ($overview['classes'] as $class)
                                <option value="{{ $class['section']->id }}">{{ $class['section']->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="a-subject" class="block text-sm font-semibold mb-1">Subject</label>
                        <select id="a-subject" name="subject_id" x-model="subject" required class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm min-h-[44px]">
                            <template x-for="s in (subjects[section] || [])" :key="s.id">
                                <option :value="s.id" x-text="s.name + (s.teacher ? ' (' + s.teacher + ')' : '')" :disabled="!! s.teacher"></option>
                            </template>
                        </select>
                    </div>
                    <div>
                        <label for="a-teacher" class="block text-sm font-semibold mb-1">Teacher</label>
                        <select id="a-teacher" name="teacher_id" required class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm min-h-[44px]">
                            @foreach ($teachers as $teacher)
                                <option value="{{ $teacher->id }}" @selected(old('teacher_id') == $teacher->id)>{{ $teacher->user->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <button type="submit" class="w-full lg:w-auto bg-brand text-white font-semibold rounded-lg px-5 py-2.5 text-sm min-h-[44px] hover:bg-brand-dark transition-colors">Assign</button>
                </form>
            </x-card>
        @endif

        @include('classes.partials.overview', ['overview' => $overview, 'tab' => $tab, 'manage' => true])

        <a href="{{ route('registrar.sections.index', ['academic_year' => $year?->id]) }}" class="inline-flex items-center min-h-[44px] text-sm font-semibold text-neutral-500 hover:underline">← Back to sections</a>

        {{-- Change-teacher dialog (bottom sheet on phones) --}}
        <div x-show="open" x-cloak class="fixed inset-0 z-50 flex items-end sm:items-center justify-center" role="dialog" aria-modal="true" aria-labelledby="ct-title">
            <div class="absolute inset-0 bg-black/40" @click="open = false"></div>
            <form method="POST" :action="action" class="relative w-full sm:max-w-md bg-white rounded-t-2xl sm:rounded-2xl shadow-xl p-5 space-y-4">
                @csrf @method('PUT')
                <h2 id="ct-title" class="text-lg font-bold">Change teacher</h2>
                <p class="text-sm text-neutral-500" x-text="label"></p>
                <div>
                    <label for="ct-teacher" class="block text-sm font-semibold mb-1">New teacher</label>
                    <select id="ct-teacher" name="teacher_id" x-model="teacher" required class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm min-h-[44px]">
                        @foreach ($teachers as $teacher)
                            <option value="{{ $teacher->id }}">{{ $teacher->user->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="flex flex-col-reverse sm:flex-row gap-3 sm:justify-end">
                    <button type="button" @click="open = false" class="w-full sm:w-auto border border-neutral-200 font-semibold rounded-lg px-5 py-2.5 text-sm min-h-[44px]">Cancel</button>
                    <button type="submit" class="w-full sm:w-auto bg-brand text-white font-semibold rounded-lg px-5 py-2.5 text-sm min-h-[44px] hover:bg-brand-dark">Save</button>
                </div>
            </form>
        </div>
    </div>
</x-app-layout>
