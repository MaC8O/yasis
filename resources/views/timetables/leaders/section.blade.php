<x-app-layout :title="'Timetable: '.$section->name" :subtitle="($showDraft ? 'The draft, as if it were in force' : 'As published').' in the week of '.\App\Services\TimetableWeek::weekOf($date)->format('j M Y').'. Read-only.'" :badge="$portal === 'principal' ? 'Principal' : 'VP Academic'" :role="$portal">
    @include('timetables.leaders.header', ['view' => 'class'])

    <x-card>
        <div class="mb-3 flex flex-wrap items-center gap-2 text-sm">
            @if ($section->home_room)<span class="text-neutral-600">Home room: <span class="font-semibold">{{ $section->home_room }}</span></span>@endif
            <a href="{{ route($portal.'.timetables.class.pdf', [$section, 'date' => $date->toDateString()]) }}" target="_blank" rel="noopener" class="rounded-lg border border-neutral-200 bg-white px-3 py-2 font-semibold min-h-[44px] ml-auto inline-flex items-center hover:bg-neutral-50" data-timetable-pdf>Download PDF (as published)</a>
            @if ($draft)
                <span class="inline-block rounded-full bg-tint-purple text-tint-purple-ink px-2.5 py-0.5 text-xs font-semibold" data-draft-waiting>Draft waiting</span>
                @if ($showDraft)
                    <a href="{{ route($portal.'.timetables.class', [$section, 'date' => $date->toDateString()]) }}" class="font-semibold text-info hover:underline">Show the published timetable</a>
                @else
                    <a href="{{ route($portal.'.timetables.class', [$section, 'date' => $date->toDateString(), 'draft' => 1]) }}" class="font-semibold text-info hover:underline" data-show-draft>Look at the draft</a>
                @endif
            @endif
        </div>
        @if ($showDraft)
            <p class="mb-3 rounded-lg bg-tint-purple text-tint-purple-ink px-3 py-2 text-sm font-semibold" data-draft-shown>Draft: not published, so students, families and teachers don't see it.</p>
        @endif
        <x-timetable-week :week="$week" :empty="$showDraft ? 'The draft is empty.' : 'No timetable is published for this week.'" />
    </x-card>
</x-app-layout>
