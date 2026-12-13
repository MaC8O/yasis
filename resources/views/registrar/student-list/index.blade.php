{{--
    C8: the school's student list. Upload the workbook, check the preview (a class per sheet, the
    rows to tick, the sibling suggestions), then Import or Cancel. Nothing is saved before Import.
--}}
@php
    use App\Services\StudentList\StudentListImport;
    use App\Services\StudentList\StudentListReader;
    $statusLabels = [
        'new' => ['New', 'green'], 'updated' => ['Updated', 'blue'], 'returning' => ['Returning', 'blue'],
        'check' => ['Please check', 'yellow'], 'refused' => ['Refused', 'pink'],
    ];
    $placementLabels = ['enrol' => 'Placed in the class', 'move' => 'Moved from :from', 'stay' => 'Already in the class'];
@endphp
<x-app-layout title="Student List Import" subtitle="The school's student list (.xlsx), one sheet per grade, with a preview before anything is saved." badge="Registrar" role="registrar">
    <div class="space-y-6">
        @if (! $plan && ($pending ?? null))
            {{-- REG-4: the list checked earlier is still waiting; nothing of it is saved. --}}
            <div class="rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 flex flex-col sm:flex-row sm:items-center gap-3" role="status" data-pending-import>
                <p class="text-sm text-neutral-800 flex-1">
                    <span class="font-semibold">{{ $pending['name'] }}</span> was checked at {{ $pending['uploaded_at']->format('H:i') }} and is waiting: nothing from it is saved yet. It is kept until {{ $pending['expires_at']->format('H:i') }}.
                </p>
                <div class="flex flex-wrap gap-2">
                    <a href="{{ route('registrar.student-list.index', ['upload' => $pending['token']]) }}" class="inline-flex items-center bg-brand text-white font-semibold rounded-lg px-4 text-sm min-h-[44px] hover:bg-brand-dark" data-continue>Continue checking</a>
                    <form method="POST" action="{{ route('registrar.student-list.cancel') }}" onsubmit="return confirm('Discard {{ addslashes($pending['name']) }}? Nothing from it has been saved.')">
                        @csrf
                        <input type="hidden" name="upload" value="{{ $pending['token'] }}">
                        <button type="submit" class="inline-flex items-center border border-neutral-300 bg-white text-neutral-700 font-semibold rounded-lg px-4 text-sm min-h-[44px] hover:border-danger hover:text-danger" data-discard>Discard</button>
                    </form>
                </div>
            </div>
        @endif
        @if (! $plan)
            <x-card title="Upload the student list">
                <ul class="text-sm text-neutral-700 list-disc pl-5 space-y-1">
                    <li>One sheet per grade, named like <span class="font-mono">G. 2</span>. The headings go in row {{ StudentListReader::HEADING_ROW }}, one student per row below. Blank rows and notes (such as "Ad = Admission") are skipped.</li>
                    <li>The headings: {{ implode(', ', array_unique(array_values(StudentListReader::LABELS))) }}. A missing or unknown heading stops the import.</li>
                    <li>Dates as day.month.year (4.6.2026 or 04.06.2026). In Parent Name and Occupation, the father first, then "/", then the mother.</li>
                    <li>Existing students are matched by ID. Their records are only filled where empty; every difference is listed for you.</li>
                    <li>Parents are added as records only, without a sign-in. Give a phone login later from the guardian's page.</li>
                    <li>An .xlsx file up to {{ StudentListImport::MAX_BYTES / 1024 / 1024 }} MB. Nothing is saved until you press Import.</li>
                </ul>
                <form method="POST" action="{{ route('registrar.student-list.upload') }}" enctype="multipart/form-data" class="mt-5 flex flex-col sm:flex-row sm:items-center gap-3" data-upload-form>
                    @csrf
                    <label for="file" class="sr-only">Student list</label>
                    <input id="file" type="file" name="file" accept=".xlsx" required
                           class="text-sm file:mr-2 file:rounded-lg file:border-0 file:bg-neutral-900 file:text-white file:px-3 file:py-2 file:text-sm file:font-semibold max-w-full">
                    <button type="submit" class="bg-brand text-white font-semibold rounded-lg px-5 py-2.5 text-sm min-h-[44px] hover:bg-brand-dark">Check the list</button>
                </form>
                @if ($errors->has('file'))
                    <ul class="mt-3 text-sm text-danger list-disc pl-5" data-file-error>
                        @foreach ($errors->get('file') as $message)<li>{{ $message }}</li>@endforeach
                    </ul>
                @endif
                <p class="mt-4 text-sm text-neutral-500">The simpler CSV import is still on <a href="{{ route('registrar.students.import') }}" class="font-semibold text-brand hover:underline">CSV import (old)</a>.</p>
            </x-card>
        @else
            @php $t = $plan['totals']; @endphp
            <form method="POST" action="{{ route('registrar.student-list.submit') }}" class="space-y-6" data-plan-form>
                @csrf
                <input type="hidden" name="upload" value="{{ $token }}">

                <x-card title="Check before importing" subtitle="Nothing is saved yet.">
                    <p class="text-sm text-neutral-700" data-summary>
                        <span class="font-semibold text-success">{{ $t['new'] }} new</span> ·
                        {{ $t['returning'] }} returning · {{ $t['updated'] }} updated ·
                        {{ $t['check'] }} to check ({{ $t['check_ticked'] }} ticked) ·
                        <span class="{{ $t['refused'] ? 'text-danger font-semibold' : '' }}">{{ $t['refused'] }} refused</span> ·
                        {{ $t['skipped'] }} blank or note row(s) skipped{{ $t['moves'] ? ' · '.$t['moves'].' moved from another class' : '' }}.
                    </p>
                    @if ($plan['blocking'] !== [] || $errors->has('file'))
                        <div class="mt-4 rounded-lg border border-danger/30 bg-danger/5 p-3" data-blocking>
                            <p class="text-sm font-semibold text-danger">Fix these before importing:</p>
                            <ul class="mt-1 text-sm text-danger list-disc pl-5">
                                @foreach (array_unique(array_merge($plan['blocking'], $errors->get('file'))) as $problem)<li>{{ $problem }}</li>@endforeach
                            </ul>
                        </div>
                    @endif
                    <div class="mt-5 flex flex-wrap gap-3">
                        <button type="submit" name="do" value="check" class="border border-neutral-300 bg-white text-neutral-800 font-semibold rounded-lg px-5 py-2.5 text-sm min-h-[44px]" data-check>Check again with these choices</button>
                        <button type="submit" name="do" value="import" @disabled(! $plan['can_import'])
                                class="bg-brand text-white font-semibold rounded-lg px-5 py-2.5 text-sm min-h-[44px] hover:bg-brand-dark disabled:opacity-50 disabled:cursor-not-allowed" data-import>Import</button>
                        <button type="submit" form="cancel-form" class="text-neutral-600 font-semibold rounded-lg px-3 py-2.5 text-sm min-h-[44px] hover:underline" data-cancel>Cancel</button>
                    </div>
                    <p class="mt-2 text-xs text-neutral-500">After changing a class, a tick or a family, press "Check again" to see the result. Import checks everything again.</p>
                </x-card>

                @if ($plan['families'] !== [])
                    <x-card title="Possible siblings" subtitle="These rows share a phone number. Tick a family to give the students the same parent records. Nothing is joined unless ticked." data-families>
                        <ul class="divide-y divide-neutral-100">
                            @foreach ($plan['families'] as $family)
                                @php
                                    $names = collect($family['rows'])->map(function ($key) use ($plan) {
                                        [$s, $r] = explode(':', $key);
                                        $sheet = collect($plan['sheets'])->firstWhere('index', (int) $s);
                                        $row = collect($sheet['rows'])->firstWhere('row', (int) $r);
                                        return "{$sheet['title']} row {$r}: ".($row['student']['name'] ?? '?');
                                    });
                                @endphp
                                <li class="py-3">
                                    <label class="flex items-start gap-3 text-sm">
                                        <input type="checkbox" name="families[]" value="{{ $family['id'] }}" @checked($family['ticked']) class="mt-1 rounded border-neutral-300" data-family="{{ $family['kind'] }}">
                                        <span>
                                            @if ($family['kind'] === 'file')
                                                <span class="font-semibold">Same family in the list:</span> {{ $names->implode('; ') }}
                                            @else
                                                <span class="font-semibold">Shares a phone with a family already in the system:</span> {{ $names->implode('; ') }} —
                                                {{ \App\Models\Guardian::whereIn('id', $family['guardians'])->get()->map(fn ($g) => $g->displayName())->implode(', ') }}
                                            @endif
                                        </span>
                                    </label>
                                </li>
                            @endforeach
                        </ul>
                    </x-card>
                @endif

                @foreach ($plan['sheets'] as $sheet)
                    @php
                        $choice = $choices['sheets'][$sheet['index']] ?? [];
                        $current = $choice['target'] ?? ($sheet['target'] ? ($sheet['target']['section'] ? 'section:'.$sheet['target']['section']->id : 'new:'.$sheet['target']['year_id']) : '');
                        $rowsBy = collect($sheet['rows']);
                    @endphp
                    <x-card :title="'Sheet '.$sheet['title'].($sheet['grade'] ? ' · '.$sheet['grade']->name : '')" data-sheet="{{ $sheet['index'] }}">
                        @if ($sheet['grade'])
                            <div class="grid gap-3 sm:grid-cols-[minmax(0,1fr)_auto_auto] sm:items-end" x-data="{ target: @js($current) }">
                                <div>
                                    <label for="target-{{ $sheet['index'] }}" class="block text-xs font-semibold mb-1 text-neutral-500 uppercase">Class for these students</label>
                                    <select id="target-{{ $sheet['index'] }}" name="sheets[{{ $sheet['index'] }}][target]" x-model="target" class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2 text-sm" data-target>
                                        <option value="">Choose a class…</option>
                                        @foreach ($plan['years'] as $year)
                                            <optgroup label="{{ $year->year_label }}{{ $year->is_active ? '' : ' (planned)' }}">
                                                @foreach ($sheet['options']->where('academic_year_id', $year->id) as $section)
                                                    <option value="section:{{ $section->id }}">{{ $section->name }} · {{ max(0, $section->capacity - $section->active_count) }} of {{ $section->capacity }} seats open</option>
                                                @endforeach
                                                <option value="new:{{ $year->id }}">A new {{ $sheet['grade']->name }} class in {{ $year->year_label }}…</option>
                                            </optgroup>
                                        @endforeach
                                    </select>
                                </div>
                                <div x-show="target.startsWith('new:')" x-cloak>
                                    <label for="letter-{{ $sheet['index'] }}" class="block text-xs font-semibold mb-1 text-neutral-500 uppercase">Letter</label>
                                    <input id="letter-{{ $sheet['index'] }}" name="sheets[{{ $sheet['index'] }}][letter]" value="{{ $choice['letter'] ?? '' }}" maxlength="2" placeholder="A" class="w-20 rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2 text-sm uppercase" data-letter>
                                </div>
                                <div x-show="target.startsWith('new:')" x-cloak>
                                    <label for="capacity-{{ $sheet['index'] }}" class="block text-xs font-semibold mb-1 text-neutral-500 uppercase">Capacity</label>
                                    <input id="capacity-{{ $sheet['index'] }}" type="number" min="1" max="{{ StudentListImport::MAX_CAPACITY }}" name="sheets[{{ $sheet['index'] }}][capacity]" value="{{ $choice['capacity'] ?? 35 }}" class="w-24 rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2 text-sm" data-capacity>
                                </div>
                            </div>
                            <p class="mt-3 text-sm text-neutral-600">
                                {{ $rowsBy->where('included', true)->where('status', 'new')->count() }} new ·
                                {{ $rowsBy->where('included', true)->where('status', 'returning')->count() }} returning ·
                                {{ $rowsBy->where('included', true)->where('status', 'updated')->count() }} updated ·
                                {{ $rowsBy->where('status', 'check')->count() }} to check ·
                                {{ $rowsBy->where('status', 'refused')->count() }} refused ·
                                {{ $sheet['blank'] + $sheet['notes'] }} blank or note row(s) skipped
                            </p>
                        @endif
                        @if ($sheet['problems'] !== [])
                            <ul class="mt-3 text-sm text-danger list-disc pl-5" data-sheet-problems>
                                @foreach ($sheet['problems'] as $problem)<li>{{ ucfirst($problem) }}</li>@endforeach
                            </ul>
                        @endif

                        @if ($sheet['rows'] !== [])
                            <ul class="mt-4 divide-y divide-neutral-100 border-t border-neutral-100">
                                @foreach ($sheet['rows'] as $row)
                                    @php [$label, $color] = $statusLabels[$row['status']]; @endphp
                                    <li class="py-3 text-sm" data-row="{{ $row['row'] }}" data-status="{{ $row['status'] }}">
                                        <div class="flex flex-wrap items-baseline gap-x-3 gap-y-1">
                                            <span class="text-neutral-500 tabular-nums">Row {{ $row['row'] }}</span>
                                            {{-- REG-6: the ID as it will be saved (capitals, no spaces). --}}
                                            <span class="font-mono" data-row-id>{{ ($row['id'] ?? null) ?: ($row['id_written'] ?? '—') }}</span>
                                            <span class="font-semibold text-ink break-words">{{ $row['student']['name'] ?? '—' }}</span>
                                            <x-badge :color="$color">{{ $label }}</x-badge>
                                            @if ($row['included'] && $row['placement'])
                                                <span class="text-neutral-500">{{ str_replace(':from', $row['from'] ?? '', $placementLabels[$row['placement']]) }}</span>
                                            @endif
                                        </div>
                                        @if ($row['problems'] !== [])
                                            <p class="mt-1 text-danger">Refused: {{ implode('; ', $row['problems']) }}.</p>
                                        @endif
                                        @if ($row['status'] === 'check')
                                            <label class="mt-2 flex items-start gap-2 text-warning">
                                                <input type="checkbox" name="confirm[]" value="{{ $row['key'] }}" @checked($row['included']) class="mt-0.5 rounded border-neutral-300" data-confirm>
                                                <span>{{ $row['match_note'] }}</span>
                                            </label>
                                        @elseif ($row['match_note'])
                                            <p class="mt-1 text-neutral-600">{{ $row['match_note'] }}</p>
                                        @endif
                                        @if ($row['differences'] !== [])
                                            <div class="mt-1 text-neutral-700" data-differences>
                                                <span class="font-semibold">Not changed, please check:</span>
                                                <ul class="list-disc pl-5">@foreach ($row['differences'] as $d)<li>{{ $d }}</li>@endforeach</ul>
                                            </div>
                                        @endif
                                        @if ($row['fills'] !== [])
                                            <p class="mt-1 text-neutral-500">Fills empty fields: {{ collect(array_keys($row['fills']))->map(fn ($f) => StudentListImport::FIELDS[$f])->implode(', ') }}.</p>
                                        @endif
                                        @if ($row['warnings'] !== [])
                                            <p class="mt-1 text-warning">{{ \Illuminate\Support\Str::finish(ucfirst(implode('; ', array_unique($row['warnings']))), '.') }}</p>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </x-card>
                @endforeach
            </form>
            <form id="cancel-form" method="POST" action="{{ route('registrar.student-list.cancel') }}" class="hidden">
                @csrf
                <input type="hidden" name="upload" value="{{ $token }}">
            </form>
        @endif
    </div>
</x-app-layout>
