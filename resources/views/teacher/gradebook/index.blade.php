@php $allAssessments = $categories->flatMap->assessments->merge($archivedCategories->flatMap->assessments); @endphp
<x-app-layout title="Gradebook" subtitle="Set up weighted categories and items, enter scores with live results, and add report-card comments — assigned classes only." badge="Teacher · Assigned classes only" role="teacher">
    <x-card>
        <form method="GET" class="grid grid-cols-1 sm:grid-cols-4 gap-4 items-end">
            <div>
                <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-sm font-semibold mb-1">Class / Subject</label>
                <select id="{{ $__fid }}" name="assignment" onchange="this.form.submit()" class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
                    @foreach ($assignments as $a)
                        <option value="{{ $a->id }}" @selected($a->section_id === $section->id && $a->subject_id === $subject->id)>{{ $a->section->name }} — {{ $a->subject->name }}</option>
                    @endforeach
                    @if (($earlier ?? collect())->isNotEmpty())
                        <optgroup label="Earlier this year (read-only)" data-earlier>
                            @foreach ($earlier as $a)
                                <option value="{{ $a->id }}" @selected($a->section_id === $section->id && $a->subject_id === $subject->id)>{{ $a->section->name }} — {{ $a->subject->name }} (until {{ $a->ended_on->format('j M') }})</option>
                            @endforeach
                        </optgroup>
                    @endif
                </select>
            </div>
            <div>
                <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-sm font-semibold mb-1">Term</label>
                <select id="{{ $__fid }}" name="term" onchange="this.form.submit()" class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
                    @foreach ($terms as $t)
                        <option value="{{ $t->id }}" @selected($term && $t->id === $term->id)>{{ $t->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <x-badge :color="$totalWeight == 100 ? 'green' : 'yellow'">Total weight: {{ rtrim(rtrim(number_format($totalWeight, 2), '0'), '.') }}%</x-badge>
            </div>
        </form>
    </x-card>

    @foreach ($notices as $notice)
        <div class="rounded-xl border border-info-line bg-info-soft px-5 py-3 text-sm text-info" data-gradebook-notice role="status">
            <p class="font-semibold">{{ $notice->data['title'] ?? 'Gradebook notice' }}</p>
            <ul class="mt-1 list-disc pl-5 space-y-0.5">
                @foreach ($notice->data['lines'] ?? [] as $line)
                    <li>{{ $line }}</li>
                @endforeach
            </ul>
            <p class="mt-1 text-xs">Shown once. It stays under My notifications.</p>
        </div>
    @endforeach

    @if ($missingAttendance->isNotEmpty())
        <div class="rounded-xl border border-warning-line bg-warning-soft px-5 py-3 text-sm text-warning" data-missing-attendance>
            <p class="font-semibold">Attendance records missing</p>
            <p class="mt-0.5">These students have section school days in {{ $term?->name }} with no attendance record for them. Only their recorded days count towards Attendance, so fill the gaps on the Attendance page.</p>
            <ul class="mt-1 list-disc pl-5">
                @foreach ($missingAttendance as $row)
                    <li>{{ $row['name'] }}: {{ $row['missing'] }} {{ Str::plural('day', $row['missing']) }} with no record</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if ($readOnly ?? false)
        <div class="bg-info-soft border border-info-line text-info text-sm rounded-xl px-5 py-3" data-read-only role="status">
            <span class="font-semibold">You taught {{ $subject->name }} in {{ $section->name }}{{ ($endedOn ?? null) ? ' until '.$endedOn->format('j M Y') : '' }}.</span>
            Another teacher has it now, so this gradebook is read-only for you: it shows the class and subject as they are today.
        </div>
    @endif

    @if ($openReopening && ! $readOnly)
        @include('teacher.gradebook.partials.reopened')
    @endif

    @if ($term?->is_locked && ! $readOnly && ! $openReopening)
        <div class="bg-warning-soft border border-warning-line text-warning text-sm rounded-xl px-5 py-3">
            <span class="font-semibold">{{ $term->name }} is locked by the Principal.</span>
            This gradebook is read-only — submit a grade-change request below; it needs VP Academic review and Principal co-approval (two-key) before it is applied.
        </div>
        <x-correct-after-lock :term="$term" />

        <x-card title="Request a grade change" subtitle="Two-key workflow: VP Academic reviews, the Principal co-approves, then the score is applied and audit-logged.">
            <form method="POST" action="{{ route('teacher.gradebook.change-requests.store') }}" class="grid grid-cols-1 sm:grid-cols-5 gap-4 items-end">
                @csrf
                <div>
                    <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-sm font-semibold mb-1">Assessment</label>
                    <select id="{{ $__fid }}" name="assessment_id" required class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
                        @foreach ($allAssessments as $assessment)
                            <option value="{{ $assessment->id }}" @selected((int) old('assessment_id') === $assessment->id)>{{ $assessment->name }} (max {{ rtrim(rtrim(number_format($assessment->max_score, 2), '0'), '.') }})</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-sm font-semibold mb-1">Student</label>
                    <select id="{{ $__fid }}" name="student_id" required class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
                        {{-- After a refusal the student isn't on the list: choose again, so the score can't go to someone else. --}}
                        @if (old('student_id') && ! $correctable->contains('id', (int) old('student_id')))
                            <option value="" selected>Choose a student</option>
                        @endif
                        @foreach ($correctable as $student)
                            <option value="{{ $student->id }}" @selected((int) old('student_id') === $student->id)>{{ $student->name }}{{ $student->left_on ? ' (left)' : '' }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-sm font-semibold mb-1">Corrected score</label>
                    <input id="{{ $__fid }}" type="number" name="new_score" step="0.01" min="0" required value="{{ old('new_score') }}"
                        class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
                </div>
                <div>
                    <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-sm font-semibold mb-1">Reason</label>
                    <input id="{{ $__fid }}" type="text" name="reason" required maxlength="255" placeholder="e.g. transcription error" value="{{ old('reason') }}"
                        class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
                </div>
                <button type="submit" class="bg-brand text-white font-semibold rounded-lg px-4 py-2.5 text-sm hover:bg-brand-dark transition-colors">Submit request</button>
            </form>
        </x-card>
    @endif

    @if (($changeRequests ?? collect())->isNotEmpty())
        <x-card title="My grade-change requests ({{ $term?->name }})" subtitle="Requests are locked once decided; only Pending ones can be cancelled.">
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="text-left text-neutral-500 border-b border-neutral-200">
                            <th class="py-2 font-semibold">Student</th>
                            <th class="py-2 font-semibold">Assessment</th>
                            <th class="py-2 font-semibold">Change</th>
                            <th class="py-2 font-semibold">Reason</th>
                            <th class="py-2 font-semibold">Status</th>
                            <th class="py-2 font-semibold"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($changeRequests as $req)
                            <tr class="border-b border-neutral-100 last:border-0">
                                <td class="py-2.5">{{ $req->student->name }}</td>
                                <td class="py-2.5 text-neutral-500">{{ $req->assessment->name }}</td>
                                <td class="py-2.5">{{ $req->old_score !== null ? $req->old_score + 0 : '—' }} → <span class="font-semibold">{{ $req->new_score + 0 }}</span></td>
                                <td class="py-2.5 text-neutral-500">{{ $req->reason }}</td>
                                <td class="py-2.5">
                                    <x-badge :color="$req->status === 'Applied' ? 'green' : ($req->status === 'Rejected' || $req->status === 'Cancelled' ? 'pink' : 'yellow')">
                                        {{ str($req->status)->replace('_', ' ') }}
                                    </x-badge>
                                </td>
                                <td class="py-2.5 text-right">
                                    @if ($req->status === 'Pending')
                                        <form method="POST" action="{{ route('teacher.gradebook.change-requests.cancel', $req) }}">
                                            @csrf
                                            <button type="submit" class="text-xs font-semibold text-danger hover:underline">Cancel</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-card>
    @endif


    @php
        $gridCategories = $categories->filter(fn ($c) => $c->assessments->isNotEmpty() || ($c->isAttendance() && $attendance))->values();
        $hasItems = $gridCategories->contains(fn ($c) => ! $c->isAttendance());
        $gridMeta = [
            'categories' => $gridCategories->map(fn ($c) => [
                'id' => $c->id,
                'weight' => (float) $c->weight_pct,
                // ratio: earned over possible (template categories); mean: mean of item %s (own categories);
                // attendance: the server's figure from the attendance records.
                'rule' => $c->isAttendance() ? 'attendance' : ($c->isTemplate() ? 'ratio' : 'mean'),
                'att' => $c->isAttendance() ? collect($attendance['students'] ?? [])->map(fn ($r) => $r['pct'] === null ? null : (float) $r['pct']) : null,
                'assessments' => $c->assessments->map(fn ($a) => ['id' => $a->id, 'max' => (float) $a->max_score])->values(),
            ])->values(),
            'preview' => $preview,
        ];
        // Marks and comments: editable while the term is open, or while this class is reopened (PR B).
        $readonly = ((bool) $term?->is_locked && ! $reopening) || $readOnly;
        $initialScores = [];
        // After a refused save: the scores that were typed, for the same gradebook, while they can still be saved.
        $typedScores = ! $readonly && (int) old('section_id') === $section->id && (int) old('subject_id') === $subject->id && (int) old('term_id') === $term?->id ? old('scores', []) : [];
        foreach ($gridCategories as $gc) {
            foreach ($gc->assessments as $ga) {
                foreach ($roster as $gs) {
                    $g = $ga->grades->firstWhere('student_id', $gs->id);
                    $initialScores[$ga->id][$gs->id] = array_key_exists($gs->id, $typedScores[$ga->id] ?? []) ? $typedScores[$ga->id][$gs->id] : ($g ? (float) $g->score : null);
                }
            }
        }
    @endphp

    <script>
        // Mirrors App\Services\GradeService::sectionMarks(): a template category is marks earned over marks
        // possible; a teacher's own category the mean of its item %s; Attendance comes from the server. The
        // mark is the weighted mean of the categories that have a score, once at least one item is graded.
        // The letter is a preview with ResultService's rounding and the section's scheme bands.
        window.gradebookGrid = function (init) {
            return {
                meta: init.meta,
                scores: init.scores,
                num(aid, sid) {
                    const v = this.scores?.[aid]?.[sid];
                    if (v === '' || v === null || v === undefined) return null;
                    const n = parseFloat(v);
                    return isNaN(n) ? null : n;
                },
                // Usability review TCH-2: a score above the item's maximum is marked and gives no live result.
                over(aid, sid) {
                    const v = this.num(aid, sid);
                    for (const cat of this.meta.categories) for (const a of (cat.assessments || [])) if (a.id === aid) return v !== null && v > a.max;
                    return false;
                },
                catOver(cat, sid) { return (cat.assessments || []).some(a => this.over(a.id, sid)); },
                rowOver(sid) { return this.meta.categories.some(c => this.catOver(c, sid)); },
                catPct(cat, sid) {
                    if (cat.rule === 'attendance') return cat.att?.[sid] ?? null;
                    let sum = 0, n = 0, earned = 0, possible = 0;
                    for (const a of cat.assessments) {
                        const v = this.num(a.id, sid);
                        if (v !== null && a.max > 0) { sum += (v / a.max) * 100; n++; earned += v; possible += a.max; }
                    }
                    if (!n) return null;
                    return cat.rule === 'ratio' ? (earned / possible) * 100 : sum / n;
                },
                finalPct(sid) {
                    let ws = 0, wu = 0, items = false;
                    for (const cat of this.meta.categories) {
                        const p = this.catPct(cat, sid);
                        if (p !== null) { ws += p * cat.weight; wu += cat.weight; items = items || cat.rule !== 'attendance'; }
                    }
                    return items && wu > 0 ? ws / wu : null;
                },
                // The mark as printed: two decimals, then the scheme's decimals and rounding mode.
                printed(sid) {
                    const p = this.finalPct(sid);
                    const s = this.meta.preview;
                    if (p === null || !s) return null;
                    const two = Math.round(p * 100 + 1e-9) / 100;
                    const f = Math.pow(10, s.decimals);
                    return (s.mode === 'down' ? Math.floor(two * f + 1e-9) : Math.round(two * f + 1e-9)) / f;
                },
                letterFor(sid) {
                    const m = this.printed(sid);
                    const s = this.meta.preview;
                    if (m === null) return '';
                    for (const b of s.bands) {
                        if (m >= b.min && m <= b.max) return s.passFail ? (b.fail ? 'FAIL' : 'PASS') : b.label;
                    }
                    return '';
                },
                fmt(p) { return p === null ? '—' : (Math.round(p * 100) / 100) + '%'; },
            };
        };
    </script>

    <form method="POST" action="{{ route('teacher.gradebook.scores.store') }}"
        x-data="gradebookGrid({{ Illuminate\Support\Js::from(['meta' => $gridMeta, 'scores' => $initialScores]) }})">
        @csrf
        <input type="hidden" name="section_id" value="{{ $section->id }}">
        <input type="hidden" name="subject_id" value="{{ $subject->id }}">
        <input type="hidden" name="term_id" value="{{ $term?->id }}">

        <x-card title="Enter scores" subtitle="Type a score for each item — subtotals and the weighted result update instantly. Enter points out of each item's maximum (not a percentage).">
            @if (! $hasItems)
                <p class="text-sm text-neutral-400 py-6 text-center">No graded items yet. Add categories and items below, then scores appear here.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="text-sm border-separate border-spacing-0">
                        <thead>
                            <tr class="text-neutral-500">
                                <th rowspan="2" class="sticky left-0 z-10 bg-white text-left py-2 pr-4 font-semibold border-b border-neutral-200 align-bottom">Student</th>
                                @foreach ($gridCategories as $category)
                                    <th colspan="{{ $category->isAttendance() ? 1 : $category->assessments->count() + 1 }}" class="py-2 px-2 text-center font-semibold border-b border-l border-neutral-200 bg-neutral-50">
                                        {{ $category->name }}
                                        <span class="text-xs font-normal text-neutral-400">· {{ rtrim(rtrim(number_format($category->weight_pct, 2), '0'), '.') }}%</span>
                                    </th>
                                @endforeach
                                <th rowspan="2" class="py-2 px-3 text-right font-semibold border-b border-l border-neutral-200 align-bottom bg-success-soft/50">
                                    Result
                                    <span class="block text-xs font-normal {{ $frozenRows !== null ? 'text-success' : 'text-warning' }}">{{ $frozenRows !== null ? 'Final (frozen '.$frozenAt?->format('j M').')' : 'Provisional' }}</span>
                                </th>
                            </tr>
                            <tr class="text-neutral-400 text-xs">
                                @foreach ($gridCategories as $category)
                                    @if ($category->isAttendance())
                                        <th class="py-1.5 px-2 font-semibold border-b border-l border-neutral-200 text-center bg-neutral-50">From attendance<br><span class="font-normal text-neutral-300">read-only</span></th>
                                        @continue
                                    @endif
                                    @foreach ($category->assessments as $assessment)
                                        <th class="py-1.5 px-2 font-medium border-b border-l border-neutral-200 text-center whitespace-nowrap">
                                            {{ $assessment->name }}<br><span class="text-neutral-300">/ {{ rtrim(rtrim(number_format($assessment->max_score, 2), '0'), '.') }}</span>
                                        </th>
                                    @endforeach
                                    <th class="py-1.5 px-2 font-semibold border-b border-l border-neutral-200 text-center bg-neutral-50">Subtotal</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($roster as $student)
                                <tr class="hover:bg-neutral-50/50">
                                    <td class="sticky left-0 z-10 bg-white py-2 pr-4 font-semibold border-b border-neutral-100 whitespace-nowrap">{{ $student->name }}@include('teacher.gradebook.partials.row-note')</td>
                                    @foreach ($gridCategories as $ci => $category)
                                        @if ($category->isAttendance())
                                            @php $att = $attendance['students'][$student->id] ?? null; @endphp
                                            <td class="py-1.5 px-2 border-b border-l border-neutral-100 text-center bg-neutral-50/50" data-attendance="{{ $student->id }}">
                                                <span class="font-medium text-neutral-600" x-text="fmt(catPct(meta.categories[{{ $ci }}], {{ $student->id }}))"></span>
                                                <span class="block text-[11px] text-neutral-400 whitespace-nowrap">{{ \App\Services\AttendanceScoreService::describe($att) }}</span>
                                            </td>
                                            @continue
                                        @endif
                                        @foreach ($category->assessments as $assessment)
                                            <td class="py-1.5 px-2 border-b border-l border-neutral-100 text-center">
                                                <input type="number" step="0.01" min="0" max="{{ $assessment->max_score }}"
                                                    name="scores[{{ $assessment->id }}][{{ $student->id }}]"
                                                    x-model="scores[{{ $assessment->id }}][{{ $student->id }}]"
                                                    placeholder="—" @if ($readonly) readonly @endif
                                                    aria-label="{{ $assessment->name }} for {{ $student->name }}, out of {{ rtrim(rtrim(number_format($assessment->max_score, 2), '0'), '.') }}"
                                                    :aria-invalid="over({{ $assessment->id }}, {{ $student->id }}) ? 'true' : 'false'"
                                                    :class="over({{ $assessment->id }}, {{ $student->id }}) ? 'border-danger bg-danger-soft text-danger font-semibold' : 'border-neutral-200 bg-neutral-50'"
                                                    class="w-16 rounded-lg border px-2 py-1.5 text-xs text-center focus:border-brand focus:ring-1 focus:ring-brand @error('scores.'.$assessment->id.'.'.$student->id) border-danger bg-danger-soft text-danger @enderror @if ($readonly) opacity-60 @endif">
                                                <span x-show="over({{ $assessment->id }}, {{ $student->id }})" x-cloak class="block text-[11px] font-semibold text-danger whitespace-nowrap" data-over-max>over {{ rtrim(rtrim(number_format($assessment->max_score, 2), '0'), '.') }}</span>
                                            </td>
                                        @endforeach
                                        <td class="py-1.5 px-2 border-b border-l border-neutral-100 text-center font-medium text-neutral-600 bg-neutral-50/50"
                                            :class="catOver(meta.categories[{{ $ci }}], {{ $student->id }}) ? 'text-danger' : ''"
                                            x-text="catOver(meta.categories[{{ $ci }}], {{ $student->id }}) ? 'Check' : fmt(catPct(meta.categories[{{ $ci }}], {{ $student->id }}))"></td>
                                    @endforeach
                                    <td class="py-1.5 px-3 border-b border-l border-neutral-100 text-right font-bold bg-success-soft/50 whitespace-nowrap" data-result="{{ $student->id }}">
                                        @if ($frozenRows !== null)
                                            @php $frozen = $frozenRows[$student->id] ?? null; @endphp
                                            <span>{{ $frozen?->roundedMark ?? '—' }}</span>
                                            @if ($frozen?->bandLabel) <span class="text-neutral-400 font-medium">({{ $frozen->bandLabel }})</span> @endif
                                        @else
                                            <span x-show="rowOver({{ $student->id }})" x-cloak class="text-danger" data-result-over>Over max</span>
                                            <span x-show="! rowOver({{ $student->id }})" x-text="printed({{ $student->id }}) !== null ? printed({{ $student->id }}) : fmt(finalPct({{ $student->id }}))" :title="'Exact: ' + fmt(finalPct({{ $student->id }}))"></span>
                                            <span x-show="! rowOver({{ $student->id }})" class="text-neutral-400 font-medium" x-text="letterFor({{ $student->id }}) ? '(' + letterFor({{ $student->id }}) + ')' : ''"></span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="99" class="py-4 text-neutral-400">No students enrolled.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @unless ($readonly)
                    <div class="flex items-center gap-3 mt-5">
                        <button type="submit" class="bg-brand text-white font-semibold rounded-lg px-6 py-3 text-sm hover:bg-brand-dark transition-colors">Save scores</button>
                        <span class="text-xs text-neutral-400">Subtotals and results shown are live; they are recomputed and stored when you save. Students &amp; guardians see the breakdown read-only.</span>
                    </div>
                @endunless
            @endif
        </x-card>
    </form>

    @include('teacher.gradebook.partials.left', ['lines' => $leftLines])

    {{-- TCH-3: entering scores is the daily job, so it comes first; setting up categories and items follows. --}}
    @php $categoryPresets = ['Homework', 'Quiz', 'Test / Exam', 'Project', 'Classwork', 'Participation', 'Lab', 'Assignment', 'Extra Credit']; @endphp
    <x-card title="Categories & items" :subtitle="$usesTemplate
            ? 'This grade uses the school\'s fixed categories and weights. Add your own items inside each category; Attendance is calculated from the attendance records. A category\'s score is the marks earned over the marks possible.'
            : 'Group work into weighted categories, then add the graded items (quizzes, tests, projects…) inside each. Weights should total 100%.'">
        @if (! $term?->is_locked && ! $readOnly)
            @include('teacher.gradebook.partials.category-groups', ['editable' => true])

            @unless ($usesTemplate)
            <div class="border-t border-neutral-100 pt-4">
                <form method="POST" action="{{ route('teacher.gradebook.categories.store') }}" x-data="{ pick: 'Homework', custom: '' }" class="flex flex-wrap gap-3 items-end">
                    @csrf
                    <input type="hidden" name="section_id" value="{{ $section->id }}">
                    <input type="hidden" name="subject_id" value="{{ $subject->id }}">
                    <input type="hidden" name="term_id" value="{{ $term?->id }}">
                    {{-- The submitted name is the preset itself, or the typed value when "Other" is chosen. --}}
                    <input type="hidden" name="name" :value="pick === 'Other' ? custom : pick">
                    <div class="w-48">
                        <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-sm font-semibold mb-1">New category</label>
                        <select id="{{ $__fid }}" x-model="pick" class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
                            @foreach ($categoryPresets as $preset)
                                <option value="{{ $preset }}">{{ $preset }}</option>
                            @endforeach
                            <option value="Other">Other (custom)…</option>
                        </select>
                    </div>
                    <div class="flex-1 min-w-40" x-show="pick === 'Other'" x-cloak>
                        <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-sm font-semibold mb-1">Custom name</label>
                        <input id="{{ $__fid }}" type="text" x-model="custom" :required="pick === 'Other'" placeholder="e.g. Group work" maxlength="255" class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
                    </div>
                    <div class="w-32">
                        <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-sm font-semibold mb-1">Weight %</label>
                        <input id="{{ $__fid }}" type="number" step="0.01" name="weight_pct" required class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
                    </div>
                    <button type="submit" class="bg-brand text-white font-semibold rounded-lg px-5 py-2.5 text-sm hover:bg-brand-dark transition-colors">Add category</button>
                </form>
            </div>
            @endunless
        @else
            @include('teacher.gradebook.partials.category-groups', ['editable' => false])
            @unless ($readOnly)
                <p class="text-xs text-warning">Term is locked — categories and items are read-only. Open an item to view its scores.</p>
            @endunless
        @endif

        @if ($archivedCategories->isNotEmpty())
            <div class="mt-4 border-t border-neutral-100 pt-4" data-archived-categories>
                <p class="text-sm font-semibold">Archived categories <span class="font-normal text-neutral-500">(kept with their marks, not counted)</span></p>
                @foreach ($archivedCategories as $archived)
                    <div class="mt-2 rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2 text-sm">
                        <div class="flex flex-wrap items-center gap-2">
                            <p class="font-medium">{{ $archived->name }} <span class="text-xs font-normal text-neutral-500">· {{ rtrim(rtrim(number_format($archived->weight_pct, 2), '0'), '.') }}% weight</span></p>
                            @if (! $usesTemplate && ! $term?->is_locked && ! $readOnly)
                                <form method="POST" action="{{ route('teacher.gradebook.categories.restore', $archived) }}">
                                    @csrf
                                    <button type="submit" class="min-h-[36px] text-xs font-semibold text-brand hover:underline">Restore category</button>
                                </form>
                            @endif
                        </div>
                        @foreach ($archived->assessments as $item)
                            <div class="mt-1 flex flex-wrap items-center gap-2">
                                <span>{{ $item->name }}</span>
                                <span class="text-xs text-neutral-500">out of {{ rtrim(rtrim(number_format($item->max_score, 2), '0'), '.') }}</span>
                                @include('teacher.gradebook.partials.move-item', ['item' => $item, 'from' => $archived])
                            </div>
                        @endforeach
                    </div>
                @endforeach
            </div>
        @endif

        @php $looseArchived = $archivedItems->filter(fn ($i) => ! $i->category->isArchived()); @endphp
        @if ($looseArchived->isNotEmpty())
            <div class="mt-4 border-t border-neutral-100 pt-4" data-archived-items>
                <p class="text-sm font-semibold">Archived items <span class="font-normal text-neutral-500">(kept with their scores, not counted)</span></p>
                @foreach ($looseArchived as $item)
                    <div class="mt-2 flex flex-wrap items-center gap-2 rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2 text-sm">
                        <span class="font-medium">{{ $item->name }}</span>
                        <span class="text-xs text-neutral-500">{{ $item->category->name }} · out of {{ rtrim(rtrim(number_format($item->max_score, 2), '0'), '.') }} · {{ $item->grades_count }} {{ Str::plural('score', $item->grades_count) }}</span>
                        @unless ($term?->is_locked || $readOnly)
                            <form method="POST" action="{{ route('teacher.gradebook.assessments.restore', $item) }}">
                                @csrf
                                <button type="submit" class="min-h-[36px] text-xs font-semibold text-brand hover:underline">Restore</button>
                            </form>
                        @endunless
                    </div>
                @endforeach
            </div>
        @endif
    </x-card>

    @if ($allAssessments->isNotEmpty() && ! $term?->is_locked && ! $readOnly)
        {{-- TCH-3: bulk import is occasional, so it is folded (open after an import, to show its results). --}}
        <details class="group" data-bulk-import @if (session('scoreImportResults') || $errors->has('file')) open @endif>
            <summary class="cursor-pointer inline-flex items-center min-h-[44px] px-1 font-semibold text-sm text-brand">Bulk import scores from a file</summary>
        <x-card title="Bulk import scores" subtitle="Pick an assessment, download its roster template, fill the score column, and upload — one assessment at a time.">
            @php $firstAssessment = $allAssessments->first(); @endphp
            <div x-data="{ aid: '{{ $firstAssessment->id }}' }" class="space-y-4">
                <div class="flex flex-wrap gap-3 items-end">
                    <div class="flex-1 min-w-56">
                        <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-sm font-semibold mb-1">Assessment</label>
                        <select id="{{ $__fid }}" x-model="aid" class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
                            @foreach ($allAssessments as $assessment)
                                <option value="{{ $assessment->id }}">{{ $assessment->name }} (max {{ rtrim(rtrim(number_format($assessment->max_score, 2), '0'), '.') }})</option>
                            @endforeach
                        </select>
                    </div>
                    <a :href="`{{ url('teacher/gradebook/assessments') }}/${aid}/scores-template`"
                        class="text-sm font-semibold text-neutral-600 self-center hover:underline">Download template</a>
                </div>

                <form method="POST" :action="`{{ url('teacher/gradebook/assessments') }}/${aid}/scores-import`" enctype="multipart/form-data" class="flex flex-wrap gap-3 items-end">
                    @csrf
                    <div class="flex-1 min-w-56">
                        <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-sm font-semibold mb-1">Filled template (Excel / CSV)</label>
                        <input id="{{ $__fid }}" type="file" name="file" required accept=".xlsx,.xls,.csv" class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
                    </div>
                    <button type="submit" class="bg-brand text-white font-semibold rounded-lg px-5 py-2.5 text-sm hover:bg-brand-dark transition-colors">Upload &amp; Import</button>
                </form>

                <p class="text-xs text-neutral-500">Columns: <code>student_id_number</code> and <code>score</code> (the <code>name</code> column is for your reference). Blank scores are skipped; out-of-range or non-enrolled rows are reported and never partially saved.</p>
            </div>

            @if (session('scoreImportResults'))
                @php $sr = session('scoreImportResults'); @endphp
                <div class="mt-5 grid grid-cols-1 lg:grid-cols-3 gap-4">
                    <div>
                        <p class="text-sm font-semibold mb-1">Saved ({{ count($sr['updated']) }}) — {{ $sr['assessment'] }}</p>
                        @forelse ($sr['updated'] as $line)
                            <p class="text-xs text-success py-0.5">{{ $line }}</p>
                        @empty
                            <p class="text-xs text-neutral-400">None.</p>
                        @endforelse
                    </div>
                    <div>
                        <p class="text-sm font-semibold mb-1">Skipped ({{ count($sr['skipped']) }})</p>
                        @forelse ($sr['skipped'] as $line)
                            <p class="text-xs text-warning py-0.5">{{ $line }}</p>
                        @empty
                            <p class="text-xs text-neutral-400">None.</p>
                        @endforelse
                    </div>
                    <div>
                        <p class="text-sm font-semibold mb-1">Errors ({{ count($sr['errors']) }})</p>
                        @forelse ($sr['errors'] as $line)
                            <p class="text-xs text-danger py-0.5">{{ $line }}</p>
                        @empty
                            <p class="text-xs text-neutral-400">None.</p>
                        @endforelse
                    </div>
                </div>
            @endif
        </x-card>
        </details>
    @endif

    @if ($isHomeroom)
        {{-- Usability review TCH-2: one save for the whole class's comments. --}}
        <x-card title="Report-card comment — homeroom" subtitle="Added by the homeroom teacher; appears on the student's term report card.">
            <form method="POST" action="{{ route('teacher.gradebook.comments.store-all') }}" data-comments-form>
                @csrf
                <input type="hidden" name="term_id" value="{{ $term?->id }}">
                @php $typedComments = (int) old('term_id') === $term?->id ? old('comments', []) : []; @endphp
                <div class="space-y-3">
                    @foreach ($commentRows as $student)
                        <div>
                            <label for="comment-{{ $student->id }}" class="block text-xs font-semibold text-neutral-500 mb-1">{{ $student->name }}</label>
                            <input id="comment-{{ $student->id }}" type="text" name="comments[{{ $student->id }}]" maxlength="500"
                                value="{{ $typedComments[$student->id] ?? ($comments[$student->id] ?? null)?->pending_comment ?? ($comments[$student->id] ?? null)?->comment ?? '' }}" placeholder="Consistent effort this term..." @if ($readonly) readonly @endif
                                class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm @error('comments.'.$student->id) border-danger @enderror">
                        </div>
                    @endforeach
                </div>
                @unless ($readonly)
                    <div class="flex flex-wrap items-center gap-3 mt-4">
                        <button type="submit" class="bg-brand text-white font-semibold rounded-lg px-6 py-3 text-sm hover:bg-brand-dark transition-colors">Save comments</button>
                        <span class="text-xs text-neutral-400">Saves every comment at once. Empty boxes are skipped.</span>
                    </div>
                @endunless
            </form>
        </x-card>
    @endif
</x-app-layout>
