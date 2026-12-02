{{--
    Sun ledger statements, one card per financial year, newest first: what a family sees (T4: every
    line) and, read-only, leadership. $statements: SunFamilyStatement rows. $showHidden: list the
    lines the Treasurer hid by hand, marked (leadership with the policy switch on); otherwise they
    appear only as one "Adjustments" row. Never pass $showHidden for a family.

    The rows and their running balance come from App\Support\Sun\FamilyStatementRows (never Sun's
    own running balance). L16: the school may send its own statement format; only this template and
    documents/pdf/fee-statement.blade.php would change.
--}}
@use('App\Support\LedgerFormat')
@use('App\Support\Sun\FamilyStatementRows')
@php
    $showHidden ??= false;
    $num = fn (?string $v) => $v === null ? '' : number_format((float) $v, 2);
@endphp
@forelse ($statements as $statement)
    @php
        $c = $statement->content;
        $rows = FamilyStatementRows::rows($c, $showHidden);
        $totals = FamilyStatementRows::totals($rows);
        $status = $statement->status();
        $tone = ['Owing' => 'text-danger', 'Settled' => 'text-success', 'In credit' => 'text-brand'][$status];
    @endphp
    <section class="bg-white rounded-2xl border border-neutral-200 overflow-hidden" data-statement="{{ $c['year_label'] }}">
        <header class="flex flex-wrap items-baseline justify-between gap-2 px-5 py-4 border-b border-neutral-200">
            <div>
                <h2 class="text-lg font-bold text-ink">{{ $c['year_label'] }}</h2>
                <p class="text-xs text-neutral-500">School financial year, April to March</p>
            </div>
            <div class="text-right">
                <p class="text-xl font-bold tabular-nums {{ $tone }}">{{ LedgerFormat::money($c['closing']) }}</p>
                <p class="text-xs font-semibold {{ $tone }}" data-status>{{ $status }}</p>
            </div>
        </header>

        <div class="px-5 py-3 text-sm">
            {{-- Tablet and up: a table. --}}
            <table class="hidden sm:table w-full" data-statement-table>
                <thead>
                    <tr class="text-left text-xs uppercase tracking-wide text-neutral-500 border-b border-neutral-200">
                        <th class="py-2 pr-3 font-semibold w-24">Month</th>
                        <th class="py-2 pr-3 font-semibold">Description</th>
                        <th class="py-2 pl-3 font-semibold text-right">Charged</th>
                        <th class="py-2 pl-3 font-semibold text-right">Paid / credited</th>
                        <th class="py-2 pl-3 font-semibold text-right">Balance</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-neutral-100">
                    <tr class="bg-neutral-50" data-opening>
                        <td class="py-2 pr-3" colspan="4">Balance at the start of the year</td>
                        <td class="py-2 pl-3 text-right tabular-nums font-semibold">{{ LedgerFormat::money($c['opening']) }}</td>
                    </tr>
                    @foreach ($rows as $row)
                        <tr class="{{ $row['hidden'] ? 'bg-tint-yellow/40' : '' }}" data-row="{{ $row['kind'] }}" @if ($row['kind'] === 'adjustments') data-adjustments @endif>
                            <td class="py-1.5 pr-3 whitespace-nowrap text-neutral-600">{{ \Illuminate\Support\Carbon::parse($row['month'])->format('M Y') }}</td>
                            <td class="py-1.5 pr-3">
                                {{ $row['description'] }}
                                @if ($row['hidden'])<span class="ml-1 text-[11px] font-semibold text-tint-yellow-ink">hidden from families</span>@endif
                            </td>
                            <td class="py-1.5 pl-3 text-right tabular-nums whitespace-nowrap">{{ $num($row['charged']) }}</td>
                            <td class="py-1.5 pl-3 text-right tabular-nums whitespace-nowrap text-success">{{ $num($row['credited']) }}</td>
                            <td class="py-1.5 pl-3 text-right tabular-nums whitespace-nowrap font-semibold" data-balance>{{ LedgerFormat::money($row['balance']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

            {{-- Phones: one card per line. --}}
            <div class="sm:hidden space-y-2" data-statement-cards>
                <div class="flex justify-between gap-4 rounded-lg bg-neutral-50 px-3 py-2">
                    <span class="text-neutral-600">Balance at the start of the year</span>
                    <span class="tabular-nums font-semibold">{{ LedgerFormat::money($c['opening']) }}</span>
                </div>
                @foreach ($rows as $row)
                    <div class="rounded-lg border border-neutral-100 px-3 py-2 {{ $row['hidden'] ? 'bg-tint-yellow/40' : '' }}">
                        <div class="flex justify-between gap-3">
                            <span class="text-xs text-neutral-500">{{ \Illuminate\Support\Carbon::parse($row['month'])->format('M Y') }}</span>
                            @if ($row['hidden'])<span class="text-[11px] font-semibold text-tint-yellow-ink">hidden from families</span>@endif
                        </div>
                        <p class="mt-0.5">{{ $row['description'] }}</p>
                        <dl class="mt-1 grid grid-cols-2 gap-x-3 text-xs">
                            @if ($row['charged'] !== null)
                                <dt class="text-neutral-500">Charged</dt><dd class="text-right tabular-nums">{{ $num($row['charged']) }}</dd>
                            @endif
                            @if ($row['credited'] !== null)
                                <dt class="text-neutral-500">Paid / credited</dt><dd class="text-right tabular-nums text-success">{{ $num($row['credited']) }}</dd>
                            @endif
                            <dt class="text-neutral-500">Balance</dt><dd class="text-right tabular-nums font-semibold">{{ LedgerFormat::money($row['balance']) }}</dd>
                        </dl>
                    </div>
                @endforeach
            </div>

            <dl class="mt-3 grid grid-cols-2 sm:grid-cols-3 gap-x-6 gap-y-1 border-t border-neutral-200 pt-3">
                <div><dt class="text-xs text-neutral-500">Charged this year</dt><dd class="tabular-nums font-semibold" data-total-charged>{{ number_format((float) $totals['charged'], 2) }}</dd></div>
                <div><dt class="text-xs text-neutral-500">Paid / credited this year</dt><dd class="tabular-nums font-semibold text-success" data-total-credited>{{ number_format((float) $totals['credited'], 2) }}</dd></div>
                <div class="col-span-2 sm:col-span-1"><dt class="text-xs text-neutral-500">Balance at the end of the year</dt><dd class="tabular-nums font-bold {{ $tone }}" data-closing>{{ LedgerFormat::money($c['closing']) }} · {{ $status }}</dd></div>
            </dl>
        </div>
    </section>
@empty
    <x-card>
        <p class="text-sm text-neutral-500" data-no-statements>No fee records have been published yet. The finance office publishes them after each update from the school's accounts.</p>
    </x-card>
@endforelse
