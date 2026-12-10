{{--
    The father and mother, as on the school's student list (#91). Used by Register Student and Edit
    Student. $values: the starting values (StudentParents::formValues on Edit, empty on Register);
    $linked: the records on file (Edit only); $withSignIn: the optional sign-in (Register only).
--}}
@php
    $input = 'w-full rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 text-sm';
    $linked = $linked ?? [];
    $withSignIn = $withSignIn ?? false;
    $others = old('other_phones', $values['other_phones'] ?? []);
    $others = array_values(array_map(fn ($r) => ['number' => (string) ($r['number'] ?? ''), 'viber' => ! empty($r['viber'])], is_array($others) ? $others : []));
@endphp
<div class="space-y-5" data-parents-form>
    @foreach (\App\Support\StudentForm::PARENTS as $key => $label)
        @php $record = $linked[$key] ?? null; @endphp
        <fieldset class="grid grid-cols-1 sm:grid-cols-2 gap-4 rounded-xl border border-neutral-200 p-4" data-parent="{{ $key }}">
            <legend class="px-1 text-sm font-semibold">{{ $label }}</legend>
            @if ($record && $record->students->count() > 1)
                <p class="sm:col-span-2 text-xs text-amber-800 bg-amber-50 rounded-lg px-3 py-2" data-shared-parent>
                    Also the {{ strtolower($label) }} of {{ $record->students->where('id', '!=', $student->id ?? null)->pluck('name')->join(', ', ' and ') }}: a change here shows for them too.
                </p>
            @endif
            <div>
                <label for="{{ $key }}-name" class="block text-sm font-semibold mb-1">Name</label>
                <input id="{{ $key }}-name" type="text" name="{{ $key }}[name]" value="{{ old($key.'.name', $values[$key]['name'] ?? '') }}" maxlength="255" class="{{ $input }}" autocomplete="off">
                @error($key.'.name')<p class="text-danger text-xs mt-1">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="{{ $key }}-occupation" class="block text-sm font-semibold mb-1">Occupation</label>
                <input id="{{ $key }}-occupation" type="text" name="{{ $key }}[occupation]" value="{{ old($key.'.occupation', $values[$key]['occupation'] ?? '') }}" maxlength="100" class="{{ $input }}">
                @error($key.'.occupation')<p class="text-danger text-xs mt-1">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="{{ $key }}-phone" class="block text-sm font-semibold mb-1">Phone</label>
                <input id="{{ $key }}-phone" type="tel" name="{{ $key }}[phone]" value="{{ old($key.'.phone', $values[$key]['phone'] ?? '') }}" maxlength="30" placeholder="09 123 456 789" class="{{ $input }}">
                @error($key.'.phone')<p class="text-danger text-xs mt-1">{{ $message }}</p>@enderror
            </div>
            <label class="flex items-center gap-2 text-sm sm:mt-7">
                <input type="hidden" name="{{ $key }}[viber]" value="0">
                <input type="checkbox" name="{{ $key }}[viber]" value="1" @checked(old($key.'.viber', $values[$key]['viber'] ?? false))> This number has Viber
            </label>
        </fieldset>
    @endforeach

    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div class="sm:col-span-2">
            <label for="parents-address" class="block text-sm font-semibold mb-1">Address</label>
            <input id="parents-address" type="text" name="address" value="{{ old('address', $values['address'] ?? '') }}" maxlength="500" class="{{ $input }}">
            @error('address')<p class="text-danger text-xs mt-1">{{ $message }}</p>@enderror
        </div>
        <div class="sm:col-span-2">
            <label for="parents-email" class="block text-sm font-semibold mb-1">Contact e-mail</label>
            <input id="parents-email" type="email" name="contact_email" value="{{ old('contact_email', $values['contact_email'] ?? '') }}" maxlength="255" class="{{ $input }}">
            <p class="text-xs text-neutral-400 mt-1">For contact only, kept with the primary contact (the father, or the mother when there is no father). It is not a sign-in.</p>
            @error('contact_email')<p class="text-danger text-xs mt-1">{{ $message }}</p>@enderror
        </div>
    </div>

    <div x-data="{ rows: @js($others) }" data-other-phones>
        <p class="text-sm font-semibold mb-1">Other phone numbers</p>
        <p class="text-xs text-neutral-400 mb-2">Any more numbers for the family, kept with the primary contact. Up to {{ \App\Support\StudentForm::MAX_OTHER_PHONES }}.</p>
        <template x-for="(row, i) in rows" :key="i">
            <div class="flex flex-wrap items-center gap-3 mb-2">
                <label class="sr-only" :for="'other-phone-' + i">Other phone number</label>
                <input :id="'other-phone-' + i" type="tel" :name="'other_phones[' + i + '][number]'" x-model="row.number" maxlength="30" placeholder="09 123 456 789" class="{{ $input }} max-w-56">
                <input type="hidden" :name="'other_phones[' + i + '][viber]'" :value="row.viber ? 1 : 0">
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" x-model="row.viber"> Viber</label>
                <button type="button" class="text-sm font-semibold text-danger min-h-11" @click="rows.splice(i, 1)">Remove</button>
            </div>
        </template>
        <button type="button" class="text-sm font-semibold text-brand min-h-11" x-show="rows.length < {{ \App\Support\StudentForm::MAX_OTHER_PHONES }}" @click="rows.push({ number: '', viber: false })">+ Add a phone number</button>
        @foreach ($errors->getMessages() as $field => $messages)
            @if (str_starts_with($field, 'other_phones'))<p class="text-danger text-xs mt-1">{{ $messages[0] }}</p>@endif
        @endforeach
    </div>

    @if ($values['contact_to_check'] ?? false)
        <label class="flex items-start gap-2 text-sm rounded-lg bg-amber-50 px-3 py-2" data-contact-check>
            <input type="checkbox" name="contact_checked" value="1" class="mt-1">
            <span>The student list didn't say whose phone or e-mail is whose. Tick when you have checked that each number is with the right parent.</span>
        </label>
    @endif

    @if ($withSignIn)
        <fieldset class="rounded-xl border border-neutral-200 p-4" x-data="{ loginFor: @js(old('login_for', '')) }" data-sign-in>
            <legend class="px-1 text-sm font-semibold">Sign-in (optional)</legend>
            <p class="text-xs text-neutral-500 mb-3">Parents are saved as records without a sign-in, as the student list import saves them. To give one of them a sign-in now, choose who; a reset code is shown once after saving. It can also be given later on the guardian's page.</p>
            <div class="flex flex-wrap gap-4 text-sm mb-3">
                <label class="flex items-center gap-1.5"><input type="radio" name="login_for" value="" x-model="loginFor"> No sign-in</label>
                <label class="flex items-center gap-1.5"><input type="radio" name="login_for" value="father" x-model="loginFor"> The father</label>
                <label class="flex items-center gap-1.5"><input type="radio" name="login_for" value="mother" x-model="loginFor"> The mother</label>
            </div>
            @error('login_for')<p class="text-danger text-xs mb-2">{{ $message }}</p>@enderror
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4" x-show="loginFor !== ''">
                <div>
                    <label for="login-phone" class="block text-sm font-semibold mb-1">Sign-in phone</label>
                    <input id="login-phone" type="tel" name="login_phone" value="{{ old('login_phone') }}" maxlength="30" class="{{ $input }}">
                    @error('login_phone')<p class="text-danger text-xs mt-1">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="login-email" class="block text-sm font-semibold mb-1">Sign-in e-mail</label>
                    <input id="login-email" type="email" name="login_email" value="{{ old('login_email') }}" maxlength="255" class="{{ $input }}">
                    @error('login_email')<p class="text-danger text-xs mt-1">{{ $message }}</p>@enderror
                </div>
            </div>
        </fieldset>
    @endif
</div>
