{{-- Lesson attendance PR 2: one class's term, per subject and per student. $grid from LessonAttendanceSummary::grid(). --}}
<x-card :title="'Lesson attendance by subject: '.$section->name.', '.$term->name" subtitle="Each subject's lessons so far this term.">
    @if ($grid['subjects'] === [])
        <p class="text-sm text-neutral-500">No lessons on the timetable this term so far.</p>
    @else
        <div class="relative overflow-x-auto max-w-full" data-scroll-box="subjects">
            <table class="min-w-max w-full text-sm" data-lesson-subjects>
                <thead>
                    <tr class="text-left text-neutral-500 border-b border-neutral-200">
                        <th class="py-2 pr-4 font-semibold">Subject</th>
                        <th class="py-2 pr-4 font-semibold">Teacher</th>
                        <th class="py-2 pr-4 font-semibold">Lessons held</th>
                        <th class="py-2 pr-4 font-semibold">Not taken</th>
                        <th class="py-2 font-semibold">Lesson attendance</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($grid['bySubject'] as $id => $f)
                        <tr class="border-b border-neutral-100" data-subject-row="{{ $id }}">
                            <td class="py-2.5 pr-4 font-semibold">{{ $grid['subjects'][$id] }}</td>
                            <td class="py-2.5 pr-4">{{ $f['teacher'] ?? '—' }}</td>
                            <td class="py-2.5 pr-4">{{ $f['held'] }}</td>
                            <td class="py-2.5 pr-4">@if ($f['not_taken'])<x-badge color="yellow">{{ $f['not_taken'] }}</x-badge>@else 0 @endif</td>
                            <td class="py-2.5">@include('lesson-attendance.partials.cell', ['f' => $f['recorded'] ? $f : null])</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</x-card>

<x-card :title="'Lesson attendance by student: '.$section->name.', '.$term->name" subtitle="Scroll sideways inside the table for more subjects. A dash: no lessons recorded (for example the other track's subject).">
    @if ($grid['students']->isEmpty() || $grid['subjects'] === [])
        <p class="text-sm text-neutral-500">Nothing to show yet.</p>
    @else
        <div class="relative overflow-x-auto max-w-full" data-scroll-box="students">
            <table class="min-w-max text-sm" data-lesson-grid>
                <thead>
                    <tr class="text-left text-neutral-500 border-b border-neutral-200">
                        <th class="py-2 pr-4 font-semibold sticky left-0 bg-white">Student</th>
                        @foreach ($grid['subjects'] as $name)
                            <th class="py-2 pr-4 font-semibold">{{ $name }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($grid['students'] as $student)
                        <tr class="border-b border-neutral-100" data-grid-row="{{ $student->id }}">
                            <td class="py-2.5 pr-4 font-semibold sticky left-0 bg-white">{{ $student->name }}@if ($student->left_on)<span class="block text-xs font-normal text-neutral-500">Left on {{ \Illuminate\Support\Carbon::parse($student->left_on)->format('j M Y') }}</span>@endif</td>
                            @foreach ($grid['subjects'] as $id => $name)
                                <td class="py-2.5 pr-4 align-top">@include('lesson-attendance.partials.cell', ['f' => $grid['cells'][$student->id][$id] ?? null])</td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</x-card>
