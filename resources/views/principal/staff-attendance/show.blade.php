<x-app-layout :title="'Attendance: '.$staffMember->user->name" :subtitle="trim($staffMember->job_title.' · '.($staffMember->department?->name ?? ''), ' ·')" badge="Read-only" role="principal">
    <a href="{{ route('principal.staff-attendance.index', array_filter(['term' => $page['term']?->id])) }}" class="text-sm font-semibold text-brand hover:underline">← Staff attendance</a>

    @include('staff-attendance.figures', ['hideRemarks' => true])
    <p class="text-xs text-neutral-500">HR records staff attendance. HR's remarks are not shown here.</p>
</x-app-layout>
