{{-- Activity details, in the User Management panel and on the user's profile page. Needs panelData(). --}}
@php
    $u = $profileUser;
@endphp
<ol class="px-4 py-3 space-y-3 text-sm">
    @forelse ($actionsBy as $log)
        <li class="flex gap-3">
            <span class="mt-1.5 w-2 h-2 rounded-full bg-brand shrink-0" aria-hidden="true"></span>
            <div class="min-w-0 flex-1">
                <p class="text-ink">{{ $log->action }}</p>
                <p class="text-xs text-neutral-500">
                    {{ $log->category }} · <span title="{{ $log->created_at?->format('j M Y, H:i') }}">{{ $log->created_at?->diffForHumans() }}</span>
                </p>
            </div>
        </li>
    @empty
        <li class="text-neutral-400">This user hasn't performed any recorded actions yet.</li>
    @endforelse
</ol>
@if ($actionsByCount > $actionsBy->count())
    <p class="px-4 pb-3 text-xs text-neutral-500">
        Showing the latest {{ $actionsBy->count() }} of {{ number_format($actionsByCount) }} —
        <a href="{{ route('admin.audit-logs.index', ['search' => $u->name]) }}" class="font-semibold text-brand hover:underline">open in Audit Logs</a>
    </p>
@endif
