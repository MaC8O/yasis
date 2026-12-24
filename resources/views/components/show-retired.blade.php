@props(['count', 'shown', 'url'])
{{-- Retired grade levels are hidden until asked for. $url(query) = the page's address with that query. --}}
@if ($count)
    <a href="{{ $url($shown ? [] : ['retired' => 1]) }}" class="mt-2 inline-flex items-center min-h-[44px] text-sm font-semibold text-info hover:underline" data-show-retired>{{ $shown ? 'Hide retired' : "Show retired ({$count})" }}</a>
@endif
