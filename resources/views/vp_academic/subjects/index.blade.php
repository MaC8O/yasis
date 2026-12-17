<x-app-layout title="Subjects & Teaching" subtitle="Own the subject catalogue. Classes, homerooms and subject teachers are managed by the Registrar." badge="VP Academic" role="vp_academic">
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <x-card title="Subject catalogue" subtitle="Subjects offered per department.">
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="text-left text-neutral-500 border-b border-neutral-200">
                            <th class="py-2 font-semibold">Code</th>
                            <th class="py-2 font-semibold">Subject</th>
                            <th class="py-2 font-semibold">Department</th>
                            <th class="py-2 font-semibold">Assignments</th>
                            <th class="py-2 font-semibold"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($subjects as $subject)
                            <tr class="border-b border-neutral-100 last:border-0">
                                <td class="py-2.5 font-mono text-xs">{{ $subject->code }}</td>
                                <td class="py-2.5">{{ $subject->name }}</td>
                                <td class="py-2.5 text-neutral-500">
                                    @if ($subject->timetable_only)
                                        <span data-timetable-only>Timetable only</span>
                                        <span class="block text-xs">Placed on class timetables; in no curriculum, so never on report cards.</span>
                                    @else
                                        {{ $subject->department?->name ?? 'School-wide' }}
                                    @endif
                                </td>
                                <td class="py-2.5">{{ $subject->teaching_assignments_count }}</td>
                                <td class="py-2.5 text-right">
                                    @if ($subject->teaching_assignments_count === 0 && ! $subject->timetable_only)
                                        <form method="POST" action="{{ route('vp_academic.subjects.destroy', $subject) }}"
                                            onsubmit="return confirm('Remove {{ $subject->code }} from the catalogue?');">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="text-xs font-semibold text-danger hover:underline">Remove</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="py-4 text-neutral-400">No subjects in the catalogue yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-card>

        <x-card title="Add subject">
            <form method="POST" action="{{ route('vp_academic.subjects.store') }}" class="space-y-4">
                @csrf
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-sm font-semibold mb-1">Code</label>
                        <input id="{{ $__fid }}" type="text" name="code" value="{{ old('code') }}" required placeholder="MATH9"
                            class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
                    </div>
                    <div>
                        <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-sm font-semibold mb-1">Department</label>
                        <select id="{{ $__fid }}" name="department_id" required class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
                            @foreach ($departments as $department)
                                <option value="{{ $department->id }}">{{ $department->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-span-2">
                        <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-sm font-semibold mb-1">Subject name</label>
                        <input id="{{ $__fid }}" type="text" name="name" value="{{ old('name') }}" required placeholder="Mathematics"
                            class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
                    </div>
                </div>
                <button type="submit" class="bg-brand text-white font-semibold rounded-lg px-5 py-2.5 text-sm hover:bg-brand-dark transition-colors">Add to catalogue</button>
            </form>
        </x-card>
    </div>

    <x-card title="Who teaches what" subtitle="Classes and subject teachers are managed by the Registrar.">
        <a href="{{ route('vp_academic.classes.index') }}" class="inline-flex items-center min-h-[44px] text-sm font-semibold text-brand hover:underline">See Classes &amp; Teachers →</a>
    </x-card>
</x-app-layout>
