{{-- Lesson attendance PR 2: a homeroom teacher's two views. --}}
@if ($hasHomeroom)
    <nav aria-label="Lesson attendance views" class="flex flex-wrap gap-2" data-lesson-tabs>
        @foreach (['take' => ['Take attendance', route('teacher.lesson-attendance.index')], 'subjects' => ['By subject', route('teacher.lesson-attendance.subjects')]] as $key => [$text, $href])
            <a href="{{ $href }}" @if ($active === $key) aria-current="page" @endif
                class="inline-flex items-center min-h-11 px-4 rounded-lg text-sm font-semibold border {{ $active === $key ? 'bg-brand text-white border-brand' : 'bg-white border-neutral-200 text-neutral-700 hover:border-brand hover:text-brand' }}">{{ $text }}</a>
        @endforeach
    </nav>
@endif
