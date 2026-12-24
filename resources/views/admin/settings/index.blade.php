@php
    $sections = [
        'profile' => ['School profile', '<path d="M3 21h18M6 21V7l6-4 6 4v14M9 9h.01M15 9h.01M9 13h.01M15 13h.01M9 17h.01M15 17h.01"/>'],
        'security' => ['Security', '<path d="M12 3l8 3v5c0 5-3.5 9-8 10-4.5-1-8-5-8-10V6l8-3z"/>'],
        'email' => ['Email', '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/>'],
        'system' => ['System information', '<rect x="3" y="4" width="18" height="12" rx="2"/><path d="M8 20h8M12 16v4"/>'],
        'backups' => ['Backups', '<ellipse cx="12" cy="6" rx="8" ry="3"/><path d="M4 6v6c0 1.7 3.6 3 8 3s8-1.3 8-3V6M4 12v6c0 1.7 3.6 3 8 3s8-1.3 8-3v-6"/>'],
    ];
    // After a refused save, open the section the error belongs to.
    $open = match (true) {
        $errors->hasAny(array_merge(['logo'], array_keys($fields['profile']))) => 'profile',
        $errors->hasAny(array_keys($fields['security'])) => 'security',
        $errors->has('to') => 'email',
        session()->has('chain') => 'system',
        default => session('settings_tab', 'profile'),
    };
    $size = fn (?int $b) => $b === null ? 'unknown' : ($b >= 1048576 ? number_format($b / 1048576, 1).' MB' : ($b >= 1024 ? number_format($b / 1024).' KB' : $b.' bytes'));
    $input = 'w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm focus:border-brand focus:ring-1 focus:ring-brand outline-none';
    $save = 'bg-brand text-white font-semibold rounded-lg px-6 py-2.5 text-sm hover:bg-brand-dark';
@endphp

<x-app-layout title="System Settings" subtitle="The school profile and logo, security limits, e-mail, system information and backups. Academic rules are on the Principal's Setup & Controls." badge="Admin" role="admin">
    <div x-data="{ tab: @js(array_keys($sections)).includes(location.hash.slice(1)) ? location.hash.slice(1) : @js($open) }"
         x-init="$watch('tab', t => history.replaceState(null, '', '#' + t))"
         class="grid grid-cols-1 lg:grid-cols-[240px_1fr] gap-6 items-start" data-settings>
        <x-card class="!p-2 lg:sticky lg:top-6">
            <nav class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-1 gap-0.5" aria-label="Settings sections">
                @foreach ($sections as $key => [$label, $icon])
                    <button type="button" @click="tab = '{{ $key }}'" :aria-current="tab === '{{ $key }}' ? 'true' : null"
                            :class="tab === '{{ $key }}' ? 'bg-brand text-white' : 'text-neutral-600 hover:bg-neutral-100'"
                            class="w-full flex items-center gap-2.5 rounded-lg px-3 py-2.5 text-sm font-semibold text-left min-h-11">
                        <svg viewBox="0 0 24 24" class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $icon !!}</svg>
                        <span>{{ $label }}</span>
                    </button>
                @endforeach
            </nav>
        </x-card>

        <div class="space-y-6 min-w-0">
            {{-- School profile --}}
            <div x-show="tab === 'profile'" x-cloak data-section="profile" class="space-y-6">
                <x-card title="Logo" subtitle="Seen by everyone: the browser tab, the menu, the sign-in page, the error pages and the PDF headers.">
                    <div class="flex flex-col sm:flex-row gap-5 sm:items-center">
                        <div class="w-24 h-24 rounded-xl border border-neutral-200 bg-neutral-50 flex items-center justify-center shrink-0">
                            <img src="{{ \App\Services\SchoolLogo::url('logo.png') }}" alt="{{ $hasLogo ? 'The school logo' : 'The default icon' }}" class="max-w-20 max-h-20 object-contain" data-logo-preview>
                        </div>
                        <div class="flex-1 min-w-0 space-y-3">
                            <p class="text-sm text-neutral-600" data-logo-state>{{ $hasLogo ? 'The school logo is in use.' : 'No logo uploaded: the plain default icon is in use.' }}</p>
                            <form method="POST" action="{{ route('admin.settings.logo') }}" enctype="multipart/form-data" class="flex flex-col sm:flex-row gap-3 sm:items-end">
                                @csrf
                                <div class="flex-1 min-w-0">
                                    <label for="logo" class="block text-sm font-semibold mb-1">{{ $hasLogo ? 'Replace the logo' : 'Upload the logo' }}</label>
                                    <input type="file" id="logo" name="logo" accept="image/png,image/jpeg" required
                                           class="block w-full text-sm text-neutral-600 file:mr-3 file:rounded-lg file:border-0 file:bg-brand file:px-4 file:py-2 file:text-sm file:font-semibold file:text-white hover:file:bg-brand-dark">
                                    <p class="text-xs text-neutral-500 mt-1">PNG or JPG, at most 4 MB and 4,000 pixels a side. A square logo with a transparent background works best. It is resized to 512 pixels, and the tab icons are made from it.</p>
                                    @error('logo')<p class="text-sm text-danger mt-1">{{ $message }}</p>@enderror
                                </div>
                                <button type="submit" class="{{ $save }} shrink-0">Upload</button>
                            </form>
                            @if ($hasLogo)
                                <form method="POST" action="{{ route('admin.settings.logo.remove') }}" onsubmit="return confirm('Remove the logo and use the default icon again?')">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="text-sm font-semibold text-danger hover:underline">Remove the logo</button>
                                </form>
                            @endif
                        </div>
                    </div>
                </x-card>

                <x-card title="School profile" subtitle="One name everywhere. The address, phone and e-mail go on the PDF headers and the application form, so families see them.">
                    <form method="POST" action="{{ route('admin.settings.update') }}" class="space-y-5">
                        @csrf
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-x-6 gap-y-5">
                            @foreach ($fields['profile'] as $key => $field)
                                <div class="{{ in_array($key, ['institution_address'], true) ? 'md:col-span-2' : '' }}">
                                    <label for="set-{{ $key }}" class="block text-sm font-semibold mb-1">{{ $field['label'] }}</label>
                                    <input type="{{ $field['type'] }}" id="set-{{ $key }}" name="{{ $key }}" value="{{ old($key, $values[$key]) }}" @isset($field['lang']) lang="{{ $field['lang'] }}" @endisset
                                           class="{{ $input }} {{ isset($field['lang']) ? 'font-public' : '' }}">
                                    @isset($field['help'])<p class="text-xs text-neutral-500 mt-1">{{ $field['help'] }}</p>@endisset
                                    @error($key)<p class="text-sm text-danger mt-1">{{ $message }}</p>@enderror
                                </div>
                            @endforeach
                        </div>
                        <button type="submit" class="{{ $save }}">Save the profile</button>
                    </form>
                </x-card>
            </div>

            {{-- Security --}}
            <div x-show="tab === 'security'" x-cloak data-section="security" class="space-y-6">
                <x-card title="Security" subtitle="Sign-in, session and password rules for everyone who signs in: staff, parents and students. Each has safe limits; a change applies at the next sign-in or request.">
                    <form method="POST" action="{{ route('admin.settings.update') }}" class="space-y-5">
                        @csrf
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-x-6 gap-y-5">
                            @foreach ($fields['security'] as $key => $field)
                                <div>
                                    @if ($field['type'] === 'bool')
                                        <input type="hidden" name="{{ $key }}" value="0">
                                        <label class="flex items-start gap-3 cursor-pointer">
                                            <input type="checkbox" name="{{ $key }}" value="1" @checked(old($key, $values[$key]) === '1') class="mt-0.5 w-5 h-5 rounded border-neutral-300 text-brand focus:ring-brand">
                                            <span class="text-sm font-semibold">{{ $field['label'] }}</span>
                                        </label>
                                    @else
                                        <label for="set-{{ $key }}" class="block text-sm font-semibold mb-1">{{ $field['label'] }}</label>
                                        <input type="number" id="set-{{ $key }}" name="{{ $key }}" value="{{ old($key, $values[$key]) }}" min="{{ $field['min'] }}" max="{{ $field['max'] }}" required class="{{ $input }}">
                                        <p class="text-xs text-neutral-500 mt-1">From {{ $field['min'] }} to {{ $field['max'] }}.@isset($field['help']) {{ $field['help'] }}@endisset</p>
                                    @endif
                                    @error($key)<p class="text-sm text-danger mt-1">{{ $message }}</p>@enderror
                                </div>
                            @endforeach
                        </div>
                        <button type="submit" class="{{ $save }}">Save security settings</button>
                    </form>
                </x-card>
                <x-card title="Fixed limits" subtitle="Shown for reference; these are set on the server or in the code.">
                    <dl class="divide-y divide-neutral-100 text-sm">
                        @foreach ($fixedLimits as [$label, $value, $where])
                            <div class="py-2.5 grid grid-cols-1 sm:grid-cols-3 gap-1">
                                <dt class="font-semibold">{{ $label }}</dt><dd>{{ $value }}</dd><dd class="text-neutral-500">{{ $where }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </x-card>
            </div>

            {{-- Email --}}
            <div x-show="tab === 'email'" x-cloak data-section="email" class="space-y-6">
                <x-card title="Email" subtitle="How mail is set up on this server. The password is never shown.">
                    <p class="text-sm font-semibold {{ $mail['configured'] ? 'text-success' : 'text-warning' }}" data-mail-state>
                        {{ $mail['configured'] ? 'Mail is set up.' : "Mail isn't set up yet: invites and reset links aren't e-mailed. Reset codes work meanwhile." }}
                    </p>
                    <p class="mt-2 text-sm text-neutral-600" data-mail-how>Whoever manages the school's server sets up mail, in the server's settings file (.env). The steps are in the operations manual, under "Setting up mail".</p>
                    <dl class="mt-4 divide-y divide-neutral-100 text-sm">
                        @foreach ([['Mailer', $mail['mailer']], ['Server', $mail['host'] ? $mail['host'].($mail['port'] ? ':'.$mail['port'] : '') : '—'], ['Encryption', $mail['encryption']], ['From', trim(($mail['from_name'] ? $mail['from_name'].' ' : '').($mail['from'] ? '<'.$mail['from'].'>' : '—'))], ['Sign-in name and password', $mail['username_set'] && $mail['password_set'] ? 'Set' : 'Not set']] as [$label, $value])
                            <div class="py-2.5 grid grid-cols-1 sm:grid-cols-3 gap-1"><dt class="font-semibold">{{ $label }}</dt><dd class="sm:col-span-2 break-all">{{ $value }}</dd></div>
                        @endforeach
                    </dl>
                </x-card>
                @if ($mail['configured'])
                <x-card title="Mail test" subtitle="Sends one short test message. At most five a minute.">
                    <form method="POST" action="{{ route('admin.mail-test.send') }}" class="flex flex-col sm:flex-row gap-3 sm:items-end" data-mail-test-form>
                        @csrf
                        <input type="hidden" name="from_settings" value="1">
                        <div class="flex-1 min-w-0">
                            <label for="mail-to" class="block text-sm font-semibold mb-1">Send a test to</label>
                            <input type="email" id="mail-to" name="to" value="{{ old('to', auth()->user()->email) }}" required class="{{ $input }}">
                            @error('to')<p class="text-sm text-danger mt-1">{{ $message }}</p>@enderror
                        </div>
                        <button type="submit" class="{{ $save }} shrink-0">Send test</button>
                    </form>
                </x-card>
                @endif
            </div>

            {{-- System information --}}
            <div x-show="tab === 'system'" x-cloak data-section="system" class="space-y-6">
                <x-card title="System information" subtitle="Read-only.">
                    <dl class="divide-y divide-neutral-100 text-sm">
                        @php
                            $commit = $system['commit'];
                            $deploy = $system['deploy'];
                            $rows = [
                                ['Commit', $commit ? substr($commit['commit'], 0, 7).($commit['branch'] ? ' ('.$commit['branch'].')' : '') : 'Unknown (no repository found)'],
                                ['Last deploy', $deploy ? $deploy['at']->setTimezone(config('app.timezone'))->format('j M Y, H:i').' ('.$deploy['at']->diffForHumans().')'.($deploy['commit'] ? ', commit '.substr($deploy['commit'], 0, 7) : '') : 'Not recorded (php artisan deploy:record is a deploy step)'],
                                ['PHP', $system['php']],
                                ['Database', $system['database']],
                                ['Timezone', $system['timezone']],
                                ['Database size', $size($system['databaseBytes'])],
                            ];
                            foreach ($system['folders'] as [$label, $bytes]) {
                                $rows[] = [$label, $size($bytes)];
                            }
                        @endphp
                        @foreach ($rows as [$label, $value])
                            <div class="py-2.5 grid grid-cols-1 sm:grid-cols-3 gap-1"><dt class="font-semibold">{{ $label }}</dt><dd class="sm:col-span-2">{{ $value }}</dd></div>
                        @endforeach
                    </dl>
                </x-card>
                <x-card title="Audit chain" subtitle="Every audit entry is chained to the one before it; a changed or deleted entry breaks the chain.">
                    @if (session('chain'))
                        @php $chain = session('chain'); @endphp
                        <p class="text-sm font-semibold {{ $chain['ok'] ? 'text-success' : 'text-danger' }} mb-3" data-chain-result>
                            {{ $chain['ok'] ? 'The chain is intact: '.number_format($chain['checked']).' entries checked.' : 'The chain is broken at entry #'.$chain['brokenAtId'].': '.$chain['reason'] }}
                        </p>
                    @endif
                    <form method="POST" action="{{ route('admin.settings.verify-chain') }}">
                        @csrf
                        <button type="submit" class="text-sm font-semibold text-brand border border-brand rounded-lg px-4 py-2 hover:bg-brand/5 min-h-11">Check now</button>
                    </form>
                </x-card>
            </div>

            {{-- Backups --}}
            <div x-show="tab === 'backups'" x-cloak data-section="backups" class="space-y-6">
                <x-card title="Backups" subtitle="Read-only. A database backup is taken before every deploy (sdp_doc/staging-deploy.md).">
                    @if ($backup)
                        <p class="text-sm font-semibold text-ink" data-backup-state>Last database backup: {{ $backup['at']->format('j M Y, H:i') }} ({{ $backup['at']->diffForHumans() }})</p>
                        <dl class="mt-4 divide-y divide-neutral-100 text-sm">
                            <div class="py-2.5 grid grid-cols-1 sm:grid-cols-3 gap-1"><dt class="font-semibold">File</dt><dd class="sm:col-span-2 break-all">{{ $backup['file'] }}</dd></div>
                            <div class="py-2.5 grid grid-cols-1 sm:grid-cols-3 gap-1"><dt class="font-semibold">Size</dt><dd class="sm:col-span-2">{{ $size($backup['bytes']) }}</dd></div>
                            <div class="py-2.5 grid grid-cols-1 sm:grid-cols-3 gap-1"><dt class="font-semibold">Database backups kept</dt><dd class="sm:col-span-2">{{ $backup['count'] }}</dd></div>
                        </dl>
                    @else
                        <p class="text-sm font-semibold text-warning" data-backup-state>No backup found in the backups folder.</p>
                    @endif
                    <p class="text-xs text-neutral-500 mt-4">Backups folder: the <code>isms-backups</code> folder beside the app. Hostinger's own daily backups are managed in hPanel; the app can't see them.</p>
                </x-card>
            </div>
        </div>
    </div>
</x-app-layout>
