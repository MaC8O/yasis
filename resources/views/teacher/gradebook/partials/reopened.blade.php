{{-- PR B: this class is reopened (or waiting for the VP). $openReopening, $reopening, $section, $subject, $term. --}}
<div class="bg-tint-blue border border-tint-blue-ink/30 text-tint-blue-ink text-sm rounded-xl px-5 py-3 space-y-2" data-reopened-banner>
    <p><span class="font-semibold">{{ $openReopening->banner() }}</span></p>
    @if ($reopening)
        <p>You can correct this class's marks{{ ($isHomeroom ?? false) ? ', comments' : '' }} and SUPW words now. Items and categories stay as they were. Families keep the frozen report card until the Principal locks the class again{{ ($isHomeroom ?? false) ? '; comments wait until then' : '' }}.</p>
        @include('teacher.gradebook.partials.without-result')
        @php $done = $reopening->sections->firstWhere('section_id', $section->id)?->done_subjects[$subject->id] ?? null; @endphp
        @if ($done)
            <p data-corrections-done>Corrections for {{ $subject->name }} marked as done by {{ $done['by'] }}.</p>
        @else
            <form method="POST" action="{{ route('teacher.gradebook.reopenings.done', $reopening) }}">
                @csrf
                <input type="hidden" name="section_id" value="{{ $section->id }}">
                <input type="hidden" name="subject_id" value="{{ $subject->id }}">
                <button type="submit" class="rounded-lg border border-tint-blue-ink px-4 py-2 font-semibold min-h-[44px]">My corrections for {{ $subject->name }} are done</button>
            </form>
        @endif
    @else
        <p>Nothing can be changed until the VP Academic approves it.</p>
    @endif
</div>
