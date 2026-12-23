@inject('accounts', 'App\Services\UserAccountService')
<x-app-layout title="User Management" subtitle="Create, edit, deactivate/reactivate accounts and assign roles." badge="Admin" role="admin">
    @php $unlinkedCount = \App\Http\Controllers\Admin\FamilySignInController::unlinkedAccounts()->count(); @endphp
    @if ($unlinkedCount > 0)
        <div class="mb-4 rounded-xl border border-warning/30 bg-tint-yellow text-tint-yellow-ink px-4 py-3 text-sm" data-unlinked-notice>
            {{ $unlinkedCount }} student or guardian account(s) have no record behind them.
            <a href="{{ route('admin.users.family') }}" class="font-semibold underline">Link or deactivate them</a>.
        </div>
    @endif
    {{-- User Management PR B: the page's actions in their own row; Add user is the one filled button. --}}
    @php $outline = 'inline-flex items-center gap-2 whitespace-nowrap border border-neutral-300 bg-white text-neutral-700 font-semibold rounded-lg px-4 py-2.5 text-sm hover:bg-neutral-50 transition-colors'; @endphp
    <div class="flex flex-wrap items-center gap-2" data-user-actions>
        <a href="{{ route('admin.users.create') }}" class="inline-flex items-center gap-2 whitespace-nowrap bg-brand text-white font-semibold rounded-lg px-4 py-2.5 text-sm hover:bg-brand-dark transition-colors" data-add-user>
            <x-icon name="user-plus" class="w-4 h-4" /> Add user
        </a>
        <a href="{{ route('admin.users.import') }}" class="{{ $outline }}"><x-icon name="upload" class="w-4 h-4 text-neutral-500" /> Bulk import</a>
        <a href="{{ route('admin.users.family') }}" class="{{ $outline }}" data-family-link><x-icon name="users" class="w-4 h-4 text-neutral-500" /> Student &amp; parent sign-ins</a>
    </div>

    <x-card>
        {{-- The role and "Show" apply when changed; the search runs on Enter or with Search. --}}
        <form method="GET" class="grid grid-cols-1 sm:grid-cols-[minmax(0,1fr)_11rem_6rem_auto] gap-3 items-end" role="search" aria-label="Find users">
            <div>
                <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-sm font-semibold mb-1">Search users</label>
                <input id="{{ $__fid }}" type="search" name="search" value="{{ $filters['search'] ?? '' }}" placeholder="Name or e-mail"
                    class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
            </div>
            <div>
                <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-sm font-semibold mb-1">Role</label>
                <select id="{{ $__fid }}" name="role" onchange="this.form.submit()" class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
                    <option value="">All roles</option>
                    @foreach ($roles as $role)
                        <option value="{{ $role }}" @selected(($filters['role'] ?? '') === $role)>{{ \App\Support\RoleName::label($role) }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-sm font-semibold mb-1">Show</label>
                <select id="{{ $__fid }}" name="per_page" onchange="this.form.submit()" class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
                    @foreach (\App\Support\PerPage::OPTIONS as $value)
                        <option value="{{ $value }}" @selected((string) request('per_page', '15') === (string) $value)>{{ $value }}</option>
                    @endforeach
                    <option value="all" @selected(request('per_page') === 'all')>All</option>
                </select>
            </div>
            <div class="flex items-center gap-3">
                <button type="submit" class="whitespace-nowrap border border-neutral-300 bg-white text-neutral-700 font-semibold rounded-lg px-4 py-2.5 text-sm hover:bg-neutral-50 transition-colors" data-search-button>Search</button>
                @if (filled($filters['search'] ?? null) || filled($filters['role'] ?? null))
                    <a href="{{ route('admin.users.index', array_filter(['per_page' => request('per_page')])) }}" class="tap text-sm font-semibold text-brand hover:underline" data-clear-filters>Clear</a>
                @endif
            </div>
        </form>
    </x-card>

    <div x-data="masterDetail({{ $panel['profileUser']->id ?? 'null' }})"
         class="grid grid-cols-1 xl:grid-cols-[minmax(0,1fr)_380px] gap-6 items-start">
        {{-- Master list --}}
        <div class="bg-white rounded-2xl border border-neutral-200 overflow-hidden">
            <div class="flex items-center justify-between gap-3 px-4 py-2.5 border-b border-neutral-200 bg-neutral-50">
                <p class="flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-neutral-500">
                    <x-icon name="users" class="w-4 h-4" /> Users
                    <span class="rounded-full bg-neutral-200 text-neutral-700 px-2 py-0.5 text-[11px] tabular-nums">{{ $users->total() }}</span>
                </p>
                <p class="text-[11px] text-neutral-400 hidden sm:block">Click to view · double-click to open full profile</p>
            </div>
            {{-- relative: keeps the absolutely-positioned sr-only header label inside the scroller,
                 otherwise it escapes and widens the whole page on phones. --}}
            <div class="relative overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="text-left text-[11px] uppercase tracking-wider text-neutral-500 border-b border-neutral-200">
                            <th class="py-2 pl-4 pr-2 font-semibold">Name</th>
                            <th class="py-2 px-2 font-semibold">ID / Email</th>
                            <th class="py-2 px-2 font-semibold">Role</th>
                            <th class="py-2 px-2 font-semibold">Status</th>
                            <th class="py-2 pl-2 pr-4"><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($users as $user)
                            <tr @click="select({{ $user->id }}, '{{ route('admin.users.panel', $user) }}')"
                                @dblclick="open('{{ route('admin.users.edit', $user) }}')"
                                :class="selected === {{ $user->id }} ? 'bg-brand-soft shadow-[inset_3px_0_0_var(--color-brand)]' : 'hover:bg-neutral-50'"
                                class="border-b border-neutral-100 last:border-0 cursor-pointer select-none transition-colors">
                                <td class="py-2 pl-4 pr-2">
                                    <div class="flex items-center gap-2.5">
                                        @if ($avatar = $user->avatarUrl())
                                            <img src="{{ $avatar }}" alt=""
                                                class="w-8 h-8 rounded-full object-cover border border-neutral-200 shrink-0">
                                        @else
                                            <span class="w-8 h-8 rounded-full bg-gold text-neutral-900 font-bold text-[10px] flex items-center justify-center shrink-0">
                                                {{ collect(explode(' ', $user->name))->map(fn ($w) => mb_substr($w, 0, 1))->take(2)->implode('') }}
                                            </span>
                                        @endif
                                        <button type="button" class="text-left font-medium text-ink hover:underline"
                                                :aria-pressed="selected === {{ $user->id }}">{{ $user->name }}</button>
                                    </div>
                                </td>
                                <td class="py-2 px-2 text-neutral-500 max-w-[16rem] [overflow-wrap:anywhere]">{{ $user->staffProfile?->staff_id_number ?? $user->email ?? ($user->login_phone ? 'phone '.$user->login_phone : '—') }}</td>
                                <td class="py-2 px-2">{{ \App\Support\RoleName::label($user->roles->first()?->name ?? '—') }}</td>
                                <td class="py-2 px-2 whitespace-nowrap">
                                    <span class="inline-flex items-center gap-1.5 text-xs font-medium {{ $user->status === 'Active' ? 'text-success' : ($user->status === 'Pending' ? 'text-warning' : 'text-danger') }}">
                                        <span class="w-2 h-2 rounded-full bg-current" aria-hidden="true"></span>{{ $user->status }}
                                    </span>
                                    @if ($user->isLocked())
                                        <span class="ml-1 text-xs font-semibold text-danger">· Locked</span>
                                    @endif
                                </td>
                                @php($blocker = $accounts->reactivationBlocker($user))
                                <td class="py-2 pl-2 pr-4 text-right whitespace-nowrap" @click.stop @dblclick.stop>
                                    @if ($user->status === 'Pending' && ! $blocker)
                                        <form method="POST" action="{{ route('admin.users.activate', $user) }}" class="inline-block mr-3"
                                              data-confirm="Activate {{ $user->name }} now? A temporary password will be shown once, on the next page. They must change it at first sign-in."
                                              onsubmit="return confirm(this.dataset.confirm);">
                                            @csrf
                                            <button type="submit" class="tap text-xs font-semibold text-brand hover:underline">Activate</button>
                                        </form>
                                    @endif
                                    @if (in_array($user->status, ['Active', 'Pending'], true) && $user->id !== auth()->id())
                                        <form method="POST" action="{{ route('admin.users.deactivate', $user) }}" class="inline-block"
                                              data-confirm="Deactivate {{ $user->name }}? They will no longer be able to sign in. The account is kept and can be reactivated."
                                              onsubmit="return confirm(this.dataset.confirm);">
                                            @csrf
                                            <button type="submit" class="tap text-xs font-semibold text-danger hover:underline">Deactivate</button>
                                        </form>
                                    @elseif ($user->status === 'Inactive' && $blocker)
                                        <span class="text-xs text-neutral-500" title="{{ $blocker === 'Erased account' ? 'Erased under a data-erasure request; it cannot be reactivated.' : 'An HR staff record without portal access. Edit the account to set a role and real e-mail first.' }}">{{ $blocker }}</span>
                                    @elseif ($user->status === 'Inactive')
                                        <form method="POST" action="{{ route('admin.users.reactivate', $user) }}">
                                            @csrf
                                            <button type="submit" class="tap text-xs font-semibold text-brand hover:underline">Reactivate</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="py-6 px-4 text-neutral-400">No users found.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="px-4 py-3 border-t border-neutral-200 bg-neutral-50 text-xs">{{ $users->links() }}</div>
        </div>

        {{-- Detail panel --}}
        {{-- ALL-1: on a phone, once a user is chosen, their details sit above the list (and the tap scrolls to them). --}}
        <div x-ref="panel" class="xl:order-none xl:sticky xl:top-6 scroll-mt-6 transition-opacity" :class="[loading && 'opacity-50 pointer-events-none', chosen && 'order-first', selected === null && 'hidden xl:block']" aria-live="polite" data-user-panel>
            @if ($panel)
                @include('admin.users.panel', $panel)
            @else
                <div class="bg-white rounded-2xl border border-dashed border-neutral-300 px-6 py-12 text-center text-sm text-neutral-400">
                    No user selected.
                </div>
            @endif
        </div>
    </div>


    {{-- ADM-2: an irreversible tool, folded at the end of the page (moving it to its own page is in Future Works). --}}
    <details class="group" data-retention-fold @if (old('subject_type')) open @endif>
        <summary class="cursor-pointer inline-flex items-center min-h-[44px] px-1 text-sm font-semibold text-danger">Data Retention: erase a student's or guardian's personal data</summary>
    <x-card title="Data Retention" subtitle="Action an erasure/retention request against a named student or guardian. PII is scrubbed and portal access revoked — history is retained anonymized, never hard-deleted. Every action is audited.">
        <form method="POST" action="{{ route('admin.retention-actions.store') }}" x-data="{ type: '{{ old('subject_type', 'student') }}' }"
              onsubmit="return confirm('Erase this record? PII will be scrubbed and portal access revoked. This cannot be undone.');"
              class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 items-start">
            @csrf
            <div>
                <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-sm font-semibold mb-1">Subject</label>
                <select id="{{ $__fid }}" name="subject_type" x-model="type" class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
                    <option value="student">Student</option>
                    <option value="guardian">Guardian</option>
                </select>
            </div>
            <div>
                <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-sm font-semibold mb-1" x-text="type === 'student' ? 'Student ID' : 'Guardian e-mail, phone or record number'"></label>
                <input id="{{ $__fid }}" type="text" name="identifier" value="{{ old('identifier') }}" required aria-describedby="retention-identifier-errors"
                       x-bind:placeholder="type === 'student' ? 'YAS-2026-0001' : 'guardian@example.com, 09 400 111 222 or G-123'"
                       class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
            </div>
            <div>
                <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-sm font-semibold mb-1">Reason (required, audited)</label>
                <input id="{{ $__fid }}" type="text" name="reason" value="{{ old('reason') }}" required maxlength="200"
                       placeholder="e.g. Family erasure request, retention period lapsed"
                       class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
            </div>
            <x-own-password id="retention-password" :errors="old('subject_type') ? $errors->get('current_password') : []" />
            <div class="sm:col-span-2 lg:col-span-4 flex flex-wrap items-center gap-x-4 gap-y-2">
                <button type="submit" class="bg-danger text-white font-semibold rounded-lg px-5 py-2.5 text-sm min-h-[44px] hover:bg-danger-dark transition-colors">Erase record</button>
                <div id="retention-identifier-errors"><x-field-errors :messages="array_merge($errors->get('subject_type'), $errors->get('identifier'), $errors->get('reason'))" /></div>
            </div>
        </form>
    </x-card>
    </details>
</x-app-layout>
