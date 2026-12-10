{{-- PR C2: every /apply address while online registration is off (the Principal's switch on Setup & Controls). --}}
<x-layouts.public :title="__('apply.unavailable.page_title')">
    <section class="bg-white rounded-2xl border border-neutral-200 px-5 py-6 sm:px-8 max-w-xl" data-registration-unavailable>
        <h1 class="text-xl font-bold text-ink">{{ __('apply.unavailable.title') }}</h1>
        <p class="mt-2 text-sm text-neutral-700">{{ __('apply.unavailable.body') }}</p>
        <p class="mt-3 text-sm text-neutral-600">{{ __('apply.unavailable.contact_label') }} {{ \App\Support\SchoolProfile::current()->contactLine(__('apply.phone_label')) }}</p>
    </section>
</x-layouts.public>
