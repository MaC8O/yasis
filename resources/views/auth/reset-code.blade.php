{{-- "I have a reset code" (R3), in English or Myanmar (R4): lang/<locale>/reset_code.php. --}}
<x-layouts.guest :title="__('reset_code.page_title')" :public-language="true">
    <div class="flex items-center gap-3 mb-6">
        <span class="w-11 h-11 rounded-xl bg-gold text-ink font-extrabold text-xl flex items-center justify-center shrink-0" aria-hidden="true">Y</span>
        <div>
            <p class="font-bold text-neutral-900 leading-tight">{{ __('reset_code.school') }}</p>
            <p class="text-sm text-neutral-500 leading-tight">{{ __('reset_code.system') }}</p>
        </div>
    </div>

    <h1 class="text-2xl font-bold text-neutral-900">{{ __('reset_code.title') }}</h1>
    <p class="text-sm text-neutral-500 mt-1 mb-6">{{ __('reset_code.intro') }}</p>

    @include('auth.partials.reset-code-form')

    <p class="text-center mt-4">
        <a href="{{ route('login') }}" class="text-sm text-neutral-500 hover:text-neutral-800 underline">{{ __('reset_code.back') }}</a>
    </p>
</x-layouts.guest>
