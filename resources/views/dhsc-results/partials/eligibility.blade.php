{{-- REG-7: one line per student; the full reasons open on a tap. --}}
@if ($row['eligibility_short'] ?? null)
    <details>
        <summary class="cursor-pointer min-h-[44px] sm:min-h-0 py-1">{{ $row['eligibility_short'] }}</summary>
        <p class="mt-1 text-neutral-600">{{ $row['eligibility'] }}</p>
    </details>
@else
    {{ $row['eligibility'] }}
@endif
