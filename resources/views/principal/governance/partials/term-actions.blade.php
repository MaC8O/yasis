{{-- The correction flow beside each term of the calendar. Unlock and Lock again: the current term only, before its
     first release. Any other locked term, and one that was ever released: Reopen to fix mistakes. A reopen waiting or in progress:
     the four-step tracker instead. $term, $currentTerm, $previousFreeze, $trackers. --}}
@php
    $isCurrent = $term->id === $currentTerm?->id;
    $tracks = $trackers[$term->id] ?? collect();
    $link = 'inline-flex items-center gap-1.5 rounded-lg border bg-white px-3 min-h-11 text-xs font-semibold';
@endphp
@if ($tracks->isNotEmpty() || $term->is_locked || ($isCurrent && $previousFreeze))
    <tr class="border-b border-neutral-100 last:border-0" data-term-actions="{{ $term->id }}">
        <td colspan="4" class="pb-3">
            @if ($tracks->isNotEmpty())
                @foreach ($tracks as $t)
                    @php
                        $r = $t['reopening'];
                        $p = $t['progress'];
                        $approved = $r->status === \App\Models\TermReopening::APPROVED;
                        $current = ! $approved ? 2 : ($p['ready'] ? 4 : 3);
                        $classes = $r->sections->map(fn ($s) => $s->section?->name)->filter()->sort()->values();
                        $steps = [
                            1 => ['Requested', $r->requestedBy?->name.' · '.$r->requested_at->format('j M, H:i')],
                            2 => ['Approved by VP', $approved ? $r->decidedBy?->name.' · '.$r->decided_at?->format('j M, H:i') : 'Waiting for the VP Academic'],
                            3 => ['Teachers fixing', $approved ? $p['done'].' of '.$p['total'].' '.\Illuminate\Support\Str::plural('subject', $p['total']).' done' : 'After the VP approves'],
                            4 => ['Ready to lock again', $p['ready'] ? 'Every subject is done' : 'When every subject is done'],
                        ];
                    @endphp
                    <div class="rounded-xl border border-neutral-200 p-3 {{ $loop->first ? '' : 'mt-2' }}" data-reopen-tracker="{{ $r->id }}" data-current-step="{{ $current }}">
                        <p class="text-xs text-neutral-600">
                            <span class="font-semibold text-ink">Reopened to fix mistakes:</span>
                            {{ $classes->count() > 4 ? $classes->count().' classes' : $classes->implode(', ') }}
                        </p>
                        <ol class="mt-2 grid grid-cols-1 sm:grid-cols-2 gap-2">
                            @foreach ($steps as $n => [$label, $detail])
                                @php $state = $n < $current ? 'done' : ($n === $current ? 'current' : 'next'); @endphp
                                <li class="flex items-start gap-2 rounded-lg border px-2.5 py-2 text-xs
                                        {{ $state === 'current' ? 'border-brand bg-brand-soft' : 'border-neutral-200 bg-white' }}"
                                    data-step="{{ $n }}" data-step-state="{{ $state }}" @if ($state === 'current') aria-current="step" @endif>
                                    <span class="mt-0.5 inline-flex w-5 h-5 shrink-0 items-center justify-center rounded-full text-[11px] font-semibold
                                            {{ $state === 'done' ? 'bg-brand text-white' : ($state === 'current' ? 'border-2 border-brand text-brand' : 'border border-neutral-300 text-neutral-400') }}">
                                        @if ($state === 'done')<x-icon name="check" class="w-3 h-3" />@else{{ $n }}@endif
                                    </span>
                                    <span>
                                        <span class="block font-semibold {{ $state === 'next' ? 'text-neutral-500' : 'text-ink' }}">{{ $label }}</span>
                                        <span class="block {{ $state === 'next' ? 'text-neutral-400' : 'text-neutral-600' }}" data-step-detail>{{ $detail }}</span>
                                    </span>
                                </li>
                            @endforeach
                        </ol>
                        <a href="{{ route('principal.reopenings.show', $r) }}" class="mt-2 {{ $link }} {{ $p['ready'] ? 'border-brand text-brand' : 'border-neutral-300 text-neutral-700' }}" data-tracker-open>
                            {{ $p['ready'] ? 'Review and lock again' : 'Open' }}
                        </a>
                    </div>
                @endforeach
            @elseif ($term->is_locked && $isCurrent && ! $term->everReleased())
                <a href="#unlock-reason" class="{{ $link }} border-neutral-300 text-neutral-800" data-unlock-to-fix>
                    <x-icon name="lock-open" class="w-4 h-4" /> Unlock to fix
                </a>
            @elseif ($term->is_locked)
                <a href="{{ route('principal.governance.index', ['reopen_term' => $term->id]) }}#reopen-request" class="{{ $link }} border-brand text-brand" data-reopen-to-fix>
                    Reopen to fix mistakes
                </a>
            @else
                <a href="#lock-term" class="{{ $link }} border-brand text-brand" data-lock-again>Lock again</a>
                <span class="ml-1 text-xs text-neutral-500">Unlocked to fix mistakes; lock it again when they're corrected.</span>
            @endif
        </td>
    </tr>
@endif
