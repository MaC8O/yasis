{{-- Security details, in the User Management panel and on the user's profile page. Needs panelData(). --}}
@php
    $u = $profileUser;
    $statusColor = $u->status === 'Active' ? 'green' : ($u->status === 'Pending' ? 'yellow' : 'pink');
    $dl = 'divide-y divide-neutral-100 text-sm';
    $dt = 'text-neutral-500 shrink-0';
    $dd = 'text-right text-ink font-medium min-w-0 break-words';
    $group = 'px-4 pt-3 pb-1 text-[11px] font-bold uppercase tracking-wider text-neutral-400 bg-neutral-50 border-y border-neutral-100';
@endphp
<dl class="{{ $dl }}">
    <div class="flex justify-between items-center gap-4 px-4 py-2"><dt class="{{ $dt }}">Account status</dt><dd><x-badge :color="$statusColor" class="!px-2.5 !py-0.5 !text-xs">{{ $u->status }}</x-badge></dd></div>
    <div class="flex justify-between gap-4 px-4 py-2"><dt class="{{ $dt }}">Password</dt><dd class="{{ $dd }}">{{ $u->status === 'Pending' ? 'Not yet set (setup link sent)' : ($u->must_reset_password ? 'Must reset on next sign-in' : 'Set') }}</dd></div>
    <div class="flex justify-between gap-4 px-4 py-2">
        <dt class="{{ $dt }}">Failed sign-ins</dt>
        <dd class="{{ $dd }} tabular-nums {{ $u->failed_login_attempts ? 'text-warning' : '' }}">{{ (int) $u->failed_login_attempts }} / {{ $lockoutThreshold }}</dd>
    </div>
    <div class="flex justify-between gap-4 px-4 py-2"><dt class="{{ $dt }}">Locked until</dt><dd class="{{ $dd }} {{ $u->isLocked() ? 'text-danger' : '' }}">{{ $u->isLocked() ? $u->locked_until->format('j M Y, H:i') : 'Not locked' }}</dd></div>
    <div class="flex justify-between gap-4 px-4 py-2"><dt class="{{ $dt }}">Last sign-in</dt><dd class="{{ $dd }}">{{ $u->last_login_at?->format('j M Y, H:i') ?? 'Never' }}</dd></div>
    <div class="flex justify-between gap-4 px-4 py-2"><dt class="{{ $dt }}">Email verified</dt><dd class="{{ $dd }}">{{ $u->email_verified_at?->format('j M Y') ?? 'No' }}</dd></div>
</dl>

<p class="{{ $group }}">Changes to this account</p>
<ol class="px-4 py-3 space-y-3 text-sm">
    @forelse ($accountHistory as $log)
        <li class="flex gap-3">
            <span class="mt-1.5 w-2 h-2 rounded-full bg-gold shrink-0" aria-hidden="true"></span>
            <div class="min-w-0">
                <p class="text-ink">{{ $log->action }}</p>
                <p class="text-xs text-neutral-500">by {{ $log->user?->name ?? 'System' }} · {{ $log->created_at?->diffForHumans() }}</p>
            </div>
        </li>
    @empty
        <li class="text-neutral-400">No administrative changes recorded.</li>
    @endforelse
</ol>
