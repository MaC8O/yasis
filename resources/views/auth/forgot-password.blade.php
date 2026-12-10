{{--
    "Forgot your password?" in English or Myanmar (lang/<locale>/forgot_password.php). While mail
    isn't set up it says to contact the school office for a reset code and shows the code form,
    with no e-mail form and no word about e-mail beyond the sign-in label ("staff email"). With
    real mail the e-mail form is back, with the office and the code form one link away.
--}}
<x-layouts.guest :title="__('forgot_password.page_title')" :public-language="true">
    <div class="flex items-center gap-3 mb-6">
        <x-school-logo size="w-11 h-11" />
        <div>
            @php $school = \App\Support\SchoolProfile::current(); @endphp
            <p class="font-bold text-neutral-900 leading-tight">{{ $school->nameEn() }}</p>
            @if ($school->nameMy())<p class="text-sm text-neutral-700 leading-tight" lang="my">{{ $school->nameMy() }}</p>@endif
            <p class="text-sm text-neutral-500 leading-tight">{{ __('reset_code.system') }}</p>
        </div>
    </div>

    <h1 class="text-2xl font-bold text-neutral-900">{{ __('forgot_password.title') }}</h1>

    @if (\App\Support\MailSetup::configured())
        <p class="text-sm text-neutral-500 mt-1 mb-6">{{ __('forgot_password.with_mail_intro') }}</p>

        @if (session('status'))
            <div class="mb-4 text-sm text-success bg-success-soft border border-success-line rounded-lg px-3 py-2">{{ session('status') }}</div>
        @endif
        @if ($errors->any())
            <div class="mb-4 text-sm text-danger bg-danger-soft border border-danger-line rounded-lg px-3 py-2">{{ $errors->first() }}</div>
        @endif

        <form method="POST" action="{{ route('password.email') }}" class="space-y-4" data-email-form>
            @csrf
            <div>
                <label for="email" class="block text-sm font-semibold text-neutral-900 mb-1">{{ __('forgot_password.email') }}</label>
                <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus
                    class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-base focus:outline-none focus:ring-2 focus:ring-gold min-h-[44px]">
            </div>
            <button type="submit" class="w-full bg-gold hover:bg-gold-dark text-neutral-900 font-bold rounded-lg py-3 text-sm transition min-h-[44px]">{{ __('forgot_password.send') }}</button>
        </form>

        <p class="text-sm text-neutral-500 mt-6">{{ __('forgot_password.no_email') }}</p>
        <p class="text-center mt-4 space-x-4">
            <a href="{{ route('password.code') }}" class="text-sm text-neutral-500 hover:text-neutral-800 underline">{{ __('reset_code.title') }}</a>
            <a href="{{ route('login') }}" class="text-sm text-neutral-500 hover:text-neutral-800 underline">{{ __('reset_code.back') }}</a>
        </p>
    @else
        <div class="mt-3 text-sm text-neutral-800 bg-gold/10 border border-gold rounded-lg px-3 py-2" data-contact-office>{{ __('forgot_password.office') }}</div>
        <p class="text-sm text-neutral-500 mt-3 mb-6">{{ __('forgot_password.then_enter') }}</p>

        @include('auth.partials.reset-code-form')

        <p class="text-center mt-4">
            <a href="{{ route('login') }}" class="text-sm text-neutral-500 hover:text-neutral-800 underline">{{ __('reset_code.back') }}</a>
        </p>
    @endif
</x-layouts.guest>
