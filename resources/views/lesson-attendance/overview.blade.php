{{-- Lesson attendance PR 2: the VP's and the Principal's read-only view. --}}
<x-app-layout title="Lesson Attendance" subtitle="Attendance taken in each lesson, by class, subject and teacher, for a term so far. Read-only."
    :badge="$role === 'principal' ? 'Principal' : 'VP Academic'" :role="$role">
    @include('lesson-attendance.partials.note')

    @if (! $term)
        <x-card><p class="text-sm text-neutral-500">No term of this school year has started yet.</p></x-card>
    @else
        <x-card>
            @include('lesson-attendance.partials.term-picker', ['keep' => array_filter(['section' => $section?->id, 'teacher' => request('teacher')])])
            @if ($mode !== 'school')
                <a href="{{ route('lesson-attendance.overview', ['term' => $term->id]) }}" class="inline-block mt-3 text-sm font-semibold text-brand hover:underline" data-back>All classes</a>
            @endif
        </x-card>

        @if ($mode === 'class')
            @include('lesson-attendance.partials.grid')
            @include('lesson-attendance.partials.missed')
        @elseif ($mode === 'teacher')
            <x-card :title="'Lessons not taken: '.$teacherName.', '.$term->name" subtitle="Timetabled lessons so far with no attendance recorded, oldest first. The Registrar can still record them." data-teacher-list>
                @if ($list->isEmpty())
                    <p class="text-sm text-neutral-500">None.</p>
                @else
                    <ul class="divide-y divide-neutral-100 text-sm">
                        @foreach ($list as $m)
                            <li class="py-2 flex flex-wrap gap-x-3" data-not-taken>
                                <span class="w-28 shrink-0">{{ \Illuminate\Support\Carbon::parse($m['date'])->format('D j M') }}</span>
                                <span class="flex-1">{{ $m['section']->name }} · period {{ implode(' and ', $m['lesson']['periods']) }} · {{ $m['lesson']['subject'] }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-card>
        @else
            <x-card :title="'Lesson attendance by class, '.$term->name" subtitle="Lessons held so far, in periods (a double counts as two). Open a class for its subjects and students.">
                <div class="relative overflow-x-auto max-w-full" data-scroll-box="classes">
                    <table class="min-w-max w-full text-sm" data-lesson-classes>
                        <thead>
                            <tr class="text-left text-neutral-500 border-b border-neutral-200">
                                <th class="py-2 pr-4 font-semibold">Class</th>
                                <th class="py-2 pr-4 font-semibold">Lessons held</th>
                                <th class="py-2 pr-4 font-semibold">Taken</th>
                                <th class="py-2 pr-4 font-semibold">Not taken</th>
                                <th class="py-2 pr-4 font-semibold">Lesson attendance</th>
                                <th class="py-2 font-semibold"><span class="sr-only">Open</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($classRows as $c)
                                <tr class="border-b border-neutral-100" data-class-row="{{ $c['section']->id }}">
                                    <td class="py-2.5 pr-4 font-semibold">{{ $c['section']->name }}</td>
                                    <td class="py-2.5 pr-4">{{ $c['held'] }}</td>
                                    <td class="py-2.5 pr-4">{{ $c['taken'] }}</td>
                                    <td class="py-2.5 pr-4">@if ($c['not_taken'])<x-badge color="yellow">{{ $c['not_taken'] }}</x-badge>@else 0 @endif</td>
                                    <td class="py-2.5 pr-4">{{ $c['figures']['pct'] !== null ? $c['figures']['pct'].'%' : '—' }}</td>
                                    <td class="py-2.5"><a href="{{ route('lesson-attendance.overview', ['term' => $term->id, 'section' => $c['section']->id]) }}" class="tap text-xs font-semibold text-brand hover:underline">Open</a></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-card>

            <x-card :title="'Lessons not taken, by teacher, '.$term->name" subtitle="Each teacher's timetabled lessons so far with no attendance recorded." data-by-teacher>
                @if ($byTeacher->isEmpty())
                    <p class="text-sm text-neutral-500">Every lesson so far has been taken.</p>
                @else
                    <ul class="divide-y divide-neutral-100 text-sm">
                        @foreach ($byTeacher as $t)
                            <li class="py-2 flex flex-wrap items-center gap-x-3 gap-y-0.5" data-teacher-row="{{ $t['id'] }}">
                                <span class="flex-1 min-w-[10rem] font-semibold">{{ $t['name'] }}<span class="block text-xs font-normal text-neutral-500">{{ implode(', ', $t['classes']) }} · oldest {{ \Illuminate\Support\Carbon::parse($t['oldest'])->format('j M') }}</span></span>
                                <x-badge color="yellow">{{ $t['lessons'] }} {{ Str::plural('lesson', $t['lessons']) }}</x-badge>
                                <a href="{{ route('lesson-attendance.overview', ['term' => $term->id, 'teacher' => $t['id']]) }}" class="tap text-xs font-semibold text-brand hover:underline">See the list</a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-card>
        @endif
    @endif
</x-app-layout>
