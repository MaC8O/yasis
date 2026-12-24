<x-app-layout title="Prepare Promotion Batch" :subtitle="$section->name.' ('.$section->academicYear?->year_label.'), '.$section->department->name" badge="Registrar" role="registrar">
    @if ($blocker)
        <div id="promotion-blocker" role="note" class="rounded-xl border border-warning-line bg-warning-soft px-4 py-3 text-sm text-warning">
            <p class="font-semibold">Provisional: this batch can't be submitted yet</p>
            <p class="mt-1">{{ $blocker }}</p>
        </div>
    @endif

    @if ($heldOnly)
        <div id="held-only" role="note" class="rounded-xl border border-neutral-200 bg-neutral-50 px-4 py-3 text-sm text-neutral-700" data-held-only>
            A batch for {{ $section->name }} was already applied. This batch is for the students still waiting for a decision: held because SUPW was Incomplete, skipped by that batch, or added to the class since.
            @if ($section->enrollments->isEmpty()) No student is waiting now. @endif
            @unless ($section->academicYear?->is_active)
                <span class="block mt-1" data-held-earlier-year>This class is from an earlier school year, so its teacher can no longer record SUPW Complete. A student whose SUPW is still Incomplete can only be held or retained.</span>
            @endunless
        </div>
    @endif

    @if ($laterYears->isEmpty())
        <div id="no-later-year" role="note" class="rounded-xl border border-warning-line bg-warning-soft px-4 py-3 text-sm text-warning" data-no-later-year>
            <p class="font-semibold">Create the next school year first</p>
            <p class="mt-1">There is no school year after {{ $section->academicYear?->year_label }} yet, so there is no class to promote students into.
                @if ($canCreateYear)
                    Create it on the <a href="{{ route('admissions.periods.create') }}" class="font-semibold underline">registration period form</a>, then add its classes under <a href="{{ route('registrar.sections.index') }}" class="font-semibold underline">Classes</a>.
                @else
                    Ask the Admin to create it on Academic Year, then add its classes under <a href="{{ route('registrar.sections.index') }}" class="font-semibold underline">Classes</a>.
                @endif
            </p>
        </div>
    @elseif ($targetSections->isEmpty())
        <div id="no-target-class" role="note" class="rounded-xl border border-warning-line bg-warning-soft px-4 py-3 text-sm text-warning" data-no-target-class>
            <p class="font-semibold">Add the next school year's classes first</p>
            <p class="mt-1">{{ $laterYears->join(', ', ' and ') }} {{ $laterYears->count() === 1 ? 'has' : 'have' }} no classes yet, so there is no class to promote students into. Add them under <a href="{{ route('registrar.sections.index') }}" class="font-semibold underline">Classes</a>.</p>
        </div>
    @endif

    {{-- QA suggestion: with no recommendation a row starts at "Choose…", and the batch waits for every decision. --}}
    <form method="POST" action="{{ route('registrar.promotions.store', $section) }}"
          x-data="{ missing: 0, seats: @js($seats), over: [], count() {
              const adding = {};
              this.missing = [...this.$el.querySelectorAll('select[data-action]')].filter((s) => s.value === '').length;
              this.$el.querySelectorAll('tr[data-decision]').forEach((row) => {
                  const target = row.querySelector('select[data-target]').value;
                  if (target && ! row.hasAttribute('data-placed-later') && ! row.dataset.closedIn.split(' ').includes(target) && row.querySelector('select[data-action]').value === 'Promote') adding[target] = (adding[target] || 0) + 1;
              });
              this.over = Object.keys(adding).filter((id) => this.seats[id] && this.seats[id].before + adding[id] > this.seats[id].seats)
                  .map((id) => this.seats[id].text.replace(':total', this.seats[id].before + adding[id]).replace(':adding', adding[id]));
          } }"
          x-init="count()" @change="count()">
        @csrf
        <x-card title="Roster actions" subtitle="Choose Promote / Retain / Graduate for each student. Each decision starts at the calculated recommendation; a different decision needs a reason, which the VP and Principal see.">
            <div class="relative overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="text-left text-neutral-500 border-b border-neutral-200">
                            <th class="py-2 pr-3 font-semibold">Student</th>
                            <th class="py-2 pr-3 font-semibold">Recommendation</th>
                            <th class="py-2 pr-3 font-semibold">Action</th>
                            <th class="py-2 font-semibold">Target section</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($section->enrollments as $i => $enrollment)
                            @php
                                $rec = $recommendations[$enrollment->student_id] ?? ['action' => null, 'basis' => 'No recommendation.'];
                                $chosen = old("actions.{$i}.action", $rec['action'] ?? '');
                                // L3: SUPW Incomplete holds promotion: Hold, or Retain with a reason.
                                $options = $rec['action'] === \App\Services\ResultService::HOLD ? ['Hold', 'Retain'] : ['Promote', 'Retain', 'Graduate'];
                                $recLabel = \App\Services\ResultService::actionLabel($rec['action']);
                            @endphp
                            <tr class="border-b border-neutral-100 last:border-0 align-top" data-decision data-closed-in="{{ $closedIn->get($enrollment->student_id)?->implode(' ') }}" @if ($placedLater->contains($enrollment->student_id)) data-placed-later @endif x-data="{ action: @js($chosen), rec: @js($rec['action']) }">
                                <td class="py-2.5 pr-3">
                                    {{ $enrollment->student->name }}
                                    <input type="hidden" name="actions[{{ $i }}][student_id]" value="{{ $enrollment->student_id }}">
                                </td>
                                <td class="py-2.5 pr-3">
                                    @if ($rec['action'])
                                        <span class="font-semibold" data-recommendation>{{ $recLabel }}</span>
                                        <span class="block text-xs text-neutral-500">{{ $rec['basis'] }}</span>
                                    @else
                                        <span class="text-xs text-neutral-500">{{ $rec['basis'] }}</span>
                                    @endif
                                </td>
                                <td class="py-2.5 pr-3">
                                    <label for="action-{{ $i }}" class="sr-only">Action for {{ $enrollment->student->name }}</label>
                                    <select id="action-{{ $i }}" name="actions[{{ $i }}][action]" x-model="action" data-action class="rounded-lg border border-neutral-200 bg-neutral-50 px-2 py-1.5 text-xs min-h-[36px]">
                                        @if (! $rec['action'])
                                            <option value="" @selected($chosen === '')>Choose…</option>
                                        @endif
                                        @foreach ($options as $option)
                                            <option value="{{ $option }}" @selected($chosen === $option)>{{ $option === 'Hold' ? 'Hold (SUPW incomplete)' : $option }}</option>
                                        @endforeach
                                    </select>
                                    <div x-show="rec && action !== rec" x-cloak class="mt-2">
                                        <label for="reason-{{ $i }}" class="block text-xs font-semibold mb-1">Why not {{ $recLabel }}? (required)</label>
                                        <textarea id="reason-{{ $i }}" name="actions[{{ $i }}][override_reason]" rows="2" maxlength="1000"
                                                  class="w-full min-w-[14rem] rounded-lg border border-neutral-200 bg-white px-2 py-1.5 text-xs">{{ old("actions.{$i}.override_reason") }}</textarea>
                                    </div>
                                </td>
                                <td class="py-2.5">
                                    <label for="target-{{ $i }}" class="sr-only">Target section for {{ $enrollment->student->name }}</label>
                                    <select id="target-{{ $i }}" name="actions[{{ $i }}][to_section_id]" data-target class="rounded-lg border border-neutral-200 bg-neutral-50 px-2 py-1.5 text-xs min-h-[36px]">
                                        <option value="">—</option>
                                        @foreach ($targetSections as $target)
                                            <option value="{{ $target->id }}" @selected(old("actions.{$i}.to_section_id") == $target->id)>{{ $target->name }} ({{ $target->academicYear->year_label }})</option>
                                        @endforeach
                                    </select>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="py-4 text-neutral-400">No students enrolled in this section.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <p class="mt-3 text-xs text-neutral-400">Recommendations come from the year's results (section 9 of the school's rules). “Provisional” means the year is not frozen yet: some terms are still unlocked, and the batch can't be submitted until they are. “Incomplete (SUPW)”: the student passed but SUPW is still Incomplete, so promotion is held until it is Complete (Hold leaves the student in this class). Grade 10 follows MYUM's DHSC result, entered on DHSC Results.</p>
        </x-card>

        {{-- Owner's decision, 24 December 2026: a warning with the numbers, never a block. --}}
        <div aria-live="polite">
            <div x-show="over.length > 0" x-cloak class="mt-4 rounded-xl border border-warning-line bg-warning-soft px-4 py-3 text-sm text-warning" data-over-seats>
                <p class="font-semibold">More students than seats</p>
                <template x-for="line in over" :key="line"><p class="mt-1" x-text="line"></p></template>
                <p class="mt-1">You can still prepare the batch, and raise the capacity on <a href="{{ route('registrar.sections.index') }}" class="font-semibold underline">Classes</a>.</p>
            </div>
        </div>

        <div class="flex gap-3 mt-6">
            @if ($blocker)
                <button type="submit" disabled aria-describedby="promotion-blocker" title="{{ $blocker }}"
                        class="bg-neutral-300 text-neutral-600 font-semibold rounded-lg px-6 py-3 text-sm cursor-not-allowed">Prepare batch</button>
                <span class="text-xs text-neutral-500 self-center">Disabled until every term is locked (see above).</span>
            @else
                <button type="submit" :disabled="missing > 0" class="bg-brand text-white font-semibold rounded-lg px-6 py-3 text-sm hover:bg-brand-dark transition-colors disabled:bg-neutral-300 disabled:text-neutral-600 disabled:cursor-not-allowed" data-prepare-batch>Prepare batch</button>
                <span x-show="missing > 0" x-cloak class="text-xs text-neutral-500 self-center" data-decisions-missing>Choose an action for every student first (<span x-text="missing"></span> left).</span>
            @endif
            <a href="{{ route('registrar.promotions.index') }}" class="text-sm font-semibold text-neutral-500 self-center">Cancel</a>
        </div>
    </form>
</x-app-layout>
