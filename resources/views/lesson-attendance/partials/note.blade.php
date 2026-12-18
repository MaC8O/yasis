{{-- Lesson attendance PR 2: beside every lesson figure, so nobody takes them for the report card's. --}}
<p class="rounded-lg border border-info-line bg-info-soft px-3 py-2 text-xs text-neutral-700" role="note" data-lesson-note>
    <span class="font-semibold">Lesson attendance:</span> taken in each lesson. Not used for the report card, the 10% attendance mark or the 80% rule, which come from the daily register.
    @unless ($family ?? false)
        Percentage = present or late, out of the lessons recorded. A lesson never taken is left out and listed as not taken.
        Until the school decides, a double period counts as two lessons (L35) and late arrivals are shown as they are, not as absences (L37).
    @endunless
</p>
