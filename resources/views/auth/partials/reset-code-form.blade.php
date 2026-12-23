{{-- The reset-code form, on "I have a reset code" and on "Forgot password" while mail isn't set up. --}}
@php $other = collect($errors->getMessages())->except('password')->flatten(); @endphp
@if ($other->isNotEmpty())
    <div class="mb-4 text-sm text-danger bg-danger-soft border border-danger-line rounded-lg px-3 py-2" data-code-error>
        {{ $other->first() }}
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
    <x-new-password :label="__('reset_code.password')" :confirm-label="__('reset_code.password_again')" />
    <button type="submit" class="w-full bg-gold hover:bg-gold-dark text-neutral-900 font-bold rounded-lg py-3 text-sm transition min-h-[44px]">{{ __('reset_code.submit') }}</button>
</form>
