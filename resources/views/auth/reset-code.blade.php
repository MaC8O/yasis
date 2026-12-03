<x-layouts.guest title="I have a reset code — ISMS">
    <div class="flex items-center gap-3 mb-6">
        <span class="w-11 h-11 rounded-xl bg-gold text-ink font-extrabold text-xl flex items-center justify-center shrink-0" aria-hidden="true">Y</span>
        <div>
            <p class="font-bold text-neutral-900 leading-tight">Yangon Adventist Seminary</p>
            <p class="text-sm text-neutral-500 leading-tight">Integrated School Management System</p>
        </div>
    </div>

    <h1 class="text-2xl font-bold text-neutral-900">I have a reset code</h1>
    <p class="text-sm text-neutral-500 mt-1 mb-6">The school office gives you an 8-character code by phone or Viber. Enter it with your e-mail or phone number, then choose a new password.</p>

    @if ($errors->any())
        <div class="mb-4 text-sm text-danger bg-danger-soft border border-danger-line rounded-lg px-3 py-2" data-code-error>
            {{ $errors->first() }}
        </div>
    @endif

    <form method="POST" action="{{ route('password.code.redeem') }}" class="space-y-4" data-reset-code-form>
        @csrf
        <div>
            <label for="login" class="block text-sm font-semibold text-neutral-900 mb-1">Email or phone number</label>
            <input id="login" name="login" value="{{ old('login') }}" required autofocus autocomplete="username"
                class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-gold">
        </div>
        <div>
            <label for="code" class="block text-sm font-semibold text-neutral-900 mb-1">Reset code</label>
            <input id="code" name="code" required autocomplete="one-time-code" autocapitalize="characters" spellcheck="false" placeholder="XXXX-XXXX" maxlength="20"
                class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm font-mono tracking-widest uppercase focus:outline-none focus:ring-2 focus:ring-gold">
        </div>
        <div>
            <label for="password" class="block text-sm font-semibold text-neutral-900 mb-1">New password</label>
            <input id="password" type="password" name="password" required autocomplete="new-password"
                class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-gold">
            <p class="text-xs text-neutral-500 mt-1">{{ \App\Support\SecurityPolicy::passwordHint() }}</p>
        </div>
        <div>
            <label for="password_confirmation" class="block text-sm font-semibold text-neutral-900 mb-1">New password again</label>
            <input id="password_confirmation" type="password" name="password_confirmation" required autocomplete="new-password"
                class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-gold">
        </div>
        <button type="submit" class="w-full bg-gold hover:bg-gold-dark text-neutral-900 font-bold rounded-lg py-3 text-sm transition min-h-[44px]">Set new password</button>
    </form>

    <p class="text-center mt-4">
        <a href="{{ route('login') }}" class="text-sm text-neutral-500 hover:text-neutral-800 underline">Back to sign in</a>
    </p>
</x-layouts.guest>
