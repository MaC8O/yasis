{{--
    The school's error pages, 403, 404, 419 and 500 (advisor review, 4 December 2026, point 5): a
    plain message and a link back to the user's dashboard, or the home page when signed out.
    - Signed in (403, 404, 419): inside the app's layout, with the role's menu.
    - The public pages (online registration, "I have a reset code"): in the visitor's English or
      Myanmar, with the language switch.
    - 500 never touches the database (it may be what failed): the plain sign-in style page, and the
      dashboard link only if the user was already known before the error.
--}}
@php
    $code = (int) ($code ?? 500);
    // 500: the school's name from the defaults, not the database (the logo is read from disk).
    if ($code === 500) {
        \App\Support\SchoolProfile::useDefaults();
    }
    $request = request();
    $public = $request->is('apply', 'apply/*', 'reset-code', 'forgot-password');

    $user = null;
    try {
        $user = $code === 500 ? (auth()->hasUser() ? auth()->user() : null) : auth()->user();
    } catch (\Throwable) {
        $user = null;
    }

    // Staff pages stay in English, whatever the visitor chose on the public pages.
    app()->setLocale('en');
    if ($public) {
        try {
            app()->setLocale(\App\Http\Middleware\SetPublicLocale::current($request));
        } catch (\Throwable) {
            // No session (the error came before it started): English.
        }
    }

    $role = null;
    if ($user) {
        try {
            $role = $user->getRoleNames()->first();
        } catch (\Throwable) {
            $role = null;
        }
    }
    $dashboard = $role && \Illuminate\Support\Facades\Route::has("{$role}.dashboard") ? route("{$role}.dashboard") : null;
    // PR C2: the registration link only while online registration is on (a 500 reads no database: home).
    $registrationOn = false;
    if ($public && $code !== 500) {
        try {
            $registrationOn = \App\Support\OnlineRegistration::enabled();
        } catch (\Throwable) {
            $registrationOn = false;
        }
    }
    [$linkUrl, $linkText] = match (true) {
        $dashboard !== null => [$dashboard, __('errors.dashboard')],
        $public && $registrationOn => [url('/apply'), __('errors.registration')],
        default => [url('/'), __('errors.home')],
    };
    $title = __("errors.{$code}.title");
    $body = __("errors.{$code}.body");
    $inApp = $dashboard !== null && $code !== 500;
    // A refusal's own reason (written in English for staff, e.g. "You can only view your own children.").
    $detail = $code === 403 && ! $public && isset($exception) ? trim((string) $exception->getMessage()) : '';
    if (in_array($detail, ['Forbidden', 'This action is unauthorized.', 'User does not have the right roles.'], true)) {
        $detail = '';
    }
@endphp
@if ($inApp)
    <x-app-layout :title="$title" :role="$role">
        <x-card>
            <div class="py-4 text-center space-y-3" data-error-page="{{ $code }}">
                <p class="text-sm font-semibold text-neutral-500">{{ __('errors.code', ['code' => $code]) }}</p>
                <h1 class="text-2xl font-bold text-ink">{{ $title }}</h1>
                <p class="text-neutral-600 max-w-prose mx-auto">{{ $body }}</p>
                @if ($detail !== '')
                    <p class="text-sm text-neutral-500 max-w-prose mx-auto" data-error-detail>{{ $detail }}</p>
                @endif
                <a href="{{ $linkUrl }}" class="inline-block mt-2 bg-brand text-white font-semibold rounded-lg px-5 py-2.5 text-sm hover:bg-brand-dark" data-error-link>{{ $linkText }}</a>
            </div>
        </x-card>
    </x-app-layout>
@else
    <x-layouts.guest :title="$title.' — YASIS'" :public-language="$public">
        <div class="text-center space-y-3" data-error-page="{{ $code }}">
            <x-school-logo size="mx-auto w-12 h-12" />
            <p class="text-sm font-semibold text-neutral-500">{{ __('errors.code', ['code' => $code]) }}</p>
            <h1 class="text-2xl font-bold text-ink">{{ $title }}</h1>
            <p class="text-neutral-600">{{ $body }}</p>
            @if ($detail !== '')
                <p class="text-sm text-neutral-500" data-error-detail>{{ $detail }}</p>
            @endif
            <a href="{{ $linkUrl }}" class="inline-block mt-2 bg-brand text-white font-semibold rounded-lg px-5 py-2.5 text-sm hover:bg-brand-dark" data-error-link>{{ $linkText }}</a>
        </div>
    </x-layouts.guest>
@endif
