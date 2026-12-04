@if ($toc)
    <nav aria-label="Sections of the manual" class="bg-white rounded-2xl border border-neutral-200 px-5 py-4 sm:px-8" data-help-toc>
        <p class="text-sm font-semibold mb-2">Sections</p>
        <ul class="flex flex-wrap gap-2 text-sm">
            @foreach ($toc as $item)
                <li><a href="#{{ $item['id'] }}" class="inline-block rounded-lg border border-neutral-200 px-3 py-1.5 text-brand font-semibold hover:bg-brand-soft">{{ $item['text'] }}</a></li>
            @endforeach
        </ul>
    </nav>
@endif
<article class="manual bg-white rounded-2xl border border-neutral-200 px-5 py-5 sm:px-8 sm:py-6" data-help-manual>
    {!! $html !!}
</article>
