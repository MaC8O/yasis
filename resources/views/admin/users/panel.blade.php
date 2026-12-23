{{--
    User profile detail panel (master-detail on User Management). Rendered inline on first
    load and re-fetched from admin.users.panel whenever another row is selected.
--}}
@php
    $u = $profileUser;
    $role = $u->roles->first()?->name;
    $roleLabel = $role ? \App\Support\RoleName::label($role) : 'No role';
    $staff = $u->staffProfile;
    $initials = collect(explode(' ', $u->name))->map(fn ($w) => mb_substr($w, 0, 1))->take(2)->implode('');
    $identifier = $staff?->staff_id_number ?? $u->student?->student_id_number;
    $department = $staff?->department?->name ?? $u->student?->department?->name;
    $statusColor = $u->status === 'Active' ? 'green' : ($u->status === 'Pending' ? 'yellow' : 'pink');
    $isSelf = $u->id === auth()->id();
    // Erased accounts and HR records without portal access: no Activate / Reactivate (server-enforced too).
    $blocker = app(\App\Services\UserAccountService::class)->reactivationBlocker($u);

    // Drops rows whose value is false (fields that don't apply to this user).
    $rows = fn (array $pairs) => collect($pairs)->filter(fn ($v) => $v !== false);
@endphp

<section aria-label="User information" x-data="{ tab: 'profile' }"
         class="bg-white rounded-2xl border border-neutral-200 overflow-hidden">

    {{-- Panel title bar --}}
    <div class="flex items-center justify-between gap-3 px-4 py-2.5 border-b border-neutral-200 bg-neutral-50">
        <p class="flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-neutral-500">
            <x-icon name="info" class="w-4 h-4" /> Information
        </p>
        <span class="text-[11px] text-neutral-400 tabular-nums">User #{{ $u->id }}</span>
    </div>

    {{-- User Management PR B: a white header (photo, name, full e-mail, role and status), then the actions. --}}
    <div class="flex items-start gap-4 px-4 pt-4 pb-3">
        <a href="{{ route('admin.users.edit', $u) }}" class="group relative shrink-0 rounded-full" title="Change photo">
            @if ($avatar = $u->avatarUrl())
                <img src="{{ $avatar }}" alt="" class="w-16 h-16 rounded-full object-cover border border-neutral-200">
            @else
                <span class="w-16 h-16 rounded-full bg-neutral-100 border border-neutral-200 text-neutral-500 font-bold text-xl flex items-center justify-center">{{ $initials }}</span>
            @endif
            <span class="absolute inset-0 rounded-full bg-ink/55 text-white flex items-center justify-center opacity-0 group-hover:opacity-100 group-focus-visible:opacity-100 transition-opacity">
                <x-icon name="camera" class="w-5 h-5" />
            </span>
        </a>
        <div class="min-w-0 flex-1">
            <p class="text-lg font-bold text-ink leading-tight [overflow-wrap:anywhere]">{{ $u->name }}</p>
            {{-- The whole address, wrapped wherever it must: never cut off. --}}
            <p class="text-sm text-neutral-500 [overflow-wrap:anywhere]" data-panel-login>{{ $u->loginLabel() }}</p>
            @if ($identifier)
                <p class="mt-1 text-base font-bold text-ink tabular-nums">{{ $identifier }}</p>
            @endif
            @if ($department)
                <p class="text-sm text-neutral-600">{{ $department }}</p>
            @endif
            <div class="mt-2 flex flex-wrap items-center gap-1.5">
                <span class="inline-flex items-center gap-1 rounded-full bg-gold/15 text-ink px-2.5 py-0.5 text-xs font-semibold" data-role-badge>
                    <x-icon :name="$staff ? 'briefcase' : ($u->student ? 'student' : 'users')" class="w-3.5 h-3.5 text-gold-dark" /> {{ $roleLabel }}
                </span>
                <x-badge :color="$statusColor">{{ $u->status }}</x-badge>
            </div>
        </div>
    </div>

    @php
        $btn = 'inline-flex items-center gap-1.5 whitespace-nowrap rounded-lg border bg-white px-3 min-h-11 text-xs font-semibold transition-colors';
        $plain = $btn.' border-neutral-300 text-neutral-700 hover:bg-neutral-50';
    @endphp
    {{-- Actions: only those that can be used for this account. Edit in brand green, Deactivate the only red one. --}}
    <div class="flex flex-wrap gap-2 px-4 pb-4" data-panel-actions>
        <a href="{{ route('admin.users.edit', $u) }}" class="{{ $btn }} border-brand text-brand hover:bg-brand-soft">
            <x-icon name="pencil" class="w-4 h-4" /> Edit
        </a>

        {{-- A Pending account has never set a password, so the same action re-sends the setup e-mail. --}}
        <form method="POST" action="{{ route('admin.users.reset-password', $u) }}">
            @csrf
            @if ($u->status === 'Pending')
                <button type="submit" class="{{ $plain }}" title="E-mail the account-setup link again"><x-icon name="mail" class="w-4 h-4 text-neutral-500" /> Resend invite</button>
            @else
                <button type="submit" class="{{ $plain }}" title="Force a password reset and e-mail a fresh link"><x-icon name="key" class="w-4 h-4 text-neutral-500" /> Reset</button>
            @endif
        </form>

        {{-- A one-time code for any account with a sign-in but your own, after the identity checklist. --}}
        @if ($u->hasPortalAccess() && ! $isSelf && in_array($u->status, ['Active', 'Pending'], true) && ! $u->isErased())
            <a href="{{ route('admin.users.reset-code.check', $u) }}" class="{{ $plain }}" title="Check who is asking, then a one-time code to set a new password, read out by phone" data-issue-code>
                <x-icon name="key" class="w-4 h-4 text-neutral-500" /> Reset code
            </a>
        @endif

        @if ($u->email)
            <a href="mailto:{{ $u->email }}" class="{{ $plain }}"><x-icon name="mail" class="w-4 h-4 text-neutral-500" /> Email</a>
        @endif
        @if ($u->phone || $staff?->phone)
            <a href="tel:{{ $u->phone ?? $staff->phone }}" class="{{ $plain }}"><x-icon name="phone" class="w-4 h-4 text-neutral-500" /> Call</a>
        @endif

        @if ($u->isLocked())
            <form method="POST" action="{{ route('admin.users.unlock', $u) }}">
                @csrf
                <button type="submit" class="{{ $btn }} border-warning-line text-warning hover:bg-warning-soft"><x-icon name="lock-open" class="w-4 h-4" /> Unlock</button>
            </form>
        @endif

        @if ($u->status === 'Pending' && ! $blocker)
            <form method="POST" action="{{ route('admin.users.activate', $u) }}"
                  data-confirm="Activate {{ $u->name }} now? A temporary password will be shown once, on the next page. They must change it at first sign-in."
                  onsubmit="return confirm(this.dataset.confirm);">
                @csrf
                <button type="submit" class="{{ $plain }}" title="Activate with a temporary password, shown once"><x-icon name="check" class="w-4 h-4 text-neutral-500" /> Activate</button>
            </form>
        @endif

        @if (in_array($u->status, ['Active', 'Pending'], true) && ! $isSelf)
            <form method="POST" action="{{ route('admin.users.deactivate', $u) }}"
                  data-confirm="Deactivate {{ $u->name }}? They will no longer be able to sign in. The account is kept and can be reactivated."
                  onsubmit="return confirm(this.dataset.confirm);">
                @csrf
                <button type="submit" class="{{ $btn }} border-danger-line text-danger hover:bg-danger-soft" data-deactivate><x-icon name="power" class="w-4 h-4" /> Deactivate</button>
            </form>
        @elseif ($u->status === 'Inactive' && $blocker)
            <span class="inline-flex items-center gap-1.5 px-1 min-h-11 text-xs text-neutral-500" title="{{ $blocker === 'Erased account' ? 'Erased under a data-erasure request; it cannot be reactivated.' : 'An HR staff record without portal access. Edit the account to set a role and real e-mail first.' }}">
                <x-icon name="power" class="w-4 h-4" /> {{ $blocker }}
            </span>
        @elseif ($u->status === 'Inactive')
            <form method="POST" action="{{ route('admin.users.reactivate', $u) }}">
                @csrf
                <button type="submit" class="{{ $plain }}"><x-icon name="power" class="w-4 h-4 text-neutral-500" /> Reactivate</button>
            </form>
        @endif
    </div>

    {{-- Status line: plain, with only the state that needs attention in colour. --}}
    <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 border-y border-neutral-200 bg-neutral-50 text-neutral-600 text-xs px-4 py-1.5" data-status-line>
        <span class="flex items-center gap-1.5">
            <x-icon name="clock" class="w-3.5 h-3.5" />
            @if ($u->last_login_at)
                Last sign-in <strong title="{{ $u->last_login_at->format('j M Y, H:i') }}">{{ $u->last_login_at->diffForHumans() }}</strong>
            @else
                Never signed in
            @endif
        </span>
        @if ($u->status === 'Pending')
            <span class="font-semibold text-warning">Waiting for them to set a password</span>
        @elseif ($u->isLocked())
            <span class="font-semibold text-danger">Locked</span>
        @elseif ($u->must_reset_password)
            <span class="font-semibold text-warning">Password reset pending</span>
        @endif
    </div>

    {{-- Tabs --}}
    <div role="tablist" aria-label="User details" class="flex border-b border-neutral-200 px-2 text-xs font-bold uppercase tracking-wide">
        @foreach (['profile' => 'Profile', 'security' => 'Security', 'activity' => 'Activity'] as $key => $label)
            <button type="button" role="tab" @click="tab = '{{ $key }}'" :aria-selected="tab === '{{ $key }}'"
                    :class="tab === '{{ $key }}' ? 'text-brand border-brand' : 'text-neutral-400 border-transparent hover:text-neutral-700'"
                    class="px-3 py-2.5 border-b-2 -mb-px transition-colors">
                {{ $label }}
                @if ($key === 'activity' && $actionsByCount)
                    <span class="ml-1 rounded-full bg-neutral-100 text-neutral-600 px-1.5 py-0.5 text-[10px] tabular-nums">{{ $actionsByCount }}</span>
                @endif
            </button>
        @endforeach
    </div>

    @php
        $dl = 'divide-y divide-neutral-100 text-sm';
        $dt = 'text-neutral-500 shrink-0';
        $dd = 'text-right text-ink font-medium min-w-0 break-words';
        $group = 'px-4 pt-3 pb-1 text-[11px] font-bold uppercase tracking-wider text-neutral-400 bg-neutral-50 border-y border-neutral-100';
    @endphp

    {{-- Profile --}}
    <div x-show="tab === 'profile'" role="tabpanel" class="max-h-[460px] overflow-y-auto">
        <p class="{{ $group }} border-t-0">Personal</p>
        <dl class="{{ $dl }}">
            @foreach ($rows([
                'Phone' => $u->phone ?? $staff?->phone ?? '—',
                'Gender' => $u->gender ?? '—',
                'Date of birth' => $u->date_of_birth ? $u->date_of_birth->format('j M Y').' · '.$u->date_of_birth->age.' yrs' : '—',
                'Address' => $u->address ?? '—',
            ]) as $label => $value)
                <div class="flex justify-between gap-4 px-4 py-2"><dt class="{{ $dt }}">{{ $label }}</dt><dd class="{{ $dd }}">{{ $value }}</dd></div>
            @endforeach
        </dl>

        @if ($staff)
            <p class="{{ $group }}">Employment</p>
            <dl class="{{ $dl }}">
                @foreach ($rows([
                    'Staff ID' => $staff->staff_id_number,
                    'Job title' => $staff->job_title ?? $staff->role_type ?? '—',
                    'Department' => $staff->department?->name ?? '—',
                    'Joined' => $staff->joined_date ? $staff->joined_date->format('j M Y').' · '.$staff->joined_date->diffForHumans(null, true) : '—',
                    'Employment status' => $staff->status ?? '—',
                    'Homeroom' => $staff->homeroomSections->isNotEmpty() ? $staff->homeroomSections->pluck('name')->implode(', ') : false,
                    'Teaching load' => $staff->teaching_assignments_count ? Str::plural('class', $staff->teaching_assignments_count, true).' assigned' : false,
                ]) as $label => $value)
                    <div class="flex justify-between gap-4 px-4 py-2"><dt class="{{ $dt }}">{{ $label }}</dt><dd class="{{ $dd }}">{{ $value }}</dd></div>
                @endforeach
            </dl>
        @endif

        @if ($u->student)
            <p class="{{ $group }}">Student record</p>
            <dl class="{{ $dl }}">
                @foreach ([
                    'Student ID' => $u->student->student_id_number,
                    'Department' => $u->student->department?->name ?? '—',
                    'Admitted' => $u->student->admission_date?->format('j M Y') ?? '—',
                    'Enrollment' => $u->student->enrollment_status ?? '—',
                ] as $label => $value)
                    <div class="flex justify-between gap-4 px-4 py-2"><dt class="{{ $dt }}">{{ $label }}</dt><dd class="{{ $dd }}">{{ $value }}</dd></div>
                @endforeach
            </dl>
        @endif

        @if ($u->guardian)
            <p class="{{ $group }}">Guardian of</p>
            <ul class="divide-y divide-neutral-100 text-sm">
                @forelse ($u->guardian->students as $child)
                    <li class="flex justify-between gap-4 px-4 py-2">
                        <span class="text-ink font-medium">{{ $child->name }}</span>
                        <span class="text-neutral-500 tabular-nums">
                            {{ $child->student_id_number }}
                            @if ($child->pivot->is_primary) <x-badge color="teal" class="ml-1 !px-2 !py-0.5 !text-[11px]">Primary</x-badge> @endif
                        </span>
                    </li>
                @empty
                    <li class="px-4 py-2 text-neutral-400">No students linked.</li>
                @endforelse
            </ul>
        @endif

        <p class="{{ $group }}">Account</p>
        <dl class="{{ $dl }}">
            <div class="flex justify-between gap-4 px-4 py-2"><dt class="{{ $dt }}">Created</dt><dd class="{{ $dd }}">{{ $u->created_at?->format('j M Y') ?? '—' }}</dd></div>
            <div class="flex justify-between gap-4 px-4 py-2"><dt class="{{ $dt }}">Last updated</dt><dd class="{{ $dd }}">{{ $u->updated_at?->diffForHumans() ?? '—' }}</dd></div>
        </dl>
    </div>

    {{-- Security --}}
    <div x-show="tab === 'security'" x-cloak role="tabpanel" class="max-h-[460px] overflow-y-auto">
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
    </div>

    {{-- Activity --}}
    <div x-show="tab === 'activity'" x-cloak role="tabpanel" class="max-h-[460px] overflow-y-auto">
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
    </div>

    {{-- Footer --}}
    <div class="flex items-center justify-between gap-3 px-4 py-2.5 border-t border-neutral-200 bg-neutral-50 text-xs">
        <a href="{{ route('admin.users.edit', $u) }}" class="font-semibold text-brand hover:underline">Open full profile →</a>
        @unless ($isSelf)
            @php
                // Advisor review, point 4: only an account never used can be deleted; otherwise it is erased.
                $history = app(\App\Services\UserAccountService::class)->historyReasons($u);
            @endphp
            @php
                $removal = $history === [] ? 'delete' : 'erase';
                // A refused confirmation (wrong password) comes back to the same open dialog.
                $refused = (string) old('_removal') === (string) $u->id;
            @endphp
            <div x-data @if ($refused) x-init="$nextTick(() => $refs.removal.showModal())" @endif>
                <button type="button" @click="$refs.removal.showModal()" class="flex items-center gap-1 min-h-[44px] font-semibold text-danger hover:underline" data-account-removal="{{ $removal }}">
                    <x-icon name="trash" class="w-3.5 h-3.5" /> {{ $removal === 'delete' ? 'Delete (never used)' : 'Erase personal details' }}
                </button>
                <dialog x-ref="removal" data-removal-dialog aria-labelledby="removal-title" class="m-auto w-11/12 max-w-md rounded-2xl border border-neutral-200 bg-white p-6 text-sm text-neutral-900 shadow-xl backdrop:bg-black/50">
                    <h3 id="removal-title" class="text-lg font-bold">{{ $removal === 'delete' ? 'Delete '.$u->name.'?' : 'Erase '.$u->name.'’s personal details?' }}</h3>
                    <p class="mt-2 text-neutral-600">{{ $removal === 'delete'
                        ? 'This account was never used (never signed in, nothing linked to it), so it is removed. This is for an account created by mistake.'
                        : 'The name, e-mail, phone, address, date of birth and photo on the account are erased and it is deactivated. It is kept, with every record that mentions it, because '.implode(', ', $history).'. To only stop someone signing in, use Deactivate instead.' }}
                        <span class="font-semibold">This can't be undone.</span></p>
                    <form method="POST" action="{{ route('admin.users.destroy', $u) }}" class="mt-4 space-y-4">
                        @csrf
                        @method('DELETE')
                        <input type="hidden" name="_removal" value="{{ $u->id }}">
                        <x-own-password id="removal-password" :errors="$refused ? $errors->get('current_password') : []" />
                        <div class="flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                            <button type="button" @click="$refs.removal.close()" class="min-h-[44px] px-4 font-semibold text-neutral-500">Cancel</button>
                            <button type="submit" class="min-h-[44px] rounded-lg bg-danger px-5 font-semibold text-white hover:bg-danger-dark">{{ $removal === 'delete' ? 'Delete account' : 'Erase details' }}</button>
                        </div>
                    </form>
                </dialog>
            </div>
        @endunless
    </div>
</section>
