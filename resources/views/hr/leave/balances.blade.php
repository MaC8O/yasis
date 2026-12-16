{{-- Phase 10c: every staff member's leave for a leave year (teaching and non-teaching). HR only. --}}
@use('App\Support\LeaveYear')
@php
    $query = array_filter(['year' => $year, 'department' => $department, 'type' => $type?->id, 'low' => $onlyLow ? 1 : null], fn ($v) => $v !== null);
    $lowCount = $allRows->where('low', true)->count();
@endphp
<x-app-layout title="Leave Balances" :subtitle="'Leave taken, pending and remaining for every staff member, leave year '.LeaveYear::describe($year).'.'" badge="HR" role="hr_office">
    <x-card>
        <form method="GET" class="grid grid-cols-2 sm:grid-cols-5 gap-3 items-end">
            <div>
                <label for="lb-year" class="block text-xs font-semibold text-neutral-500 mb-1">Leave year</label>
                <select id="lb-year" name="year" class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2 text-sm min-h-[44px]">
                    @foreach ($years as $y)<option value="{{ $y }}" @selected($y === $year)>{{ LeaveYear::label($y) }}</option>@endforeach
                </select>
            </div>
            <div>
                <label for="lb-dept" class="block text-xs font-semibold text-neutral-500 mb-1">Department</label>
                <select id="lb-dept" name="department" class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2 text-sm min-h-[44px]">
                    <option value="">All</option>
                    @foreach ($departments as $d)<option value="{{ $d->id }}" @selected((string) $department === (string) $d->id)>{{ $d->name }}</option>@endforeach
                    <option value="none" @selected($department === 'none')>No department</option>
                </select>
            </div>
            <div>
                <label for="lb-type" class="block text-xs font-semibold text-neutral-500 mb-1">Leave type</label>
                <select id="lb-type" name="type" class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2 text-sm min-h-[44px]">
                    <option value="">All</option>
                    @foreach ($types as $t)<option value="{{ $t->id }}" @selected($type?->id === $t->id)>{{ $t->name }}</option>@endforeach
                </select>
            </div>
            <label class="flex items-center gap-2 text-sm min-h-[44px]">
                <input type="checkbox" name="low" value="1" @checked($onlyLow) class="w-5 h-5"> Low balance only
            </label>
            <div class="flex gap-2">
                <button type="submit" class="bg-brand text-white font-semibold rounded-lg px-4 py-2 text-sm min-h-[44px]">Show</button>
                <a href="{{ route('hr_office.leave.balances.csv', $query) }}" class="inline-flex items-center border border-brand text-brand font-semibold rounded-lg px-4 py-2 text-sm min-h-[44px]" data-csv>CSV</a>
            </div>
        </form>
        <p class="mt-3 text-xs text-neutral-500">
            "Low balance" means {{ $lowDays }} {{ Str::plural('day', $lowDays) }} or fewer left ({{ $lowCount }} {{ Str::plural('staff member', $lowCount) }}).
            Staff with a login get a notice when an approval brings them that low; staff without a login (non-teaching staff, whose documents HR prints) can't be reminded, so tell them in person.
            Figures in grey are the type's default: nothing is recorded for that year yet.
            "5 + 2 carried" is the year's own days plus the unused days carried from the year before (Leave Settings, carry-over).
            @if ($hasNoLimitType) Unpaid days are approved unpaid leave in this leave year; they keep no balance. @endif
            <a href="{{ route('leave-settings.edit') }}" class="font-semibold text-brand underline">Leave settings</a>
        </p>
    </x-card>

    <x-card :title="$rows->count().' '.Str::plural('staff member', $rows->count())">
        @if ($rows->isEmpty())
            <p class="text-sm text-neutral-400">No staff match these filters.</p>
        @else
            {{-- Tablet and up: one row per staff member and leave type. --}}
            <div class="hidden md:block overflow-x-auto" data-balances-table>
                <table class="w-full text-sm">
                    <thead>
                        <tr class="text-left text-xs text-neutral-500 border-b border-neutral-200">
                            <th class="py-2 pr-3 font-semibold">Staff</th>
                            <th class="py-2 pr-3 font-semibold">Leave type</th>
                            <th class="py-2 px-2 font-semibold text-right">Allocated</th>
                            <th class="py-2 px-2 font-semibold text-right">Taken</th>
                            <th class="py-2 px-2 font-semibold text-right">Pending</th>
                            <th class="py-2 px-2 font-semibold text-right">Remaining</th>
                            <th class="py-2 pl-3 font-semibold">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $r)
                            @foreach ($r['cells'] as $i => $c)
                                <tr class="{{ $loop->last ? 'border-b border-neutral-200' : '' }} align-top" data-staff="{{ $r['staff']->id }}" data-type="{{ $c['type']->name }}">
                                    <td class="py-2 pr-3">
                                        @if ($i === 0)
                                            <p class="font-semibold">{{ $r['name'] }}</p>
                                            <p class="text-xs text-neutral-500">{{ $r['staff']->job_title }}{{ $r['staff']->department ? ' · '.$r['staff']->department->name : '' }}</p>
                                            @unless ($r['hasLogin'])<span class="inline-block mt-0.5 rounded-full bg-neutral-100 px-2 py-0.5 text-[11px] font-semibold text-neutral-600" data-no-login>No login</span>@endunless
                                            @if ($hasNoLimitType)<p class="text-xs text-neutral-600 mt-0.5" data-unpaid-taken>Unpaid taken: {{ $r['unpaid'] }} {{ Str::plural('day', $r['unpaid']) }}</p>@endif
                                        @endif
                                    </td>
                                    <td class="py-2 pr-3">{{ $c['type']->name }}</td>
                                    <td class="py-2 px-2 text-right tabular-nums {{ $c['default'] ? 'text-neutral-400' : '' }}">
                                        @if ($c['carried'] > 0)<span data-carried>{{ $c['allocated'] - $c['carried'] }} + {{ $c['carried'] }} carried</span>@else{{ $c['allocated'] }}@endif
                                    </td>
                                    <td class="py-2 px-2 text-right tabular-nums">{{ $c['used'] }}</td>
                                    <td class="py-2 px-2 text-right tabular-nums">{{ $c['pending'] }}</td>
                                    <td class="py-2 px-2 text-right tabular-nums font-semibold" data-remaining>
                                        {{ $c['remaining'] }}
                                        @if ($c['low'])<span class="block text-[11px] font-semibold text-warning" data-low>Low balance</span>@endif
                                    </td>
                                    <td class="py-2 pl-3">@include('hr.leave.partials.balance-actions', ['r' => $r, 'c' => $c, 'prefix' => 't'])</td>
                                </tr>
                            @endforeach
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{-- Phones: one card per staff member. --}}
            <div class="md:hidden space-y-3" data-balances-cards>
                @foreach ($rows as $r)
                    <div class="rounded-xl border border-neutral-200 p-3">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <p class="font-semibold">{{ $r['name'] }}</p>
                                <p class="text-xs text-neutral-500">{{ $r['staff']->job_title }}{{ $r['staff']->department ? ' · '.$r['staff']->department->name : '' }}</p>
                            </div>
                            @unless ($r['hasLogin'])<span class="shrink-0 rounded-full bg-neutral-100 px-2 py-0.5 text-[11px] font-semibold text-neutral-600">No login</span>@endunless
                        </div>
                        @if ($hasNoLimitType)<p class="text-xs text-neutral-600 mt-0.5">Unpaid taken: {{ $r['unpaid'] }} {{ Str::plural('day', $r['unpaid']) }}</p>@endif
                        @foreach ($r['cells'] as $c)
                            <div class="mt-2 border-t border-neutral-100 pt-2">
                                <div class="flex justify-between gap-2 text-sm">
                                    <span class="font-semibold">{{ $c['type']->name }}</span>
                                    <span class="tabular-nums font-semibold">{{ $c['remaining'] }} left @if ($c['low'])<span class="text-[11px] text-warning">· Low balance</span>@endif</span>
                                </div>
                                <p class="text-xs text-neutral-500 tabular-nums">Allocated <span class="{{ $c['default'] ? 'text-neutral-400' : '' }}">{{ $c['carried'] > 0 ? ($c['allocated'] - $c['carried']).' + '.$c['carried'].' carried' : $c['allocated'] }}</span> · taken {{ $c['used'] }} · pending {{ $c['pending'] }}</p>
                                <div class="mt-1">@include('hr.leave.partials.balance-actions', ['r' => $r, 'c' => $c, 'prefix' => 'c'])</div>
                            </div>
                        @endforeach
                    </div>
                @endforeach
            </div>
        @endif
    </x-card>
</x-app-layout>
