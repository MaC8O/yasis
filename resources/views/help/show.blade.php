{{-- Help: the user manual (docs/user-manual.md) rendered inside the app (advisor review, point 6). --}}
@php
    $contents = view('help.partials.manual', ['html' => $html, 'toc' => $toc])->render();
@endphp
@if ($signedIn)
    <x-app-layout title="Help" subtitle="The ISMS user manual. Your role's section is opened for you; every other section is here too." :role="$role">
        {!! $contents !!}
    </x-app-layout>
@else
    <x-layouts.public title="Help — ISMS user manual" :language-switch="false">
        <div class="bg-white rounded-2xl border border-neutral-200 px-5 py-5 sm:px-8 sm:py-6">
            <h1 class="text-xl font-bold text-ink">Help</h1>
            <p class="text-sm text-neutral-600 mt-1">The ISMS user manual, in English. @if (\App\Support\OnlineRegistration::enabled())<a href="{{ url('/apply') }}" class="font-semibold text-brand underline">Back to online registration</a> · @endif<a href="{{ route('login') }}" class="font-semibold text-brand underline">Sign in</a></p>
        </div>
        {!! $contents !!}
    </x-layouts.public>
@endif
