{{-- Lesson attendance PR 2: present for the day (Present or Late in the daily register) but Absent in a lesson. --}}
<x-card :title="'Present for the day but missed a lesson ('.$missed->count().')'" subtitle="The daily register says Present or Late, and the lesson says Absent. A lesson marked Excused isn't listed." data-missed>
    @if ($missed->isEmpty())
        <p class="text-sm text-neutral-500">None this term.</p>
    @else
        <ul class="divide-y divide-neutral-100 text-sm max-h-80 overflow-y-auto">
            @foreach ($missed as $m)
                <li class="py-2 flex flex-wrap gap-x-3 gap-y-0.5" data-missed-row>
                    <span class="font-semibold">{{ $m['student'] }}</span>
                    <span>{{ $m['date']->format('D j M') }}, period {{ implode(' and ', $m['periods']) }}: {{ $m['subject'] }}</span>
                    <span class="text-xs text-neutral-500">{{ $m['day'] }} for the day{{ $m['teacher'] ? ' · lesson taken by '.$m['teacher'] : '' }}</span>
                </li>
            @endforeach
        </ul>
    @endif
</x-card>
