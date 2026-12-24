{{-- PR B: the controlled reopen of a locked term's classes. $reopenTerms (locked terms of the year), $yearSections, $reopenings. --}}
<x-card title="Reopen for corrections" subtitle="For mistakes found after a term is locked: you reopen classes with a reason, the VP Academic approves, teachers correct, and you lock them again. The term stays locked, so families keep their report card until then." data-reopen-card>
    @if ($reopenings->isNotEmpty())
        <ul class="mb-4 space-y-2 text-sm" data-reopenings>
            @foreach ($reopenings as $r)
                <li class="rounded-xl border border-neutral-200 px-3 py-2">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="font-semibold">{{ $r->term->name }}</span>
                        <x-badge :color="['Requested' => 'yellow', 'Approved' => 'blue', 'Closed' => 'green', 'Rejected' => 'pink', 'Cancelled' => 'neutral'][$r->status] ?? 'neutral'">{{ ['Requested' => 'Waiting for the VP', 'Approved' => 'Open for corrections', 'Closed' => 'Locked again', 'Rejected' => 'Rejected', 'Cancelled' => 'Cancelled'][$r->status] ?? $r->status }}</x-badge>
                        <span class="text-neutral-500">{{ $r->sections_count }} class(es) · requested {{ $r->requested_at->format('j M Y') }}</span>
                        <a href="{{ route('principal.reopenings.show', $r) }}" class="ml-auto font-semibold text-brand hover:underline min-h-[44px] inline-flex items-center">{{ $r->status === 'Approved' ? 'Review and lock again' : 'Open' }}</a>
                    </div>
                    <p class="text-neutral-600">{{ $r->reason }}</p>
                </li>
            @endforeach
        </ul>
    @endif

    @if ($reopenTerms->isEmpty())
        <p class="text-sm text-neutral-500">No term of {{ $activeYear?->year_label ?? 'this year' }} is locked, so there is nothing to reopen.</p>
    @else
        <form method="POST" action="{{ route('principal.reopenings.store') }}" id="reopen-request" class="space-y-3" x-data="{ scope: '{{ old('scope', 'classes') }}', term: '{{ ($reopenTerms->firstWhere('id', (int) old('term_id', request('reopen_term'))) ?? $reopenTerms->first())->id }}' }"
            onsubmit="return confirm('Ask the VP Academic to approve this reopen?')">
            @csrf
            <div>
                <label for="reopen-term" class="block text-sm font-semibold mb-1">Term</label>
                <select id="reopen-term" name="term_id" x-model="term" class="w-full rounded-lg border border-neutral-200 bg-white px-3 py-2 text-sm min-h-[44px]">
                    @foreach ($reopenTerms as $t)<option value="{{ $t->id }}" @selected((int) old('term_id', request('reopen_term')) === $t->id)>{{ $t->name }}</option>@endforeach
                </select>
            </div>
            <fieldset class="space-y-2">
                <legend class="text-sm font-semibold">Which classes</legend>
                <label class="flex items-center gap-2 text-sm"><input type="radio" name="scope" value="classes" x-model="scope"> Some classes</label>
                <div x-show="scope === 'classes'" class="grid grid-cols-2 sm:grid-cols-3 gap-1 pl-6">
                    @foreach ($yearSections as $s)
                        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="sections[]" value="{{ $s->id }}" @checked(in_array($s->id, (array) old('sections', [])))> {{ $s->name }}</label>
                    @endforeach
                </div>
                <label class="flex items-center gap-2 text-sm"><input type="radio" name="scope" value="whole" x-model="scope"> The whole term (every class)</label>
            </fieldset>
            @foreach ($reopenTerms as $t)
                @if ($countable->has($t->id))
                    <fieldset class="rounded-xl border border-neutral-200 p-3 space-y-1" x-show="term === '{{ $t->id }}'" :disabled="term !== '{{ $t->id }}'" data-count-again="{{ $t->id }}">
                        <legend class="px-1 text-sm font-semibold">Count this student again</legend>
                        <p class="text-xs text-neutral-500">Marked as left by mistake when {{ $t->name }} was locked, so they have no position in it. Tick a student and reopen their class. The VP Academic sees which positions change before approving.</p>
                        @foreach ($yearSections as $s)
                            @foreach ($countable[$t->id][$s->id] ?? [] as $studentId => $row)
                                <label class="flex items-start gap-2 text-sm min-h-[44px] py-2"><input type="checkbox" class="mt-0.5" name="count_again[{{ $s->id }}][]" value="{{ $studentId }}" @checked((int) old('term_id') === $t->id && in_array((string) $studentId, array_map('strval', (array) old('count_again.'.$s->id, [])), true))>
                                    <span>{{ $row['student']->name }}, {{ $s->name }} <span class="block text-xs text-neutral-500">Marked as left on {{ \Illuminate\Support\Carbon::parse($row['last_day'])->format('j M Y') }}, undone since</span></span></label>
                            @endforeach
                        @endforeach
                    </fieldset>
                @endif
            @endforeach
            <div>
                <label for="reopen-reason" class="block text-sm font-semibold mb-1">Why? (required, kept in the audit log and shown to the teachers)</label>
                <textarea id="reopen-reason" name="reason" rows="2" maxlength="1000" required class="w-full rounded-lg border border-neutral-200 bg-white px-3 py-2 text-sm">{{ old('reason') }}</textarea>
            </div>
            <p class="text-xs text-neutral-500">While reopened, teachers of those classes can correct marks, SUPW words, comments and ratings. Items, categories and grading rules stay as they were. Confirming cards, the Registrar's review, promotions and documents for those classes wait until you lock them again.</p>
            <button type="submit" class="bg-brand text-white font-semibold rounded-lg px-5 py-2.5 text-sm min-h-[44px] hover:bg-brand-dark">Ask to reopen</button>
        </form>
    @endif
</x-card>
