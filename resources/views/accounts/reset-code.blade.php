{{--
    Shown once, as the direct response to "Issue reset code" (Registrar or Admin). The code exists
    only in this response: only its hash is saved, it is not flashed or in the session, not in the
    audit entry, and the response is sent with Cache-Control: no-store.
--}}
<x-app-layout title="Reset code issued" subtitle="Read the code to the account holder by phone or Viber." :badge="ucfirst($layoutRole)" :role="$layoutRole">
    <x-card class="max-w-xl">
        <div class="flex items-start gap-3">
            <span class="w-10 h-10 rounded-full bg-success/10 text-success flex items-center justify-center shrink-0">
                <x-icon name="key" class="w-5 h-5" />
            </span>
            <div class="min-w-0">
                <h2 class="text-lg font-bold text-ink">Reset code for {{ $account->name }}</h2>
                <p class="text-sm text-neutral-500 break-all">Signs in with {{ $account->loginLabel() }}</p>
            </div>
        </div>

        <div class="mt-5">
            <p id="code-label" class="text-xs font-bold uppercase tracking-wider text-neutral-500">Reset code</p>
            <code id="reset-code" aria-labelledby="code-label" data-reset-code
                  class="mt-1 block rounded-lg border border-neutral-300 bg-neutral-50 px-3 py-3 font-mono text-2xl tracking-[0.3em] text-ink text-center select-all">{{ $code }}</code>
        </div>

        <ul class="mt-5 space-y-2 text-sm text-neutral-700 list-disc pl-5">
            <li><span class="font-semibold">This is the only time it is shown.</span> If it is lost, issue a new one; that cancels this code.</li>
            <li>It works once, for {{ \App\Services\ResetCodeService::VALID_HOURS }} hours, and stops after {{ \App\Services\ResetCodeService::MAX_WRONG_TRIES }} wrong tries.</li>
            <li>{{ $account->name }} goes to <span class="font-semibold">{{ route('password.code') }}</span> (“I have a reset code” on the sign-in page), enters {{ $account->login_phone ? 'their phone number' : 'their e-mail' }} and this code, and chooses a new password.</li>
        </ul>

        <div class="mt-6">
            <a href="{{ $backUrl }}" class="inline-block bg-neutral-900 text-white font-semibold rounded-lg px-4 py-2.5 text-sm hover:bg-neutral-700">Done</a>
        </div>
    </x-card>
</x-app-layout>
