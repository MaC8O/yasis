{{-- The Admin's read-only student overview. App\Services\StudentOverview says what may be loaded here. --}}
@php
    $row = 'flex flex-wrap justify-between gap-x-4 gap-y-0.5 py-2';
    $link = 'tap font-semibold text-brand hover:underline';
    $statusColor = fn ($status) => ['Active' => 'green', 'Enrolled' => 'green', 'Pending' => 'yellow'][$status] ?? 'pink';
    $teacher = fn ($e) => $e->section->homeroomTeacher?->user?->name ?? 'No homeroom teacher';
@endphp
<x-app-layout :title="$student->name" :subtitle="$student->student_id_number.' · Student overview'" badge="Admin · Read-only" role="admin">
    <div class="flex flex-wrap items-center justify-between gap-3 text-sm">
        <a href="{{ route('admin.users.index', array_filter(['selected' => $student->user_id])) }}" class="{{ $link }}">← User Management</a>
        <p class="text-neutral-500">The Registrar keeps this record. Ask the Registrar to change it.</p>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 items-start">
        <x-card title="Student" data-overview="student">
            <div class="flex items-center gap-4">
                <x-student-photo :student="$student" class="w-20 h-20" rounded="rounded-xl" text="text-xl" :alt="$student->name" />
                <div class="min-w-0">
                    <p class="font-bold text-ink [overflow-wrap:anywhere]">{{ $student->name }}</p>
                    <p class="text-sm text-neutral-500 tabular-nums">{{ $student->student_id_number }}</p>
                    <x-badge :color="$statusColor($student->enrollment_status)" class="mt-1 !px-2.5 !py-0.5 !text-xs">{{ $student->enrollment_status }}</x-badge>
                </div>
            </div>
        </x-card>

        <x-card title="Class" data-overview="class">
            @forelse ($current as $e)
                <p class="font-semibold text-ink">{{ $e->section->name }} <span class="font-normal text-neutral-500">· {{ $e->section->academicYear?->year_label }}</span></p>
                @if ($e->status === 'Left')<p class="text-sm text-neutral-600" data-left-on>Left on {{ \Illuminate\Support\Carbon::parse($e->left_on)->format('j M Y') }}</p>@endif
                <p class="text-sm text-neutral-600">Homeroom teacher: {{ $teacher($e) }}</p>
            @empty
                <p class="text-sm text-neutral-500">No class this school year.</p>
            @endforelse
            @foreach ($upcoming as $e)
                <p class="mt-2 text-sm text-neutral-600">{{ $e->section->academicYear?->year_label }}: {{ $e->section->name }}</p>
            @endforeach
            <h3 class="mt-4 text-sm font-semibold text-neutral-500">Past classes</h3>
            <ul class="divide-y divide-neutral-100 text-sm" data-past-classes>
                @forelse ($past as $e)
                    <li class="{{ $row }}">
                        <span><span class="font-medium text-ink">{{ $e->section->name }}</span> · {{ $e->section->academicYear?->year_label }}{{ in_array($e->status, ['Withdrawn', 'Left'], true) ? ' · '.$e->status : '' }}</span>
                        <span class="text-neutral-500">{{ $teacher($e) }}</span>
                    </li>
                @empty
                    <li class="py-2 text-neutral-500">None on record.</li>
                @endforelse
            </ul>
        </x-card>

        <x-card title="Sign-in account" data-overview="account">
            @if ($student->user)
                <p class="text-sm text-neutral-700 [overflow-wrap:anywhere]">Signs in with {{ $student->user->loginLabel() }}</p>
                <x-badge :color="$statusColor($student->user->status)" class="mt-2 !px-2.5 !py-0.5 !text-xs">{{ $student->user->status }}</x-badge>
                <p class="mt-2 text-sm text-neutral-500">Last sign-in: {{ $student->user->last_login_at?->format('j M Y, H:i') ?? 'never' }}</p>
                <p class="mt-2 text-sm"><a href="{{ route('admin.users.show', $student->user) }}" class="{{ $link }}" data-account-link>Open user profile</a></p>
            @else
                <p class="text-sm text-neutral-600">No sign-in yet.</p>
                <p class="mt-2 text-sm"><a href="{{ route('admin.users.family', ['q' => $student->student_id_number]) }}" class="{{ $link }}">Student and parent sign-ins</a></p>
            @endif
        </x-card>
    </div>

    <section aria-labelledby="attendance-title" data-overview="attendance">
        <h2 id="attendance-title" class="mb-3 text-lg font-bold text-ink">Attendance{{ $attendance['year'] ? ' · '.$attendance['year']->year_label : '' }}</h2>
        @if ($attendance['recorded'] === 0)
            <x-card><p class="text-sm text-neutral-500">No attendance is recorded for this school year yet.</p></x-card>
        @else
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
                <x-stat-tile label="Attendance rate" color="green">{{ $attendance['rate'] === null ? '—' : $attendance['rate'].'%' }}</x-stat-tile>
                <x-stat-tile label="Days absent" color="pink" hint="Counted as on the report card">{{ $attendance['days_absent'] }}</x-stat-tile>
                <x-stat-tile label="Late" color="yellow">{{ $attendance['late'] }}</x-stat-tile>
                <x-stat-tile label="Days recorded" color="blue" :hint="$attendance['present'].' present, '.$attendance['absent'].' absent, '.$attendance['excused'].' excused'">{{ $attendance['recorded'] }}</x-stat-tile>
            </div>
        @endif
    </section>

    <section aria-labelledby="behavior-title" data-overview="behavior">
        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
            <h2 id="behavior-title" class="text-lg font-bold text-ink">Behavior</h2>
            <a href="{{ route('behavior.students.show', $student->id) }}" class="{{ $link }} text-sm">Open the behavior record</a>
        </div>
        @include('behavior.partials.summary', ['summary' => $behavior])
    </section>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 items-start">
        <x-card title="Released report cards" subtitle="Terms the Principal has released. A card opens when its results are locked too. Each card you open is written in the audit log." data-overview="report-cards">
            <ul class="divide-y divide-neutral-100 text-sm">
                @forelse ($reportCards as $card)
                    <li class="{{ $row }} items-center">
                        <span class="font-medium text-ink">{{ $card['term']->academicYear->year_label }} · {{ $card['term']->name }}</span>
                        @if ($card['state'] === 'open')
                            <span class="flex gap-4">
                                <a href="{{ route('admin.users.student.report-card', [$student->id, $card['term']]) }}" class="{{ $link }}" data-report-card-link>Open</a>
                                <a href="{{ route('admin.users.student.report-card.pdf', [$student->id, $card['term']]) }}" target="_blank" rel="noopener" class="{{ $link }}">PDF</a>
                            </span>
                        @elseif ($card['state'] === 'provisional')
                            <span class="text-warning" data-report-card-provisional>Results are still provisional. The card opens when they are locked.</span>
                        @else
                            <span class="text-neutral-500" data-report-card-held>Opens when the earlier terms printed on it are released</span>
                        @endif
                    </li>
                @empty
                    <li class="py-2 text-neutral-500">None released yet.</li>
                @endforelse
            </ul>
        </x-card>

        <x-card title="Guardians" data-overview="guardians">
            <ul class="divide-y divide-neutral-100 text-sm">
                @forelse ($student->guardians as $guardian)
                    <li class="{{ $row }} items-center">
                        <span class="min-w-0 [overflow-wrap:anywhere]">
                            @if ($guardian->user)
                                <a href="{{ route('admin.users.show', $guardian->user) }}" class="{{ $link }}" data-guardian-link>{{ $guardian->user->name }}</a>
                            @else
                                <span class="font-medium text-ink">{{ $guardian->name ?? '—' }}</span>
                            @endif
                            <span class="text-neutral-500">{{ collect([$guardian->relationship, $guardian->user ? null : 'no sign-in'])->filter()->map(fn ($t) => '· '.$t)->implode(' ') }}</span>
                        </span>
                        @if ($guardian->pivot->is_primary) <x-badge color="teal" class="!px-2 !py-0.5 !text-[11px]">Primary</x-badge> @endif
                    </li>
                @empty
                    <li class="py-2 text-neutral-500">No guardian linked.</li>
                @endforelse
            </ul>
        </x-card>
    </div>
</x-app-layout>
