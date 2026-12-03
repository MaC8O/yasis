{{--
    §10: this year's published fees for the child's grade, for guardians and students. $card from
    FeeScheduleService::familyCard(). The schedule only: no paid, unpaid or overdue status per
    instalment (the Sun ledger doesn't say which instalment a payment was for); the family's actual
    position is the balance on the fee statement on the same page.
--}}
@use('App\Support\Money')
@if ($card)
    <x-card :title="$card['year'].' fees for '.$card['grade']" subtitle="The school's published fee schedule." data-fee-card>
        <dl class="divide-y divide-neutral-100 text-sm">
            @foreach ($card['lines'] as $type => $line)
                <div class="py-3" data-fee-line="{{ $type }}">
                    <div class="flex flex-col sm:flex-row sm:items-baseline sm:justify-between gap-1">
                        <dt>
                            <span class="font-semibold">{{ $line['label'] }}</span>
                            <span class="block text-xs text-neutral-500">
                                @if ($type === 'tuition')
                                    For the school year{{ count($line['instalments']) > 1 ? ', in '.count($line['instalments']).' instalments' : '' }}
                                @elseif ($type === 'yearly')
                                    Once a year{{ $line['due_month'] ? ', due '.$line['due_month']->format('F Y').' with the first instalment' : '' }}
                                @else
                                    Once, at registration{{ $line['new_students_only'] ? ', new students only' : '' }}
                                @endif
                            </span>
                        </dt>
                        <dd class="sm:text-right font-bold tabular-nums">{{ Money::format($line['amount']) }} Ks</dd>
                    </div>
                    @if ($type === 'tuition' && count($line['instalments']) > 1)
                        <ul class="mt-2 space-y-1 text-xs" data-instalments>
                            @foreach ($line['instalments'] as $inst)
                                <li class="flex justify-between gap-3">
                                    <span class="text-neutral-600">{{ $inst['ordinal'] }} instalment · due {{ $inst['due_month']->format('F Y') }}</span>
                                    <span class="tabular-nums">{{ Money::format($inst['amount']) }} Ks</span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            @endforeach
        </dl>
        @if (count($card['payments'] ?? []) > 1)
            {{-- L12: what to pay and when; the yearly fee is paid with the first instalment. --}}
            <div class="mt-3 border-t border-neutral-100 pt-3" data-payments>
                <p class="text-sm font-semibold">When to pay</p>
                <ul class="mt-1 divide-y divide-neutral-100 text-sm">
                    @foreach ($card['payments'] as $p)
                        <li class="py-2 flex flex-col sm:flex-row sm:justify-between gap-0.5" data-payment="{{ $loop->iteration }}">
                            <span>{{ $p['due_month']->format('F Y') }}{{ $p['first'] ? ', on registration day' : '' }}</span>
                            <span class="sm:text-right">
                                <span class="font-semibold tabular-nums">{{ Money::format($p['total']) }} Ks</span>
                                <span class="block text-xs text-neutral-500">{{ $p['yearly'] !== null ? 'yearly fee '.Money::format($p['yearly']).' + tuition '.Money::format($p['tuition']) : 'tuition' }}</span>
                            </span>
                        </li>
                    @endforeach
                </ul>
                <p class="mt-1 text-xs text-neutral-500">The refundable deposit, for new students only, is paid separately at registration.</p>
            </div>
        @endif
        <ul class="mt-3 list-disc pl-5 text-xs text-neutral-500 space-y-1">
            @if ($card['payment_note'])<li data-payment-note>{{ $card['payment_note'] }}</li>@endif
            <li>Payment is preferably made at the school in cash, by MMQR, or by bank transfer to the school's accounts.</li>
        </ul>
        @if ($card['discount_notes'])
            <div class="mt-3 border-t border-neutral-100 pt-3" data-discount-notes>
                <p class="text-xs font-semibold text-neutral-600">Discounts</p>
                <ul class="mt-1 list-disc pl-5 text-xs text-neutral-500 space-y-0.5">
                    @foreach ($card['discount_notes'] as $note)<li>{{ $note }}</li>@endforeach
                </ul>
            </div>
        @endif
    </x-card>
@endif
