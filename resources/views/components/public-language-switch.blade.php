@props(['dark' => true])
{{--
    English / မြန်မာ on the public pages (R4). Each link reloads the same page with ?lang=, which
    SetPublicLocale remembers. On the application form, a script asks first when a reload would
    lose files or details the browser draft doesn't keep (data-lang-switch).
--}}
@php $current = app()->getLocale(); @endphp
<nav class="flex items-center gap-1 text-sm no-print" aria-label="{{ __('apply.lang.label') }}" data-language-switch>
    <span class="sr-only">{{ __('apply.lang.label') }}:</span>
    @foreach (\App\Http\Middleware\SetPublicLocale::LOCALES as $code)
        @if ($code === $current)
            <span class="rounded-lg px-3 py-1.5 min-h-[36px] inline-flex items-center font-semibold {{ $dark ? 'bg-white text-ink' : 'bg-ink text-white' }}" lang="{{ $code }}" aria-current="true">{{ __('apply.lang.'.$code) }}</span>
        @else
            <a href="{{ request()->url() }}?lang={{ $code }}" lang="{{ $code }}" hreflang="{{ $code }}" data-lang-switch="{{ $code }}"
               class="rounded-lg px-3 py-1.5 min-h-[36px] inline-flex items-center font-semibold underline {{ $dark ? 'text-white/90 hover:bg-white/10' : 'text-brand hover:bg-brand-soft' }}">{{ __('apply.lang.'.$code) }}</a>
        @endif
    @endforeach
</nav>
