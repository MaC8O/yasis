{{--
    Sun ledger statements, one card per financial year, newest first: what a family sees (T4: every
    line) and, read-only, leadership. $statements: SunFamilyStatement rows. $showHidden: list the
    lines the Treasurer hid by hand, marked (leadership with the policy switch on); otherwise they
    appear only as one "Adjustments" row. Never pass $showHidden for a family.

    The rows and their running balance come from App\Support\Sun\FamilyStatementRows (never Sun's
    own running balance). L16: the layout follows the school's Statement of Account (Date, Reference,
    Description, Debit, Credit, "Balance brought forward", "Balance as of"), plus the running balance.
--}}
@use('App\Support\LedgerFormat')
@use('App\Support\Sun\FamilyStatementRows')
@php
    $showHidden ??= false;
    $num = fn (?string $v) => $v === null ? '' : LedgerFormat::number($v);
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
                <p class="text-xs text-neutral-500">Fees follow the school's financial year, April to March (the school year runs June to March).</p>
            </div>
            <div class="text-right">
                <p class="text-xl font-bold tabular-nums {{ $tone }}">{{ LedgerFormat::family($c['closing']) }}</p>
                <p class="text-xs font-semibold {{ $tone }}" data-status>{{ $status }}</p>
            </div>
        </header>

        <div class="px-5 py-3 text-sm">
            {{-- L16: the school's Statement of Account (Date, Reference, Description, Debit, Credit), with the running Balance from 10a. --}}
            {{-- Tablet and up: a table. --}}
            <table class="hidden sm:table w-full" data-statement-table>
                <thead>
                    <tr class="text-left text-xs uppercase tracking-wide text-neutral-500 border-b border-neutral-200">
                        <th class="py-2 pr-3 font-semibold w-28">Date</th>
                        <th class="py-2 pr-3 font-semibold w-24">Reference</th>
                        <th class="py-2 pr-3 font-semibold">Description</th>
                        <th class="py-2 pl-3 font-semibold text-right">Debit (Ks)</th>
                        <th class="py-2 pl-3 font-semibold text-right">Credit (Ks)</th>
                        <th class="py-2 pl-3 font-semibold text-right">Balance (Ks)</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-neutral-100">
                    <tr class="bg-neutral-50" data-opening>
                        <td class="py-2 pr-3 whitespace-nowrap text-neutral-600">{{ FamilyStatementRows::broughtForwardDate($c) }}</td>
                        <td class="py-2 pr-3"></td>
                        <td class="py-2 pr-3 font-semibold">Balance brought forward</td>
                        <td class="py-2 pl-3"></td>
                        <td class="py-2 pl-3"></td>
                        <td class="py-2 pl-3 text-right tabular-nums font-semibold">{{ LedgerFormat::familyCell($c['opening']) }}</td>
                    </tr>
                    @foreach ($rows as $row)
                        <tr class="{{ $row['hidden'] ? 'bg-tint-yellow/40' : '' }}" data-row="{{ $row['kind'] }}" @if ($row['kind'] === 'adjustments') data-adjustments @endif>
                            <td class="py-1.5 pr-3 whitespace-nowrap text-neutral-600" data-date>{{ FamilyStatementRows::date($row) }}</td>
                            <td class="py-1.5 pr-3 whitespace-nowrap text-neutral-600" data-reference>{{ $row['reference'] }}</td>
                            <td class="py-1.5 pr-3">
                                {{ $row['description'] }}
                                @if ($row['hidden'])<span class="ml-1 text-[11px] font-semibold text-tint-yellow-ink">hidden from families</span>@endif
                            </td>
                            <td class="py-1.5 pl-3 text-right tabular-nums whitespace-nowrap">{{ $num($row['charged']) }}</td>
                            <td class="py-1.5 pl-3 text-right tabular-nums whitespace-nowrap text-success">{{ $num($row['credited']) }}</td>
                            <td class="py-1.5 pl-3 text-right tabular-nums whitespace-nowrap font-semibold" data-balance>{{ LedgerFormat::familyCell($row['balance']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr class="border-t-2 border-neutral-300 font-semibold">
                        <td class="py-2 pr-3" colspan="3">Totals</td>
                        <td class="py-2 pl-3 text-right tabular-nums" data-total-charged>{{ LedgerFormat::number($totals['charged']) }}</td>
                        <td class="py-2 pl-3 text-right tabular-nums text-success" data-total-credited>{{ LedgerFormat::number($totals['credited']) }}</td>
                        <td></td>
                    </tr>
                    <tr class="font-bold">
                        <td class="py-2 pr-3" colspan="5" data-balance-as-of>Balance as of {{ FamilyStatementRows::asOfDate($c, $statement->updated_at) }} · <span class="{{ $tone }}">{{ $status }}</span></td>
                        <td class="py-2 pl-3 text-right tabular-nums {{ $tone }}">{{ LedgerFormat::familyCell($c['closing']) }}</td>
                    </tr>
                </tfoot>
            </table>

            {{-- Phones: one card per line. --}}
            <div class="sm:hidden space-y-2" data-statement-cards>
                <div class="rounded-lg bg-neutral-50 px-3 py-2">
                    <span class="block text-xs text-neutral-500">{{ FamilyStatementRows::broughtForwardDate($c) }}</span>
                    <div class="flex justify-between gap-4">
                        <span class="font-semibold">Balance brought forward</span>
                        <span class="tabular-nums font-semibold">{{ LedgerFormat::familyCell($c['opening']) }}</span>
                    </div>
                </div>
                @foreach ($rows as $row)
                    <div class="rounded-lg border border-neutral-100 px-3 py-2 {{ $row['hidden'] ? 'bg-tint-yellow/40' : '' }}">
                        <div class="flex justify-between gap-3">
                            <span class="text-xs text-neutral-500">{{ FamilyStatementRows::date($row) }}{{ $row['reference'] ? ' · '.$row['reference'] : '' }}</span>
                            @if ($row['hidden'])<span class="text-[11px] font-semibold text-tint-yellow-ink">hidden from families</span>@endif
                        </div>
                        <p class="mt-0.5">{{ $row['description'] }}</p>
                        <dl class="mt-1 grid grid-cols-2 gap-x-3 text-xs">
                            @if ($row['charged'] !== null)
                                <dt class="text-neutral-500">Debit</dt><dd class="text-right tabular-nums">{{ $num($row['charged']) }}</dd>
                            @endif
                            @if ($row['credited'] !== null)
                                <dt class="text-neutral-500">Credit</dt><dd class="text-right tabular-nums text-success">{{ $num($row['credited']) }}</dd>
                            @endif
                            <dt class="text-neutral-500">Balance</dt><dd class="text-right tabular-nums font-semibold">{{ LedgerFormat::familyCell($row['balance']) }}</dd>
                        </dl>
                    </div>
                @endforeach
                <dl class="grid grid-cols-2 gap-x-3 gap-y-1 border-t border-neutral-200 pt-2 text-xs">
                    <dt class="text-neutral-500">Total debits</dt><dd class="text-right tabular-nums font-semibold">{{ LedgerFormat::number($totals['charged']) }}</dd>
                    <dt class="text-neutral-500">Total credits</dt><dd class="text-right tabular-nums font-semibold text-success">{{ LedgerFormat::number($totals['credited']) }}</dd>
                </dl>
            </div>

            {{-- Phones: the table's last row, as a line. --}}
            <p class="sm:hidden mt-3 border-t border-neutral-200 pt-3 font-bold {{ $tone }}" data-closing>
                <span data-balance-as-of-line>Balance as of {{ FamilyStatementRows::asOfDate($c, $statement->updated_at) }}: <span class="tabular-nums">{{ LedgerFormat::family($c['closing']) }}</span></span>
                · <span data-status-line>{{ $status }}</span>
            </p>
            <p class="mt-1 text-xs text-neutral-500">Amounts in Ks. "In credit" means paid in advance or overpaid.</p>
        </div>
    </section>
@empty
    <x-card>
        <p class="text-sm text-neutral-500" data-no-statements>No fee records have been published yet. The finance office publishes them after each update from the school's accounts.</p>
    </x-card>
@endforelse
