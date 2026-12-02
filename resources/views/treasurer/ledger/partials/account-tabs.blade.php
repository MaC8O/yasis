{{-- The account's two tabs: its lines and its change log. $account, $active ('lines' | 'changes'), $fy (optional). --}}
@php
    $tabs = [
        'lines' => ['Lines', route('treasurer.ledger.account', [$account, 'year' => $fy ?? null])],
        'changes' => ['Changes', route('treasurer.ledger.changes', $account)],
    ];
@endphp
<nav class="flex gap-1 border-b border-neutral-200" aria-label="Account" data-account-tabs>
    @foreach ($tabs as $key => [$label, $href])
        <a href="{{ $href }}" @if ($active === $key) aria-current="page" @endif
           class="inline-flex items-center min-h-[44px] px-4 -mb-px border-b-2 text-sm font-semibold {{ $active === $key ? 'border-brand text-brand' : 'border-transparent text-neutral-500 hover:text-ink' }}">{{ $label }}</a>
    @endforeach
</nav>
