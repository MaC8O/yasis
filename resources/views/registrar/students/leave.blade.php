{{-- Transfer / Drop and Mark Graduated: the last school day first, then what leaving on that day does, then confirm. --}}
@php
    $title = $status === 'Graduated' ? 'Mark graduated' : 'Transfer / Drop';
    $day = fn ($d) => \Illuminate\Support\Carbon::parse($d)->format('j M Y');
@endphp
<x-app-layout :title="$title" :subtitle="$student->name.' · '.$student->student_id_number" badge="Registrar" role="registrar">
    <x-card title="Last school day" subtitle="The student counts in attendance and results up to and including this day.">
        <form method="GET" action="{{ route('registrar.students.leave', [$student, $kind]) }}" class="flex flex-wrap items-end gap-3" data-leave-date>
            <div>
                <label for="last_day" class="block text-sm font-semibold mb-1">Last school day</label>
                <input id="last_day" type="date" name="last_day" required max="{{ today()->toDateString() }}" value="{{ $lastDay->toDateString() }}"
                       class="rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm min-h-[44px]">
            </div>
            <button type="submit" class="border border-neutral-300 text-neutral-700 font-semibold rounded-lg px-4 py-2.5 text-sm min-h-[44px] hover:bg-neutral-50">Show what changes</button>
        </form>
        @error('last_day')<p class="mt-2 text-sm text-danger">{{ $message }}</p>@enderror
        @if ($problem)<p class="mt-3 text-sm text-danger" role="alert" data-leave-problem>{{ $problem }}</p>@endif
    </x-card>

    @if ($preview)
        <x-card title="Check before you confirm" data-leave-preview>
            <dl class="text-sm divide-y divide-neutral-100">
                <div class="py-2.5 sm:flex sm:gap-4"><dt class="sm:w-56 shrink-0 text-neutral-500">Student</dt><dd class="font-semibold">{{ $student->name }} · {{ $student->student_id_number }}</dd></div>
                <div class="py-2.5 sm:flex sm:gap-4"><dt class="sm:w-56 shrink-0 text-neutral-500">New status</dt><dd class="font-semibold">{{ $status }}, last school day {{ $lastDay->format('j M Y') }}</dd></div>
                <div class="py-2.5 sm:flex sm:gap-4" data-leave-classes><dt class="sm:w-56 shrink-0 text-neutral-500">Class</dt>
                    <dd>
                        @forelse ($preview['places'] as $place)
                            <p><span class="font-semibold">{{ $place['name'] }}</span>{{ $place['year'] ? ' · '.$place['year'] : '' }}{{ $place['left'] ? '' : ': the place is given up' }}</p>
                        @empty
                            <p>No class.</p>
                        @endforelse
                    </dd>
                </div>
                <div class="py-2.5 sm:flex sm:gap-4" data-leave-attendance><dt class="sm:w-56 shrink-0 text-neutral-500">Attendance after that day</dt>
                    <dd>
                        @if ($preview['later_days'] + $preview['later_lessons'] === 0)
                            None recorded.
                        @else
                            <span class="font-semibold">{{ $preview['later_days'] }} {{ Str::plural('day', $preview['later_days']) }} and {{ $preview['later_lessons'] }} {{ Str::plural('lesson', $preview['later_lessons']) }}</span> already recorded won't count. The records are kept.
                        @endif
                    </dd>
                </div>
                @foreach ($preview['terms'] as $term)
                    <div class="py-2.5 sm:flex sm:gap-4" data-leave-term><dt class="sm:w-56 shrink-0 text-neutral-500">{{ $term['name'] }}, {{ $term['section'] }}</dt>
                        <dd class="min-w-0">
                            @if ($term['locked'])
                                <p>Locked: marks, positions and class totals stay as they are.</p>
                            @else
                                @php $blank = collect($term['blank'])->sum('blank'); @endphp
                                @if ($blank === 0)
                                    <p>No blank marks.</p>
                                @else
                                    <p class="font-semibold text-warning" data-blank-marks>{{ $blank }} {{ Str::plural('mark', $blank) }} still blank. They can't be entered after you confirm.</p>
                                    <ul class="mt-1 text-neutral-600">
                                        @foreach ($term['blank'] as $subject => $n)<li>{{ $subject }}: {{ $n['blank'] }} of {{ $n['of'] }}</li>@endforeach
                                    </ul>
                                @endif
                                <p class="mt-1 text-neutral-600">{{ $term['counts'] ? "The student has a position if the marks are complete: they stayed to the term's last day." : 'The student left before the last day, '.$day($term['ends']).': they have no position and don\'t count in "out of". Their marks are kept.' }}</p>
                            @endif
                        </dd>
                    </div>
                @endforeach
                <div class="py-2.5 sm:flex sm:gap-4"><dt class="sm:w-56 shrink-0 text-neutral-500">Drafts created</dt><dd>{{ implode(' and ', $preview['documents']) }}</dd></div>
            </dl>
            <form method="POST" action="{{ route($kind === 'graduate' ? 'registrar.students.graduate' : 'registrar.students.transfer', $student) }}" class="mt-4 space-y-3" data-leave-form>
                @csrf
                <input type="hidden" name="last_day" value="{{ $lastDay->toDateString() }}">
                @foreach ($pendingExitRequests as $exitRequest)
                    <label class="flex items-start gap-2 text-sm max-w-lg">
                        <input type="checkbox" name="exit_request_id" value="{{ $exitRequest->id }}" class="w-5 h-5 mt-0.5 rounded border-neutral-300">
                        <span>This exit is the pending exit request from {{ $exitRequest->created_at->format('j M Y') }}</span>
                    </label>
                @endforeach
                <p class="text-sm text-neutral-600">The class's teachers get a notice. If this turns out to be a mistake, use Undo leaving on the student's record.</p>
                <div class="flex flex-wrap items-center gap-3">
                    <button type="submit" class="bg-neutral-900 text-white font-semibold rounded-lg px-4 py-2.5 text-sm min-h-[44px] hover:bg-neutral-700">{{ $status === 'Graduated' ? 'Mark graduated' : 'Mark transferred' }}</button>
                    <a href="{{ route('registrar.students.show', $student) }}" class="tap text-sm font-semibold text-neutral-600 hover:underline">Cancel</a>
                </div>
            </form>
        </x-card>
    @endif
</x-app-layout>
