{{-- What applying this batch would leave out now (PromotionService::sentences): checked again when the Principal approves. --}}
@if ($changes['skipped'] || $changes['kept'])
    <div class="mt-2 rounded-lg border border-warning-line bg-warning-soft px-3 py-2 text-xs text-warning" data-batch-changes>
        @if ($changes['skipped'])
            <p class="font-semibold">Will be skipped: {{ count($changes['skipped']) }}</p>
            <ul class="mt-1 space-y-0.5">@foreach ($changes['skipped'] as $line)<li>{{ $line }}</li>@endforeach</ul>
        @endif
        @if ($changes['kept'])
            <p class="font-semibold mt-1">Will keep the class they already have: {{ count($changes['kept']) }}</p>
            <ul class="mt-1 space-y-0.5">@foreach ($changes['kept'] as $line)<li>{{ $line }}</li>@endforeach</ul>
        @endif
    </div>
@endif
