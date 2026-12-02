{{-- Phase 10b: places 1, 2 and 3 in every class, from the stored positions (dense ties, L10). Read-only. --}}
@php $badge = ['vp_academic' => 'VP Academic'][$role] ?? ucfirst(str_replace('_', ' ', $role)); @endphp
<x-app-layout title="Top Three" :subtitle="'Places 1, 2 and 3 in each class, '.$year->year_label.'. Tied students share a place, so a place can hold more than one student.'" :badge="$badge" :role="$role">
    <x-card>
        <form method="GET" class="flex flex-wrap items-end gap-4">
            <div>
                <label for="tt-term" class="block text-sm font-semibold mb-1">Results for</label>
                <select id="tt-term" name="term" onchange="this.form.submit()" class="rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2 text-sm min-h-[44px]">
                    @foreach ($terms as $t)<option value="{{ $t->id }}" @selected($period === $t->id)>{{ $t->name }}{{ $t->is_locked ? ' (locked)' : '' }}</option>@endforeach
                    <option value="year" @selected($period === 'year')>The whole year</option>
                </select>
            </div>
            <noscript><button type="submit" class="bg-brand text-white font-semibold rounded-lg px-4 py-2 text-sm min-h-[44px]">Show</button></noscript>
        </form>
        <p class="mt-3 text-xs text-neutral-500" data-ties-note>Positions are dense (the school's answer to Q13): tied students share a place and all of them are shown. How ties in the top three are announced is still a question for the school (L10).</p>
    </x-card>

    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        @foreach ($classes as $c)
            <section class="bg-white rounded-2xl border border-neutral-200 p-4" data-class="{{ $c['section']->name }}">
                <header class="flex items-baseline justify-between gap-2">
                    <h2 class="font-bold text-ink">{{ $c['section']->name }}</h2>
                    @if ($c['frozen'])
                        <span class="text-[11px] font-semibold text-success" data-frozen>Final</span>
                    @else
                        <span class="rounded-full bg-tint-yellow px-2 py-0.5 text-[11px] font-semibold text-tint-yellow-ink" data-provisional>Provisional</span>
                    @endif
                </header>
                @if ($c['lockedWithoutFreeze'])
                    <p class="mt-1 text-xs text-warning">Locked, but its results weren't frozen: these are worked out now.</p>
                @endif
                @if ($c['ranked'] === 0)
                    <p class="mt-2 text-sm text-neutral-400">No positions yet{{ $c['pending'] ? '' : ': results are incomplete' }}.</p>
                @else
                    <ol class="mt-2 space-y-2">
                        @foreach ($c['places'] as $place => $students)
                            <li class="flex gap-3" data-place="{{ $place }}">
                                <span class="w-7 h-7 shrink-0 rounded-full {{ [1 => 'bg-gold text-ink', 2 => 'bg-neutral-200 text-ink', 3 => 'bg-tint-yellow text-tint-yellow-ink'][$place] }} text-sm font-bold flex items-center justify-center">{{ $place }}</span>
                                <div class="min-w-0 text-sm">
                                    @forelse ($students as $s)
                                        <p data-student-name><span class="font-semibold">{{ $s['name'] }}</span> <span class="text-xs text-neutral-500">{{ $s['result'] }}</span></p>
                                    @empty
                                        <p class="text-neutral-400">—</p>
                                    @endforelse
                                    @if ($students->count() > 1)<p class="text-[11px] text-neutral-500" data-tie>Tied: {{ $students->count() }} students share this place.</p>@endif
                                </div>
                            </li>
                        @endforeach
                    </ol>
                @endif
                @if ($c['pending'])
                    <p class="mt-2 text-xs text-neutral-500">{{ $c['pending'] }} {{ Str::plural('student', $c['pending']) }} with a class pending a school answer.</p>
                @endif
            </section>
        @endforeach
    </div>
</x-app-layout>
