@props(['title' => null, 'publicLanguage' => false])
{{-- Sign-in pages. With publicLanguage ("I have a reset code"), the page is in English or Myanmar like /apply (R4). --}}
<!DOCTYPE html>
<html lang="{{ $publicLanguage ? app()->getLocale() : 'en' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#141a17">
    <title>{{ $title ?? 'ISMS — '.\App\Support\SchoolProfile::current()->nameEn() }}</title>
    <x-favicons />
    @vite($publicLanguage ? ['resources/css/app.css', 'resources/css/myanmar.css', 'resources/js/app.js'] : ['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-ink min-h-screen flex flex-col items-center justify-center p-4 sm:p-8 antialiased
             bg-[radial-gradient(ellipse_at_top,var(--color-brand)_0%,transparent_60%)]">
    @if ($publicLanguage)
        <div class="w-full max-w-md flex justify-end mb-3"><x-public-language-switch /></div>
    @endif
    <div class="w-full max-w-md bg-white rounded-2xl shadow-2xl shadow-black/40 p-8 border-t-4 border-gold {{ $publicLanguage ? 'font-public' : '' }}">
        {{ $slot }}
    </div>
    <p class="mt-6 text-xs text-neutral-500">© {{ now()->year }} {{ \App\Support\SchoolProfile::current()->nameEn() }} ·
        {{-- Advisor review, point 6: Help opens the manual at "Signing in and your account". --}}
        <a href="{{ \App\Http\Controllers\HelpController::urlFor('sign-in') }}" class="underline text-neutral-300 hover:text-white" data-help-link>{{ $publicLanguage ? __('apply.footer.help') : 'Help (user manual)' }}</a></p>
    {{-- "Set your password" is signed in: the idle limit counts there too. --}}
    <x-session-timeout />
</body>
</html>
