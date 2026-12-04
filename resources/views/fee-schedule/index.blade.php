{{-- §10 fee schedule: the Treasurer edits and publishes it; Principal, VP and Registrar read it. --}}
@use('App\Support\Money')
@php
    $badge = ['treasurer' => 'Treasurer', 'principal' => 'Principal', 'vp_academic' => 'VP Academic', 'registrar' => 'Registrar'][$portal] ?? 'Staff';
    $flag = fn (?string $q) => $q ? '<span class="ml-1 rounded-full bg-tint-yellow text-tint-yellow-ink px-2 py-0.5 text-[11px] font-semibold whitespace-nowrap">'.e($q).'</span>' : '';
@endphp
<x-app-layout title="Fee Schedule" :subtitle="$readOnly
        ? 'The published fees for each grade, set by the Treasurer. Reference only: payments are recorded by the finance office.'
        : 'The fees for each grade and school year. Reference only: the ISMS never records payments. Families see a schedule once it is published.'"
    :badge="$badge" :role="$portal">

    <x-card>
        <form method="GET" class="flex flex-wrap items-end gap-4">
            <div>
                <label for="fs-year" class="block text-sm font-semibold mb-1">School year</label>
                <select id="fs-year" name="year" onchange="this.form.submit()" class="rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm min-h-[44px]">
                    @foreach ($years as $y)
                        <option value="{{ $y->id }}" @selected($year && $y->id === $year->id)>{{ $y->is_active ? $y->year_label.' (current)' : $y->listLabel() }}</option>
                    @endforeach
                </select>
            </div>
            @if ($schedule)
                <p class="text-sm {{ $schedule->isPublished() ? 'text-success' : 'text-warning' }}" data-publish-state>
                    @if ($schedule->isPublished())
                        Published {{ $schedule->published_at->format('j M Y') }}{{ $schedule->publishedBy ? ' by '.$schedule->publishedBy->name : '' }}. {{ $yearPlanned ? 'Families see it once '.$year->year_label.' becomes the current school year.' : 'Families see it.' }}
                    @else
                        Not published. Families don't see it yet.
                    @endif
                </p>
            @endif
        </form>
    </x-card>

    @if (! $schedule)
        <x-card title="No fee schedule for {{ $year?->year_label }}">
            @if ($readOnly)
                <p class="text-sm text-neutral-500">The Treasurer hasn't set this year's fees yet.</p>
            @elseif ($year)
                <form method="POST" action="{{ route('treasurer.fee-schedule.start', $year) }}">
                    @csrf
                    <p class="text-sm text-neutral-600 mb-3">Starting it copies the latest earlier year's amounts. It starts unpublished and without the earlier year's question flags; check every amount, then publish it.</p>
                    <button type="submit" class="w-full sm:w-auto bg-brand text-white font-semibold rounded-lg px-5 py-2.5 text-sm min-h-[44px] hover:bg-brand-dark">Start the schedule for {{ $year->year_label }}</button>
                </form>
            @endif
        </x-card>
    @else
        <x-card title="As on the school's fee sheet" subtitle="Grades with the same amount are grouped.">
            <div class="grid grid-cols-1 md:grid-cols-3 gap-5 text-sm" data-summary>
                @foreach (\App\Models\FeeScheduleItem::TYPES as $type => $label)
                    <div>
                        <h3 class="font-semibold mb-1">{{ $label }}{{ $type === 'deposit' ? ' (new students only)' : '' }}</h3>
                        <ul class="space-y-1">
                            @foreach ($summary[$type] ?? [] as $run)
                                <li class="flex justify-between gap-3">
                                    <span class="text-neutral-600">{{ $run['levels'] }}</span>
                                    <span class="tabular-nums font-semibold text-right">{{ Money::format($run['amount']) }} Ks
                                        @if ($type === 'tuition' && count($run['instalments']) > 1)
                                            <span class="block text-xs font-normal text-neutral-500">{{ count(array_unique($run['instalments'])) === 1
                                                ? count($run['instalments']).' instalments of '.Money::format($run['instalments'][0])
                                                : implode(' + ', array_map(fn ($a) => Money::format($a), $run['instalments'])) }}</span>
                                        @endif
                                    </span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endforeach
            </div>
            @php $firstTuition = $schedule->items->firstWhere('fee_type', 'tuition'); $firstYearly = $schedule->items->firstWhere('fee_type', 'yearly'); @endphp
            <p class="mt-4 text-xs text-neutral-500" data-due-months>
                Tuition instalments are due {{ $firstTuition ? $firstTuition->instalmentRows->map(fn ($r) => $r->due_month->format('F Y'))->implode(', ') : '—' }}.
                The yearly fee is due {{ $firstYearly?->due_month ? $firstYearly->due_month->format('F Y').', with the first instalment' : 'once' }}; the refundable deposit at registration, for new students only.
            </p>
        </x-card>

        <x-card :title="$readOnly ? 'Fees by grade' : 'Edit fees by grade'" subtitle="Whole kyats. Each grade's tuition instalments must add up to its tuition for the year.">
            @unless ($readOnly)
                <form method="POST" action="{{ route('treasurer.fee-schedule.update', $schedule) }}" data-fee-form>
                    @csrf @method('PUT')
            @endunless

            <div class="hidden sm:grid sm:grid-cols-[1.2fr_1fr_1fr_1fr] gap-3 border-b border-neutral-200 pb-2 text-xs font-semibold text-neutral-500">
                <span>Grade</span><span>Yearly fee</span><span>Tuition (year)</span><span>Deposit (new students)</span>
            </div>
            <div class="divide-y divide-neutral-100">
                @foreach ($levels as $level)
                    @php
                        $row = $items[$level->id] ?? collect();
                        $tuition = $row['tuition'] ?? null;
                    @endphp
                    <div class="py-3 text-sm" data-level="{{ $level->code }}">
                        <div class="grid grid-cols-2 sm:grid-cols-[1.2fr_1fr_1fr_1fr] gap-x-3 gap-y-2">
                            <div class="col-span-2 sm:col-span-1 font-semibold self-center">{{ $level->name }}</div>
                            @foreach (['yearly', 'tuition', 'deposit'] as $type)
                                @php $item = $row[$type] ?? null; @endphp
                                <div>
                                    <span class="sm:sr-only block text-xs text-neutral-500">{{ \App\Models\FeeScheduleItem::TYPES[$type] }}{{ $type === 'tuition' ? ' (year)' : '' }}</span>
                                    @if ($item)
                                        @if ($readOnly)
                                            <span class="tabular-nums">{{ Money::format($item->amount) }}</span>{!! $flag($item->pending_question) !!}
                                        @else
                                            <input type="number" min="0" step="1" required name="items[{{ $item->id }}][amount]" aria-label="{{ $level->name }} {{ \App\Models\FeeScheduleItem::TYPES[$type] }}"
                                                   value="{{ old('items.'.$item->id.'.amount', (int) $item->amount) }}" @if ($type === 'tuition') data-tuition @endif
                                                   class="w-full rounded-lg border border-neutral-200 bg-white px-2 py-2 text-sm tabular-nums min-h-[40px]">
                                            {!! $flag($item->pending_question) !!}
                                        @endif
                                    @else — @endif
                                </div>
                            @endforeach
                        </div>
                        @if ($tuition && $tuition->instalmentRows->isNotEmpty())
                            <div class="mt-2 rounded-lg bg-neutral-50 px-3 py-2" data-instalments="{{ $level->code }}">
                                <p class="text-xs font-semibold text-neutral-500 mb-1">Tuition instalments</p>
                                <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                                    @foreach ($tuition->instalmentRows as $inst)
                                        <label class="block">
                                            <span class="block text-xs text-neutral-500">{{ $inst->ordinal() }} · due {{ $inst->due_month->format('M Y') }}</span>
                                            @if ($readOnly)
                                                <span class="tabular-nums" data-instalment>{{ Money::format($inst->amount) }}</span>
                                            @else
                                                <input type="number" min="0" step="1" required name="instalments[{{ $inst->id }}]" data-instalment
                                                       value="{{ old('instalments.'.$inst->id, (int) $inst->amount) }}"
                                                       class="w-full rounded-lg border border-neutral-200 bg-white px-2 py-2 text-sm tabular-nums min-h-[40px]">
                                            @endif
                                        </label>
                                    @endforeach
                                </div>
                                @unless ($readOnly)
                                    <p class="mt-1 text-xs text-neutral-500" data-instalment-sum></p>
                                @endunless
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>

            @if ($pending)
                <div class="mt-4 rounded-xl border border-warning-line bg-warning-soft px-4 py-3 text-sm text-warning" data-pending>
                    <p class="font-semibold">Defaults waiting for the school's answer: {{ implode(', ', $pending) }}</p>
                    <p class="mt-0.5 text-xs">FQ6: the 2026-2027 instalment amounts. Until the school gives them, each grade's tuition is split equally over June, August, October and January. FQ5: KG1 tuition is 2,400,000 Ks as on the final fee sheet; the fee spreadsheet's Pre School rate gives 1,600,000 Ks.</p>
                    @unless ($readOnly)
                        <div class="mt-2 flex flex-wrap gap-x-6">
                            @foreach ($pending as $q)
                                <label class="flex items-center gap-2 min-h-[44px]">
                                    <input type="checkbox" name="confirmed[]" value="{{ $q }}" class="rounded border-neutral-300 text-brand"> Confirmed by the school ({{ $q }})
                                </label>
                            @endforeach
                        </div>
                    @endunless
                </div>
            @endif

            <div class="mt-5 border-t border-neutral-200 pt-4 grid gap-4 sm:grid-cols-2" data-fee-notes>
                <div>
                    <label for="fs-payment-note" class="block text-sm font-semibold mb-1">When fees are payable <span class="font-normal text-neutral-500">(shown to families)</span></label>
                    @if ($readOnly)
                        <p class="text-sm text-neutral-600">{{ $schedule->payment_note ?: '—' }}</p>
                    @else
                        <input id="fs-payment-note" type="text" name="payment_note" maxlength="255" value="{{ old('payment_note', $schedule->payment_note) }}"
                               class="w-full rounded-lg border border-neutral-200 bg-white px-3 py-2.5 text-sm">
                    @endif
                </div>
                <div>
                    <label for="fs-discounts" class="block text-sm font-semibold mb-1">Discounts <span class="font-normal text-neutral-500">(one per line; shown to families as text)</span></label>
                    @if ($readOnly)
                        <ul class="list-disc pl-5 text-sm text-neutral-600">
                            @forelse (\App\Services\FeeScheduleService::noteLines($schedule->discount_notes) as $note)<li>{{ $note }}</li>@empty<li>—</li>@endforelse
                        </ul>
                    @else
                        <textarea id="fs-discounts" name="discount_notes" rows="5" maxlength="2000"
                                  class="w-full rounded-lg border border-neutral-200 bg-white px-3 py-2.5 text-sm">{{ old('discount_notes', $schedule->discount_notes) }}</textarea>
                    @endif
                </div>
            </div>

            @unless ($readOnly)
                    <div class="mt-4 grid gap-3 sm:grid-cols-[1fr_auto] sm:items-end">
                        @if ($schedule->isPublished())
                            <div>
                                <label for="fs-reason" class="block text-sm font-semibold mb-1">Reason for the change <span class="font-normal text-neutral-500">(families can see this schedule; the reason goes in the audit log)</span></label>
                                <input id="fs-reason" type="text" name="reason" maxlength="255" value="{{ old('reason') }}" class="w-full rounded-lg border border-neutral-200 bg-white px-3 py-2.5 text-sm">
                            </div>
                        @else
                            <span></span>
                        @endif
                        <button type="submit" class="w-full sm:w-auto bg-brand text-white font-semibold rounded-lg px-5 py-2.5 text-sm min-h-[44px] hover:bg-brand-dark">Save fees</button>
                    </div>
                </form>

                <form method="POST" action="{{ route($schedule->isPublished() ? 'treasurer.fee-schedule.unpublish' : 'treasurer.fee-schedule.publish', $schedule) }}" class="mt-4 border-t border-neutral-200 pt-4">
                    @csrf
                    @if ($schedule->isPublished())
                        <button type="submit" class="w-full sm:w-auto border border-neutral-300 text-neutral-700 font-semibold rounded-lg px-5 py-2.5 text-sm min-h-[44px] hover:bg-neutral-50">Unpublish (hide from families)</button>
                    @else
                        <button type="submit" class="w-full sm:w-auto border border-brand text-brand font-semibold rounded-lg px-5 py-2.5 text-sm min-h-[44px] hover:bg-brand-soft">Publish to families</button>
                        <span class="block sm:inline sm:ml-3 mt-2 sm:mt-0 text-xs text-neutral-500">Save any changes first.</span>
                        @if ($yearPlanned)
                            <span class="block mt-2 text-xs text-neutral-600" data-planned-publish-note>{{ $year->year_label }} is a planned year: families see its schedule once it becomes the current school year, not before.</span>
                        @endif
                    @endif
                </form>
            @endunless
        </x-card>
    @endif

    @unless ($readOnly)
        <script>
            // Shows, as the Treasurer types, whether each grade's instalments add up to its tuition (the server checks it too).
            document.querySelectorAll('[data-level]').forEach((row) => {
                const tuition = row.querySelector('[data-tuition]');
                const parts = [...row.querySelectorAll('input[data-instalment]')];
                const out = row.querySelector('[data-instalment-sum]');
                if (!tuition || !out) return;
                const fmt = (n) => n.toLocaleString('en-US');
                const update = () => {
                    const sum = parts.reduce((t, i) => t + (parseInt(i.value, 10) || 0), 0);
                    const total = parseInt(tuition.value, 10) || 0;
                    out.textContent = sum === total ? 'Adds up to the tuition.' : 'Adds up to ' + fmt(sum) + ' Ks; the tuition is ' + fmt(total) + ' Ks.';
                    out.className = 'mt-1 text-xs ' + (sum === total ? 'text-neutral-500' : 'text-warning font-semibold');
                };
                [tuition, ...parts].forEach((i) => i.addEventListener('input', update));
                update();
            });
        </script>
    @endunless
</x-app-layout>
