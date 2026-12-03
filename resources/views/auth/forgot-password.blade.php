<x-layouts.guest title="Forgot password — ISMS">
    <div class="flex items-center gap-3 mb-6">
        <span class="w-11 h-11 rounded-xl bg-gold text-ink font-extrabold text-xl flex items-center justify-center shrink-0" aria-hidden="true">Y</span>
        <div>
            <p class="font-bold text-neutral-900 leading-tight">Yangon Adventist Seminary</p>
            <p class="text-sm text-neutral-500 leading-tight">Integrated School Management System</p>
        </div>
    </div>

    <h1 class="text-2xl font-bold text-neutral-900">Reset your password</h1>
    @if (\App\Support\MailSetup::configured())
        <p class="text-sm text-neutral-500 mt-1 mb-6">Enter your email and we'll send you a reset link. No e-mail, or can't reach it? Ask the school office for a reset code.</p>
    @else
        <div class="mt-3 mb-6 text-sm text-warning bg-warning-soft border border-warning-line rounded-lg px-3 py-2" data-mail-not-set-up>
            Email isn't set up yet, so no reset link can be sent. Ask the school office for a reset code, then use <a href="{{ route('password.code') }}" class="font-semibold underline">I have a reset code</a>.
        </div>
    @endif

    @if (session('warning'))
        <div class="mb-4 text-sm text-warning bg-warning-soft border border-warning-line rounded-lg px-3 py-2" data-forgot-warning>{{ session('warning') }}</div>
    @endif

    @if (session('status'))
        <div class="mb-4 text-sm text-success bg-success-soft border border-success-line rounded-lg px-3 py-2">
            {{ session('status') }}
        </div>
    @endif

    @if ($errors->any())
        <div class="mb-4 text-sm text-danger bg-danger-soft border border-danger-line rounded-lg px-3 py-2">
            {{ $errors->first() }}
        </div>
    @endif

    <form method="POST" action="{{ route('password.email') }}" class="space-y-4">
        @csrf
        <div>
            <label for="email" class="block text-sm font-semibold text-neutral-900 mb-1">Email</label>
            <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus
                class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-gold">
        </div>
        <button type="submit"
            class="w-full bg-gold hover:bg-gold-dark text-neutral-900 font-bold rounded-lg py-3 text-sm transition">
            Send reset link
        </button>
    </form>

    <p class="text-center mt-4 space-x-4">
        <a href="{{ route('password.code') }}" class="text-sm text-neutral-500 hover:text-neutral-800 underline">I have a reset code</a>
        <a href="{{ route('login') }}" class="text-sm text-neutral-500 hover:text-neutral-800 underline">Back to sign in</a>
    </p>
</x-layouts.guest>
