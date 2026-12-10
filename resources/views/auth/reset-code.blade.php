{{-- "I have a reset code" (R3), in English or Myanmar (R4): lang/<locale>/reset_code.php. --}}
<x-layouts.guest :title="__('reset_code.page_title')" :public-language="true">
    <div class="flex items-center gap-3 mb-6">
        <x-school-logo size="w-11 h-11" />
        <div>
            @php $school = \App\Support\SchoolProfile::current(); @endphp
            <p class="font-bold text-neutral-900 leading-tight">{{ $school->nameEn() }}</p>
            @if ($school->nameMy())<p class="text-sm text-neutral-700 leading-tight" lang="my">{{ $school->nameMy() }}</p>@endif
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
