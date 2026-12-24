{{-- For a student who left: what their family can still see. Nothing for a student at the school. $own: the student's own pages. --}}
@props(['student', 'own' => false])
@if ($student->hasLeft())
    @php
        $lastDay = \App\Support\FamilyAccess::lastDay($student);
        $graduated = $student->enrollment_status === 'Graduated';
    @endphp
    <div role="note" class="rounded-xl border border-info-line bg-info-soft px-4 py-3 text-sm" data-left-school>
        <p class="font-semibold">{{ $own ? 'You have' : $student->name.' has' }} {{ $graduated ? 'graduated' : 'left the school' }}.{{ $lastDay ? ' Last school day: '.$lastDay->format('j M Y').'.' : '' }}</p>
        <p class="mt-1">Until the school year ends, you can still read released results, attendance{{ $lastDay ? ' up to that day' : '' }} and the fee statements{{ $own ? '' : ', and acknowledge a released report card' }}. Marks that aren't released, the timetable, and class and department notices are no longer shown.</p>
    </div>
@endif
