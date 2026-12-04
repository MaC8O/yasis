{{--
    After "Issue reset code" (Registrar or Admin) the POST redirects here. The code is shown once:
    it is taken out of the session as this page is built, only its hash is saved, it is not in the
    audit entry, and the response is sent with Cache-Control: no-store. A reload ($code null) says
    it was already shown and offers to issue a new one; nothing is issued without that button.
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

        @if ($code === null)
            <div class="mt-5 rounded-xl border border-warning-line bg-warning-soft p-4 text-sm text-warning" data-code-already-shown>
                <p class="font-semibold">This code was already shown. Issue a new one if needed.</p>
                <p class="mt-1 text-xs">A code is shown only once. Issuing a new one cancels the earlier code.</p>
            </div>
            <div class="mt-6 flex flex-wrap gap-3">
                <form method="POST" action="{{ $issueUrl }}"
                      data-confirm="Issue a new reset code for {{ $account->name }}? It cancels the earlier code."
                      onsubmit="return confirm(this.dataset.confirm);">
                    @csrf
                    <button type="submit" class="bg-brand text-white font-semibold rounded-lg px-4 py-2.5 text-sm min-h-[44px]" data-issue-code>Issue a new code</button>
                </form>
                <a href="{{ $backUrl }}" class="inline-flex items-center border border-neutral-300 text-neutral-700 font-semibold rounded-lg px-4 py-2.5 text-sm min-h-[44px]">Done</a>
            </div>
        @else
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
        @endif
    </x-card>
</x-app-layout>
