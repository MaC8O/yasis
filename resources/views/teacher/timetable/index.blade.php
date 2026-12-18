<x-app-layout title="My Timetable" subtitle="Every period you teach this week, with the breaks of the classes you teach." badge="Teacher" role="teacher">
    <x-card>
        @include('timetables.partials.week-nav', ['route' => 'teacher.timetable.index', 'pdf' => 'teacher.timetable.pdf'])
        <x-timetable-week :week="$week" empty="You have no periods on a published timetable this week." />
    </x-card>
</x-app-layout>
