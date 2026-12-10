<x-app-layout title="My attendance" subtitle="Your attendance as HR recorded it this school year (read-only)." :badge="auth()->user()->name">
    @if ($page)
        @include('staff-attendance.figures', ['own' => true])
    @else
        <x-card title="No staff record">
            <p class="text-sm text-neutral-600" data-no-staff-record>Your account has no staff record, so HR records no attendance for it.</p>
        </x-card>
    @endif
</x-app-layout>
