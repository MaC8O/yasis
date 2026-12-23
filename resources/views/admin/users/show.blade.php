{{-- A user's read-only profile ("Open full profile"). Changes are made on Edit User or from the panel. --}}
@php
    $u = $profileUser;
    $role = $u->roles->first()?->name;
@endphp
<x-app-layout :title="$u->name" :subtitle="($role ? \App\Support\RoleName::label($role) : 'No role').' · User #'.$u->id" badge="Admin" role="admin">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <a href="{{ route('admin.users.index', ['selected' => $u->id]) }}" class="tap text-sm font-semibold text-brand hover:underline" data-back-to-list>← User Management</a>
        <a href="{{ route('admin.users.edit', ['user' => $u, 'from' => 'profile']) }}" class="inline-flex items-center gap-1.5 rounded-lg bg-brand px-5 min-h-11 text-sm font-semibold text-white hover:bg-brand-dark" data-edit-user>
            <x-icon name="pencil" class="w-4 h-4" /> Edit
        </a>
    </div>

    <x-card data-user-profile>
        <div class="flex items-center gap-4">
            @if ($avatar = $u->avatarUrl())
                <img src="{{ $avatar }}" alt="{{ $u->name }}" class="w-20 h-20 rounded-full object-cover border border-neutral-200 shrink-0">
            @else
                <span aria-hidden="true" class="w-20 h-20 rounded-full bg-neutral-100 border border-neutral-200 text-neutral-500 font-bold text-2xl flex items-center justify-center shrink-0">{{ collect(explode(' ', $u->name))->map(fn ($w) => mb_substr($w, 0, 1))->take(2)->implode('') }}</span>
            @endif
            <div class="min-w-0">
                <p class="text-lg font-bold text-ink [overflow-wrap:anywhere]">{{ $u->name }}</p>
                <p class="text-sm text-neutral-500 [overflow-wrap:anywhere]">{{ $u->loginLabel() }}</p>
                <x-badge :color="$u->status === 'Active' ? 'green' : ($u->status === 'Pending' ? 'yellow' : 'pink')" class="mt-1 !px-2.5 !py-0.5 !text-xs">{{ $u->status }}</x-badge>
            </div>
        </div>
    </x-card>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 items-start">
        <section aria-label="Profile" class="bg-white rounded-2xl border border-neutral-200 overflow-hidden">
            <h2 class="px-4 py-3 font-bold text-ink">Profile</h2>
            @include('admin.users.partials.profile')
        </section>
        <div class="space-y-6">
            <section aria-label="Security" class="bg-white rounded-2xl border border-neutral-200 overflow-hidden">
                <h2 class="px-4 py-3 font-bold text-ink border-b border-neutral-100">Security</h2>
                @include('admin.users.partials.security')
            </section>
            <section aria-label="Activity" class="bg-white rounded-2xl border border-neutral-200 overflow-hidden">
                <h2 class="px-4 py-3 font-bold text-ink border-b border-neutral-100">Activity</h2>
                @include('admin.users.partials.activity')
            </section>
        </div>
    </div>
</x-app-layout>
