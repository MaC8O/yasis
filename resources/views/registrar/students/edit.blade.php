<x-app-layout title="Edit Student Profile" :subtitle="$student->student_id_number.' · Fields marked * are required.'" badge="Registrar" role="registrar">
    <x-card>
        <form method="POST" action="{{ route('registrar.students.update', $student) }}" enctype="multipart/form-data"
              x-data="{ photo: null }" class="grid grid-cols-2 gap-4">
            @csrf @method('PUT')
            <div class="col-span-2 flex items-center gap-4">
                <div class="w-24 h-24 rounded-xl border border-neutral-200 bg-neutral-50 overflow-hidden shrink-0 flex items-center justify-center">
                    <template x-if="photo"><img :src="photo" alt="" class="w-full h-full object-cover"></template>
                    <template x-if="!photo">
                        <x-student-photo :student="$student" class="w-full h-full" rounded="rounded-none" text="text-xl" :alt="$student->name" />
                    </template>
                </div>
                <div>
                    <label class="inline-block cursor-pointer bg-neutral-900 text-white font-semibold rounded-lg px-4 py-2 text-sm">
                        {{ $student->photo_path ? 'Replace photo…' : 'Upload photo…' }}
                        <input type="file" name="photo" accept=".jpg,.jpeg,.png,image/jpeg,image/png" class="sr-only"
                               @change="photo = $event.target.files[0] ? URL.createObjectURL($event.target.files[0]) : null">
                    </label>
                    <p class="text-xs text-neutral-400 mt-1.5">JPG or PNG · up to 10 MB · scaled to fit 600 × 600 pixels.</p>
                </div>
            </div>
            <div class="col-span-2">
                @include('registrar.students.partials.student-fields', ['student' => $student])
            </div>
            <div class="col-span-2 grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label for="department" class="block text-sm font-semibold mb-1">Department</label>
                    <select id="department" name="department_id" required class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
                        @foreach ($departments as $department)
                            <option value="{{ $department->id }}" @selected((int) old('department_id', $student->department_id) === $department->id)>{{ $department->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-semibold mb-1" for="name_my">Name (Myanmar)</label>
                    <input type="text" id="name_my" name="name_my" value="{{ old('name_my', $student->name_my) }}" maxlength="255" class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
                </div>
            </div>

            <div class="col-span-2 border-t border-neutral-200 pt-5">
                <h2 class="text-lg font-bold text-ink">Parents &amp; contact</h2>
                <p class="text-sm text-neutral-500 mt-1 mb-4">The father's and mother's records. A parent who isn't on record yet is added when a name is given.</p>
                <input type="hidden" name="parents_form" value="1">
                @include('registrar.students.partials.parents', ['values' => $parentValues, 'linked' => $linked, 'student' => $student])
                @if ($otherGuardians->isNotEmpty())
                    <div class="mt-4 text-sm" data-other-guardians>
                        <p class="font-semibold">Other guardians</p>
                        <ul class="mt-1 space-y-1">
                            @foreach ($otherGuardians as $g)
                                <li><a href="{{ route('registrar.guardians.show', $g) }}" class="text-brand font-semibold">{{ $g->displayName() }}</a> <span class="text-neutral-500">({{ $g->relationship ?: 'relationship not given' }})</span>: edited on their guardian page.</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </div>
            <div class="col-span-2 flex gap-3">
                <button type="submit" class="bg-brand text-white font-semibold rounded-lg px-5 py-2.5 text-sm hover:bg-brand-dark transition-colors">Save changes</button>
                <a href="{{ route('registrar.students.show', $student) }}" class="text-sm font-semibold text-neutral-500 self-center">Cancel</a>
            </div>
        </form>
    </x-card>
</x-app-layout>
