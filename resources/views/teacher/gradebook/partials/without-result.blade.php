{{-- In a reopened class: students of the class with no result in the locked term. $without, $term. --}}
@if ($without->isNotEmpty())
    <p class="text-sm text-neutral-600" data-without-result>No result in {{ $term->name }} when it was locked, so no marks can be entered: {{ $without->pluck('name')->implode(', ') }}.</p>
@endif
