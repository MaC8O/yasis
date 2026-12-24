{{-- In a reopened class: why this student is on the list. $student, $counted. --}}
@if ($student->left_on)
    <span class="block text-xs font-normal text-neutral-500" data-left-row="{{ $student->id }}">Left, last school day {{ \Illuminate\Support\Carbon::parse($student->left_on)->format('j M Y') }}</span>
@elseif (in_array($student->id, $counted ?? [], true))
    <span class="block text-xs font-normal text-info" data-counted-row="{{ $student->id }}">Counted again: check every mark</span>
@endif
