{{-- Create or edit a registration period. --}}
@php
    $input = 'w-full rounded-lg border border-neutral-200 bg-white px-3 py-2 text-sm min-h-[44px]';
    $fmt = fn ($d) => $d ? $d->format('Y-m-d\TH:i') : null;
@endphp
<x-app-layout :title="$period->exists ? 'Edit registration period' : 'New registration period'" subtitle="Dates and times are Yangon time. The form opens and closes by itself at these times." :badge="ucfirst(str_replace('_', ' ', $role))" :role="$role">
    @if ($period->exists && ! $period->archived_at)
        <x-card title="Now" subtitle="{{ $waiting }} {{ Str::plural('application', $waiting) }} waiting for review in this period.">
            @include('admissions.periods._actions', ['p' => $period, 'onEdit' => true])
        </x-card>
    @endif

    <form method="POST" action="{{ $period->exists ? route('admissions.periods.update', $period) : route('admissions.periods.store') }}" class="space-y-4" data-period-form>
        @csrf
        @if ($period->exists) @method('PUT') @endif

        <x-card title="Period">
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div>
                    <label for="academic_year_id" class="block text-sm font-semibold mb-1">School year</label>
                    <select id="academic_year_id" name="academic_year_id" required class="{{ $input }}">
                        @foreach ($years as $y)<option value="{{ $y->id }}" @selected((int) old('academic_year_id', $chosenYear ?? $period->academic_year_id) === $y->id)>{{ $y->year_label }}{{ in_array($y->id, $plannedYearIds, true) ? ' (planned)' : '' }}</option>@endforeach
                    </select>
                    <p class="text-xs text-neutral-500 mt-1">Next year not listed? Use "Create the next school year" below the form.</p>
                </div>
                <div>
                    <label for="opens_at" class="block text-sm font-semibold mb-1">Opens <span class="font-normal text-neutral-500">(Asia/Yangon)</span></label>
                    <input id="opens_at" name="opens_at" type="datetime-local" required value="{{ old('opens_at', $fmt($period->opens_at)) }}" class="{{ $input }}">
                </div>
                <div>
                    <label for="closes_at" class="block text-sm font-semibold mb-1">Closes <span class="font-normal text-neutral-500">(Asia/Yangon)</span></label>
                    <input id="closes_at" name="closes_at" type="datetime-local" required value="{{ old('closes_at', $fmt($period->closes_at)) }}" class="{{ $input }}">
                </div>
            </div>
            <fieldset class="mt-4">
                <legend class="text-sm font-semibold">Grades open for application</legend>
                <div class="mt-2 grid grid-cols-2 sm:grid-cols-4 gap-2">
                    @foreach ($gradeLevels as $level)
                        <label class="flex items-center gap-2 text-sm rounded-lg border border-neutral-200 px-3 py-2 min-h-[44px]">
                            <input type="checkbox" name="grade_level_ids[]" value="{{ $level->id }}" @checked(in_array($level->id, array_map('intval', $selected), true))> {{ $level->name }}
                        </label>
                    @endforeach
                </div>
                <p class="text-xs text-neutral-500 mt-1">Nursery has no grade level, so it can't be offered (Q2).</p>
            </fieldset>
            <div class="mt-4">
                <label for="note" class="block text-sm font-semibold mb-1">Note shown at the top of the form (optional)</label>
                <textarea id="note" name="note" rows="3" maxlength="2000" class="{{ $input }}">{{ old('note', $period->note) }}</textarea>
            </div>
        </x-card>

        {{-- R4c: the wording is edited on its own page, per period. --}}
        <x-card title="Agreement wording" data-wording-link>
            @if ($period->exists)
                <p class="text-sm text-neutral-600">Parts III and IV, in English and Myanmar: {{ count($period->agreement_texts['student'] ?? []) }} student statements and the parent's paragraph.</p>
                <a href="{{ route('admissions.periods.wording.edit', $period) }}" class="mt-3 rounded-lg border border-neutral-300 bg-white px-4 py-2 text-sm font-semibold min-h-[44px] inline-flex items-center">Edit the agreement wording</a>
            @else
                <p class="text-sm text-neutral-600">A new period starts with the wording of the latest period. After saving, change it with "Agreement wording" on the periods list.</p>
            @endif
        </x-card>

        <div class="flex gap-3">
            <button type="submit" class="bg-brand text-white font-semibold rounded-lg px-6 py-3 text-sm min-h-[44px]">Save period</button>
            <a href="{{ route('admissions.periods.index') }}" class="text-sm font-semibold text-neutral-500 self-center">Cancel</a>
        </div>
    </form>

    {{-- R4b (11.4): the coming year created ahead, as a planned year. A separate form, so it doesn't post the period. --}}
    <x-card title="Create the next school year" subtitle="A planned year: staff can prepare its fees, calendar, classes and registration now. It stays out of results and documents. The Admin adds its terms and activates it on Academic Year when it begins.">
        <form method="POST" action="{{ route('admissions.periods.school-years.store') }}" class="grid grid-cols-1 sm:grid-cols-4 gap-4 items-end" data-next-year-form>
            @csrf
            @if ($period->exists)<input type="hidden" name="back_to" value="{{ $period->id }}">@endif
            <div>
                <label for="ny-label" class="block text-sm font-semibold mb-1">School year</label>
                <input id="ny-label" name="year_label" required maxlength="20" value="{{ old('year_label', $suggestedYear) }}" class="{{ $input }}">
            </div>
            <div>
                <label for="ny-starts" class="block text-sm font-semibold mb-1">Starts</label>
                <input id="ny-starts" name="starts_on" type="date" required value="{{ old('starts_on', $suggestedDates[0]) }}" class="{{ $input }}">
            </div>
            <div>
                <label for="ny-ends" class="block text-sm font-semibold mb-1">Ends</label>
                <input id="ny-ends" name="ends_on" type="date" required value="{{ old('ends_on', $suggestedDates[1]) }}" class="{{ $input }}">
            </div>
            <button type="submit" class="rounded-lg border border-neutral-300 bg-white px-5 py-2 text-sm font-semibold min-h-[44px]" data-create-year>Create planned year</button>
            <p class="sm:col-span-4 text-xs text-neutral-500" data-next-year-hint>The next school year is {{ $suggestedYear }}: it follows the latest year, starts in {{ substr($suggestedYear, 0, 4) }} and must not overlap another year's dates.@if ($suggestedDates[0]) The dates suggested are the latest year's, one year on.@endif</p>
        </form>
    </x-card>
</x-app-layout>
