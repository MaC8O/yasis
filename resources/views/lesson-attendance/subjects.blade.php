{{-- Lesson attendance PR 2: the homeroom teacher's class by subject. --}}
<x-app-layout title="Lesson Attendance" subtitle="Your homeroom class's attendance in each subject's lessons, for a term so far." badge="Teacher" role="teacher">
    @include('lesson-attendance.partials.tabs', ['active' => 'subjects', 'hasHomeroom' => true])
    @include('lesson-attendance.partials.note')

    @if (! $section)
        <x-card><p class="text-sm text-neutral-500">You have no homeroom class this school year.</p></x-card>
    @elseif (! $term)
        <x-card><p class="text-sm text-neutral-500">No term of this school year has started yet.</p></x-card>
    @else
        <x-card>
            @include('lesson-attendance.partials.term-picker', ['classes' => $homerooms->count() > 1 ? $homerooms : null] + ($homerooms->count() > 1 ? [] : ['keep' => ['section' => $section->id]]))
        </x-card>
        @include('lesson-attendance.partials.grid')
        @include('lesson-attendance.partials.missed')
    @endif
</x-app-layout>
