{{-- What "Count this student again" does in one class, worked out now (TermReopeningService::countAgainPreview). $c, $r. --}}
@php $cards = fn ($n) => $n.' released report '.\Illuminate\Support\Str::plural('card', $n); @endphp
<div class="rounded-xl border border-warning-line bg-warning-soft p-3 text-sm text-warning space-y-1" data-count-again="{{ $c['section']->id }}">
    @if ($c['students']->isNotEmpty())
        <p class="font-semibold">Count again in {{ $c['section']->name }}: {{ $c['students']->implode(', ') }}</p>
        <p>They were marked as left by mistake when {{ $r->term->name }} was locked. If you approve, this changes when the Principal locks the class again:</p>
        <ul class="list-disc pl-5 space-y-0.5">
            <li data-total>Total number in class: {{ $c['total']['from'] }} → {{ $c['total']['to'] }}</li>
            @if ($c['year_total'])<li data-year-total>Total number in class for the year: {{ $c['year_total']['from'] }} → {{ $c['year_total']['to'] }}</li>@endif
            @forelse ($c['positions'] as $p)
                <li data-position>{{ $p['year'] ? 'Year position' : 'Position' }} of {{ $p['name'] }}: {{ $p['from'] ?? 'none' }} → {{ $p['to'] ?? 'none' }}</li>
            @empty
                <li>No position changes with the marks entered so far.</li>
            @endforelse
            <li class="font-semibold" data-cards>
                @if ($c['cards']['now'] || ! $c['cards']['waiting']){{ $cards($c['cards']['now']) }} will be marked Revised.@endif
                @if ($c['cards']['waiting']){{ $c['cards']['waiting'] }} report {{ \Illuminate\Support\Str::plural('card', $c['cards']['waiting']) }} will be marked Revised when the results are released again.@endif
            </li>
        </ul>
        @if ($c['unranked']->isNotEmpty())
            <p data-unranked>{{ $c['unranked']->implode(', ') }} would have no position yet: a mark is missing, or the result is a fail. Positions can still change when the teachers enter or correct marks.</p>
        @else
            <p>Positions can still change when the teachers correct marks.</p>
        @endif
    @endif
    @if ($c['gone']->isNotEmpty())
        <p class="font-semibold" data-gone>{{ $c['gone']->implode(', ') }} can't be counted again any more, because they left again. Reject the request with a note.</p>
    @endif
</div>
