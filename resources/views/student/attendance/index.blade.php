<x-app-layout title="Attendance" subtitle="Your attendance this school year." :badge="$student->name" role="student">
    @include('family.attendance-figures')
</x-app-layout>
