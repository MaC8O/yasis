{{-- PR B: DHSC results from a file. Template, upload, preview, then Save or Cancel. Registrar only. --}}
@php
    $summary = fn (?array $d) => $d ? $d['total'].' points · '.$d['class'].($d['passed'] ? ', pass' : ', fail').($d['class_reason'] ? ' (set by hand)' : '') : '—';
    $marksText = fn (?array $d) => $d ? collect($d['marks'])->map(fn ($m, $label) => $label.' '.trim(explode(' ', $m)[0]))->join(' · ') : '';
@endphp
<x-app-layout title="Upload DHSC results" :subtitle="'Grade 10, '.$year->year_label.': MYUM\'s marks for the whole year at once.'" badge="Registrar" role="registrar">
    <a href="{{ route('dhsc-results.index') }}" class="inline-block text-sm font-semibold text-brand hover:underline">← DHSC Results</a>

    @if (! $plan)
        <x-card title="1. Download the template" subtitle="Made by ISMS from this year's Grade 10 classes and the subjects MYUM marks." data-dhsc-template>
            @if ($roster->isEmpty())
                <p class="text-sm text-neutral-500">There is no Grade 10 student in {{ $year->year_label }}.</p>
            @else
                <p class="text-sm">{{ $roster->count() }} {{ Str::plural('student', $roster->count()) }} in {{ $roster->pluck('section.name')->unique()->sort()->join(', ', ' and ') }}, with their student ID and name filled in. A column for each subject: {{ $subjects->pluck('report_label')->join(', ', ' and ') }}. Grey cells are subjects a student doesn't take.</p>
                @if ($noTrack->isNotEmpty())
                    <div class="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-sm" data-no-track>
                        <p class="font-semibold">No track (science or arts) yet, so their subjects aren't known:</p>
                        <p>{{ $noTrack->map(fn ($e) => $e['student']->name.' ('.$e['student']->student_id_number.')')->join(', ') }}.</p>
                        <p class="mt-1">Set it on <a href="{{ route('registrar.tracks.index') }}" class="underline">Tracks</a>, then download the template again; their rows will be refused until then.</p>
                    </div>
                @endif
                <a href="{{ route('dhsc-results.template') }}" class="mt-4 inline-flex items-center bg-neutral-900 text-white font-semibold rounded-lg px-4 py-2.5 text-sm min-h-11">Download the template (.xlsx)</a>
            @endif
        </x-card>

        <x-card title="2. Upload the filled template" subtitle="Nothing is saved yet: you see a preview first.">
            <form method="POST" action="{{ route('dhsc-results.upload.store') }}" enctype="multipart/form-data" class="flex flex-wrap items-end gap-3">
                @csrf
                <div>
                    <label for="dhsc-file" class="block text-sm font-semibold mb-1">Filled template</label>
                    <input id="dhsc-file" type="file" name="file" accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" required class="text-sm">
                    @error('file')<p class="text-danger text-xs mt-1">{{ $message }}</p>@enderror
                </div>
                <button type="submit" class="bg-brand text-white font-semibold rounded-lg px-4 py-2.5 text-sm min-h-11">Upload and preview</button>
            </form>
        </x-card>
    @else
        @php
            $rows = collect($plan['rows']);
            $c = $plan['counts'];
            $toSave = $c['new'] + $c['ticked'];
        @endphp
        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-4" data-dhsc-counts>
            <x-stat-tile label="New results" color="green">{{ $c['new'] }}</x-stat-tile>
            <x-stat-tile label="Changes" color="yellow">{{ $c['change'] }}</x-stat-tile>
            <x-stat-tile label="Unchanged" color="blue">{{ $c['unchanged'] }}</x-stat-tile>
            <x-stat-tile label="Refused" color="pink">{{ $c['refused'] }}</x-stat-tile>
            <x-stat-tile label="Left blank" color="blue">{{ $c['blank'] }}</x-stat-tile>
            <x-stat-tile label="Not in the file" color="pink">{{ $c['missing'] }}</x-stat-tile>
        </div>

        <form method="POST" action="{{ route('dhsc-results.upload.save') }}" class="space-y-6">
            @csrf
            <input type="hidden" name="upload" value="{{ $plan['token'] }}">

            @if ($c['change'])
                <x-card title="Results already entered that the file changes" subtitle="Tick each one to replace. An unticked result stays as it is." data-dhsc-changes>
                    <div class="space-y-3">
                        @foreach ($rows->where('status', 'change') as $row)
                            <label class="flex items-start gap-3 rounded-lg border border-neutral-200 p-3 text-sm">
                                <input type="checkbox" name="overwrite[]" value="{{ $row['student']->id }}" @checked($row['ticked']) class="mt-1" data-overwrite="{{ $row['student']->student_id_number }}">
                                <span>
                                    <span class="font-semibold">{{ $row['student']->name }}</span> <span class="text-neutral-500">({{ $row['student']->student_id_number }}, {{ $row['section']->name }}, row {{ $row['row'] }})</span>
                                    <span class="block">Now: {{ $summary($row['before']) }} <span class="text-neutral-500">· {{ $marksText($row['before']) }}</span></span>
                                    <span class="block">From the file: <span class="font-semibold">{{ $summary($row['after']) }}</span> <span class="text-neutral-500">· {{ $marksText($row['after']) }}</span></span>
                                    @foreach ($row['warnings'] as $w)<span class="block text-amber-800">Note: {{ $w }}.</span>@endforeach
                                </span>
                            </label>
                        @endforeach
                    </div>
                </x-card>
            @endif

            @if ($c['refused'])
                <x-card title="Refused: not saved" subtitle="Correct these in the file and upload it again, or enter them one by one." data-dhsc-refused>
                    <ul class="text-sm space-y-2">
                        @foreach ($rows->where('status', 'refused') as $row)
                            <li><span class="font-semibold">Row {{ $row['row'] }}</span>{{ $row['id'] ? ', '.$row['id'] : '' }}{{ $row['student'] ? ' ('.$row['student']->name.')' : '' }}: {{ implode('; ', $row['problems']) }}.</li>
                        @endforeach
                    </ul>
                </x-card>
            @endif

            @if ($c['new'])
                <x-card title="New results" subtitle="Saved when you press Save." data-dhsc-new>
                    <div class="overflow-x-auto">
                        <table class="rt w-full text-sm">
                            <thead><tr class="text-left text-neutral-500 border-b border-neutral-200">
                                <th class="py-2 font-semibold">Student</th><th class="py-2 font-semibold">Class</th><th class="py-2 font-semibold">Result</th><th class="py-2 font-semibold">Marks</th>
                            </tr></thead>
                            <tbody>
                                @foreach ($rows->where('status', 'new') as $row)
                                    <tr class="border-b border-neutral-100 last:border-0">
                                        <td data-label="Student" class="py-2">{{ $row['student']->name }} <span class="text-neutral-500">({{ $row['student']->student_id_number }})</span>
                                            @foreach ($row['warnings'] as $w)<span class="block text-xs text-amber-800">Note: {{ $w }}.</span>@endforeach</td>
                                        <td data-label="Class" class="py-2">{{ $row['section']->name }}</td>
                                        <td data-label="Result" class="py-2 font-semibold">{{ $summary($row['after']) }}</td>
                                        <td data-label="Marks" class="py-2 text-neutral-500">{{ $marksText($row['after']) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </x-card>
            @endif

            @if ($c['unchanged'] || $c['blank'] || $c['missing'])
                <x-card title="Nothing to do" data-dhsc-other>
                    @if ($c['unchanged'])
                        <p class="text-sm"><span class="font-semibold">The same as already entered ({{ $c['unchanged'] }}):</span> {{ $rows->where('status', 'unchanged')->map(fn ($r) => $r['student']->name)->join(', ') }}.</p>
                    @endif
                    @if ($c['blank'])
                        <p class="text-sm mt-2"><span class="font-semibold">Left blank in the file ({{ $c['blank'] }}):</span> {{ $rows->where('status', 'blank')->map(fn ($r) => $r['student']->name)->join(', ') }}.</p>
                    @endif
                    @if ($c['missing'])
                        <p class="text-sm mt-2" data-dhsc-missing><span class="font-semibold">Grade 10 students not in the file ({{ $c['missing'] }}):</span> {{ $plan['missing']->map(fn ($e) => $e['student']->name.' ('.$e['student']->student_id_number.')')->join(', ') }}.</p>
                    @endif
                </x-card>
            @endif

            <div class="flex flex-wrap items-center gap-3">
                <button type="submit" name="do" value="save" class="bg-brand text-white font-semibold rounded-lg px-5 py-2.5 text-sm min-h-11 disabled:opacity-50" @disabled($c['new'] + $c['change'] === 0) data-dhsc-save>
                    Save the new results{{ $c['change'] ? ' and the ticked changes' : '' }}
                </button>
                @if ($c['change'])
                    <button type="submit" name="do" value="check" class="border border-neutral-300 font-semibold rounded-lg px-4 py-2.5 text-sm min-h-11">Update the counts</button>
                @endif
                <span class="text-xs text-neutral-500">{{ $plan['reader'] }} · {{ $toSave }} to save now{{ $c['change'] - $c['ticked'] ? ', '.($c['change'] - $c['ticked']).' change(s) not ticked' : '' }}. Saved together, or not at all.</span>
            </div>
        </form>
        <form method="POST" action="{{ route('dhsc-results.upload.cancel') }}">
            @csrf
            <input type="hidden" name="upload" value="{{ $plan['token'] }}">
            <button type="submit" class="text-sm font-semibold text-neutral-500 min-h-11">Cancel: save nothing</button>
        </form>
    @endif
</x-app-layout>
