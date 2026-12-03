{{-- The Admin's mail test (R3). Settings come from .env only; the user name and password are never shown. --}}
@php
    $rows = [
        'Mailer' => $mail['mailer'],
        'Server' => $mail['host'] ? $mail['host'].($mail['port'] ? ':'.$mail['port'] : '') : '—',
        'Encryption' => $mail['encryption'],
        'From' => trim(($mail['from_name'] ?? '').' <'.($mail['from'] ?? '—').'>'),
        'User name' => $mail['username_set'] ? 'set' : 'not set',
        'Password' => $mail['password_set'] ? 'set' : 'not set',
    ];
@endphp
<x-app-layout title="Mail test" subtitle="How e-mail is set up on this server, and a test message." badge="Admin" role="admin">
    <x-card title="Mail settings" subtitle="Read from the server's .env file. Change them there, never in the code.">
        <div class="mb-4" data-mail-state="{{ $mail['configured'] ? 'configured' : 'not-configured' }}">
            @if ($mail['configured'])
                <x-badge color="green">Mail is set up</x-badge>
                <p class="text-sm text-neutral-600 mt-2">Setup invites and reset links are e-mailed. Reset codes still work for anyone without e-mail.</p>
            @else
                <x-badge color="yellow">Email isn't set up yet</x-badge>
                <p class="text-sm text-neutral-600 mt-2">No setup invite, reset link or confirmation is sent, so none can end up in the log. Use “Activate” or reset codes meanwhile.
                    For real mail set <code>MAIL_MAILER=smtp</code>, <code>MAIL_HOST</code>, <code>MAIL_PORT</code>, <code>MAIL_ENCRYPTION</code>, <code>MAIL_USERNAME</code>, <code>MAIL_PASSWORD</code> and <code>MAIL_FROM_ADDRESS</code> in .env.</p>
            @endif
        </div>
        <dl class="grid grid-cols-1 sm:grid-cols-[10rem_1fr] gap-x-4 gap-y-1.5 text-sm">
            @foreach ($rows as $label => $value)<dt class="text-neutral-500">{{ $label }}</dt><dd class="break-all">{{ $value }}</dd>@endforeach
        </dl>
    </x-card>

    <x-card title="Send a test e-mail">
        <form method="POST" action="{{ route('admin.mail-test.send') }}" class="flex flex-wrap gap-3 items-end" data-mail-test-form>
            @csrf
            <div class="flex-1 min-w-[14rem]">
                <label for="to" class="block text-sm font-semibold mb-1">Send to</label>
                <input id="to" type="email" name="to" value="{{ old('to') }}" required class="w-full rounded-lg border border-neutral-300 px-3 py-2.5 text-sm">
                @error('to')<p class="text-sm text-danger mt-1">{{ $message }}</p>@enderror
            </div>
            <button type="submit" class="bg-brand text-white font-semibold rounded-lg px-5 py-2.5 text-sm min-h-[44px]" @disabled(! $mail['configured'])>Send test</button>
        </form>
        @unless ($mail['configured'])<p class="text-xs text-neutral-500 mt-2">Sending is off until mail is set up.</p>@endunless
    </x-card>
</x-app-layout>
