{{-- L5: the Registrar enters MYUM's DHSC marks for one Grade 10 student. --}}
@php
    $marks = $result ? $result->subjects->pluck('mark', 'subject_id')->map(fn ($m) => rtrim(rtrim((string) $m, '0'), '.')) : collect();
    $handClass = $result?->class_reason ? $result->class_label : null;
@endphp
<x-app-layout :title="'DHSC result · '.$student->name" :subtitle="$section->name.'. Enter each mark as printed on MYUM\'s result.'" badge="Registrar" role="registrar">
    <form method="POST" action="{{ route('dhsc-results.update', [$section, $student]) }}" class="space-y-4">
        @csrf @method('PUT')
        <x-card title="Marks" subtitle="The letters, points, total and class are worked out from the Grade 10 scheme when you save.">
            @if ($subjects->isEmpty())
                <p class="text-sm text-warning">{{ $student->name }} has no track (science or arts) for this year, so it isn't known which subjects MYUM marked. Set it on Tracks first.</p>
            @else
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    @foreach ($subjects as $o)
                        @php $stored = $result?->subjects->firstWhere('subject_id', $o->subject_id); @endphp
                        <div>
                            <label for="mark-{{ $o->subject_id }}" class="block text-sm font-semibold mb-1">{{ $o->report_label }}</label>
                            <input id="mark-{{ $o->subject_id }}" name="marks[{{ $o->subject_id }}]" type="number" inputmode="numeric" min="0" max="100" step="1" required
                                   value="{{ old('marks.'.$o->subject_id, $marks->get($o->subject_id)) }}"
                                   class="w-full rounded-lg border border-neutral-200 bg-white px-3 py-2 text-sm min-h-[44px]">
                            @if ($stored)<p class="mt-1 text-xs text-neutral-500">Saved: {{ $stored->markText() }} · {{ $stored->letter }} · {{ $stored->pointsText() }} points</p>@endif
                        </div>
                    @endforeach
                </div>
            @endif
        </x-card>

        <x-card title="Class" subtitle="Leave this on the calculated class unless MYUM printed a different one.">
            @if ($result)
                <p class="text-sm mb-3">Saved: <span class="font-semibold">{{ $result->summary() }}</span> · {{ $result->passed ? 'Pass' : 'Fail' }}. Calculated class: {{ $result->calculated_class ?? '—' }}.</p>
            @endif
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label for="class-label" class="block text-sm font-semibold mb-1">Class as printed by MYUM</label>
                    <select id="class-label" name="class_label" class="w-full rounded-lg border border-neutral-200 bg-white px-3 py-2 text-sm min-h-[44px]">
                        <option value="">The calculated class</option>
                        @foreach ($classes as $c)<option value="{{ $c }}" @selected(old('class_label', $handClass) === $c)>{{ $c }}</option>@endforeach
                    </select>
                </div>
                <div>
                    <label for="class-reason" class="block text-sm font-semibold mb-1">Why, when it differs (required then)</label>
                    <textarea id="class-reason" name="class_reason" rows="2" maxlength="500" class="w-full rounded-lg border border-neutral-200 bg-white px-3 py-2 text-sm">{{ old('class_reason', $result?->class_reason) }}</textarea>
                </div>
            </div>
        </x-card>

        <div class="flex gap-3">
            <button type="submit" @disabled($subjects->isEmpty()) class="bg-brand text-white font-semibold rounded-lg px-6 py-3 text-sm min-h-[44px] disabled:bg-neutral-300 disabled:text-neutral-600">Save DHSC result</button>
            <a href="{{ route('dhsc-results.index', ['section' => $section->id]) }}" class="text-sm font-semibold text-neutral-500 self-center">Cancel</a>
        </div>
    </form>
</x-app-layout>
