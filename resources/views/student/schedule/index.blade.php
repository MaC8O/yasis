<x-app-layout title="My Schedule" :subtitle="$section ? $section->name.' · your week, then your subjects and teachers.' : 'Your week, then your subjects and teachers.'" :badge="$student->name" role="student">
    <x-left-school :student="$student" own />
    @if ($student->hasLeft())
        <x-card title="My week"><p class="text-sm text-neutral-500" data-no-timetable>You are no longer at the school, so there is no timetable to show.</p></x-card>
    @else
    <x-card title="My week" :subtitle="$track ? 'Your subjects and the '.ucfirst($track).' track\'s.' : null">
        @include('timetables.partials.week-nav', ['route' => 'student.schedule.index'] + ($section ? ['pdf' => 'student.schedule.pdf'] : []))
        @if ($week)
            <x-timetable-week :week="$week" />
        @else
            <p class="text-sm text-neutral-500">You aren't in a class this school year yet.</p>
        @endif
    </x-card>

    <x-card title="Subjects and teachers" class="mt-4">
        <table class="rt w-full text-sm">
            <thead>
                <tr class="text-left text-neutral-500 border-b border-neutral-200">
                    <th class="py-2 font-semibold">Subject</th>
                    <th class="py-2 font-semibold">Section</th>
                    <th class="py-2 font-semibold">Teacher</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($assignments as $a)
                    <tr class="border-b border-neutral-100 last:border-0">
                        <td data-label="Subject" class="py-2.5 font-semibold">{{ $a->subject->name }}</td>
                        <td data-label="Section" class="py-2.5">{{ $a->section->name }}</td>
                        <td data-label="Teacher" class="py-2.5 text-neutral-500">{{ $a->teacher->user->name ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="3" class="py-4 text-neutral-400">No subjects assigned yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </x-card>
    @endif
</x-app-layout>
