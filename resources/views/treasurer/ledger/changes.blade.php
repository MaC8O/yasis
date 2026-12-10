{{-- Every change to one Sun ledger account, newest first. Treasurer only, read-only (App\Services\Sun\SunAccountHistory). --}}
<x-app-layout :title="'Account '.$account->code" :subtitle="$account->name_as_printed.' · Changes'" badge="Treasurer" role="treasurer">
    <a href="{{ route('treasurer.ledger.accounts') }}" class="inline-flex items-center min-h-[44px] text-sm font-semibold text-brand hover:underline">← Ledger Accounts</a>

    @include('treasurer.ledger.partials.account-tabs', ['account' => $account, 'active' => 'changes'])

    <x-card title="Changes" subtitle="Everything that changed this account, newest first: imports, reverts, your changes to a line, links, reviews and publishing. Amounts come from Sun and can't be edited here.">
        @if ($events->isEmpty())
            <p class="text-sm text-neutral-400">No changes recorded.</p>
        @else
            <ol class="divide-y divide-neutral-100" data-changes>
                @foreach ($events as $event)
                    <li class="py-3 text-sm" data-change="{{ $event['kind'] }}">
                        <div class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
                            <p class="font-semibold text-ink">{{ $event['title'] }}</p>
                            <p class="text-xs text-neutral-500 whitespace-nowrap">
                                {{ $event['at']->format('j M Y, H:i') }} · <span data-who>{{ $event['who'] ?? 'by the import' }}</span>
                            </p>
                        </div>
                        @if ($event['items'])
                            <ul class="mt-1.5 space-y-1 text-xs text-neutral-700">
                                @foreach ($event['items'] as $item)
                                    <li>
                                        <span class="font-medium">{{ $item['label'] }}</span>@if (isset($item['from'])): <span class="text-neutral-500 line-through decoration-neutral-300">{{ $item['from'] }}</span> → <span data-to>{{ $item['to'] }}</span>@elseif (($item['value'] ?? '') !== ''): <span class="tabular-nums">{{ $item['value'] }}</span>@endif
                                        @if (isset($item['changes']))
                                            <ul class="mt-0.5 ml-4 list-disc space-y-0.5 text-neutral-600">
                                                @foreach ($item['changes'] as $change)
                                                    <li>{{ $change['label'] }}@if (isset($change['from'])): <span class="text-neutral-500 line-through decoration-neutral-300">{{ $change['from'] }}</span> → <span data-to>{{ $change['to'] }}</span>@elseif (($change['value'] ?? '') !== ''): {{ $change['value'] }}@endif</li>
                                                @endforeach
                                            </ul>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </li>
                @endforeach
            </ol>
        @endif
    </x-card>
</x-app-layout>
