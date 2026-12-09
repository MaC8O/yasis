{{-- The reset-code form, on "I have a reset code" and on "Forgot password" while mail isn't set up. --}}
@if ($errors->any())
    <div class="mb-4 text-sm text-danger bg-danger-soft border border-danger-line rounded-lg px-3 py-2" data-code-error>
        {{ $errors->first() }}
    </div>
@endif

<form method="POST" action="{{ route('password.code.redeem') }}" class="space-y-4" data-reset-code-form>
    @csrf
    <div>
        <label for="login" class="block text-sm font-semibold text-neutral-900 mb-1">{{ __('reset_code.login') }}</label>
        <input id="login" name="login" value="{{ old('login') }}" required autofocus autocomplete="username"
            class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-base focus:outline-none focus:ring-2 focus:ring-gold min-h-[44px]">
    </div>
    <div>
        <label for="code" class="block text-sm font-semibold text-neutral-900 mb-1">{{ __('reset_code.code') }}</label>
        <input id="code" name="code" required autocomplete="one-time-code" autocapitalize="characters" spellcheck="false" placeholder="XXXX-XXXX" maxlength="20"
            class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-base font-mono tracking-widest uppercase focus:outline-none focus:ring-2 focus:ring-gold min-h-[44px]">
    </div>
    <div>
        <label for="password" class="block text-sm font-semibold text-neutral-900 mb-1">{{ __('reset_code.password') }}</label>
        <input id="password" type="password" name="password" required autocomplete="new-password"
            class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-base focus:outline-none focus:ring-2 focus:ring-gold min-h-[44px]">
        <p class="text-xs text-neutral-500 mt-1">{{ __(\App\Support\SecurityPolicy::passwordRequiresMixed() ? 'reset_code.hint_mixed' : 'reset_code.hint', ['min' => \App\Support\SecurityPolicy::passwordMinLength()]) }}</p>
    </div>
    <div>
        <label for="password_confirmation" class="block text-sm font-semibold text-neutral-900 mb-1">{{ __('reset_code.password_again') }}</label>
        <input id="password_confirmation" type="password" name="password_confirmation" required autocomplete="new-password"
            class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-base focus:outline-none focus:ring-2 focus:ring-gold min-h-[44px]">
    </div>
    <button type="submit" class="w-full bg-gold hover:bg-gold-dark text-neutral-900 font-bold rounded-lg py-3 text-sm transition min-h-[44px]">{{ __('reset_code.submit') }}</button>
</form>
