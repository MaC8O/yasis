{{-- Phase 10c: leave defaults, the leave year and the low-balance number (HR and the Admin). --}}
@use('App\Support\LeaveYear')
<x-app-layout title="Leave Settings" subtitle="Each leave type's default yearly entitlement, the leave year, and when staff are told their leave is running low. Individual allocations are adjusted by HR on Leave Balances." :badge="$role === 'admin' ? 'Admin' : 'HR'" :role="$role">
    <form method="POST" action="{{ route('leave-settings.update') }}" class="space-y-6">
        @csrf @method('PUT')
        <x-card title="Default yearly entitlement" subtitle="New staff, and each new leave year, start from these. Changing a default doesn't change balances already recorded.">
            <div class="space-y-3">
                @foreach ($types as $t)
                    <div class="flex flex-wrap items-center gap-3" data-default="{{ $t->name }}">
                        <label for="def-{{ $t->id }}" class="w-28 font-semibold text-sm">{{ $t->name }}</label>
                        <input id="def-{{ $t->id }}" type="number" name="defaults[{{ $t->id }}]" min="0" max="366" value="{{ $t->default_days }}" class="w-24 rounded-lg border border-neutral-200 px-3 py-2 text-sm min-h-[44px]">
                        <span class="text-sm text-neutral-500">days a year</span>
                        @if ($t->pending_question)
                            <span class="rounded-full bg-tint-yellow px-2 py-0.5 text-[11px] font-semibold text-tint-yellow-ink" title="Question {{ $t->pending_question }} in the rules file">Waiting on the school</span>
                            <label class="flex items-center gap-1.5 text-xs"><input type="checkbox" name="confirmed[]" value="{{ $t->id }}" class="w-4 h-4"> The school confirmed this</label>
                        @endif
                    </div>
                @endforeach
            </div>
        </x-card>

        <x-card title="Leave year">
            <fieldset class="space-y-2">
                <legend class="sr-only">Leave year</legend>
                @foreach (LeaveYear::MODES as $mode => $label)
                    <label class="flex items-start gap-2 text-sm"><input type="radio" name="leave_year" value="{{ $mode }}" @checked($leaveYear === $mode) class="mt-1"> {{ $label }}</label>
                @endforeach
            </fieldset>
            <p class="mt-2 text-xs text-neutral-500">A leave request counts in the leave year of its first day, even when it runs into the next year. Each leave year starts with the defaults above; HR's adjustments stay with the year they were made for.</p>
            <p class="mt-2 text-sm" data-current-leave-year>Now: leave year {{ LeaveYear::describe(LeaveYear::current()) }}.</p>
            @if ($schoolYears->isNotEmpty())
                <details class="mt-2 text-xs text-neutral-600">
                    <summary class="cursor-pointer font-semibold">School years and their leave years</summary>
                    <ul class="mt-1 space-y-0.5">
                        @foreach ($schoolYears as $y)
                            <li>{{ $y['label'] }}: {{ $y['start']->format('j M Y') }} {{ $y['end'] ? 'to '.$y['end']->format('j M Y') : 'onwards' }} <span class="text-neutral-400">({{ $y['source'] === 'start date' ? 'start date' : 'from its first term; no start date set' }})</span></li>
                        @endforeach
                    </ul>
                    <p class="mt-1 text-neutral-500">The Admin sets a school year's start and end dates on Academic Year. A change that would move a leave request into another leave year, here or there, isn't saved.</p>
                </details>
            @endif
            @unless ($leaveYearConfirmed)
                <p class="mt-2 flex flex-wrap items-center gap-2">
                    <span class="rounded-full bg-tint-yellow px-2 py-0.5 text-[11px] font-semibold text-tint-yellow-ink">Waiting on the school</span>
                    <label class="flex items-center gap-1.5 text-xs"><input type="checkbox" name="leave_year_confirmed" value="1" class="w-4 h-4"> The school confirmed this</label>
                </p>
            @endunless
        </x-card>

        <x-card title="Low balance">
            <label for="low-days" class="block text-sm font-semibold mb-1">Tell staff when an approval leaves them this many days or fewer of a type</label>
            <input id="low-days" type="number" name="low_balance_days" min="0" max="60" value="{{ $lowDays }}" required class="w-24 rounded-lg border border-neutral-200 px-3 py-2 text-sm min-h-[44px]">
            <p class="mt-2 text-xs text-neutral-500">Once per staff member, type and leave year, in-app (and by e-mail when the school's mail is set up). Staff without a login are only marked on Leave Balances.</p>
        </x-card>

        <button type="submit" class="bg-brand text-white font-semibold rounded-lg px-6 py-3 text-sm min-h-[44px]">Save leave settings</button>
    </form>
</x-app-layout>
