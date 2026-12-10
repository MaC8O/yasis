@props(['title' => null, 'errorHeading' => null, 'languageSwitch' => true])
{{--
    Public pages of online registration (no account): a wide, light page that works on a phone, in
    English or Myanmar (R4). The language switch reloads the page with ?lang=; SetPublicLocale keeps
    the choice for the visit. Myanmar text uses Noto Sans Myanmar, served from this app.
--}}
@php
    $locale = app()->getLocale();
    $errorHeading ??= trans_choice('apply.errors.heading', $errors->count());
@endphp
<!DOCTYPE html>
<html lang="{{ $locale }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#141a17">
    <meta name="robots" content="noindex">
    <title>{{ $title ?? __('apply.page_title') }}</title>
    <x-favicons />
    @vite(['resources/css/app.css', 'resources/css/myanmar.css', 'resources/js/apply-form.js', 'resources/js/app.js'])
    <style>@media print { .no-print { display: none !important; } body { background: #fff !important; } }</style>
</head>
<body class="bg-neutral-100 min-h-screen antialiased text-neutral-900 font-public">
    <header class="bg-ink text-white no-print">
        <div class="max-w-3xl mx-auto px-4 sm:px-6 py-4 flex items-center gap-3">
            <x-school-logo size="w-10 h-10" />
            <div class="min-w-0 flex-1">
                @php $school = \App\Support\SchoolProfile::current(); @endphp
                <p class="font-bold leading-tight">{{ $school->nameEn() }}</p>
                @if ($school->nameMy())<p class="text-sm leading-tight" lang="my">{{ $school->nameMy() }}</p>@endif
                <p class="text-xs text-white/70 leading-tight">{{ $school->contactLine(__('apply.phone_label')) }}</p>
            </div>
        </div>
        <div class="max-w-3xl mx-auto px-4 sm:px-6 pb-3 -mt-1 flex flex-wrap items-center justify-between gap-2">
            @if ($languageSwitch)
                <x-public-language-switch />
            @else
                <span></span>
            @endif
            {{-- Advisor review, point 6: Help opens the user manual at "Applying online (parents)". --}}
            <a href="{{ \App\Http\Controllers\HelpController::urlFor('public') }}" class="rounded-lg px-3 py-1.5 min-h-[36px] inline-flex items-center gap-1.5 text-sm font-semibold text-white/90 underline hover:bg-white/10" data-help-link>
                <x-icon name="help" class="w-4 h-4" /> {{ __('apply.footer.help') }}
            </a>
        </div>
    </header>

    <main class="max-w-3xl mx-auto px-3 sm:px-6 py-5 sm:py-8 space-y-4">
        @if (session('warning'))
            <div role="alert" class="flex items-start gap-3 bg-warning-soft border border-warning-line text-warning text-sm rounded-xl px-4 py-3" data-flash="warning">
                <x-icon name="alert" class="w-5 h-5 mt-0.5" />
                <p>{{ session('warning') }}</p>
            </div>
        @endif
        {{-- A refused application: what the browser can't keep (files) or never keeps (the NRC number) must be added again. --}}
        @if (session('reattach') || session('reattach_nrc'))
            <div role="alert" class="flex items-start gap-3 bg-warning-soft border border-warning-line text-warning text-sm rounded-xl px-4 py-3" data-reattach>
                <x-icon name="upload" class="w-5 h-5 mt-0.5" />
                <div class="space-y-1">
                    @if (session('reattach'))
                        <p data-reattach-files><span class="font-semibold">{{ __('apply.errors.reattach_title') }}</span> {{ __('apply.errors.reattach') }}</p>
                    @endif
                    @if (session('reattach_nrc'))
                        <p data-reattach-nrc><span class="font-semibold">{{ __('apply.errors.reattach_nrc_title') }}</span> {{ __('apply.errors.reattach_nrc') }}</p>
                    @endif
                </div>
            </div>
        @endif
        @if ($errors->any())
            <div role="alert" class="flex items-start gap-3 bg-danger-soft border border-danger-line text-danger text-sm rounded-xl px-4 py-3" data-errors>
                <x-icon name="alert" class="w-5 h-5 mt-0.5" />
                <div>
                    <p class="font-semibold" data-errors-heading>{{ $errorHeading }}</p>
                    <ul class="list-disc list-inside mt-1 space-y-0.5">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            </div>
        @endif

        {{ $slot }}

        <footer class="pt-2 pb-6 text-xs text-neutral-500 flex flex-wrap justify-between gap-2 no-print">
            <span>© {{ now()->year }} {{ \App\Support\SchoolProfile::current()->nameEn() }}</span>
            <span>@if (\App\Support\OnlineRegistration::enabled())<a href="{{ route('apply.create') }}" class="underline">{{ __('apply.footer.form') }}</a> · <a href="{{ route('apply.status') }}" class="underline">{{ __('apply.footer.status') }}</a> · @endif<a href="{{ route('login') }}" class="underline">{{ __('apply.footer.sign_in') }}</a> · <a href="{{ \App\Http\Controllers\HelpController::urlFor('public') }}" class="underline">{{ __('apply.footer.help') }}</a></span>
        </footer>
    </main>
</body>
</html>
