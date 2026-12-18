<x-app-layout title="Student Dashboard" subtitle="Quick overview of your academic progress, schedule, attendance, and notices." :badge="$student->name" role="student">
    <div class="flex items-center gap-4" data-student-identity>
        <x-student-photo :student="$student" class="w-16 h-16" text="text-lg" :alt="$student->name" />
        <div class="min-w-0">
            <p class="font-bold text-lg text-ink">{{ $student->name }}</p>
            <p class="text-sm text-neutral-500">{{ $student->student_id_number }}</p>
        </div>
    </div>
    <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
        <x-stat-tile :label="'Term '.(($report?->resultLabel() ?? 'Result') === 'GPA' ? 'GPA' : mb_strtolower($report?->resultLabel() ?? 'result'))" :href="route('student.grades.index', ['term' => $term?->id])" color="blue">{{ $report?->resultDisplay() ?? '—' }}</x-stat-tile>
        <x-stat-tile label="Present or late" :href="route('student.attendance.index')" color="green">{{ $attendanceRate !== null ? $attendanceRate.'%' : '—' }}</x-stat-tile>
        <x-stat-tile label="My classes" :href="route('student.schedule.index')" color="blue">{{ $classesCount }}</x-stat-tile>
        <x-stat-tile label="New notices" :href="route('student.notices.index')">{{ $notices->count() }}</x-stat-tile>
    </div>

    @if ($today)
        <x-timetable-today :card="$today" :href="route('student.schedule.index')" />
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <x-card :title="'Grade snapshot'.($term ? ' · '.$term->name : '')" :subtitle="$report ? $report->statusNote() : 'No results for this school year yet.'">
            <table class="rt w-full text-sm">
                <thead>
                    <tr class="text-left text-neutral-500 border-b border-neutral-200">
                        <th class="py-2 font-semibold">Subject</th>
                        <th class="py-2 font-semibold">Mark</th>
                        <th class="py-2 font-semibold">Letter</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($snapshot as $row)
                        <tr class="border-b border-neutral-100 last:border-0">
                            <td data-label="Subject" class="py-2.5">{{ $row->label }}</td>
                            <td data-label="Mark" class="py-2.5">{{ $row->roundedMark ?? '—' }}</td>
                            <td data-label="Letter" class="py-2.5">{{ $report->bandText($row) ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="py-4 text-neutral-400">No grades recorded yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
            <a href="{{ route('student.grades.index', ['term' => $term?->id]) }}" class="inline-block mt-4 bg-brand text-white font-semibold rounded-lg px-5 py-2.5 text-sm hover:bg-brand-dark transition-colors">Open grades</a>
        </x-card>

        <x-card title="Notice board" subtitle="School notices visible to students.">
            <div class="space-y-3">
                @forelse ($notices as $notice)
                    <div class="border-b border-neutral-100 last:border-0 pb-3">
                        <p class="font-semibold text-sm">{{ $notice->title }}</p>
                    </div>
                @empty
                    <p class="text-sm text-neutral-400">No notices yet.</p>
                @endforelse
            </div>
            <a href="{{ route('student.notices.index') }}" class="inline-block mt-4 text-sm font-semibold text-brand hover:underline">Read notices</a>
        </x-card>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <x-card title="My results by subject" subtitle="Current term weighted score per subject.">
            <x-chart.bar-list :items="$subjectResults" :max="100" />
        </x-card>

        <x-card :title="'My attendance, '.($attendance['year']?->year_label ?? 'this year')" subtitle="Every school day recorded this year, by status.">
            <x-chart.donut :segments="$attendanceSegments" center-label="days recorded" />
            <p class="mt-3 text-sm text-neutral-600" data-dashboard-days-absent>{{ $attendance['days_absent'] }} {{ Str::plural('day', $attendance['days_absent']) }} absent so far, counted as on the report card: {{ \App\Support\AttendanceWording::rules() }}.</p>
        </x-card>
    </div>

    <x-card title="Attendance snapshot" subtitle="Recent records remain visible from the Student portal.">
        <div class="flex flex-wrap gap-2">
            @forelse ($recentAttendance as $record)
                <x-badge :color="$record->status === 'Present' ? 'green' : ($record->status === 'Absent' ? 'pink' : 'yellow')">
                    {{ $record->attendance_date->format('j M') }} · {{ \App\Support\AttendanceStatus::label($record->status) }}
                </x-badge>
            @empty
                <p class="text-sm text-neutral-400">No attendance recorded this school year yet.</p>
            @endforelse
        </div>
        <a href="{{ route('student.attendance.index') }}" class="inline-block mt-4 text-sm font-semibold text-brand hover:underline">View attendance</a>
    </x-card>
</x-app-layout>
