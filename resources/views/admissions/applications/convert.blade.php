{{-- Turn a granted application into a student (R2): a new record or a returning student's own, and each contact linked to an existing guardian or added. --}}
@php
    $a = $application;
    $input = 'w-full rounded-lg border border-neutral-300 px-3 py-2.5 text-sm';
    $defaultMode = old('mode', $returning->isNotEmpty() ? 'reenrol' : 'new');
@endphp
<x-app-layout :title="'Create student · '.$a->student_name" :subtitle="$a->reference.' · '.$a->gradeLevel->name.' · '.$a->period->academicYear->year_label.' · Granted'" badge="Registrar" role="registrar">
    <a href="{{ route('admissions.applications.show', $a) }}" class="text-sm font-semibold text-brand">← {{ $a->reference }}</a>

    <form method="POST" action="{{ route('admissions.applications.convert.store', $a) }}" class="space-y-6" x-data="{ mode: @js($defaultMode) }" data-convert-form>
        @csrf

        <x-card title="Student record">
            @if ($returning->isNotEmpty())
                <div class="rounded-xl bg-warning-soft border border-warning-line text-warning text-sm px-4 py-3 mb-4" data-returning-match>
                    {{ $returning->count() === 1 ? 'A student record has' : $returning->count().' student records have' }} the same name and date of birth. If this is the same child coming back, re-enrol that record: the student ID and history stay.
                </div>
            @endif
            <div class="space-y-2">
                @foreach ($returning as $r)
                    <label class="flex items-start gap-3 rounded-xl border border-neutral-200 p-3 min-h-[44px]" data-returning-option>
                        <input type="radio" name="mode" value="reenrol" x-model="mode" @click="$refs.sid.value = '{{ $r->id }}'" @checked($defaultMode === 'reenrol' && $loop->first) class="mt-1">
                        <span class="text-sm"><span class="font-semibold">Re-enrol {{ $r->name }} ({{ $r->student_id_number }})</span>
                            <span class="block text-neutral-500">Born {{ $r->date_of_birth?->format('j M Y') }} · {{ $r->enrollment_status }}
                                @php $last = $r->enrollments->sortByDesc(fn ($e) => $e->section?->academicYear?->year_label)->first(); @endphp
                                @if ($last) · last in {{ $last->section?->name }}, {{ $last->section?->academicYear?->year_label }}@endif</span></span>
                    </label>
                @endforeach
                <input type="hidden" name="student_id" x-ref="sid" value="{{ old('student_id', $returning->first()?->id) }}">
                <label class="flex items-start gap-3 rounded-xl border border-neutral-200 p-3 min-h-[44px]" data-new-option>
                    <input type="radio" name="mode" value="new" x-model="mode" class="mt-1">
                    <span class="text-sm font-semibold">Create a new student record</span>
                </label>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mt-4">
                <div x-show="mode === 'new'">
                    <label for="student_id_number" class="block text-sm font-semibold mb-1">Student ID</label>
                    <input id="student_id_number" name="student_id_number" value="{{ old('student_id_number') }}" maxlength="30" :required="mode === 'new'" class="{{ $input }}">
                </div>
                <div x-show="mode === 'new'">
                    <label for="admission_date" class="block text-sm font-semibold mb-1">Admission date</label>
                    <input id="admission_date" type="date" name="admission_date" value="{{ old('admission_date', $defaultAdmissionDate) }}" required class="{{ $input }}">
                </div>
                <div>
                    <label for="department_id" class="block text-sm font-semibold mb-1">Department</label>
                    <select id="department_id" name="department_id" required class="{{ $input }}">
                        @foreach ($departments as $d)<option value="{{ $d->id }}" @selected((int) old('department_id', $defaultDepartment) === $d->id)>{{ $d->name }}</option>@endforeach
                    </select>
                </div>
                <div>
                    <label for="section_id" class="block text-sm font-semibold mb-1">Class (optional)</label>
                    <select id="section_id" name="section_id" class="{{ $input }}">
                        <option value="">Not yet</option>
                        @foreach ($sections as $s)<option value="{{ $s->id }}" @selected((int) old('section_id') === $s->id)>{{ $s->name }} ({{ $s->taken >= $s->capacity ? 'full, ' : '' }}{{ $s->taken }} of {{ $s->capacity }} seats taken)</option>@endforeach
                    </select>
                    @if ($sections->isEmpty())<p class="text-xs text-neutral-500 mt-1">No {{ $a->gradeLevel->name }} class in {{ $a->period->academicYear->year_label }} yet.</p>@endif
                </div>
            </div>
            <p class="text-xs text-neutral-500 mt-3">Name, Myanmar name, date of birth, gender, nationality, last school and the private fields are copied from the application. A returning student's record keeps what it has; only its empty fields are filled.</p>
        </x-card>

        <x-card title="Parents and guardian" subtitle="Link someone the school already has, or add them. A new guardian gets a login when their e-mail isn't used by another account; otherwise they are added without one, and sign-in by phone comes later.">
            <div class="space-y-4">
                @foreach ($a->contacts as $c)
                    @php $found = $matches[$c->role]; $choice = old("guardians.{$c->role}.action", $found->isNotEmpty() ? 'link' : 'new'); @endphp
                    <fieldset class="rounded-xl border border-neutral-200 p-4" data-guardian-choice="{{ $c->role }}">
                        <legend class="px-1 font-bold text-sm">{{ $c->roleLabel() }}: {{ $c->name }} @if ($c->is_main)<span class="text-xs font-semibold text-success">(main contact, becomes primary)</span>@endif</legend>
                        <p class="text-sm text-neutral-600">{{ $c->relationship }} · {{ $c->phone ?: 'no phone' }}{{ $c->email ? ' · '.$c->email : ' · no e-mail' }}</p>
                        <div class="mt-2 space-y-2">
                            @foreach ($found as $g)
                                <label class="flex items-start gap-3 rounded-lg border border-neutral-200 p-3 min-h-[44px]" data-guardian-match>
                                    <input type="radio" name="guardians[{{ $c->role }}][action]" value="link" @checked($choice === 'link' && (int) old("guardians.{$c->role}.guardian_id", $found->first()->id) === $g->id)
                                        onclick="document.getElementById('gid-{{ $c->role }}').value='{{ $g->id }}'" class="mt-1">
                                    <span class="text-sm"><span class="font-semibold">Link {{ $g->displayName() }}</span>
                                        <span class="block text-neutral-500">{{ $g->relationship ?: 'Guardian' }} · {{ $g->phone ?: 'no phone' }}{{ $g->user?->email ? ' · '.$g->user->email : ' · no login' }}
                                            @if ($g->students->isNotEmpty()) · parent of {{ $g->students->pluck('name')->implode(', ') }}@endif</span></span>
                                </label>
                            @endforeach
                            <input type="hidden" id="gid-{{ $c->role }}" name="guardians[{{ $c->role }}][guardian_id]" value="{{ old("guardians.{$c->role}.guardian_id", $found->first()?->id) }}">
                            <label class="flex items-start gap-3 rounded-lg border border-neutral-200 p-3 min-h-[44px]" data-guardian-new>
                                <input type="radio" name="guardians[{{ $c->role }}][action]" value="new" @checked($choice === 'new') class="mt-1">
                                <span class="text-sm font-semibold">Add {{ $c->name }} as a new guardian</span>
                            </label>
                        </div>
                        @if ($found->isNotEmpty())<p class="text-xs text-neutral-500 mt-2">Found by the same phone number or e-mail. Shared numbers are common in families; check it is the same person.</p>@endif
                    </fieldset>
                @endforeach
            </div>
        </x-card>

        <div class="flex flex-wrap gap-3">
            <button type="submit" class="bg-brand text-white font-semibold rounded-lg px-6 py-3 text-sm min-h-[44px]" data-convert-submit>Create student</button>
            <a href="{{ route('admissions.applications.show', $a) }}" class="rounded-lg border border-neutral-300 bg-white px-6 py-3 text-sm font-semibold min-h-[44px] inline-flex items-center">Cancel</a>
        </div>
    </form>
</x-app-layout>
