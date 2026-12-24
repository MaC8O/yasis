{{-- Students who left the class during or after this term: what they have is kept, nothing new can be entered. In a reopened class those with a result are in the list above instead. $lines: student id => text --}}
@if ($left->isNotEmpty())
    <x-card title="Left" subtitle="These students left the school. Their marks are kept and can't be changed here." data-left-students>
        <ul class="divide-y divide-neutral-100 text-sm">
            @foreach ($left as $student)
                <li class="py-2.5 sm:flex sm:gap-4" data-left-student="{{ $student->id }}">
                    <p class="sm:w-64 shrink-0"><span class="font-semibold">{{ $student->name }}</span><span class="block text-xs text-neutral-500">Last school day {{ \Illuminate\Support\Carbon::parse($student->left_on)->format('j M Y') }}</span></p>
                    <p class="min-w-0 text-neutral-600">{{ $lines[$student->id] ?? 'Nothing entered.' }}</p>
                </li>
            @endforeach
        </ul>
    </x-card>
@endif
