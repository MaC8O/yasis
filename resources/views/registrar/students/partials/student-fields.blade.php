{{--
    The student's own fields, as on the school's student list (#91): the same on Register Student
    and Edit Student. $student is null on Register.
--}}
@php
    $input = 'w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm';
    $student = $student ?? null;
    $v = fn (string $field, $default = null) => old($field, $student?->{$field} instanceof \Carbon\CarbonInterface ? $student->{$field}->toDateString() : ($student?->{$field} ?? $default));
@endphp
<div class="grid grid-cols-1 sm:grid-cols-2 gap-4" data-student-fields>
    <div class="sm:col-span-2">
        <label for="student-name" class="block text-sm font-semibold mb-1">Full name <span class="text-danger" aria-hidden="true">*</span></label>
        <input id="student-name" type="text" name="name" value="{{ $v('name') }}" required maxlength="255" placeholder="e.g. Saw Htoo Aung" class="{{ $input }}">
        @error('name')<p class="text-danger text-xs mt-1">{{ $message }}</p>@enderror
    </div>
    <div>
        <label for="admission-number" class="block text-sm font-semibold mb-1">Admission number</label>
        <input id="admission-number" type="text" name="admission_number" value="{{ $v('admission_number') }}" maxlength="20" class="{{ $input }}">
        @error('admission_number')<p class="text-danger text-xs mt-1">{{ $message }}</p>@enderror
    </div>
    <div>
        <label for="admission-date" class="block text-sm font-semibold mb-1">Admission date <span class="text-danger" aria-hidden="true">*</span></label>
        <input id="admission-date" type="date" name="admission_date" value="{{ $v('admission_date', now()->toDateString()) }}" required class="{{ $input }}">
        @error('admission_date')<p class="text-danger text-xs mt-1">{{ $message }}</p>@enderror
    </div>
    <div>
        <label for="birth-date" class="block text-sm font-semibold mb-1">Birth date</label>
        <input id="birth-date" type="date" name="date_of_birth" value="{{ $v('date_of_birth') }}" class="{{ $input }}">
        @error('date_of_birth')<p class="text-danger text-xs mt-1">{{ $message }}</p>@enderror
    </div>
    <div>
        <label for="gender" class="block text-sm font-semibold mb-1">Gender</label>
        <select id="gender" name="gender" class="{{ $input }}">
            <option value="">Not given</option>
            @foreach (['Male', 'Female'] as $g)<option value="{{ $g }}" @selected($v('gender') === $g)>{{ $g }}</option>@endforeach
        </select>
        @error('gender')<p class="text-danger text-xs mt-1">{{ $message }}</p>@enderror
    </div>
    <div>
        <label for="nationality" class="block text-sm font-semibold mb-1">Nationality</label>
        <input id="nationality" type="text" name="nationality" value="{{ $v('nationality') }}" maxlength="60" class="{{ $input }}">
        @error('nationality')<p class="text-danger text-xs mt-1">{{ $message }}</p>@enderror
    </div>
    <div>
        <label for="last-school" class="block text-sm font-semibold mb-1">Last school attended</label>
        <input id="last-school" type="text" name="last_school" value="{{ $v('last_school') }}" maxlength="255" class="{{ $input }}">
        @error('last_school')<p class="text-danger text-xs mt-1">{{ $message }}</p>@enderror
    </div>

    <fieldset class="sm:col-span-2 grid grid-cols-1 sm:grid-cols-2 gap-4 rounded-xl border border-neutral-200 p-4" data-student-private-edit>
        <legend class="px-1 text-xs text-neutral-500">Private: seen by the Registrar and the Principal only</legend>
        <div>
            <label for="ethnicity" class="block text-sm font-semibold mb-1">Ethnicity</label>
            <input id="ethnicity" type="text" name="ethnicity" value="{{ $v('ethnicity') }}" maxlength="60" class="{{ $input }}">
            @error('ethnicity')<p class="text-danger text-xs mt-1">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="blood_type" class="block text-sm font-semibold mb-1">Blood type</label>
            <select id="blood_type" name="blood_type" class="{{ $input }}">
                <option value="">Not given</option>
                @foreach (\App\Support\Admissions\ApplicationForm::BLOOD_TYPES as $b)<option @selected($v('blood_type') === $b)>{{ $b }}</option>@endforeach
            </select>
            @error('blood_type')<p class="text-danger text-xs mt-1">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="religious_background" class="block text-sm font-semibold mb-1">Religion</label>
            <input id="religious_background" type="text" name="religious_background" value="{{ $v('religious_background') }}" maxlength="60" class="{{ $input }}">
            @error('religious_background')<p class="text-danger text-xs mt-1">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="denomination" class="block text-sm font-semibold mb-1">Denomination</label>
            <input id="denomination" type="text" name="denomination" value="{{ $v('denomination') }}" maxlength="60" class="{{ $input }}">
            @error('denomination')<p class="text-danger text-xs mt-1">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="church" class="block text-sm font-semibold mb-1">Church</label>
            <input id="church" type="text" name="church" value="{{ $v('church') }}" maxlength="100" placeholder="e.g. YCC" class="{{ $input }}">
            @error('church')<p class="text-danger text-xs mt-1">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="baptism_date" class="block text-sm font-semibold mb-1">Baptism date</label>
            <input id="baptism_date" type="date" name="baptism_date" value="{{ $v('baptism_date') }}" class="{{ $input }}">
            @error('baptism_date')<p class="text-danger text-xs mt-1">{{ $message }}</p>@enderror
        </div>
        <div class="sm:col-span-2">
            <label for="nrc_number" class="block text-sm font-semibold mb-1">NRC number</label>
            <input id="nrc_number" type="text" name="nrc_number" maxlength="40" autocomplete="off" class="{{ $input }}"
                @if ($student) placeholder="{{ $student->maskedNrc() ? 'Saved: '.$student->maskedNrc().' (leave empty to keep)' : 'Not given' }}" @else value="{{ old('nrc_number') }}" @endif>
            @if ($student?->nrc_number)<label class="mt-1 flex items-center gap-2 text-xs"><input type="checkbox" name="clear_nrc" value="1"> Remove the saved NRC</label>@endif
            @error('nrc_number')<p class="text-danger text-xs mt-1">{{ $message }}</p>@enderror
        </div>
    </fieldset>
</div>
