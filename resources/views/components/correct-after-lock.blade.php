@props(['term'])
{{-- Defence follow-up: how a mistake is corrected once a term is locked, on every page that shows locked results. --}}
<details {{ $attributes->merge(['class' => 'rounded-xl border border-neutral-200 bg-neutral-50 px-4 py-3 text-sm text-neutral-700']) }} data-correct-after-lock>
    <summary class="cursor-pointer font-semibold text-neutral-800">How to correct results after a lock</summary>
    <ul class="mt-2 list-disc space-y-1 pl-5">
        <li><span class="font-semibold">One mark wrong or missing:</span> the subject teacher sends a grade change request from the locked gradebook, with a reason. The VP Academic approves it, then the Principal. The mark is changed, the class's results are frozen again with the same rules, and every step is in the audit log.</li>
        <li><span class="font-semibold">Anything else</span> (several marks, comments, ratings): ask the Principal.
            @if ($term->results_released)
                {{ $term->name }}'s results are released, so the term can't be unlocked.
            @else
                Until the results are released, the Principal can unlock the term, with a reason.
            @endif
        </li>
        <li><span class="font-semibold">Attendance:</span> the Registrar can still correct a day, but the report card keeps the days absent frozen with the term until the class's results are frozen again.</li>
    </ul>
</details>
