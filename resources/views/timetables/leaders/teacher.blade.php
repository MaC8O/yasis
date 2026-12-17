<x-app-layout :title="'Timetable: '.($teacher->user?->name ?? 'Teacher')" :subtitle="'Every period they teach in the week of '.\App\Services\TimetableWeek::weekOf($date)->format('j M Y').', with the breaks. Read-only.'" :badge="$portal === 'principal' ? 'Principal' : 'VP Academic'" :role="$portal">
    @include('timetables.leaders.header', ['view' => 'teacher'])

    <x-card>
        <x-timetable-week :week="$week" empty="No periods on a published timetable this week." />
    </x-card>
</x-app-layout>
