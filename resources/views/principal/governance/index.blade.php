<x-app-layout title="Setup & Controls" subtitle="Governance controls are Principal-owned. Technical settings are Admin-managed and shown here for reference." badge="Governance" role="principal">
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div class="space-y-6">
        <x-card title="Governance controls" subtitle="Principal-owned decisions that gate academic workflows.">
            <form method="POST" action="{{ route('principal.governance.update') }}" class="space-y-4">
                @csrf @method('PUT')

                <label class="flex items-center justify-between">
                    <span>
                        <span class="block font-semibold text-sm">Promotion window</span>
                        <span class="block text-xs text-neutral-500">Open/close year-end promotion.</span>
                    </span>
                    <input type="checkbox" name="promotion_window_open" value="1" @checked($settings['promotion_window_open'] === '1') class="w-5 h-5">
                </label>

                <label class="flex items-center justify-between">
                    <span>
                        <span class="block font-semibold text-sm">Grade lock — current term</span>
                        <span class="block text-xs text-neutral-500">{{ $currentTerm?->name ?? 'No active term' }} · freeze grades once finalised.</span>
                    </span>
                    <input type="checkbox" name="grade_lock" value="1" @checked($currentTerm?->is_locked) class="w-5 h-5">
                </label>
                @if ($emptyCategories)
                    <div class="-mt-1 rounded-xl border border-warning-line bg-warning-soft p-3 text-sm text-warning" data-empty-categories>
                        <p class="font-semibold">Before you lock {{ $currentTerm->name }}: {{ count($emptyCategories) }} {{ count($emptyCategories) === 1 ? 'gradebook has' : 'gradebooks have' }} an empty category</p>
                        <p class="mt-0.5 text-xs">A subject with no Examinations items gets no final mark, so its students have no overall result. Other empty categories are left out of the weighting.</p>
                        <ul class="mt-2 max-h-48 overflow-y-auto list-disc pl-5 text-xs space-y-0.5">
                            @foreach ($emptyCategories as $row)
                                <li>{{ $row['section'] }} · {{ $row['subject'] }}: {{ implode(', ', $row['categories']) }}</li>
                            @endforeach
                        </ul>
                        <label class="mt-2 flex items-center gap-2 text-sm min-h-[44px]">
                            <input type="hidden" name="acknowledge_empty_categories" value="0">
                            <input type="checkbox" name="acknowledge_empty_categories" value="1" class="w-5 h-5">
                            Lock anyway
                        </label>
                    </div>
                @endif
                @if ($currentTerm?->is_locked && $activeFreeze)
                    <p class="-mt-2 text-xs text-neutral-500">Results frozen {{ $activeFreeze->frozen_at->format('j M Y, H:i') }}: report cards and past-term views read these stored results. Unlocking lifts the freeze (it is kept) and the term is calculated live again.</p>
                @elseif ($currentTerm?->is_locked)
                    <p class="-mt-2 text-xs text-warning">Locked before frozen results existed: run the freeze-locked-terms command so this term's results are stored.</p>
                @elseif ($previousFreeze)
                    <fieldset class="-mt-1 rounded-xl border border-neutral-200 bg-neutral-50 p-3 space-y-2" x-data="{ rules: '{{ old('relock_rules', 'previous_freeze') }}' }">
                        <legend class="px-1 text-xs font-semibold text-neutral-600">{{ $currentTerm->name }} was locked before. When you lock it again:</legend>
                        <label class="flex items-start gap-2 text-sm min-h-[44px]">
                            <input type="radio" name="relock_rules" value="previous_freeze" x-model="rules" class="mt-1">
                            <span>Use the rules the term was locked with <span class="block text-xs text-neutral-500">The marks are recalculated from today's grades; bands and rounding stay as they were at {{ $previousFreeze->frozen_at->format('j M Y') }}.</span></span>
                        </label>
                        <label class="flex items-start gap-2 text-sm min-h-[44px]">
                            <input type="radio" name="relock_rules" value="current" x-model="rules" class="mt-1">
                            <span>Recalculate with the current rules <span class="block text-xs text-neutral-500">For example after the school answers Q10. The audit log keeps the rules before and after.</span></span>
                        </label>
                        <div x-show="rules === 'current'" x-cloak>
                            <label for="relock-reason" class="block text-xs font-semibold mb-1">Why (required)</label>
                            <textarea id="relock-reason" name="relock_reason" rows="2" maxlength="1000" class="w-full rounded-lg border border-neutral-200 bg-white px-3 py-2 text-sm">{{ old('relock_reason') }}</textarea>
                        </div>
                    </fieldset>
                @endif

                <label class="flex items-center justify-between">
                    <span>
                        <span class="block font-semibold text-sm">Transcript & certificate issuance</span>
                        <span class="block text-xs text-neutral-500">Enable transcript two-key release and Statement of Marks printing by the Registrar.</span>
                    </span>
                    <input type="checkbox" name="transcript_issuance_enabled" value="1" @checked($settings['transcript_issuance_enabled'] === '1') class="w-5 h-5">
                </label>

                <label class="flex items-center justify-between">
                    <span>
                        <span class="block font-semibold text-sm">Release term results</span>
                        <span class="block text-xs text-neutral-500">Publish {{ $currentTerm?->name ?? 'term' }} report cards to families.</span>
                    </span>
                    <input type="checkbox" name="results_released" value="1" @checked($currentTerm?->results_released) class="w-5 h-5">
                </label>
                @if ($unconfirmedSections)
                    <div class="-mt-1 rounded-xl border border-warning-line bg-warning-soft p-3 text-sm text-warning" data-unconfirmed-sections>
                        <p class="font-semibold">{{ count($unconfirmedSections) }} {{ count($unconfirmedSections) === 1 ? 'class has' : 'classes have' }} report cards the class teacher hasn't confirmed</p>
                        <p class="mt-0.5 text-xs">You can still release; the unconfirmed cards print without the class teacher's name. Releasing records your sign-off on every card.</p>
                        <ul class="mt-2 max-h-40 overflow-y-auto list-disc pl-5 text-xs">
                            @foreach ($unconfirmedSections as $row)
                                <li>{{ $row['section'] }}: {{ $row['unconfirmed'] }} of {{ $row['total'] }} unconfirmed</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
                @if ($unreviewedSections)
                    <div class="-mt-1 rounded-xl border border-warning-line bg-warning-soft p-3 text-sm text-warning" data-unreviewed-sections>
                        <p class="font-semibold">Not reviewed by the Registrar yet: {{ count($unreviewedSections) }} {{ Str::plural('class', count($unreviewedSections)) }}</p>
                        <p class="mt-0.5 text-xs">
                            @if ($reviewRequired)
                                Releasing is refused until every class is reviewed (report rule "registrar review": require).
                            @else
                                You can still release; you'll be told which classes weren't reviewed.
                            @endif
                            <a href="{{ route('top-three.index') }}" class="font-semibold underline">Top three</a>
                        </p>
                        <ul class="mt-2 max-h-40 overflow-y-auto list-disc pl-5 text-xs">
                            @foreach ($unreviewedSections as $row)
                                <li><a href="{{ route('results-review.index', ['section' => $row['section_id'], 'term' => $currentTerm->id]) }}" class="underline">{{ $row['section'] }}</a>{{ $row['stale'] ? ': reviewed earlier, but '.lcfirst($row['stale']) : '' }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
                @if ($unconfirmedLastYear['rows'])
                    <div class="-mt-1 rounded-xl border border-warning-line bg-warning-soft p-3 text-sm text-warning" data-unconfirmed-last-year>
                        <p class="font-semibold">{{ $unconfirmedLastYear['year'] }}: {{ count($unconfirmedLastYear['rows']) }} class {{ Str::plural('term', count($unconfirmedLastYear['rows'])) }} with report cards the class teacher never confirmed.</p>
                        <p class="mt-0.5 text-xs">After the rollover, class teachers can't confirm last year's cards any more; your release is the sign-off. Listed so none is skipped silently.</p>
                        <ul class="mt-2 max-h-40 overflow-y-auto list-disc pl-5 text-xs">
                            @foreach ($unconfirmedLastYear['rows'] as $row)
                                <li>{{ $row['section'] }}, {{ $row['term'] }}: {{ $row['unconfirmed'] }} of {{ $row['total'] }} unconfirmed</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <label class="flex items-center justify-between">
                    <span>
                        <span class="block font-semibold text-sm">Principal may assist registration</span>
                        <span class="block text-xs text-neutral-500">Allow the Principal to help the Registrar register students.</span>
                    </span>
                    <input type="checkbox" name="principal_may_assist_registration" value="1" @checked($settings['principal_may_assist_registration'] === '1') class="w-5 h-5">
                </label>

                <button type="submit" class="bg-brand text-white font-semibold rounded-lg px-6 py-3 text-sm hover:bg-brand-dark transition-colors">Save controls</button>
            </form>
        </x-card>

        {{-- PR C2: the online registration switch, a form of its own so the term controls are never sent with it. --}}
        <x-card title="Online registration" subtitle="The public application form (/apply) and the Admissions pages." data-online-registration-card>
            <p class="text-sm {{ $onlineRegistration ? 'text-success' : 'text-neutral-700' }} font-semibold" data-online-registration-state>
                {{ $onlineRegistration ? 'On: families can apply online while a registration period is open.' : 'Off: /apply says online registration is not available, and the Admissions pages are hidden for every role.' }}
            </p>
            <p class="text-xs text-neutral-500 mt-1">Registration periods, applications and their files are kept either way. Students are added through the student list import or one at a time on the Students page.</p>
            <form method="POST" action="{{ route('principal.governance.online-registration') }}" class="mt-3">
                @csrf @method('PUT')
                <input type="hidden" name="online_registration" value="{{ $onlineRegistration ? 'off' : 'on' }}">
                <button type="submit" class="{{ $onlineRegistration ? 'rounded-lg border border-neutral-300 bg-white' : 'bg-brand text-white rounded-lg' }} px-5 py-2.5 text-sm font-semibold min-h-[44px]" data-online-registration-toggle>
                    {{ $onlineRegistration ? 'Turn online registration off' : 'Turn online registration on' }}
                </button>
            </form>
        </x-card>
        </div>

        <x-card title="Academic calendar" subtitle="{{ $activeYear?->year_label ?? 'No active year' }}, four terms of nine weeks each.">
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-left text-neutral-500 border-b border-neutral-200">
                        <th class="py-2 font-semibold">Term</th>
                        <th class="py-2 font-semibold">Start</th>
                        <th class="py-2 font-semibold">End</th>
                        <th class="py-2 font-semibold">Status</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($terms as $term)
                        <tr class="border-b border-neutral-100 last:border-0">
                            <td class="py-2.5">{{ $term->name }}</td>
                            <td class="py-2.5">{{ $term->start_date->format('j M Y') }}</td>
                            <td class="py-2.5">{{ $term->end_date->format('j M Y') }}</td>
                            <td class="py-2.5">
                                @if ($term->is_locked)
                                    <x-badge color="pink">Locked</x-badge>
                                @elseif ($term->id === $currentTerm?->id)
                                    <x-badge color="green">Current</x-badge>
                                @elseif ($term->end_date->lt(today()))
                                    <x-badge color="yellow">Not locked</x-badge>
                                @else
                                    <x-badge color="blue">Open</x-badge>
                                @endif
                            </td>
                        </tr>
                        @if (array_key_exists($term->id, $lateEmptyCategories))
                            @php $lateEmpty = $lateEmptyCategories[$term->id]; @endphp
                            <tr class="border-b border-neutral-100 last:border-0" data-late-lock="{{ $term->id }}">
                                <td colspan="4" class="pb-3">
                                    <details class="rounded-xl border border-warning-line bg-warning-soft p-3 text-sm text-warning" @if (old('late_term') == $term->id) open @endif>
                                        <summary class="cursor-pointer font-semibold min-h-[32px]">Lock {{ $term->name }} late</summary>
                                        <p class="mt-1 text-xs">{{ $term->name }} ended on {{ $term->end_date->format('j M Y') }} and was never locked. Until it is, the year can't be frozen, so no promotion batch or Statement of Marks can be made. Locking now freezes its results from today's marks; the reason goes in the audit log.</p>
                                        <form method="POST" action="{{ route('principal.governance.lock-late', $term) }}" class="mt-2 space-y-2 text-neutral-700">
                                            @csrf
                                            <input type="hidden" name="late_term" value="{{ $term->id }}">
                                            @if ($lateEmpty)
                                                <p class="text-xs text-warning">{{ count($lateEmpty) }} {{ count($lateEmpty) === 1 ? 'gradebook has' : 'gradebooks have' }} an empty category in {{ $term->name }}; a subject with no Examinations items gets no final mark.</p>
                                                <label class="flex items-center gap-2 text-sm min-h-[44px]">
                                                    <input type="checkbox" name="acknowledge_empty_categories" value="1" class="w-5 h-5"> Lock anyway
                                                </label>
                                            @endif
                                            <label for="late-reason-{{ $term->id }}" class="block text-xs font-semibold">Why is it being locked late? (required)</label>
                                            <textarea id="late-reason-{{ $term->id }}" name="reason" rows="2" maxlength="1000" required class="w-full rounded-lg border border-neutral-200 bg-white px-3 py-2 text-sm">{{ old('late_term') == $term->id ? old('reason') : '' }}</textarea>
                                            <button type="submit" class="bg-brand text-white font-semibold rounded-lg px-4 py-2.5 text-sm min-h-[44px]">Lock {{ $term->name }}</button>
                                        </form>
                                    </details>
                                </td>
                            </tr>
                        @endif
                    @empty
                        <tr><td colspan="4" class="py-4 text-neutral-400">No academic year set up yet — see Admin &gt; Academic Year.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </x-card>
    </div>

    <x-card title="Grade levels" subtitle="The school's grade levels in order. Grading, subjects, report cards and fees follow these. Set by the Admin (Grade Levels); shown here read-only.">
        @if ($gradeLevels->isEmpty())
            <p class="text-sm text-neutral-400">No grade levels are set up yet.</p>
        @else
            <ol class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-2">
                @foreach ($gradeLevels as $level)
                    <li class="flex items-center justify-between gap-2 rounded-lg border border-neutral-200 px-3 py-2 text-sm {{ $level->isArchived() ? 'opacity-60' : '' }}">
                        <span><span class="font-semibold">{{ $level->name }}</span> <span class="text-xs text-neutral-400">({{ $level->code }})</span></span>
                        <span class="text-xs text-neutral-500">
                            @if ($level->isArchived()) Retired @else {{ $level->sections_count }} {{ Str::plural('section', $level->sections_count) }} @endif
                        </span>
                    </li>
                @endforeach
            </ol>
        @endif
    </x-card>

    <x-card title="Grading schemes" subtitle="How each grade level's results become a class of pass. Set by the Admin; shown here read-only.">
        @if ($gradingSchemes->isEmpty())
            <p class="text-sm text-neutral-400">No grading schemes are set up yet.</p>
        @else
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                @foreach ($gradingSchemes as $scheme)
                    <div class="rounded-xl border border-neutral-200 p-4">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <p class="font-semibold text-sm">{{ $scheme->name }}</p>
                            <x-badge color="blue">{{ $scheme->resultLabel() }}</x-badge>
                        </div>
                        <p class="mt-1 text-xs text-neutral-500">{{ $scheme->gradeLevels->isEmpty() ? 'No grade level uses it.' : $scheme->gradeLevels->pluck('name')->implode(', ') }}</p>
                        @if ($scheme->pending_question || $scheme->flagged_bands_count)
                            <p class="mt-2 text-xs font-semibold text-warning">Uses defaults that need confirmation from the school.</p>
                        @endif
                        <table class="mt-3 w-full text-xs">
                            <thead>
                                <tr class="text-left text-neutral-400 border-b border-neutral-200">
                                    <th class="py-1 font-semibold">Class of pass</th>
                                    <th class="py-1 font-semibold text-right">{{ $scheme->resultLabel() }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($scheme->bands as $band)
                                    <tr class="border-b border-neutral-100 last:border-0">
                                        <td class="py-1.5 font-semibold">{{ $band->label }}</td>
                                        <td class="py-1.5 text-neutral-600 text-right whitespace-nowrap">{{ number_format((float) $band->min, $scheme->result_decimals) }}–{{ number_format((float) $band->max, $scheme->result_decimals) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endforeach
            </div>
            <a href="{{ route('principal.grading-schemes.index') }}" class="mt-4 inline-flex items-center min-h-[44px] text-sm font-semibold text-info hover:underline">See the full schemes: subject marks, letters, points and grade values</a>
        @endif
    </x-card>
</x-app-layout>
