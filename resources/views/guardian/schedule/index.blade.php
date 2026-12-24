<x-app-layout title="Schedule" :subtitle="$child->name.($section ? ' · '.$section->name : '').($teachers ? ' · the week, with who teaches each subject.' : ' · the week.')" badge="Guardian" role="guardian">
    <x-child-switcher :children="$children" :child="$child" route="guardian.schedule.index" />
    <x-card :title="$child->name.'\'s week'" :subtitle="$track ? 'The subjects for everyone and the '.ucfirst($track).' track\'s.' : null">
        @if ($child->hasLeft())
            <p class="text-sm text-neutral-500" data-no-timetable>{{ $child->name }} is no longer at the school, so there is no timetable to show.</p>
        @else
        @include('timetables.partials.week-nav', ['route' => 'guardian.schedule.index', 'params' => ['child' => $child->id]] + ($section ? ['pdf' => 'guardian.schedule.pdf'] : []))
        @if ($week)
            <x-timetable-week :week="$week" />
        @else
            <p class="text-sm text-neutral-500">{{ $child->name }} isn't in a class this school year yet.</p>
        @endif
        @endif
    </x-card>
</x-app-layout>
