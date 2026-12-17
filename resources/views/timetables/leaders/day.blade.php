<x-app-layout title="Timetables" :subtitle="'The whole school on '.$date->format('l j M Y').'. Read-only; the Registrar builds the timetables.'" :badge="$portal === 'principal' ? 'Principal' : 'VP Academic'" :role="$portal">
    @include('timetables.leaders.header', ['view' => 'day'])

    @if (! $year)
        <x-card><p class="text-sm text-neutral-500">No active school year.</p></x-card>
    @elseif ($day['closed'])
        <x-card><p class="rounded-lg bg-tint-yellow text-tint-yellow-ink px-3 py-2 text-sm font-semibold inline-block" data-no-school>No school: {{ $day['closed'] }}</p></x-card>
    @elseif (! $day['meets'])
        <x-card><p class="text-sm text-neutral-500">The school doesn't meet on {{ $date->format('l') }}s.</p></x-card>
    @elseif ($day['groups'] === [])
        <x-card><p class="text-sm text-neutral-500">{{ $year->year_label }} has no classes.</p></x-card>
    @else
        @foreach ($day['groups'] as $group)
            <x-card :title="$group['schedule']?->name ?? 'No bell schedule'" :subtitle="$group['schedule'] ? ($group['schedule']->isWholeSchool() ? 'Whole-school times' : $group['schedule']->gradeLevels->pluck('name')->implode(', ')) : 'These classes have no bell schedule on this day.'" class="mb-4">
                <div class="overflow-x-auto">
                    <table class="w-full text-sm border-collapse" data-day-table="{{ $group['schedule']?->id ?? 0 }}">
                        <thead>
                            <tr>
                                <th class="p-2 text-left text-neutral-500 font-semibold min-w-32">Class</th>
                                @foreach ($group['rows'] as $row)
                                    <th class="p-2 text-left text-neutral-500 font-semibold {{ $row->kind === 'period' ? 'min-w-36' : '' }}">{{ $row->name() }}<span class="block text-xs font-normal">{{ $row->start() }}-{{ $row->end() }}</span></th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($group['classes'] as $c)
                                <tr class="border-t border-neutral-200 align-top" data-day-class="{{ $c['section']->id }}">
                                    <th class="p-2 text-left font-semibold">
                                        <a href="{{ route($portal.'.timetables.class', [$c['section'], 'date' => $date->toDateString()]) }}" class="text-info hover:underline">{{ $c['section']->name }}</a>
                                        @if (! $c['published'])<span class="block text-xs font-normal text-neutral-500">No timetable</span>@endif
                                        @if ($c['draft'])<span class="mt-1 inline-block rounded-full bg-tint-purple text-tint-purple-ink px-2 py-0.5 text-xs font-semibold" data-draft-waiting>Draft waiting</span>@endif
                                    </th>
                                    @foreach ($group['rows'] as $row)
                                        @if ($row->kind !== 'period')
                                            <td class="p-2 bg-neutral-100 text-neutral-500 text-xs">{{ $row->name() }}</td>
                                        @else
                                            <td class="p-1.5">
                                                @foreach ($c['cells'][$row->id] ?? [] as $i)
                                                    <div class="rounded-md px-2 py-1 mb-1 last:mb-0" style="{{ $i['style'] }}">
                                                        <p class="font-semibold leading-snug">{{ $i['title'] }}</p>
                                                        @if ($i['detail'])<p class="text-xs leading-snug">{{ $i['detail'] }}</p>@endif
                                                    </div>
                                                @endforeach
                                            </td>
                                        @endif
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-card>
        @endforeach
    @endif
</x-app-layout>
