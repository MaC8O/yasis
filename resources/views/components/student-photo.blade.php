@props(['student', 'class' => 'w-10 h-10', 'rounded' => 'rounded-full', 'text' => 'text-sm', 'onDark' => false])
{{--
    A student's photo (C9), served through students.photo (access checked there), or the student's
    initials when there is no photo. ?v= changes when the photo is replaced, so no stale copy shows.
    onDark: on a dark background (the selected child), the initials are dark on white so they show.
--}}
@php
    $initials = collect(preg_split('/\s+/u', trim((string) $student->name)) ?: [])
        ->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('');
@endphp
@if ($student->photo_path)
    <img src="{{ route('students.photo', ['student' => $student, 'v' => substr(sha1($student->photo_path), 0, 12)]) }}"
         alt="{{ $attributes->get('alt', '') }}" loading="lazy" data-student-photo
         {{ $attributes->except('alt')->merge(['class' => "{$class} {$rounded} object-cover border border-neutral-200 shrink-0 bg-neutral-100"]) }}>
@else
    <span aria-hidden="true" data-student-initials
          {{ $attributes->except('alt')->merge(['class' => "{$class} {$rounded} {$text} shrink-0 inline-flex items-center justify-center font-bold border ".($onDark ? 'bg-white text-brand border-white' : 'bg-brand/10 text-brand border-neutral-200')]) }}>{{ $initials ?: '?' }}</span>
@endif
