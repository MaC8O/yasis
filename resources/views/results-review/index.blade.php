{{-- Phase 10b: a class's results for a term, read-only, with the Registrar's review. VP and Principal: read-only. --}}
@php
    $badge = ['vp_academic' => 'VP Academic'][$role] ?? ucfirst(str_replace('_', ' ', $role));
    $cell = fn ($s) => $s === null || ! $s->taken ? '' : ($s->usesCompletion() ? ($s->bandLabel ?? '—') : ($s->roundedMark ?? '—'));
    $review = $status['review'];
@endphp
<x-app-layout title="Results Review" subtitle="Each class's marks and positions for a term, read-only. The Registrar reviews them between the Principal's lock and the release." :badge="$badge" :role="$role">
    <x-card>
        <form method="GET" class="grid grid-cols-1 sm:grid-cols-3 gap-4 items-end">
            <div>
                <label for="rr-section" class="block text-sm font-semibold mb-1">Class</label>
                <select id="rr-section" name="section" onchange="this.form.submit()" class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2 text-sm min-h-[44px]">
                    @foreach ($sections as $s)<option value="{{ $s->id }}" @selected($s->id === $section->id)>{{ $s->name }}</option>@endforeach
                </select>
            </div>
            <div>
                <label for="rr-term" class="block text-sm font-semibold mb-1">Term</label>
                <select id="rr-term" name="term" onchange="this.form.submit()" class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2 text-sm min-h-[44px]">
                    @foreach ($terms as $t)<option value="{{ $t->id }}" @selected($t->id === $term->id)>{{ $t->name }}{{ $t->is_locked ? ' (locked)' : '' }}</option>@endforeach
                </select>
            </div>
            <noscript><button type="submit" class="bg-brand text-white font-semibold rounded-lg px-4 py-2 text-sm min-h-[44px]">Show</button></noscript>
            <p class="text-sm sm:text-right">
                <a href="{{ route('top-three.index', ['term' => $term->id]) }}" class="font-semibold text-brand hover:underline">Top three in every class →</a>
            </p>
        </form>
    </x-card>

    {{-- The review --}}
    <x-card title="Registrar's review" data-review-status="{{ $status['current'] ? 'reviewed' : ($review ? 'stale' : 'not-reviewed') }}">
        @if ($status['current'])
            <p class="text-sm text-success font-semibold">Reviewed by {{ $review->user?->name }} on {{ $review->acknowledged_at->format('j M Y, H:i') }}.</p>
            @if ($review->note)<p class="mt-1 text-sm text-neutral-700" data-review-note>Note: {{ $review->note }}</p>@endif
            @if ($canReview && ! $term->results_released)
                <form method="POST" action="{{ route('results-review.withdraw', [$section, $term]) }}" class="mt-2">@csrf
                    <button type="submit" class="text-xs font-semibold text-danger hover:underline min-h-[36px]">Withdraw my review</button>
                </form>
            @endif
        @else
            @if ($review)
                <p class="text-sm text-warning" data-review-stale>Reviewed by {{ $review->user?->name }} on {{ $review->acknowledged_at->format('j M Y, H:i') }}, but it no longer counts: {{ $status['stale'] }} Review it again.</p>
            @else
                <p class="text-sm text-neutral-600">Not reviewed yet.</p>
            @endif
            @php $openReopening = \App\Models\TermReopening::with('requestedBy', 'decidedBy')->open()->where('term_id', $term->id)
                ->whereHas('sections', fn ($q) => $q->where('section_id', $section->id))->latest('id')->first(); @endphp
            @if ($openReopening)
                <p class="mt-2 text-sm text-tint-blue-ink" data-reopened-banner>{{ $openReopening->banner() }}. Review it after the Principal locks the class again.</p>
            @endif
            @if ($canReview)
                @if ($term->is_locked && $openReopening)
                    <button type="button" disabled class="mt-3 bg-neutral-300 text-neutral-600 font-semibold rounded-lg px-5 py-2.5 text-sm min-h-[44px] cursor-not-allowed">Mark as reviewed</button>
                @elseif ($term->is_locked)
                    <form method="POST" action="{{ route('results-review.store', [$section, $term]) }}" class="mt-3 space-y-2">@csrf
                        <label for="rr-note" class="block text-sm font-semibold">Note (optional)</label>
                        <textarea id="rr-note" name="note" rows="2" maxlength="500" class="w-full rounded-lg border border-neutral-200 px-3 py-2 text-sm" placeholder="Anything you checked or want the Principal to know">{{ old('note') }}</textarea>
                        <button type="submit" class="bg-brand text-white font-semibold rounded-lg px-5 py-2.5 text-sm min-h-[44px]">Mark {{ $section->name }}, {{ $term->name }} as reviewed</button>
                    </form>
                @else
                    <button type="button" disabled aria-describedby="rr-reason" class="mt-3 bg-neutral-300 text-neutral-600 font-semibold rounded-lg px-5 py-2.5 text-sm min-h-[44px] cursor-not-allowed">Mark as reviewed</button>
                    <p id="rr-reason" class="mt-2 text-sm text-neutral-500">You can review once the Principal has locked {{ $term->name }}, so you review the final marks.</p>
                @endif
            @endif
        @endif
    </x-card>

    {{-- The marks --}}
    <x-card :title="$section->name.' · '.$term->name" :subtitle="$results->frozen ? 'The figures frozen when the term was locked.' : ($results->lockedWithoutFreeze ? 'Locked, but its results weren\'t frozen.' : 'Provisional: the term is open and marks can still change.')">
        @if (! $results->frozen)
            <p class="mb-3 inline-block rounded-full bg-tint-yellow px-3 py-1 text-xs font-semibold text-tint-yellow-ink" data-provisional>Provisional</p>
        @endif
        @if ($term->is_locked)
            <x-correct-after-lock :term="$term" class="mb-3" />
        @endif
        @if ($students->isEmpty())
            <p class="text-sm text-neutral-400">No students in this class.</p>
        @else
            {{-- Tablet and up: students against subjects; the table scrolls inside the card. --}}
            <div class="hidden sm:block overflow-x-auto" data-results-table>
                <table class="w-full text-sm">
                    <thead>
                        <tr class="text-left text-xs text-neutral-500 border-b border-neutral-200">
                            <th class="py-2 pr-3 font-semibold sticky left-0 bg-white">Student</th>
                            @foreach ($subjects as $subject)<th class="py-2 px-2 font-semibold text-right whitespace-nowrap" title="{{ $subject->name }}">{{ $subject->code }}</th>@endforeach
                            <th class="py-2 px-2 font-semibold whitespace-nowrap">Result</th>
                            <th class="py-2 pl-2 font-semibold text-right">Position</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($students as $student)
                            @php $r = $results->for($student); @endphp
                            <tr class="border-b border-neutral-100" data-student="{{ $student->id }}">
                                <td class="py-1.5 pr-3 whitespace-nowrap sticky left-0 bg-white">{{ $student->name }}@if ($student->left_on)<span class="block text-xs text-neutral-500" data-left-on>Left on {{ \Illuminate\Support\Carbon::parse($student->left_on)->format('j M Y') }}</span>@endif</td>
                                @foreach ($subjects as $subject)
                                    @php $s = $r?->subject($subject->code); @endphp
                                    <td class="py-1.5 px-2 text-right tabular-nums {{ $s?->isFail ? 'text-danger font-semibold' : '' }}">{{ $cell($s) }}</td>
                                @endforeach
                                <td class="py-1.5 px-2 text-xs min-w-[12rem]">{{ $r?->summary() ?? '—' }}{{ $r?->average !== null && $r?->basis !== 'average' ? ' · average '.$r->average : '' }}</td>
                                <td class="py-1.5 pl-2 text-right tabular-nums font-semibold" data-position>{{ $r?->position ? $r->position.($r->rankedCount ? ' of '.$r->rankedCount : '') : ($r?->positionText() ?? '—') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{-- Phones: one card per student. --}}
            <div class="sm:hidden space-y-2" data-results-cards>
                @foreach ($students as $student)
                    @php $r = $results->for($student); @endphp
                    <div class="rounded-lg border border-neutral-100 px-3 py-2">
                        <div class="flex justify-between gap-3">
                            <p class="font-semibold">{{ $student->name }}@if ($student->left_on)<span class="block text-xs font-normal text-neutral-500">Left on {{ \Illuminate\Support\Carbon::parse($student->left_on)->format('j M Y') }}</span>@endif</p>
                            <p class="tabular-nums font-semibold whitespace-nowrap" data-position>{{ $r?->position ? 'No. '.$r->position : ($r?->positionText() ?? '—') }}</p>
                        </div>
                        <p class="text-xs text-neutral-600">{{ $r?->summary() ?? '—' }}</p>
                        <dl class="mt-1 grid grid-cols-3 gap-x-3 gap-y-0.5 text-xs">
                            @foreach ($subjects as $subject)
                                @php $s = $r?->subject($subject->code); @endphp
                                @if ($s?->taken)
                                    <div class="flex justify-between gap-1"><dt class="text-neutral-500">{{ $subject->code }}</dt><dd class="tabular-nums {{ $s->isFail ? 'text-danger font-semibold' : '' }}">{{ $cell($s) }}</dd></div>
                                @endif
                            @endforeach
                        </dl>
                    </div>
                @endforeach
            </div>
            <p class="mt-3 text-xs text-neutral-500">Marks in red are below the pass mark. Positions are dense: tied students share a place and the next place follows on (1, 2, 2, 3). A student who fails isn't ranked: the position reads "Fail". Grade 10 has no pass or fail here: MYUM's DHSC result decides. A student who left before the term's last day has no position and isn't in the "of" number.</p>
        @endif
    </x-card>
</x-app-layout>
