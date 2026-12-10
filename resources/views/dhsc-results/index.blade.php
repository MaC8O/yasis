{{-- L5, L6: Grade 10's DHSC result. The Registrar enters MYUM's result; the VP and the Principal read the same page. --}}
@php
    $badge = ['vp_academic' => 'VP Academic'][$role] ?? ucfirst(str_replace('_', ' ', $role));
    $markCell = fn ($s) => $s === null || ! $s->taken ? '' : ($s->roundedMark ?? '—');
@endphp
<x-app-layout title="DHSC Results" subtitle="Grade 10 sits MYUM's DHSC examination. The school's year marks decide who is eligible to sit it; MYUM's result decides promotion." :badge="$badge" :role="$role">
    @if ($sections->isEmpty())
        <x-card><p class="text-sm text-neutral-500">There is no Grade 10 class in {{ $year->year_label }}.</p></x-card>
    @else
        <x-card>
            <form method="GET" class="grid grid-cols-1 sm:grid-cols-3 gap-4 items-end">
                <div>
                    <label for="dhsc-section" class="block text-sm font-semibold mb-1">Class</label>
                    <select id="dhsc-section" name="section" onchange="this.form.submit()" class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2 text-sm min-h-[44px]">
                        @foreach ($sections as $s)<option value="{{ $s->id }}" @selected($s->id === $section->id)>{{ $s->name }}</option>@endforeach
                    </select>
                </div>
                <noscript><button type="submit" class="bg-brand text-white font-semibold rounded-lg px-4 py-2 text-sm min-h-[44px]">Show</button></noscript>
            </form>
        </x-card>

        @if ($canEdit)
            <div class="flex flex-wrap items-center gap-3" data-dhsc-upload-link>
                <a href="{{ route('dhsc-results.upload') }}" class="bg-brand text-white font-semibold rounded-lg px-4 py-2.5 text-sm min-h-11 inline-flex items-center">Upload results from a file</a>
                <span class="text-sm text-neutral-500">The whole year's Grade 10 results at once, from the template ISMS makes. One student at a time: "Enter DHSC result" below.</span>
            </div>
        @endif

        {{-- L6, answered by the school on 9 December 2026. --}}
        <div class="rounded-xl border border-info-line bg-info-soft px-4 py-3 text-sm text-ink" role="note" data-l6>
            <p><span class="font-semibold">Eligible to sit the DHSC:</span> at least {{ $minMark }} in every counted subject's year mark (the average of its four term marks), as the school decided. Nothing is blocked by it.</p>
            <p class="mt-1">The Grade 10 report card's Final column shows MYUM's DHSC result entered here: the mark per subject, and the total and class in the G.P.A row. It is blank until the result is entered.</p>
        </div>

        <x-card :title="$section->name.' · '.$year->year_label" subtitle="Year marks are the average of the four term marks. Not eligible students are recommended Retain once the year is frozen, unless a DHSC result is entered.">
            @if ($rows->isEmpty())
                <p class="text-sm text-neutral-400">No students in this class.</p>
            @else
                @php $codes = $rows->flatMap(fn ($row) => collect($row['year']?->subjects ?? [])->filter(fn ($s) => $s->counted))->unique('code')->sortBy('sortOrder')->values(); @endphp
                <div class="hidden md:block overflow-x-auto" data-dhsc-table>
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="text-left text-xs text-neutral-500 border-b border-neutral-200">
                                <th class="py-2 pr-3 font-semibold sticky left-0 bg-white">Student</th>
                                <th class="py-2 px-2 font-semibold">Eligibility</th>
                                <th class="py-2 px-2 font-semibold">DHSC result</th>
                                <th class="py-2 px-2 font-semibold text-right">Average</th>
                                @foreach ($codes as $subject)<th class="py-2 px-2 font-semibold text-right whitespace-nowrap" title="{{ $subject->name }}">{{ $subject->code }}</th>@endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($rows as $row)
                                @php $r = $row['year']; $d = $row['dhsc']; @endphp
                                <tr class="border-b border-neutral-100 align-top" data-student="{{ $row['student']->id }}">
                                    <td class="py-1.5 pr-3 whitespace-nowrap sticky left-0 bg-white">
                                        {{ $row['student']->name }}
                                        @if ($canEdit)
                                            <a href="{{ route('dhsc-results.edit', [$section, $row['student']]) }}" class="block text-xs font-semibold text-brand hover:underline">{{ $d ? 'Change DHSC result' : 'Enter DHSC result' }}</a>
                                        @endif
                                    </td>
                                    <td class="py-1.5 px-2 text-xs min-w-[10rem] {{ $row['eligible'] === false ? 'text-danger' : '' }}" data-eligibility>@include('dhsc-results.partials.eligibility', ['row' => $row])</td>
                                    <td class="py-1.5 px-2 text-xs min-w-[10rem]" data-dhsc>
                                        @if ($d)
                                            <span class="font-semibold">{{ $d->summary() }}</span> · {{ $d->passed ? 'Pass' : 'Fail' }}
                                            @if ($note = $d->failNote())<span class="block text-danger" data-fail-note>{{ $note }}</span>@endif
                                            @if ($d->class_reason)<span class="block text-neutral-500">Calculated {{ $d->calculated_class ?? '—' }}; {{ $d->class_reason }}</span>@endif
                                        @else
                                            <span class="text-neutral-500">Not entered</span>
                                        @endif
                                    </td>
                                    <td class="py-1.5 px-2 text-right tabular-nums">{{ $r?->isComplete() ? $r->average : '—' }}</td>
                                    @foreach ($codes as $subject)
                                        @php $s = $r?->subject($subject->code); @endphp
                                        <td class="py-1.5 px-2 text-right tabular-nums {{ $s?->roundedMark !== null && (float) $s->roundedMark < $minMark ? 'text-danger font-semibold' : '' }}">{{ $markCell($s) }}</td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="md:hidden space-y-2" data-dhsc-cards>
                    @foreach ($rows as $row)
                        @php $r = $row['year']; $d = $row['dhsc']; @endphp
                        <div class="rounded-lg border border-neutral-100 px-3 py-2" data-student="{{ $row['student']->id }}">
                            <div class="flex justify-between gap-3">
                                <p class="font-semibold">{{ $row['student']->name }}</p>
                                <p class="tabular-nums text-sm whitespace-nowrap">Avg {{ $r?->isComplete() ? $r->average : '—' }}</p>
                            </div>
                            <div class="text-xs {{ $row['eligible'] === false ? 'text-danger' : 'text-neutral-600' }}">@include('dhsc-results.partials.eligibility', ['row' => $row])</div>
                            <p class="text-xs mt-1">DHSC: @if ($d)<span class="font-semibold">{{ $d->summary() }}</span> · {{ $d->passed ? 'Pass' : 'Fail' }}@if ($note = $d->failNote())<span class="block text-danger" data-fail-note>{{ $note }}</span>@endif @else<span class="text-neutral-500">Not entered</span>@endif</p>
                            @if ($canEdit)
                                <a href="{{ route('dhsc-results.edit', [$section, $row['student']]) }}" class="mt-1 inline-flex items-center min-h-[44px] text-sm font-semibold text-brand">{{ $d ? 'Change DHSC result' : 'Enter DHSC result' }}</a>
                            @endif
                        </div>
                    @endforeach
                </div>
                @if ($codes->isNotEmpty())
                    <p class="mt-3 text-xs text-neutral-500" data-subject-key><span class="font-semibold">Subjects:</span> {{ $codes->map(fn ($subject) => $subject->code.' '.$subject->name)->implode(' · ') }}</p>
                @endif
                <p class="mt-3 text-xs text-neutral-500">Year marks in red are below {{ $minMark }}. The DHSC letters, points, total and class come from the Grade 10 grading scheme; a class set by hand shows the reason.</p>
            @endif
        </x-card>
    @endif

    {{-- PR B: MYUM's official result document, kept for reference. --}}
    <x-card title="MYUM's result documents" :subtitle="'The official DHSC result as MYUM sent it, for '.$year->year_label.'. For reference: the marks used by ISMS are the ones entered above.'" data-dhsc-documents>
        @forelse ($documents as $doc)
            <div class="flex flex-wrap items-center justify-between gap-3 py-2 border-b border-neutral-100 last:border-0 text-sm">
                <div>
                    <a href="{{ route('dhsc-results.documents.show', $doc) }}" class="font-semibold text-brand hover:underline">{{ $doc->original_name }}</a>
                    <p class="text-xs text-neutral-500">{{ strtoupper(\App\Services\Dhsc\DhscDocuments::TYPES[$doc->mime] ?? '') }} · {{ $doc->sizeText() }} · attached by {{ $doc->uploadedBy?->name ?? '—' }} on {{ $doc->created_at->format('j M Y') }}</p>
                </div>
                @if ($canEdit)
                    <form method="POST" action="{{ route('dhsc-results.documents.destroy', $doc) }}" onsubmit="return confirm('Remove this document? The marks entered are not changed.')">
                        @csrf @method('DELETE')
                        <button type="submit" class="text-sm font-semibold text-danger min-h-11">Remove</button>
                    </form>
                @endif
            </div>
        @empty
            <p class="text-sm text-neutral-400">No document attached for {{ $year->year_label }}.</p>
        @endforelse
        @if ($canEdit)
            <form method="POST" action="{{ route('dhsc-results.documents.store') }}" enctype="multipart/form-data" class="mt-4 flex flex-wrap items-end gap-3">
                @csrf
                <div>
                    <label for="dhsc-document" class="block text-sm font-semibold mb-1">Attach MYUM's document</label>
                    <input id="dhsc-document" type="file" name="document" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" required class="text-sm">
                    <p class="text-xs text-neutral-400 mt-1">PDF, JPG or PNG, at most 10 MB. Kept privately: only the Registrar, the VP and the Principal can open it.</p>
                    @error('document')<p class="text-danger text-xs mt-1">{{ $message }}</p>@enderror
                </div>
                <button type="submit" class="bg-neutral-900 text-white font-semibold rounded-lg px-4 py-2 text-sm min-h-11">Attach</button>
            </form>
        @endif
    </x-card>
</x-app-layout>
