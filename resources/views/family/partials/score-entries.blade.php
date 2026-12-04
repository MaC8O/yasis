<ul class="divide-y divide-neutral-100 text-sm">
    @foreach ($entries as $entry)
        <li class="py-2.5">
            <p class="flex justify-between gap-2"><span class="font-semibold">{{ $entry->type }} · {{ $entry->created_at->format('j M Y') }}</span>
                <span class="font-semibold tabular-nums {{ $entry->isDeduction() ? 'text-danger' : 'text-success' }}">{{ $entry->isDeduction() ? '−' : '+' }}{{ $entry->points_applied }}</span></p>
            <p class="text-neutral-600">{{ $entry->reason }} <span class="text-xs text-neutral-400">· score {{ $entry->score_before }} → {{ $entry->score_after }}</span></p>
        </li>
    @endforeach
</ul>
