{{-- The status page: the reference and the child's date of birth give the status only. --}}
<x-layouts.public title="Check an application — Yangon Adventist Seminary">
    <section class="bg-white rounded-2xl border border-neutral-200 px-5 py-6 sm:px-8 max-w-xl">
        <h1 class="text-xl font-bold text-ink">Check an application</h1>
        <p class="mt-1 text-sm text-neutral-600">Enter the reference number from the receipt and the child's date of birth.</p>
        <form method="POST" action="{{ route('apply.status.lookup') }}" class="mt-4 space-y-4">
            @csrf
            <div>
                <label for="reference" class="block text-sm font-semibold">Reference number</label>
                <input id="reference" name="reference" value="{{ old('reference', $result['reference'] ?? '') }}" required maxlength="20" placeholder="APP-2027-00042" autocomplete="off"
                       class="w-full rounded-lg border border-neutral-300 bg-white px-3 py-2 text-base min-h-[44px] mt-1 uppercase">
            </div>
            <div>
                <label for="date_of_birth" class="block text-sm font-semibold">Child's date of birth</label>
                <input id="date_of_birth" name="date_of_birth" type="date" value="{{ old('date_of_birth') }}" required class="w-full rounded-lg border border-neutral-300 bg-white px-3 py-2 text-base min-h-[44px] mt-1">
            </div>
            <button type="submit" class="bg-brand text-white font-semibold rounded-lg px-6 py-3 text-sm min-h-[44px]">Check</button>
        </form>
    </section>

    @if ($result)
        <section class="bg-white rounded-2xl border-2 border-brand px-5 py-6 sm:px-8 max-w-xl" data-status-result>
            <p class="text-sm text-neutral-600">Application {{ $result['reference'] }}</p>
            <p class="text-2xl font-extrabold text-ink mt-1" data-status>{{ $result['status'] }}</p>
            <p class="text-sm text-neutral-600 mt-1">Since {{ $result['changed']->format('j F Y') }}</p>
            <p class="text-sm text-neutral-700 mt-3">
                @switch($result['status'])
                    @case('Submitted') The school has received the application and will review it. @break
                    @case('Under review') The school is reviewing the application. @break
                    @case('Granted') Admission is granted. The school will contact you about registration day. @break
                    @case('Withheld') The decision is on hold. The school will contact you. @break
                    @case('Denied') The application was not accepted. Please contact the school with any questions. @break
                @endswitch
            </p>
        </section>
    @endif
</x-layouts.public>
