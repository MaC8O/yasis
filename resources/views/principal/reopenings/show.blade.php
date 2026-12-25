{{-- PR B: one reopen. While approved: the summary of what locking again would change, then Lock again. --}}
@php
    $statusText = ['Requested' => 'Waiting for the VP Academic', 'Approved' => 'Open for corrections', 'Closed' => 'Locked again', 'Rejected' => 'Rejected', 'Cancelled' => 'Cancelled'][$reopening->status] ?? $reopening->status;
@endphp
<x-app-layout :title="'Reopen of '.$reopening->term->name" :subtitle="$reopening->sections->count().' class(es): '.$reopening->sections->pluck('section.name')->sort()->implode(', ')" badge="Governance" role="principal">
    <a href="{{ route('principal.governance.index') }}" class="min-h-[44px] inline-flex items-center text-sm font-semibold text-brand hover:underline">← Setup & Controls</a>

    <x-card title="{{ $statusText }}">
        <dl class="grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-1 text-sm">
            <div><dt class="inline font-semibold">Reason:</dt> <dd class="inline">{{ $reopening->reason }}</dd></div>
            <div><dt class="inline font-semibold">Requested:</dt> <dd class="inline">{{ $reopening->requestedBy?->name }}, {{ $reopening->requested_at->format('j M Y, H:i') }}</dd></div>
            @if ($reopening->decided_at)
                <div><dt class="inline font-semibold">{{ $reopening->status === 'Rejected' ? 'Rejected' : 'Approved' }}:</dt> <dd class="inline">{{ $reopening->decidedBy?->name }}, {{ $reopening->decided_at->format('j M Y, H:i') }}{{ $reopening->decision_note ? ' · '.$reopening->decision_note : '' }}</dd></div>
            @endif
            @if ($reopening->closed_at && $reopening->status === 'Closed')
                <div><dt class="inline font-semibold">Locked again:</dt> <dd class="inline">{{ $reopening->closedBy?->name }}, {{ $reopening->closed_at->format('j M Y, H:i') }}</dd></div>
            @endif
            @foreach ($counted as $class => $names)
                <div data-counted><dt class="inline font-semibold">Count again in {{ $class }}:</dt> <dd class="inline">{{ $names->implode(', ') }}</dd></div>
            @endforeach
        </dl>
        @if ($reopening->status === 'Closed' && $reopening->close_summary)
            @php $c = $reopening->close_summary; @endphp
            <p class="mt-3 text-sm" data-close-summary>{{ $c['changed'] }} student(s) changed · {{ $c['revised'] }} report card(s) marked as revised · {{ $c['families_notified'] }} family notice(s) · {{ $c['confirmations_withdrawn'] }} confirmation(s) to give again · {{ $c['promotion_review'] }} promotion outcome(s) to review · {{ $c['comments_published'] }} comment(s) and {{ $c['ratings_published'] }} rating(s) published.</p>
        @endif
        @if ($reopening->status === 'Requested')
            <form method="POST" action="{{ route('principal.reopenings.cancel', $reopening) }}" class="mt-4" onsubmit="return confirm('Cancel this reopen?')">
                @csrf
                <button type="submit" class="border border-neutral-300 text-neutral-800 font-semibold rounded-lg px-5 py-2.5 text-sm min-h-[44px] hover:bg-neutral-50">Cancel the reopen</button>
            </form>
        @endif
    </x-card>

    @if ($summary)
        <x-card title="Before you lock again" subtitle="What locking again would change, worked out now with the rules the classes were locked with. Nothing is saved until you press Lock again.">
            <p class="text-sm" data-summary-counts>
                <span class="font-semibold">{{ $summary['changed'] }}</span> student(s) whose marks, results, class, position, total number in class, days absent, comment or ratings change
                · {{ $summary['pending_comments'] }} pending comment(s) · {{ $summary['pending_ratings'] }} pending rating(s).
                @if ($reopening->term->results_released)
                    {{ $reopening->term->name }}'s results are released: each changed card is marked "Revised", and the family is asked to acknowledge it again.
                @elseif ($reopening->term->everReleased())
                    {{ $reopening->term->name }}'s release is withdrawn: when you release it again, each card that changed is marked "Revised" and the family is told.
                @endif
            </p>

            <ul class="mt-3 text-sm space-y-1" data-done-subjects>
                @foreach ($summary['sections'] as $s)
                    <li><span class="font-semibold">{{ $s['section']->name }}:</span>
                        @if ($s['done'])
                            corrections done for {{ collect($s['done'])->map(fn ($d) => $d['subject'].' ('.$d['by'].')')->implode(', ') }}
                        @else
                            <span class="text-warning">no teacher has marked corrections done yet</span>
                        @endif
                    </li>
                @endforeach
            </ul>

            @if ($summary['no_longer_counted']->isNotEmpty())
                <p class="mt-3 text-sm text-warning" data-not-counted>{{ $summary['no_longer_counted']->implode(', ') }} left again since, so they won't be counted.</p>
            @endif

            @if ($summary['promotion'] > 0)
                <div class="mt-4 rounded-xl border border-warning-line bg-warning-soft p-3 text-sm text-warning" data-promotion-warning>
                    <p class="font-semibold">{{ $summary['promotion'] }} student(s) would change pass or fail, outcome or promotion recommendation, in a class whose promotion batch is already approved or applied.</p>
                    <ul class="mt-1 list-disc pl-5">
                        @foreach ($summary['sections'] as $s)
                            @foreach ($s['promotion'] as $studentId => $p)
                                <li>{{ $summary['students'][$studentId]->name ?? 'Student' }} ({{ $s['section']->name }}): promotion decision {{ $p['action'] }}, batch {{ $p['batch_status'] === 'Applied' ? 'applied' : 'approved' }}</li>
                            @endforeach
                        @endforeach
                    </ul>
                    <p class="mt-1">Locking again still works, but the promotion itself is not changed. The Registrar and the VP Academic get a notice to review these students.</p>
                </div>
            @endif

            @if ($summary['changed'] > 0)
                <div class="mt-4 overflow-x-auto">
                    <table class="w-full text-sm" data-summary-table>
                        <thead><tr class="border-b border-neutral-200 text-left text-neutral-500"><th class="py-2 font-semibold">Student</th><th class="py-2 font-semibold">Class</th><th class="py-2 font-semibold">Changes (before → after)</th></tr></thead>
                        <tbody>
                            @foreach ($summary['sections'] as $s)
                                @foreach ($s['changes'] as $studentId => $list)
                                    <tr class="border-b border-neutral-100 align-top">
                                        <td class="py-2">{{ $summary['students'][$studentId]->name ?? 'Student' }}</td>
                                        <td class="py-2 text-neutral-500">{{ $s['section']->name }}</td>
                                        <td class="py-2">@foreach ($list as $c)<span class="block">{{ $c['label'] }}: {{ $c['from'] ?? '—' }} → {{ $c['to'] ?? '—' }}</span>@endforeach</td>
                                    </tr>
                                @endforeach
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            <form method="POST" action="{{ route('principal.reopenings.close', $reopening) }}" class="mt-4"
                onsubmit="return confirm('{{ $summary['changed'] > 0 ? 'Lock these classes again? '.$summary['changed'].' student(s) change.' : 'Nothing changed. Close the reopen and keep the frozen results?' }}')">
                @csrf
                <button type="submit" class="bg-brand text-white font-semibold rounded-lg px-6 py-3 text-sm min-h-[44px] hover:bg-brand-dark">{{ $summary['changed'] > 0 ? 'Lock again' : 'Close: no changes' }}</button>
            </form>
        </x-card>
    @endif
</x-app-layout>
