<x-app-layout title="Report Card Rules" :subtitle="$readOnly
        ? 'How report cards and the attendance check work. Set by the Admin; shown here read-only.'
        : 'How report cards and the attendance check work. Each default awaiting the school is flagged.'"
    :badge="$readOnly ? 'Principal' : 'Admin'" :role="$portal">

    <x-card title="Rules">
        @if ($readOnly)
            <dl class="divide-y divide-neutral-100 text-sm">
                @foreach ($rules as $rule)
                    @php [$label, $options] = \App\Models\ReportRule::RULES[$rule->key] ?? [$rule->key, null]; @endphp
                    <div class="py-3">
                        <dt class="text-neutral-500">{{ $label }}</dt>
                        <dd class="font-semibold">{{ is_array($options) ? ($options[$rule->value] ?? $rule->value) : (in_array($options, ['text', 'count'], true) ? $rule->value : $rule->value.'%') }}
                            @if (in_array($rule->key, \App\Models\ReportRule::ADMIN_SET, true))<span class="ml-1 rounded-full bg-neutral-100 text-neutral-600 px-2.5 py-0.5 text-xs font-semibold" data-admin-set>Set by the school's administrator</span>@endif
                            @if ($rule->pending_question)<span class="ml-1 rounded-full bg-tint-yellow text-tint-yellow-ink px-2.5 py-0.5 text-xs font-semibold" title="Question {{ $rule->pending_question }} in the rules file">Needs confirmation from the school</span>@endif
                        </dd>
                    </div>
                @endforeach
            </dl>
        @else
            <form method="POST" action="{{ route('admin.report-rules.update') }}" class="space-y-5">
                @csrf @method('PUT')
                @foreach ($rules as $rule)
                    @php [$label, $options] = \App\Models\ReportRule::RULES[$rule->key] ?? [$rule->key, null]; @endphp
                    @php $single = is_array($options) && count($options) === 1; @endphp
                    <div class="rounded-xl border border-neutral-200 p-4">
                        @if ($single)
                            {{-- A rule with one choice has nothing to choose: shown as text, and still saved. --}}
                            <p class="text-sm font-semibold mb-1">{{ $label }}</p>
                            <p class="text-sm text-neutral-600" data-single-choice="{{ $rule->key }}">{{ reset($options) }}</p>
                            <input type="hidden" name="values[{{ $rule->key }}]" value="{{ array_key_first($options) }}">
                        @else
                        <label for="rule-{{ $rule->key }}" class="block text-sm font-semibold mb-1">{{ $label }}</label>
                        @endif
                        @if ($single)
                        @elseif ($options === 'text')
                            <input id="rule-{{ $rule->key }}" name="values[{{ $rule->key }}]" type="text" maxlength="120" required value="{{ old('values.'.$rule->key, $rule->value) }}" class="w-full rounded-lg border border-neutral-200 bg-white px-3 py-2.5 text-sm">
                        @elseif ($options === 'count')
                            <input id="rule-{{ $rule->key }}" name="values[{{ $rule->key }}]" type="number" min="0" max="10" value="{{ old('values.'.$rule->key, $rule->value) }}" class="w-32 rounded-lg border border-neutral-200 bg-white px-3 py-2.5 text-sm">
                        @elseif ($options)
                            <select id="rule-{{ $rule->key }}" name="values[{{ $rule->key }}]" class="w-full rounded-lg border border-neutral-200 bg-white px-3 py-2.5 text-sm">
                                @foreach ($options as $value => $text)
                                    <option value="{{ $value }}" @selected(old('values.'.$rule->key, $rule->value) === $value)>{{ $text }}</option>
                                @endforeach
                            </select>
                        @else
                            <input id="rule-{{ $rule->key }}" name="values[{{ $rule->key }}]" type="number" min="1" max="100" value="{{ old('values.'.$rule->key, $rule->value) }}" class="w-32 rounded-lg border border-neutral-200 bg-white px-3 py-2.5 text-sm">
                        @endif
                        @if (in_array($rule->key, \App\Models\ReportRule::ADMIN_SET, true))
                            <p class="mt-2 text-xs"><span class="rounded-full bg-neutral-100 text-neutral-600 px-2.5 py-0.5 font-semibold" data-admin-set>Set by the school's administrator</span></p>
                        @endif
                        @if ($rule->pending_question)
                            <p class="mt-2 text-xs"><span class="rounded-full bg-tint-yellow text-tint-yellow-ink px-2.5 py-0.5 font-semibold" title="Question {{ $rule->pending_question }} in the rules file">Needs confirmation from the school</span></p>
                            <label class="mt-2 flex items-center gap-2 text-sm min-h-[44px]">
                                <input type="checkbox" name="confirmed[]" value="{{ $rule->key }}" class="rounded border-neutral-300 text-brand">
                                Confirmed by the school (clears the {{ $rule->pending_question }} flag)
                            </label>
                        @endif
                    </div>
                @endforeach
                <button type="submit" class="w-full sm:w-auto bg-brand text-white font-semibold rounded-lg px-5 py-2.5 text-sm min-h-[44px] hover:bg-brand-dark">Save rules</button>
            </form>
        @endif
    </x-card>

    <x-card title="Fixed by the school's card">
        <ul class="list-disc pl-5 text-sm text-neutral-600 space-y-1">
            <li>The "Final" column is the whole year: each subject's year mark, the year's result and position. For Grade 10 it is MYUM's DHSC result: the mark per subject, the total and class in the G.P.A row, no position.</li>
            <li>The "G.P.A" row holds the average (KG1 to Grade 10) or the GPA (Grades 11-12), labelled on the card. Grade 10's class comes from MYUM's DHSC result, entered on DHSC Results.</li>
            <li>Tied students share a position and the next follows on (1, 2, 2, 3). A student who fails isn't ranked and the position reads "Fail"; this is set per grading scheme.</li>
        </ul>
    </x-card>
</x-app-layout>
