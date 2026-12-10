<x-app-layout title="Register Student" subtitle="Create student profile, guardian link, and enrollment. Fields marked * are required." badge="Registrar" role="registrar">
    <form method="POST" action="{{ route('registrar.students.store') }}" enctype="multipart/form-data" x-data="{ guardianMode: @js(old('guardian_mode', 'parents')), photo: null }">
        @csrf
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <x-card title="Student Profile" subtitle="Basic personal details.">
                <div class="flex items-center gap-4 mb-5">
                    <div class="w-24 h-24 rounded-xl border border-neutral-200 bg-neutral-50 overflow-hidden shrink-0 flex items-center justify-center">
                        <template x-if="photo"><img :src="photo" alt="" class="w-full h-full object-cover"></template>
                        <template x-if="!photo"><span class="text-[11px] text-neutral-400 text-center px-2 leading-tight">No photo</span></template>
                    </div>
                    <div>
                        <label class="inline-block cursor-pointer bg-neutral-900 text-white font-semibold rounded-lg px-4 py-2 text-sm">
                            Upload photo…
                            <input type="file" name="photo" accept=".jpg,.jpeg,.png,image/jpeg,image/png" class="sr-only"
                                   @change="photo = $event.target.files[0] ? URL.createObjectURL($event.target.files[0]) : null">
                        </label>
                        <p class="text-xs text-neutral-400 mt-1.5">JPG or PNG · up to 10 MB · scaled to fit 600 × 600 pixels.</p>
                    </div>
                </div>
                <div class="mb-4">
                    <label for="student-id" class="block text-sm font-semibold mb-1">Student ID <span class="text-danger" aria-hidden="true">*</span></label>
                    <input id="student-id" type="text" name="student_id_number" value="{{ old('student_id_number') }}" required placeholder="YAS-2026-0001"
                        class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
                    @error('student_id_number')<p class="text-danger text-xs mt-1">{{ $message }}</p>@enderror
                </div>
                @include('registrar.students.partials.student-fields')
            </x-card>

            <x-card title="Parents & Contact" subtitle="As on the school's student list: father, mother, phones, address." class="lg:row-span-2">
                <div class="flex flex-wrap gap-4 mb-4 text-sm font-semibold">
                    <label class="flex items-center gap-1.5"><input type="radio" name="guardian_mode" value="parents" x-model="guardianMode"> Enter the parents</label>
                    <label class="flex items-center gap-1.5"><input type="radio" name="guardian_mode" value="existing" x-model="guardianMode"> Existing guardian (brother or sister)</label>
                    <label class="flex items-center gap-1.5"><input type="radio" name="guardian_mode" value="none" x-model="guardianMode"> Link later</label>
                </div>

                <div x-show="guardianMode === 'existing'" x-cloak>
                    <label for="guardian-id" class="block text-sm font-semibold mb-1">Guardian</label>
                    <select id="guardian-id" name="guardian_id" class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
                        <option value="">Select guardian</option>
                        @foreach ($guardians as $guardian)
                            <option value="{{ $guardian->id }}" @selected((string) old('guardian_id') === (string) $guardian->id)>{{ $guardian->displayName() }} ({{ $guardian->user?->email ?? $guardian->phone ?? 'no login' }})</option>
                        @endforeach
                    </select>
                    @error('guardian_id')<p class="text-danger text-xs mt-1">{{ $message }}</p>@enderror
                </div>

                {{-- Disabled (so not sent) unless the parents are being entered. --}}
                <fieldset x-show="guardianMode === 'parents'" :disabled="guardianMode !== 'parents'">
                    @include('registrar.students.partials.parents', ['values' => [], 'withSignIn' => true])
                </fieldset>
            </x-card>

            <x-card title="Enrollment Setup" subtitle="Assign academic placement.">
                <div class="grid grid-cols-2 gap-4" x-data="{ dept: '{{ old('department_id', $departments->first()?->id) }}' }">
                    <div>
                        <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-sm font-semibold mb-1">Department <span class="text-danger" aria-hidden="true">*</span></label>
                        <select id="{{ $__fid }}" name="department_id" required x-model="dept" @change="if ($refs.section.selectedOptions[0]?.dataset.department && $refs.section.selectedOptions[0].dataset.department !== dept) $refs.section.value = ''"
                            class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm">
                            @foreach ($departments as $department)
                                <option value="{{ $department->id }}" @selected((string) old('department_id') === (string) $department->id)>{{ $department->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="{{ $__fid = 'f'.\Illuminate\Support\Str::random(8) }}" class="block text-sm font-semibold mb-1">Section (active year)</label>
                        {{-- Usability review REG-1: only the chosen department's classes (the server checks too). --}}
                        <select id="{{ $__fid }}" name="section_id" x-ref="section" class="w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm" data-register-section>
                            <option value="">Assign later</option>
                            @foreach ($sections as $section)
                                <option value="{{ $section->id }}" data-department="{{ $section->department_id }}" x-show="dept === '{{ $section->department_id }}'" :disabled="dept !== '{{ $section->department_id }}'"
                                    @selected((string) old('section_id') === (string) $section->id)>{{ $section->name }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 text-xs text-neutral-500">Classes of the department chosen on the left.</p>
                    </div>
                </div>
            </x-card>

            <x-card title="Notes">
                <p class="text-sm text-neutral-500">
                    Bulk-imported fee records, grades, and attendance become available once the student is enrolled
                    into a section. A portal login for the student is created separately once needed.
                </p>
            </x-card>
        </div>

        <div class="flex gap-3 mt-6">
            <button type="submit" class="bg-brand text-white font-semibold rounded-lg px-6 py-3 text-sm hover:bg-brand-dark transition-colors">Register Student</button>
            <a href="{{ route('registrar.students.index') }}" class="text-sm font-semibold text-neutral-500 self-center">Cancel</a>
        </div>
    </form>
</x-app-layout>
