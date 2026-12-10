<x-app-layout :title="'Attendance: '.$staffMember->user->name" :subtitle="trim($staffMember->job_title.' · '.($staffMember->department?->name ?? ''), ' ·')" badge="HR Office" role="hr_office">
    <div class="flex flex-wrap gap-x-6 gap-y-2 text-sm font-semibold">
        <a href="{{ route('hr_office.attendance.index') }}" class="text-brand hover:underline">← Daily staff attendance</a>
        <a href="{{ route('hr_office.staff.show', $staffMember) }}" class="text-brand hover:underline">Staff record</a>
    </div>

    @include('staff-attendance.figures')
</x-app-layout>
