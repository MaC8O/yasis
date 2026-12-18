{{-- The term (and, given $classes, the class) the lesson figures count. --}}
<form method="GET" class="flex flex-wrap gap-4 items-end">
    @foreach ($keep ?? [] as $k => $v)
        <input type="hidden" name="{{ $k }}" value="{{ $v }}">
    @endforeach
    @isset($classes)
        <div>
            <label for="la-class" class="block text-sm font-semibold mb-1">Class</label>
            <select id="la-class" name="section" onchange="this.form.submit()" class="rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm min-h-[44px]">
                @foreach ($classes as $c)
                    <option value="{{ $c->id }}" @selected($section && $c->id === $section->id)>{{ $c->name }}</option>
                @endforeach
            </select>
        </div>
    @endisset
    <div>
        <label for="la-term" class="block text-sm font-semibold mb-1">Term</label>
        <select id="la-term" name="term" onchange="this.form.submit()" class="rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm min-h-[44px]">
            @foreach ($terms as $t)
                <option value="{{ $t->id }}" @selected($term && $t->id === $term->id)>{{ $t->name }}{{ $t->end_date->gte(today()) ? ' (to date)' : '' }}</option>
            @endforeach
        </select>
    </div>
    <noscript><button type="submit" class="rounded-lg border border-neutral-200 px-4 py-2.5 text-sm font-semibold">Show</button></noscript>
</form>
