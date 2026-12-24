{{--
    PR E: what making a school year the active one does to accounts, before it happens. $plan from
    YearStartAccounts::plan().
--}}
@php
    $year = $plan['year'];
    $archive = $plan['archive'];
    $count = $archive->count();
    $labels = [
        'staff_role' => 'Accounts that also have a staff role (for example a teacher who is a parent)',
        'erased' => 'Erased accounts',
        'already_inactive' => 'Accounts already inactive',
        'waiting_for_a_class' => 'Students admitted but never placed in a class, and their guardians',
        'no_linked_child' => 'Guardian accounts with no linked child',
    ];
@endphp
<x-app-layout :title="'Make '.$year->year_label.' the active year'" subtitle="Check what changes before you confirm. Accounts are deactivated, never deleted." badge="Admin" role="admin">
    <a href="{{ route('admin.academic-year.index') }}" class="text-sm font-semibold text-brand hover:underline">← Academic Year</a>

    <x-card title="Enrolment" data-enrolment-check>
        <p class="text-sm">
            <strong data-enrolment-new>{{ $plan['enrolments']['new'] }}</strong> student(s) enrolled in {{ $year->year_label }}@if ($plan['previous']),
            <strong data-enrolment-previous>{{ $plan['enrolments']['previous'] }}</strong> in {{ $plan['previous']->year_label }}@endif.
        </p>
        @if ($plan['low'])
            <div class="mt-3 rounded-xl border border-danger/40 bg-danger-soft px-4 py-3 text-sm" role="alert" data-low-enrolment>
                <p class="font-semibold">Enrolment may not be finished.</p>
                <p class="mt-1">{{ $year->year_label }} has {{ $plan['enrolments']['new'] }} enrolment(s), less than half of {{ $plan['previous']->year_label }}'s {{ $plan['enrolments']['previous'] }}. Every student not yet enrolled in {{ $year->year_label }} would lose their account, and so would their guardians. Finish promotions and class lists first, or tick the box below if this is right.</p>
            </div>
        @endif
    </x-card>

    @if ($plan['unreleased']->isNotEmpty())
        @php $many = $plan['unreleased']->count() > 1; @endphp
        <div class="rounded-xl border border-warning-line bg-warning-soft px-4 py-3 text-sm text-warning" role="alert" data-unreleased-terms>
            <p class="font-semibold">Results not released in {{ $plan['from']->year_label }}: {{ $plan['unreleased']->join(', ', ' and ') }}</p>
            <p class="mt-1">{{ $many ? "These terms can't" : "This term can't" }} be released once the year changes. Ask the Principal to release {{ $many ? 'them' : 'it' }} first.</p>
        </div>
    @endif

    @if ($plan['supw']->isNotEmpty())
        <div class="rounded-xl border border-warning-line bg-warning-soft px-4 py-3 text-sm text-warning" role="alert" data-supw-incomplete>
            <p class="font-semibold">SUPW still Incomplete in {{ $plan['from']->year_label }}: {{ $plan['supw']->sum() }} {{ Str::plural('student', $plan['supw']->sum()) }}</p>
            <p class="mt-1">{{ $plan['supw']->map(fn ($n, $class) => "{$class}: {$n}")->implode(', ') }}.</p>
            <p class="mt-1">Teachers can't record Complete once the year changes. Ask them to do it first. You can still go on.</p>
        </div>
    @endif

    @if ($plan['backwards'])
        <x-card title="Accounts">
            <p class="text-sm" data-backwards>{{ $year->year_label }} is earlier than the active year{{ $plan['from'] ? ' ('.$plan['from']->year_label.')' : '' }}: going back changes no account.</p>
        </x-card>
    @else
        <x-card :title="$count.' account(s) to deactivate'" subtitle="Student accounts with no enrolment in this year, and guardian accounts with no child enrolled in it. They can't sign in until a re-enrolment brings them back." data-archive-list>
            @if ($count === 0)
                <p class="text-sm text-neutral-500">None.</p>
            @else
                {{-- ADM-3: counts by kind first; the names in a fold. --}}
                @php $byKind = $archive->countBy('kind'); @endphp
                <p class="text-sm" data-archive-counts>{{ $byKind->map(fn ($n, $kind) => $n.' '.Str::plural($kind, $n))->implode(', ') }}.</p>
                <details class="mt-2" data-archive-list @if ($count <= 10) open @endif>
                    <summary class="cursor-pointer inline-flex items-center min-h-[44px] text-sm font-semibold text-brand">Show the {{ $count }} {{ Str::plural('account', $count) }}</summary>
                <table class="w-full text-sm">
                    <thead>
                        <tr class="text-left text-neutral-500 border-b border-neutral-200">
                            <th class="py-2 pr-3 font-semibold">Name</th>
                            <th class="py-2 pr-3 font-semibold hidden sm:table-cell">Account</th>
                            <th class="py-2 font-semibold hidden sm:table-cell">Details</th>
                        </tr>
                    </thead>
                    {{-- Wrapped, not scrolled sideways (the app's table wrapper turns wrapping off on phones). --}}
                    <tbody class="whitespace-normal">
                        @foreach ($archive as $row)
                            <tr class="border-b border-neutral-100 last:border-0 align-top" data-archive-row="{{ $row['kind'] }}">
                                <td class="py-2 pr-3">{{ $row['user']->name }}<span class="block text-xs text-neutral-500 break-all">{{ $row['user']->email ?? $row['user']->login_phone }}</span><span class="block text-xs text-neutral-500 sm:hidden">{{ ucfirst($row['kind']) }}{{ $row['user']->status === 'Pending' ? ' (not set up)' : '' }} · {{ $row['detail'] }}</span></td>
                                <td class="py-2 pr-3 hidden sm:table-cell">{{ ucfirst($row['kind']) }}{{ $row['user']->status === 'Pending' ? ' (not set up)' : '' }}</td>
                                <td class="py-2 text-neutral-500 hidden sm:table-cell">{{ $row['detail'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                </details>
            @endif
        </x-card>

        <x-card title="Left alone" data-left-alone>
            <ul class="text-sm space-y-1">
                @foreach ($labels as $key => $text)
                    <li class="flex justify-between gap-4"><span>{{ $text }}</span><strong>{{ $plan['skipped'][$key] }}</strong></li>
                @endforeach
            </ul>
            <p class="mt-3 text-xs text-neutral-500">Staff accounts are never changed here. Re-enrolling a student (by any route) reactivates their account and their guardians' if this switch deactivated them.</p>
        </x-card>
    @endif

    <form method="POST" action="{{ route('admin.academic-year.activate', $year) }}" class="space-y-4" data-activate-form>
        @csrf
        <input type="hidden" name="expected" value="{{ $count }}">
        @if ($plan['low'] && $count > 0)
            <label class="flex items-start gap-3 text-sm min-h-11">
                <input type="checkbox" name="confirm_low_enrolment" value="1" required class="mt-1 h-5 w-5 rounded border-neutral-300" data-confirm-low>
                <span>I have checked: enrolment for {{ $year->year_label }} is finished, so deactivate these {{ $count }} account(s).</span>
            </label>
        @endif
        <div class="flex flex-wrap items-center gap-4">
            <button type="submit" class="min-h-11 px-5 rounded-lg bg-brand text-white font-semibold" data-activate-submit>
                Make {{ $year->year_label }} active{{ $count > 0 ? ' and deactivate '.$count.' account(s)' : '' }}
            </button>
            <a href="{{ route('admin.academic-year.index') }}" class="text-sm font-semibold text-neutral-600 hover:underline">Cancel</a>
        </div>
    </form>
</x-app-layout>
