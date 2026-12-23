<x-layouts.guest :title="__('login.page_title')" :public-language="true">
    <div class="flex items-center gap-3 mb-6">
        <x-school-logo size="w-11 h-11" />
        <div>
            @php $school = \App\Support\SchoolProfile::current(); @endphp
            <p class="font-bold text-neutral-900 leading-tight">{{ $school->nameEn() }}</p>
            @if ($school->nameMy())<p class="text-sm text-neutral-700 leading-tight" lang="my">{{ $school->nameMy() }}</p>@endif
            <p class="text-sm text-neutral-500 leading-tight">{{ __('login.system') }}</p>
        </div>
    </div>

    <h1 class="text-2xl font-bold text-neutral-900">{{ __('login.title') }}</h1>
    <p class="text-sm text-neutral-500 mt-1 mb-6">{{ __('login.intro') }}</p>

    @if (session('status'))
        <div class="mb-4 text-sm text-success bg-success-soft border border-success-line rounded-lg px-3 py-2">
            {{ session('status') }}
        </div>
    @endif

    {{-- The idle limit ended the session (resources/js/session-timer.js sends every open tab here). --}}
    @if (request()->boolean('timed_out') && ! $errors->any() && ! session('status'))
        <div role="status" class="mb-4 text-sm text-warning bg-warning-soft border border-warning-line rounded-lg px-3 py-2" data-timed-out>
            {{ __('login.timed_out') }}
        </div>
    @endif

    @if ($errors->any())
        <div class="mb-4 text-sm text-danger bg-danger-soft border border-danger-line rounded-lg px-3 py-2">
            {{ $errors->first() }}
        </div>
    @endif

    <form method="POST" action="{{ route('login') }}" class="space-y-4" x-data="{ showPassword: false }">
        @csrf
        <div>
            <label for="email" class="block text-sm font-semibold text-neutral-900 mb-1">{{ __('login.login') }}</label>
            <input id="email" type="text" name="email" value="{{ old('email') }}" required autofocus autocomplete="username"
                placeholder="you@yasis.edu"
                class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-gold">
        </div>
        <div>
            <label for="password" class="block text-sm font-semibold text-neutral-900 mb-1">{{ __('login.password') }}</label>
            <div class="relative">
                <input :type="showPassword ? 'text' : 'password'" id="password" name="password" required autocomplete="current-password"
                    class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 pr-16 text-sm focus:outline-none focus:ring-2 focus:ring-gold">
                <button type="button" @click="showPassword = !showPassword"
                    class="absolute inset-y-0 right-0 px-3 text-xs font-semibold text-neutral-500 hover:text-neutral-800">
                    <span x-text="showPassword ? @js(__('login.hide')) : @js(__('login.show'))"></span>
                </button>
            </div>
        </div>
        <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
            {{-- While mail isn't set up, both pages would show the same reset code form: one link, to it. --}}
            <span class="ml-auto flex flex-col items-end gap-1 text-right">
                @if (\App\Support\MailSetup::configured())
                    <a href="{{ route('password.request') }}" class="text-sm text-neutral-500 hover:text-neutral-800 underline">{{ __('login.forgot') }}</a>
                    <a href="{{ route('password.code') }}" class="text-sm text-neutral-500 hover:text-neutral-800 underline" data-reset-code-link>{{ __('login.have_code') }}</a>
                @else
                    <a href="{{ route('password.code') }}" class="text-sm text-neutral-500 hover:text-neutral-800 underline" data-reset-code-link>{{ __('login.forgot_ask_office') }}</a>
                @endif
            </span>
        </div>
        <button type="submit"
            class="w-full bg-gold hover:bg-gold-dark text-neutral-900 font-bold rounded-lg py-3 text-sm transition">
            {{ __('login.submit') }}
        </button>
    </form>

    {{-- PR C2: only while online registration is on. --}}
    @if (\App\Support\OnlineRegistration::enabled())
    <div class="mt-6 rounded-xl border border-neutral-200 px-4 py-3 text-sm" data-apply-link>
        <p class="font-semibold text-neutral-800">{{ __('login.new_title') }}</p>
        <p class="text-neutral-600"><a href="{{ route('apply.create') }}" class="text-brand font-semibold underline">{{ __('login.apply') }}</a> · <a href="{{ route('apply.status') }}" class="underline">{{ __('login.check') }}</a></p>
    </div>
    @endif

    <p class="flex items-center justify-center gap-1.5 text-xs text-neutral-400 mt-6">
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" class="w-3.5 h-3.5">
            <path fill-rule="evenodd" d="M12 1.5a5.25 5.25 0 0 0-5.25 5.25v3a3 3 0 0 0-3 3v6a3 3 0 0 0 3 3h10.5a3 3 0 0 0 3-3v-6a3 3 0 0 0-3-3v-3c0-2.9-2.35-5.25-5.25-5.25Zm3.75 8.25v-3a3.75 3.75 0 1 0-7.5 0v3h7.5Z" clip-rule="evenodd" />
        </svg>
        {{ __('login.secured') }}
    </p>
</x-layouts.guest>
