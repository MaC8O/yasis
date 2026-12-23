{{-- The next action beside each term of the calendar: lock it, release it to families, or withdraw the release.
     $term, $currentTerm, $trackers, $missing, $releaseRefusals, $reviewRequired (ResultRelease). --}}
@php
    $ended = $term->end_date->lt(today());
    $isCurrent = $term->id === $currentTerm?->id;
    $gaps = $missing[$term->id] ?? null;
    $blocked = $gaps && $gaps['unreviewed'] && $reviewRequired;
    $link = 'inline-flex items-center min-h-11 font-semibold text-brand underline';
@endphp
<tr class="border-b border-neutral-100 last:border-0" data-term-next="{{ $term->id }}">
    <td colspan="4" class="pb-3 text-sm whitespace-normal">
        @if (isset($trackers[$term->id]))
            <p class="text-neutral-600" data-release-waits>{{ $term->results_released ? "The release can't change" : "{$term->name} can't be released" }} until the reopen below is locked again{{ $trackers[$term->id]->contains(fn ($t) => $t['reopening']->status !== \App\Models\TermReopening::APPROVED) ? ' or cancelled' : '' }}.</p>
        @elseif ($term->results_released && ! $term->is_locked)
            <p class="text-neutral-600" data-lock-first>{{ $term->name }} was released without a lock, so its marks can still change. Lock it now.
                @if ($isCurrent)
                    <a href="#lock-term" class="{{ $link }}">Lock {{ $term->name }}</a>
                @elseif ($ended)
                    <a href="#late-lock-{{ $term->id }}" class="{{ $link }}" onclick="document.getElementById('late-lock-{{ $term->id }}').open = true">Lock late</a>
                @endif
            </p>
        @elseif ($term->results_released)
            <details class="rounded-xl border border-neutral-200 p-3" data-withdraw-release @if (old('withdraw_term') == $term->id) open @endif>
                <summary class="cursor-pointer font-semibold min-h-[32px]">Withdraw release</summary>
                <form method="POST" action="{{ route('principal.governance.withdraw-release', $term) }}" class="mt-2 space-y-2"
                    onsubmit="return confirm(@js("Withdraw {$term->name}'s release? Families will no longer see these results until they are released again. Marks can then be corrected only through a reopen or a grade change request, which the VP approves."))">
                    @csrf
                    <input type="hidden" name="withdraw_term" value="{{ $term->id }}">
                    <p class="text-xs text-neutral-600">Families will no longer see these results until they are released again. Marks can then be corrected only through a reopen or a grade change request, which the VP approves. After the next release, guardians acknowledge the report again.</p>
                    <label for="withdraw-reason-{{ $term->id }}" class="block text-xs font-semibold">Why withdraw it? (required, kept in the audit log)</label>
                    <textarea id="withdraw-reason-{{ $term->id }}" name="withdraw_reason" rows="2" maxlength="1000" required class="w-full rounded-lg border border-neutral-200 bg-white px-3 py-2 text-sm">{{ old('withdraw_term') == $term->id ? old('withdraw_reason') : '' }}</textarea>
                    <button type="submit" class="border border-neutral-300 text-neutral-800 font-semibold rounded-lg px-4 py-2.5 text-sm min-h-[44px] hover:bg-neutral-50">Withdraw release</button>
                </form>
            </details>
        @elseif (! $term->is_locked && $ended && ! $isCurrent)
            <p class="text-neutral-600" data-lock-first>Lock {{ $term->name }} before you release it.
                <a href="#late-lock-{{ $term->id }}" class="{{ $link }}" onclick="document.getElementById('late-lock-{{ $term->id }}').open = true">Lock late</a></p>
        @elseif (! $term->is_locked && $term->start_date->gt(today()))
            <p class="text-neutral-500">Nothing to do until it starts on {{ $term->start_date->format('j M Y') }}.</p>
        @elseif (! $term->is_locked)
            <p class="text-neutral-600" data-lock-first>Lock {{ $term->name }} before you release it.
                <a href="#lock-term" class="{{ $link }}">Lock {{ $term->name }}</a></p>
        @elseif ($releaseRefusals[$term->id])
            <p class="text-neutral-600">{{ $releaseRefusals[$term->id] }}</p>
        @else
            @if ($gaps['earlier']->isNotEmpty())
                <p class="mb-2 text-warning" data-earlier-unreleased>{{ \App\Services\ResultRelease::earlierLine($term, $gaps['earlier']) }} You can still release {{ $term->name }}.</p>
            @endif
            @if ($gaps['unconfirmed'])
                <details class="mb-2 rounded-xl border border-warning-line bg-warning-soft p-3 text-warning" data-unconfirmed-sections>
                    <summary class="cursor-pointer font-semibold min-h-[32px]">{{ count($gaps['unconfirmed']) }} {{ count($gaps['unconfirmed']) === 1 ? 'class has' : 'classes have' }} report cards the class teacher hasn't confirmed</summary>
                    <p class="mt-0.5 text-xs">You can still release; the unconfirmed cards print without the class teacher's name. Releasing records your sign-off on every card.</p>
                    <ul class="mt-2 max-h-40 overflow-y-auto list-disc pl-5 text-xs">
                        @foreach ($gaps['unconfirmed'] as $row)
                            <li>{{ $row['section'] }}: {{ $row['unconfirmed'] }} of {{ $row['total'] }} unconfirmed</li>
                        @endforeach
                    </ul>
                </details>
            @endif
            @if ($gaps['unreviewed'])
                <details class="mb-2 rounded-xl border border-warning-line bg-warning-soft p-3 text-warning" data-unreviewed-sections @if ($blocked) open @endif>
                    <summary class="cursor-pointer font-semibold min-h-[32px]">Not reviewed by the Registrar yet: {{ count($gaps['unreviewed']) }} {{ Str::plural('class', count($gaps['unreviewed'])) }}</summary>
                    <p class="mt-0.5 text-xs">
                        @if ($blocked)
                            Releasing is refused until every class is reviewed (report rule "registrar review": require).
                        @else
                            You can still release; you'll be told which classes weren't reviewed.
                        @endif
                        <a href="{{ route('top-three.index') }}" class="font-semibold underline">Top three</a>
                    </p>
                    <ul class="mt-2 max-h-40 overflow-y-auto list-disc pl-5 text-xs">
                        @foreach ($gaps['unreviewed'] as $row)
                            <li><a href="{{ route('results-review.index', ['section' => $row['section_id'], 'term' => $term->id]) }}" class="underline">{{ $row['section'] }}</a>{{ $row['stale'] ? ': reviewed earlier, but '.lcfirst($row['stale']) : '' }}</li>
                        @endforeach
                    </ul>
                </details>
            @endif
            @if (! $blocked)
                <form method="POST" action="{{ route('principal.governance.release-term', $term) }}"
                    onsubmit="return confirm(@js("Release {$term->name}'s results? Families will see them straight away.".($gaps['earlier']->isEmpty() ? '' : ' '.\App\Services\ResultRelease::earlierLine($term, $gaps['earlier']))))">
                    @csrf
                    <button type="submit" class="bg-brand text-white font-semibold rounded-lg px-4 py-2.5 text-sm min-h-[44px] hover:bg-brand-dark" data-release-term>Release {{ $term->name }} results</button>
                </form>
            @endif
        @endif
    </td>
</tr>
