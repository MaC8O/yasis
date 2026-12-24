<x-app-layout title="Attendance" subtitle="Your attendance this school year." :badge="$student->name" role="student">
    <x-left-school :student="$student" own />
    @include('family.attendance-figures')
</x-app-layout>
