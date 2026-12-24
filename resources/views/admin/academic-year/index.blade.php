<x-app-layout title="Academic Year" subtitle="Set the active academic year, its dates and its four terms." badge="Admin" role="admin">
    <p class="text-sm text-neutral-600">Holidays, exams and other events are on the <a href="{{ route('admin.calendar.index') }}" class="font-semibold text-info hover:underline" data-to-calendar>Academic Calendar</a>.</p>
    <p class="text-sm text-neutral-600">"Set as active" first shows a preview: student accounts with no enrolment in that year and guardian accounts with no child enrolled in it are deactivated, never deleted. <a href="{{ route('archived-accounts.index') }}" class="font-semibold text-brand hover:underline" data-archived-accounts-link>Archived accounts →</a></p>
    <p class="text-sm text-neutral-600" data-why-year-dates><span class="font-semibold">Why a school year has its own dates:</span> staff leave is counted per school year, from its start date to the day before the next school year starts. The terms are the teaching weeks inside it, so the year can start before Term 1 and end after Term 4.</p>
    <x-card title="Add academic year" subtitle="Creates 4 nine-week terms automatically. The date below is saved as the school year's start date and as the first day of Term 1.">
        @php $adding = old('_form') === 'year-new'; @endphp
        <form method="POST" action="{{ route('admin.academic-year.store') }}" class="grid grid-cols-1 sm:grid-cols-3 gap-4 items-start">
            @csrf
            <input type="hidden" name="_form" value="year-new">
            <div>
                <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-sm font-semibold mb-1">Year label</label>
                <input id="{{ $__fid }}" type="text" name="year_label" placeholder="2026-2027" value="{{ $adding ? old('year_label') : '' }}" required
                    class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
                <x-field-errors :messages="$adding ? $errors->get('year_label') : []" />
            </div>
            <div>
                <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-sm font-semibold mb-1">School year and Term 1 start on</label>
                <input id="{{ $__fid }}" type="date" name="start_date" value="{{ $adding ? old('start_date') : '' }}" required
                    class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
                <x-field-errors :messages="$adding ? array_merge($errors->get('start_date'), $errors->get('starts_on'), $errors->get('ends_on'), $errors->get('terms')) : []" />
            </div>
            <button type="submit" class="sm:mt-6 bg-brand text-white font-semibold rounded-lg px-5 py-2.5 text-sm hover:bg-brand-dark transition-colors">Create year</button>
        </form>
    </x-card>

    @foreach ($academicYears as $year)
        @php
            // A refused save comes back to the same open editor, with what was typed.
            $mine = old('_form') === 'year-'.$year->id;
            $val = fn (string $field, $saved) => $mine ? old($field) : $saved;
            $err = fn (string $field) => $mine ? $errors->get($field) : [];
            // The term checks name the term first ("Term 2 (3 Aug 2027 to ...) overlaps ..."): each goes under its term.
            $termErrors = fn ($i, string $name) => array_merge($errors->get("terms.{$i}.start_date"), $errors->get("terms.{$i}.end_date"),
                array_values(array_filter($errors->get('terms'), fn ($m) => str_starts_with($m, $name.' ('))));
        @endphp
        <x-card>
            <div x-data="{ editing: {{ $mine ? 'true' : 'false' }} }" data-year-editor="{{ $year->id }}">
                <div class="flex items-center justify-between mb-4">
                    <div class="flex items-center gap-3">
                        <h2 class="text-lg font-bold">{{ $year->year_label }}</h2>
                        @if ($year->is_active)
                            <x-badge color="green">Active</x-badge>
                        @endif
                    </div>
                    <div class="flex items-center gap-4">
                        @unless ($year->is_active)
                            <a href="{{ route('admin.academic-year.activate.preview', $year) }}" class="text-sm font-semibold text-brand hover:underline" data-activate-link>Set as active</a>
                        @endunless
                        <button type="button" @click="editing = !editing" class="text-sm font-semibold text-info hover:underline">
                            <span x-text="editing ? 'Close editor' : 'Edit'"></span>
                        </button>
                        @if (! $year->is_active && $year->sections->isEmpty())
                            <form method="POST" action="{{ route('admin.academic-year.destroy', $year) }}"
                                onsubmit="return confirm('Delete {{ $year->year_label }} and its terms? This cannot be undone.');">
                                @csrf @method('DELETE')
                                <button type="submit" class="text-sm font-semibold text-danger hover:underline">Delete</button>
                            </form>
                        @endif
                    </div>
                </div>

                @php $firstTerm = $year->terms->min('start_date'); @endphp
                <p class="text-sm text-neutral-600 mb-4" data-year-dates="{{ $year->id }}">
                    <span class="font-semibold">School year:</span>
                    @if ($year->starts_on)
                        from {{ $year->starts_on->format('j M Y') }}
                    @elseif ($firstTerm)
                        from {{ $firstTerm->format('j M Y') }} <span class="text-neutral-400">(first term; no start date set)</span>
                    @else
                        <span class="text-neutral-400">no start date or terms yet</span>
                    @endif
                    @if ($year->ends_on) to {{ $year->ends_on->format('j M Y') }} @endif
                </p>

                @if ($year->terms->isEmpty())
                    @php
                        $suggested = \App\Support\TermDates::suggest($year->starts_on, $year->ends_on);
                        $fromOld = old('terms') && (int) old('terms_year') === $year->id;
                    @endphp
                    <form method="POST" action="{{ route('admin.academic-year.terms.store', $year) }}" class="space-y-4 mb-4 border border-info-line rounded-xl p-4 bg-info-soft" data-add-terms="{{ $year->id }}">
                        @csrf
                        <input type="hidden" name="terms_year" value="{{ $year->id }}">
                        <div>
                            <p class="text-sm font-semibold">Add its terms</p>
                            <p class="text-xs text-neutral-600 mt-0.5">
                                {{ $year->year_label }} has no terms yet.
                                @if ($suggested)
                                    Filled in like a new year: nine-week terms back to back from {{ $year->starts_on->format('j M Y') }}@if ($year->ends_on), with Term 4 ending on the school year's last day ({{ $year->ends_on->format('j M Y') }})@endif. Change any date before saving.
                                @else
                                    Set the school year's start date with Edit to have them filled in, or enter the dates here.
                                @endif
                                Terms must be in order, must not overlap, and must fall within the school year's dates.
                            </p>
                            <x-field-errors :messages="$fromOld ? array_merge($errors->get('starts_on'), $errors->get('ends_on')) : []" />
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-4 gap-4">
                            @for ($i = 0; $i < 4; $i++)
                                <div>
                                    <p class="text-sm font-semibold mb-1">Term {{ $i + 1 }}</p>
                                    <label for="nt-{{ $year->id }}-{{ $i }}-s" class="block text-xs text-neutral-500 mb-0.5">Start</label>
                                    <input id="nt-{{ $year->id }}-{{ $i }}-s" type="date" name="terms[{{ $i }}][start_date]" required
                                        value="{{ $fromOld ? old("terms.{$i}.start_date") : (isset($suggested[$i]) ? $suggested[$i]['start_date']->toDateString() : '') }}"
                                        class="w-full rounded-lg border border-neutral-200 bg-white px-3 py-2 text-sm mb-2">
                                    <label for="nt-{{ $year->id }}-{{ $i }}-e" class="block text-xs text-neutral-500 mb-0.5">End</label>
                                    <input id="nt-{{ $year->id }}-{{ $i }}-e" type="date" name="terms[{{ $i }}][end_date]" required
                                        value="{{ $fromOld ? old("terms.{$i}.end_date") : (isset($suggested[$i]) ? $suggested[$i]['end_date']->toDateString() : '') }}"
                                        class="w-full rounded-lg border border-neutral-200 bg-white px-3 py-2 text-sm">
                                    <x-field-errors :messages="$fromOld ? $termErrors($i, 'Term '.($i + 1)) : []" />
                                </div>
                            @endfor
                        </div>
                        <button type="submit" class="bg-brand text-white font-semibold rounded-lg px-5 py-2.5 text-sm hover:bg-brand-dark transition-colors">Add the 4 terms</button>
                    </form>
                @endif

                <div x-show="editing" x-cloak>
                    <form method="POST" action="{{ route('admin.academic-year.update', $year) }}" class="space-y-4 mb-4 border border-neutral-200 rounded-xl p-4 bg-neutral-50">
                        @csrf @method('PUT')
                        <input type="hidden" name="_form" value="year-{{ $year->id }}">
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                            <div>
                                <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-sm font-semibold mb-1">Year label</label>
                                <input id="{{ $__fid }}" type="text" name="year_label" value="{{ $val('year_label', $year->year_label) }}" required
                                    class="w-full rounded-lg border border-neutral-200 bg-white px-3 py-2.5 text-sm">
                                <x-field-errors :messages="$err('year_label')" />
                            </div>
                            <div>
                                <label for="ay-start-{{ $year->id }}" class="block text-sm font-semibold mb-1">School year starts on</label>
                                <input id="ay-start-{{ $year->id }}" type="date" name="starts_on" value="{{ $val('starts_on', $year->starts_on?->toDateString()) }}"
                                    aria-describedby="ay-dates-help-{{ $year->id }}" class="w-full rounded-lg border border-neutral-200 bg-white px-3 py-2.5 text-sm">
                                <x-field-errors :messages="$err('starts_on')" />
                            </div>
                            <div>
                                <label for="ay-end-{{ $year->id }}" class="block text-sm font-semibold mb-1">School year ends on</label>
                                <input id="ay-end-{{ $year->id }}" type="date" name="ends_on" value="{{ $val('ends_on', $year->ends_on?->toDateString()) }}"
                                    aria-describedby="ay-dates-help-{{ $year->id }}" class="w-full rounded-lg border border-neutral-200 bg-white px-3 py-2.5 text-sm">
                                <x-field-errors :messages="$err('ends_on')" />
                            </div>
                        </div>
                        <p id="ay-dates-help-{{ $year->id }}" class="text-xs text-neutral-500">
                            The leave year uses these dates: it runs from the school year's start to the day before the next school year starts. Left empty, the year starts with its first term{{ $firstTerm ? ' ('.$firstTerm->format('j M Y').')' : '' }}.
                            The year must hold all its terms and must not overlap another school year.
                            A change that would move a leave request into another leave year isn't saved.
                        </p>
                        <div class="grid grid-cols-1 sm:grid-cols-4 gap-4">
                            @foreach ($year->terms->sortBy('sequence') as $i => $term)
                                <div>
                                    <p class="text-sm font-semibold mb-1">{{ $term->name }}</p>
                                    <input type="hidden" name="terms[{{ $i }}][id]" value="{{ $term->id }}">
                                    <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-xs text-neutral-500 mb-0.5">Start</label>
                                    <input id="{{ $__fid }}" type="date" name="terms[{{ $i }}][start_date]" value="{{ $val("terms.{$i}.start_date", $term->start_date->toDateString()) }}" required
                                        class="w-full rounded-lg border border-neutral-200 bg-white px-3 py-2 text-sm mb-2">
                                    <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-xs text-neutral-500 mb-0.5">End</label>
                                    <input id="{{ $__fid }}" type="date" name="terms[{{ $i }}][end_date]" value="{{ $val("terms.{$i}.end_date", $term->end_date->toDateString()) }}" required
                                        class="w-full rounded-lg border border-neutral-200 bg-white px-3 py-2 text-sm">
                                    <x-field-errors :messages="$mine ? $termErrors($i, $term->name) : []" />
                                </div>
                            @endforeach
                        </div>
                        <button type="submit" class="bg-brand text-white font-semibold rounded-lg px-5 py-2.5 text-sm hover:bg-brand-dark transition-colors">Save changes</button>
                    </form>
                </div>

                <table class="w-full text-sm">
                    <thead>
                        <tr class="text-left text-neutral-500 border-b border-neutral-200">
                            <th class="py-2 font-semibold">Term</th>
                            <th class="py-2 font-semibold">Start</th>
                            <th class="py-2 font-semibold">End</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($year->terms->sortBy('sequence') as $term)
                            <tr class="border-b border-neutral-100 last:border-0">
                                <td class="py-2.5">{{ $term->name }}</td>
                                <td class="py-2.5">{{ $term->start_date->format('j M Y') }}</td>
                                <td class="py-2.5">{{ $term->end_date->format('j M Y') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-card>
    @endforeach
</x-app-layout>
