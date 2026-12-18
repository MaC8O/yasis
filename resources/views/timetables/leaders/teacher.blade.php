<x-app-layout :title="'Timetable: '.($teacher->user?->name ?? 'Teacher')" :subtitle="'Every period they teach in the week of '.\App\Services\TimetableWeek::weekOf($date)->format('j M Y').', with the breaks. Read-only.'" :badge="$portal === 'principal' ? 'Principal' : 'VP Academic'" :role="$portal">
    @include('timetables.leaders.header', ['view' => 'teacher'])

    <x-card>
        <div class="mb-3 flex justify-end text-sm">
            <a href="{{ route($portal.'.timetables.teacher.pdf', [$teacher, 'date' => $date->toDateString()]) }}" target="_blank" rel="noopener" class="rounded-lg border border-neutral-200 bg-white px-3 py-2 font-semibold min-h-[44px] inline-flex items-center hover:bg-neutral-50" data-timetable-pdf>Download PDF</a>
        </div>
        <x-timetable-week :week="$week" empty="No periods on a published timetable this week." />
    </x-card>
</x-app-layout>
