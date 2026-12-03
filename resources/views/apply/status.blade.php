{{-- The status page: the reference and the child's date of birth give the status only. --}}
@php use App\Support\Admissions\PublicDate; @endphp
<x-layouts.public :title="__('apply.status_page.page_title')" :error-heading="__('apply.status_page.error_heading')">
    <section class="bg-white rounded-2xl border border-neutral-200 px-5 py-6 sm:px-8 max-w-xl">
        <h1 class="text-xl font-bold text-ink">{{ __('apply.status_page.title') }}</h1>
        <p class="mt-1 text-sm text-neutral-600">{{ __('apply.status_page.intro') }}</p>
        <form method="POST" action="{{ route('apply.status.lookup') }}" class="mt-4 space-y-4" data-status-form>
            @csrf
            <div>
                <label for="reference" class="block text-sm font-semibold">{{ __('apply.status_page.reference') }}</label>
                <input id="reference" name="reference" value="{{ old('reference', $result['reference'] ?? '') }}" required maxlength="20" placeholder="APP-2027-00042" autocomplete="off"
                       class="w-full rounded-lg border border-neutral-300 bg-white px-3 py-2 text-base min-h-[44px] mt-1 uppercase">
            </div>
            <div>
                <label for="date_of_birth" class="block text-sm font-semibold">{{ __('apply.status_page.date_of_birth') }}</label>
                <x-date-parts name="date_of_birth" :value="old('date_of_birth')" :from-year="1990" :to-year="now()->year" required :label="__('apply.status_page.date_of_birth')" />
            </div>
            <button type="submit" class="bg-brand text-white font-semibold rounded-lg px-6 py-3 text-sm min-h-[44px]">{{ __('apply.status_page.check') }}</button>
        </form>
    </section>

    @if ($result)
        <section class="bg-white rounded-2xl border-2 border-brand px-5 py-6 sm:px-8 max-w-xl" data-status-result>
            <p class="text-sm text-neutral-600">{{ __('apply.status_page.application', ['reference' => $result['reference']]) }}</p>
            <p class="text-2xl font-extrabold text-ink mt-1" data-status data-status-value="{{ $result['status'] }}">{{ __('apply.status_page.statuses.'.$result['status']) }}</p>
            <p class="text-sm text-neutral-600 mt-1">{{ __('apply.status_page.since', ['date' => PublicDate::date($result['changed'])]) }}</p>
            <p class="text-sm text-neutral-700 mt-3">{{ __('apply.status_page.explain.'.$result['status']) }}</p>
        </section>
    @endif
</x-layouts.public>
