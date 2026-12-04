<x-app-layout title="Edit Student Profile" :subtitle="$student->student_id_number" badge="Registrar" role="registrar">
    <x-card>
        <form method="POST" action="{{ route('registrar.students.update', $student) }}" enctype="multipart/form-data"
              x-data="{ photo: null }" class="grid grid-cols-2 gap-4">
            @csrf @method('PUT')
            <div class="col-span-2 flex items-center gap-4">
                <div class="w-24 h-24 rounded-xl border border-neutral-200 bg-neutral-50 overflow-hidden shrink-0 flex items-center justify-center">
                    <template x-if="photo"><img :src="photo" alt="" class="w-full h-full object-cover"></template>
                    <template x-if="!photo">
                        @if ($student->photo_path)
                            <img src="{{ Storage::url($student->photo_path) }}" alt="{{ $student->name }}" class="w-full h-full object-cover">
                        @else
                            <span class="text-[11px] text-neutral-400 text-center px-2 leading-tight">No photo</span>
                        @endif
                    </template>
                </div>
                <div>
                    <label class="inline-block cursor-pointer bg-neutral-900 text-white font-semibold rounded-lg px-4 py-2 text-sm">
                        {{ $student->photo_path ? 'Replace photo…' : 'Upload photo…' }}
                        <input type="file" name="photo" accept=".jpg,.jpeg,.png,.webp" class="sr-only"
                               @change="photo = $event.target.files[0] ? URL.createObjectURL($event.target.files[0]) : null">
                    </label>
                    <p class="text-xs text-neutral-400 mt-1.5">JPG, PNG or WebP · up to 10 MB · cropped to a square.</p>
                </div>
            </div>
            <div class="col-span-2">
                <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-sm font-semibold mb-1">Full name</label>
                <input id="{{ $__fid }}" type="text" name="name" value="{{ old('name', $student->name) }}" required
                    class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
            </div>
            <div>
                <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-sm font-semibold mb-1">Birth date</label>
                <input id="{{ $__fid }}" type="date" name="date_of_birth" value="{{ old('date_of_birth', $student->date_of_birth?->toDateString()) }}"
                    class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
            </div>
            <div>
                <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-sm font-semibold mb-1">Gender</label>
                <select id="{{ $__fid }}" name="gender" class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
                    <option value="Male" @selected($student->gender === 'Male')>Male</option>
                    <option value="Female" @selected($student->gender === 'Female')>Female</option>
                </select>
            </div>
            <div class="col-span-2">
                <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-sm font-semibold mb-1">Department</label>
                <select id="{{ $__fid }}" name="department_id" required class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
                    @foreach ($departments as $department)
                        <option value="{{ $department->id }}" @selected($student->department_id === $department->id)>{{ $department->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-span-2">
                <label class="block text-sm font-semibold mb-1" for="name_my">Name (Myanmar)</label>
                <input type="text" id="name_my" name="name_my" value="{{ old('name_my', $student->name_my) }}" maxlength="255" class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
            </div>
            <div>
                <label class="block text-sm font-semibold mb-1" for="nationality">Nationality</label>
                <input type="text" id="nationality" name="nationality" value="{{ old('nationality', $student->nationality) }}" maxlength="60" class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
            </div>
            <div>
                <label class="block text-sm font-semibold mb-1" for="last_school">Last school attended</label>
                <input type="text" id="last_school" name="last_school" value="{{ old('last_school', $student->last_school) }}" maxlength="255" class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
            </div>
            <fieldset class="col-span-2 grid grid-cols-2 gap-4 rounded-xl border border-neutral-200 p-4" data-student-private-edit>
                <legend class="px-1 text-xs text-neutral-500">Private: seen by the Registrar and the Principal only</legend>
            <div>
                <label class="block text-sm font-semibold mb-1" for="ethnicity">Ethnicity</label>
                <input type="text" id="ethnicity" name="ethnicity" value="{{ old('ethnicity', $student->ethnicity) }}" maxlength="60" class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
            </div>
            <div>
                <label class="block text-sm font-semibold mb-1" for="blood_type">Blood type</label>
                <select id="blood_type" name="blood_type" class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
                    <option value="">Not given</option>
                    @foreach (\App\Support\Admissions\ApplicationForm::BLOOD_TYPES as $b)<option @selected(old('blood_type', $student->blood_type) === $b)>{{ $b }}</option>@endforeach
                </select>
            </div>
            <div>
                <label class="block text-sm font-semibold mb-1" for="religious_background">Religion</label>
                <input type="text" id="religious_background" name="religious_background" value="{{ old('religious_background', $student->religious_background) }}" maxlength="60" class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
            </div>
            <div>
                <label class="block text-sm font-semibold mb-1" for="denomination">Denomination</label>
                <input type="text" id="denomination" name="denomination" value="{{ old('denomination', $student->denomination) }}" maxlength="60" class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
            </div>
            <div>
                <label class="block text-sm font-semibold mb-1" for="baptism_date">Baptism date</label>
                <input type="date" id="baptism_date" name="baptism_date" value="{{ old('baptism_date', $student->baptism_date?->toDateString()) }}" class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
            </div>
            <div>
                <label class="block text-sm font-semibold mb-1" for="nrc_number">NRC number</label>
                <input type="text" id="nrc_number" name="nrc_number" maxlength="40" autocomplete="off" placeholder="{{ $student->maskedNrc() ? 'Saved: '.$student->maskedNrc().' (leave empty to keep)' : 'Not given' }}" class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
                @if ($student->nrc_number)<label class="mt-1 flex items-center gap-2 text-xs"><input type="checkbox" name="clear_nrc" value="1"> Remove the saved NRC</label>@endif
            </div>
            </fieldset>
            <div class="col-span-2 flex gap-3">
                <button type="submit" class="bg-brand text-white font-semibold rounded-lg px-5 py-2.5 text-sm hover:bg-brand-dark transition-colors">Save changes</button>
                <a href="{{ route('registrar.students.show', $student) }}" class="text-sm font-semibold text-neutral-500 self-center">Cancel</a>
            </div>
        </form>
    </x-card>
</x-app-layout>
