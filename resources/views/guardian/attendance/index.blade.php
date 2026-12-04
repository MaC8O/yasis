<x-app-layout title="Attendance" subtitle="Your child's attendance this school year (read-only)." badge="Guardian · Read-only access" role="guardian">
    <x-child-switcher :children="$children" :child="$child" route="guardian.attendance.index" />

    @include('family.attendance-figures')
</x-app-layout>
