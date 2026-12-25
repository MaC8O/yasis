<x-app-layout title="Approvals" subtitle="Two-key governance — you sign first, the Principal co-approves." badge="VP Academic" role="vp_academic">
    <x-card title="Promotion batches">
        <div class="space-y-4">
            @forelse ($promotionBatches as $batch)
                <div class="flex items-center justify-between border-b border-neutral-100 last:border-0 pb-4">
                    <div>
                        <p class="font-semibold text-sm">{{ $batch->fromSection->name }} ({{ $batch->fromSection->academicYear?->year_label }}): {{ $batch->items->count() }} {{ Str::plural('student', $batch->items->count()) }}</p>
                        <p class="text-xs text-neutral-500">Prepared by {{ $batch->preparedBy->user->name ?? '—' }}</p>
                        @include('promotions.partials.overrides', ['batch' => $batch])
                        @include('promotions.partials.changes', ['changes' => $promotionChanges[$batch->id]])
                    </div>
                    <div class="flex gap-3">
                        <form method="POST" action="{{ route('vp_academic.approvals.promotions.approve', $batch) }}">
                            @csrf
                            <button type="submit" class="bg-brand text-white font-semibold rounded-lg px-4 py-2 text-sm hover:bg-brand-dark transition-colors">Approve</button>
                        </form>
                        <form method="POST" action="{{ route('vp_academic.approvals.promotions.reject', $batch) }}">
                            @csrf
                            <button type="submit" class="border border-danger-line text-danger font-semibold rounded-lg px-4 py-2 text-sm hover:bg-danger-soft transition-colors">Return</button>
                        </form>
                    </div>
                </div>
            @empty
                <p class="text-sm text-neutral-400">No promotion batches awaiting your review.</p>
            @endforelse
        </div>
    </x-card>

    <x-card title="Transcript releases">
        <div class="space-y-4">
            @forelse ($transcripts as $doc)
                <div class="flex items-center justify-between border-b border-neutral-100 last:border-0 pb-4">
                    <div>
                        <p class="font-semibold text-sm">{{ $doc->student->name }}</p>
                        <p class="text-xs text-neutral-500">Prepared by {{ $doc->preparedBy->user->name ?? '—' }}</p>
                    </div>
                    <div class="flex gap-3">
                        <form method="POST" action="{{ route('vp_academic.approvals.transcripts.approve', $doc) }}">
                            @csrf
                            <button type="submit" class="bg-brand text-white font-semibold rounded-lg px-4 py-2 text-sm hover:bg-brand-dark transition-colors">Approve</button>
                        </form>
                        <form method="POST" action="{{ route('vp_academic.approvals.transcripts.reject', $doc) }}">
                            @csrf
                            <button type="submit" class="border border-danger-line text-danger font-semibold rounded-lg px-4 py-2 text-sm hover:bg-danger-soft transition-colors">Return</button>
                        </form>
                    </div>
                </div>
            @empty
                <p class="text-sm text-neutral-400">No transcripts awaiting your review.</p>
            @endforelse
        </div>
    </x-card>

    <x-card title="Post-lock grade changes" subtitle="Requested by teachers for locked terms — your approval is the first key; the Principal applies the second.">
        <div class="space-y-4">
            @forelse ($gradeChanges as $req)
                <div class="flex items-center justify-between border-b border-neutral-100 last:border-0 pb-4">
                    <div>
                        <p class="font-semibold text-sm">
                            {{ $req->student->name }} ·
                            {{ $req->assessment->category->subject->name ?? '' }} — {{ $req->assessment->name }}
                            ({{ $req->term->name }}):
                            {{ $req->old_score !== null ? $req->old_score + 0 : 'no score' }} → <span class="text-brand">{{ $req->new_score + 0 }}</span>
                        </p>
                        <p class="text-xs text-neutral-500">
                            {{ $req->assessment->category->section->name ?? '' }} ·
                            Requested by {{ $req->requestedBy->user->name ?? '—' }} · Reason: {{ $req->reason }}
                        </p>
                    </div>
                    <div class="flex gap-3">
                        <form method="POST" action="{{ route('vp_academic.approvals.grade-changes.approve', $req) }}">
                            @csrf
                            <button type="submit" class="bg-brand text-white font-semibold rounded-lg px-4 py-2 text-sm hover:bg-brand-dark transition-colors">Approve</button>
                        </form>
                        <form method="POST" action="{{ route('vp_academic.approvals.grade-changes.reject', $req) }}">
                            @csrf
                            <button type="submit" class="border border-danger-line text-danger font-semibold rounded-lg px-4 py-2 text-sm hover:bg-danger-soft transition-colors">Reject</button>
                        </form>
                    </div>
                </div>
            @empty
                <p class="text-sm text-neutral-400">No grade-change requests awaiting your review.</p>
            @endforelse
        </div>
    </x-card>

    <x-card title="Reopen requests" subtitle="The Principal asks to reopen classes of a locked term to correct mistakes. While reopened, their teachers can correct marks, SUPW words, comments and ratings; the Principal then locks them again." data-vp-reopenings>
        <div class="space-y-4">
            @forelse ($reopenings as $r)
                <div class="border-b border-neutral-100 last:border-0 pb-4 space-y-2">
                    <p class="font-semibold text-sm">{{ $r->term->name }}: {{ $r->sections->pluck('section.name')->sort()->implode(', ') }}</p>
                    <p class="text-xs text-neutral-500">Requested by {{ $r->requestedBy?->name }} on {{ $r->requested_at->format('j M Y') }} · Reason: {{ $r->reason }}</p>
                    @foreach ($countAgain[$r->id] ?? [] as $c)
                        @include('vp_academic.approvals.partials.count-again')
                    @endforeach
                    <form method="POST" action="{{ route('vp_academic.approvals.reopenings.approve', $r) }}" class="inline">
                        @csrf
                        <button type="submit" class="bg-brand text-white font-semibold rounded-lg px-4 py-2 text-sm min-h-[44px] hover:bg-brand-dark transition-colors">Approve</button>
                    </form>
                    <form method="POST" action="{{ route('vp_academic.approvals.reopenings.reject', $r) }}" class="flex flex-wrap items-end gap-2">
                        @csrf
                        <div class="flex-1 min-w-[12rem]">
                            <label for="reject-note-{{ $r->id }}" class="block text-xs font-semibold mb-1">To reject, say why</label>
                            <input id="reject-note-{{ $r->id }}" type="text" name="note" maxlength="1000" class="w-full rounded-lg border border-neutral-200 px-3 py-2 text-sm min-h-[44px]">
                        </div>
                        <button type="submit" class="border border-danger-line text-danger font-semibold rounded-lg px-4 py-2 text-sm min-h-[44px] hover:bg-danger-soft transition-colors">Reject</button>
                    </form>
                </div>
            @empty
                <p class="text-sm text-neutral-400">No reopen requests awaiting your review.</p>
            @endforelse
        </div>
    </x-card>
</x-app-layout>
