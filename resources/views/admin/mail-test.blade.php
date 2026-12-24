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
    <x-card title="Mail settings" subtitle="How mail is set up on this server. The password is never shown.">
        <div class="mb-4" data-mail-state="{{ $mail['configured'] ? 'configured' : 'not-configured' }}">
            @if ($mail['configured'])
                <x-badge color="green">Mail is set up</x-badge>
                <p class="text-sm text-neutral-600 mt-2">Setup invites and reset links are e-mailed. Reset codes still work for anyone without e-mail.</p>
            @else
                <x-badge color="yellow">Email isn't set up yet</x-badge>
                <p class="text-sm text-neutral-600 mt-2">No setup invite, reset link or confirmation is sent, so none can end up in the log. Use “Activate” or reset codes meanwhile. You can send a test from this page once mail is set up.</p>
            @endif
            <p class="text-sm text-neutral-600 mt-2" data-mail-how>Whoever manages the school's server sets up mail, in the server's settings file (.env). The steps are in the operations manual, under "Setting up mail".</p>
        </div>
        <dl class="grid grid-cols-1 sm:grid-cols-[10rem_1fr] gap-x-4 gap-y-1.5 text-sm">
            @foreach ($rows as $label => $value)<dt class="text-neutral-500">{{ $label }}</dt><dd class="break-all">{{ $value }}</dd>@endforeach
        </dl>
    </x-card>

    @if ($mail['configured'])
    <x-card title="Send a test e-mail">
        <form method="POST" action="{{ route('admin.mail-test.send') }}" class="flex flex-wrap gap-3 items-end" data-mail-test-form>
            @csrf
            <div class="flex-1 min-w-[14rem]">
                <label for="to" class="block text-sm font-semibold mb-1">Send to</label>
                <input id="to" type="email" name="to" value="{{ old('to') }}" required class="w-full rounded-lg border border-neutral-300 px-3 py-2.5 text-sm">
                @error('to')<p class="text-sm text-danger mt-1">{{ $message }}</p>@enderror
            </div>
            <button type="submit" class="bg-brand text-white font-semibold rounded-lg px-5 py-2.5 text-sm min-h-[44px]">Send test</button>
        </form>
    </x-card>
    @endif
</x-app-layout>
