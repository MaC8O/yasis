{{--
    The public application form, in the order of the school's paper form, in English or Myanmar
    (R4, section 11). Five steps in the browser (Student, Parents and guardian, Documents,
    Agreements, Review) and one submit at the end: no server drafts. A draft of the typed text is
    kept in this browser only (localStorage, 7 days), never the NRC number, the private details of
    section 7, the ticks of the agreements, the signatures or the files. Fields that apply only to
    some children are shown, sent and checked only for them (the server checks the same).
--}}
@php
    use App\Support\Admissions\ApplicationForm;

    $locale = app()->getLocale();
    $other = $locale === 'en' ? 'my' : 'en';
    $input = 'w-full rounded-lg border border-neutral-300 bg-white px-3 py-2 text-base min-h-[44px] focus:border-brand focus:ring-brand aria-[invalid=true]:border-danger';
    $label = 'block text-sm font-semibold text-neutral-800';
    $second = 'block text-xs font-normal text-neutral-500';
    $err = fn (string $key) => $errors->first($key);
    $star = '<span class="text-danger" aria-hidden="true">*</span><span class="sr-only"> ('.e(__('apply.required')).')</span>';
    // A paper-form label in the page's language, with the other language below it, as on paper.
    $bi = fn (string $key, bool $required = false) => new \Illuminate\Support\HtmlString(e(__($key)).($required ? ' '.$star : '').' <span class="'.$second.'" lang="'.$other.'">'.e(__($key, [], $other)).'</span>');

    // A refused submission: every error on its own step (the script counts them in the step bar and
    // in the list under Submit); the form opens at the first step that has one.
    $serverErrors = collect($errors->getMessages())
        ->map(fn ($messages, $key) => ['key' => $key, 'message' => (string) ($messages[0] ?? ''), 'step' => ApplicationForm::stepOf($key)])
        ->values()->all();
    $firstStep = $serverErrors ? collect($serverErrors)->min('step') : 1;
    $checked = old('checklist', []);
    $agreed = old('agree_student', []);
    $hasOld = $errors->any() || session()->hasOldInput();
    $steps = ['student', 'parents', 'documents', 'agreements', 'review'];
    $serverError = fn (string $key) => $err($key) ? '<p class="text-xs text-danger mt-1" data-server-error>'.e($err($key)).'</p>' : '';
    $sameAddressDefault = $hasOld ? (bool) old('mother.same_address_as_father') : true;
    $religionChoice = old('religion_choice');
    $denominationChoice = old('denomination_choice');
@endphp
<x-layouts.public>
    <section class="bg-white rounded-2xl border border-neutral-200 px-5 py-5 sm:px-8 sm:py-6">
        <h1 class="text-2xl font-bold text-ink">{{ __('apply.form_title') }} <span class="block text-base font-semibold text-neutral-500" lang="{{ $other }}">{{ __('apply.form_title', [], $other) }}</span></h1>
        @if ($period)
            <p class="mt-2 text-sm text-neutral-700"><span class="font-semibold">{{ __('apply.academic_year', ['year' => $period->academicYear->year_label]) }}</span> · {{ \App\Support\Admissions\PublicDate::date(now()) }} · {{ __('apply.open_until', ['date' => \App\Support\Admissions\PublicDate::dateTime($period->effectiveClose())]) }}</p>
            <p class="mt-3 text-sm text-neutral-700">{{ __('apply.intro') }}</p>
            @if ($period->note)
                <div class="mt-3 rounded-xl bg-info-soft border border-info-line text-sm px-4 py-3 whitespace-pre-line" data-period-note>{{ $period->note }}</div>
            @endif
        @else
            <p class="mt-4 text-base font-semibold text-neutral-800" data-closed>{{ $message }}</p>
            <p class="mt-2 text-sm text-neutral-600">{{ __('apply.closed.already_applied') }} <a href="{{ route('apply.status') }}" class="text-brand font-semibold underline">{{ __('apply.closed.check_link') }}</a>.</p>
        @endif
    </section>

    @if ($period)
    <form method="POST" action="{{ route('apply.store') }}" enctype="multipart/form-data" novalidate
          x-data="applyForm(@js(['firstStep' => $firstStep, 'type' => old('applicant_type'), 'grade' => old('grade_level_id'), 'sameAddress' => $sameAddressDefault, 'religion' => $religionChoice, 'denomination' => $denominationChoice, 'hasOld' => $hasOld, 'period' => $period->id, 'locale' => $locale, 'serverErrors' => $serverErrors]))"
          @submit="submit($event)" @input.debounce.400ms="saveDraft()" @change="saveDraft()" class="space-y-4" data-apply-form>
        @csrf
        <input type="hidden" name="wording_hash" value="{{ $wordingHash }}">
        {{-- The form's language, for the page shown if the session has ended when it is sent. --}}
        <input type="hidden" name="lang" value="{{ app()->getLocale() }}">
        @if (session('apply_expired'))
            <div role="alert" class="rounded-xl bg-warning-soft border border-warning-line text-sm text-warning px-4 py-3" data-apply-expired>
                {{ __('apply.expired') }}
            </div>
        @endif
        {{-- Honeypot: people never see or fill this. --}}
        <div class="hidden" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>

        {{-- The draft kept in this browser, and "Start again". --}}
        <div class="rounded-xl bg-white border border-neutral-200 px-4 py-3 text-sm text-neutral-700 no-print space-y-2" data-draft-box>
            <p x-show="restoredAt" x-cloak class="font-semibold text-brand" data-draft-restored x-text="restoredMessage"></p>
            <p x-show="cleared" x-cloak class="font-semibold text-brand" data-draft-cleared>{{ __('apply.draft.cleared') }}</p>
            <p class="text-xs text-neutral-500">{{ __('apply.draft.note') }}</p>
            <div class="flex flex-wrap items-center gap-2">
                <button type="button" x-show="! confirmReset" @click="confirmReset = true" class="rounded-lg border border-neutral-300 bg-white px-4 py-2 text-sm font-semibold min-h-[44px]" data-start-again>{{ __('apply.buttons.start_again') }}</button>
                <template x-if="confirmReset">
                    <div class="flex flex-wrap items-center gap-2" data-start-again-confirm>
                        <span class="font-semibold">{{ __('apply.draft.start_again_confirm') }}</span>
                        <button type="button" @click="startAgain()" class="bg-danger text-white rounded-lg px-4 py-2 text-sm font-semibold min-h-[44px]" data-start-again-yes>{{ __('apply.buttons.start_again') }}</button>
                        <button type="button" @click="confirmReset = false" class="rounded-lg border border-neutral-300 bg-white px-4 py-2 text-sm font-semibold min-h-[44px]">{{ __('apply.lang.stay') }}</button>
                    </div>
                </template>
            </div>
        </div>

        {{-- Changing the language reloads the page: say first what would be lost. --}}
        <div x-show="langTarget" x-cloak role="alert" class="rounded-xl bg-warning-soft border border-warning-line text-sm px-4 py-3 space-y-2 no-print" data-lang-warning>
            <p>{{ __('apply.lang.switch_warning') }}</p>
            <div class="flex flex-wrap gap-2">
                <a :href="langTarget" class="bg-brand text-white rounded-lg px-4 py-2 font-semibold min-h-[44px] inline-flex items-center" data-lang-switch-anyway>{{ __('apply.lang.switch_anyway') }}</a>
                <button type="button" @click="langTarget = null" class="rounded-lg border border-neutral-300 bg-white px-4 py-2 font-semibold min-h-[44px]">{{ __('apply.lang.stay') }}</button>
            </div>
        </div>

        {{-- Progress --}}
        <div class="no-print space-y-2">
            <div class="flex items-center justify-between text-sm">
                <p class="font-semibold text-ink" data-step-of x-text="stepOf"></p>
                <p class="text-xs text-neutral-500"><span class="text-danger">*</span> {{ __('apply.required') }}</p>
            </div>
            <div class="h-2 rounded-full bg-neutral-200 overflow-hidden" role="progressbar" aria-label="{{ __('apply.steps.progress') }}" aria-valuemin="1" aria-valuemax="5" :aria-valuenow="step">
                <div class="h-full bg-brand transition-all" :style="'width: ' + (step * 20) + '%'" data-progress-bar></div>
            </div>
            <ol class="grid grid-cols-5 gap-1 text-[11px] sm:text-xs font-semibold" aria-label="{{ __('apply.steps.progress') }}">
                @foreach ($steps as $i => $name)
                    <li>
                        {{-- Every step can be opened at any time. Its state (not started, done, or how many items are still to complete) is part of the button's name. --}}
                        <button type="button" @click="go({{ $i + 1 }})" class="w-full rounded-lg px-1.5 py-2 text-left border min-h-[44px] leading-tight"
                                :class="step === {{ $i + 1 }} ? 'bg-brand text-white border-brand' : stateClass({{ $i + 1 }})"
                                :aria-current="step === {{ $i + 1 }} ? 'step' : null" data-step-button="{{ $i + 1 }}" :data-step-state="stateOf({{ $i + 1 }})">
                            <span class="block opacity-80">{{ $i + 1 }}</span>{{ __('apply.steps.'.$name) }}
                            @if ($i < 4)
                                <span class="block font-normal mt-0.5" x-text="stateText({{ $i + 1 }})" data-step-state-text></span>
                            @endif
                        </button>
                    </li>
                @endforeach
            </ol>
        </div>

        {{-- Step 1: Part I --}}
        <section x-show="step === 1" data-step="1" class="bg-white rounded-2xl border border-neutral-200 px-5 py-5 sm:px-8 sm:py-6 space-y-4">
            <h2 class="text-lg font-bold text-ink">{{ $bi('apply.part1.title') }}</h2>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div data-field>
                    <label for="student_name" class="{{ $label }}">{{ $bi('apply.f.student_name', true) }}</label>
                    <input id="student_name" name="student_name" value="{{ old('student_name') }}" required maxlength="255" autocomplete="off" class="{{ $input }} mt-1" data-label="{{ __('apply.f.student_name') }}" data-review="text">
                    {!! $serverError('student_name') !!}
                </div>
                <div data-field>
                    <label for="student_name_my" class="{{ $label }}">{{ $bi('apply.f.student_name_my', true) }}</label>
                    <input id="student_name_my" name="student_name_my" value="{{ old('student_name_my') }}" required maxlength="255" autocomplete="off" lang="my" class="{{ $input }} mt-1" data-label="{{ __('apply.f.student_name_my') }}" data-review="text">
                    {!! $serverError('student_name_my') !!}
                </div>
                <div data-field data-review="date" data-label="{{ __('apply.f.date_of_birth') }}">
                    <label for="date_of_birth" class="{{ $label }}">{{ $bi('apply.f.date_of_birth', true) }}</label>
                    <x-date-parts name="date_of_birth" :value="old('date_of_birth')" :from-year="now()->year - 25" :to-year="now()->year" required :label="__('apply.f.date_of_birth')" :before="today()->toDateString()" :before-message="__('apply.errors.dob_past')" />
                    {!! $serverError('date_of_birth') !!}
                </div>
                <div data-field>
                    <label for="gender" class="{{ $label }}">{{ $bi('apply.f.gender', true) }}</label>
                    <select id="gender" name="gender" required class="{{ $input }} mt-1" data-label="{{ __('apply.f.gender') }}" data-review="text">
                        <option value="">{{ __('apply.choose') }}</option>
                        @foreach (ApplicationForm::GENDERS as $g)<option value="{{ $g }}" @selected(old('gender') === $g)>{{ __('apply.choices.gender.'.$g) }}</option>@endforeach
                    </select>
                    {!! $serverError('gender') !!}
                </div>
                <div data-field>
                    <label for="nationality" class="{{ $label }}">{{ $bi('apply.f.nationality', true) }}</label>
                    <input id="nationality" name="nationality" value="{{ old('nationality', 'Myanmar') }}" required maxlength="60" class="{{ $input }} mt-1" data-label="{{ __('apply.f.nationality') }}" data-review="text">
                    {!! $serverError('nationality') !!}
                </div>
                <div data-field>
                    <label for="grade_level_id" class="{{ $label }}">{{ $bi('apply.f.grade', true) }}</label>
                    <select id="grade_level_id" name="grade_level_id" required x-model="grade" class="{{ $input }} mt-1" data-label="{{ __('apply.f.grade') }}" data-review="text">
                        <option value="">{{ __('apply.choose') }}</option>
                        @foreach ($period->gradeLevels as $level)<option value="{{ $level->id }}" data-kg="{{ in_array($level->code, ApplicationForm::KG_CODES, true) ? 1 : 0 }}" @selected((int) old('grade_level_id') === $level->id)>{{ $level->name }}</option>@endforeach
                    </select>
                    {!! $serverError('grade_level_id') !!}
                </div>
            </div>

            <fieldset data-field data-review="radio" data-label="{{ __('apply.f.applicant_type') }}">
                <legend class="{{ $label }}">{{ __('apply.f.applicant_type') }} {!! $star !!}</legend>
                <div class="mt-2 flex flex-col sm:flex-row gap-2">
                    @foreach (array_keys(ApplicationForm::APPLICANT_TYPES) as $value)
                        <label class="flex items-center gap-2 rounded-lg border border-neutral-300 px-3 py-2 min-h-[44px]">
                            <input type="radio" name="applicant_type" value="{{ $value }}" x-model="type" required class="w-5 h-5" data-label="{{ __('apply.f.applicant_type') }}"> <span>{{ __('apply.choices.applicant_type.'.$value) }}</span>
                        </label>
                    @endforeach
                </div>
                {!! $serverError('applicant_type') !!}
            </fieldset>
            <fieldset x-show="type === 'new'" :disabled="type !== 'new'" data-field data-conditional="new">
                <label for="last_school" class="{{ $label }}">{{ $bi('apply.f.last_school', true) }}</label>
                <input id="last_school" name="last_school" value="{{ old('last_school') }}" maxlength="255" required class="{{ $input }} mt-1" data-label="{{ __('apply.f.last_school') }}" data-review="text">
                {!! $serverError('last_school') !!}
            </fieldset>
            <fieldset x-show="type === 'returning'" :disabled="type !== 'returning'" data-field data-conditional="returning">
                <label for="last_attended_yas" class="{{ $label }}">{{ $bi('apply.f.last_attended_yas', true) }}</label>
                <input id="last_attended_yas" name="last_attended_yas" value="{{ old('last_attended_yas') }}" maxlength="40" placeholder="{{ __('apply.f.last_attended_yas_placeholder') }}" required class="{{ $input }} mt-1" data-label="{{ __('apply.f.last_attended_yas') }}" data-review="text">
                {!! $serverError('last_attended_yas') !!}
            </fieldset>

            <div class="rounded-xl bg-neutral-50 border border-neutral-200 p-4 space-y-4" data-private>
                <p class="text-xs text-neutral-600">{{ __('apply.part1.private_note') }}</p>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div data-field>
                        <label for="ethnicity" class="{{ $label }}">{{ $bi('apply.f.ethnicity') }}</label>
                        <input id="ethnicity" name="ethnicity" value="{{ old('ethnicity') }}" maxlength="60" class="{{ $input }} mt-1" data-label="{{ __('apply.f.ethnicity') }}" data-review="text">
                    </div>
                    <div data-field>
                        <label for="blood_type" class="{{ $label }}">{{ $bi('apply.f.blood_type') }}</label>
                        <select id="blood_type" name="blood_type" class="{{ $input }} mt-1" data-label="{{ __('apply.f.blood_type') }}" data-review="text">
                            <option value="">{{ __('apply.choices.blood_type_none') }}</option>
                            @foreach (ApplicationForm::BLOOD_TYPES as $b)<option value="{{ $b }}" @selected(old('blood_type') === $b)>{{ __('apply.choices.blood_type.'.$b) }}</option>@endforeach
                        </select>
                    </div>
                    <div data-field>
                        <label for="religion" class="{{ $label }}">{{ $bi('apply.f.religion') }}</label>
                        <select id="religion" name="religion_choice" x-model="religion" class="{{ $input }} mt-1" data-label="{{ __('apply.f.religion') }}" data-review="text">
                            <option value="">{{ __('apply.choices.religion_none') }}</option>
                            @foreach (ApplicationForm::RELIGIONS as $r)<option value="{{ $r }}">{{ __('apply.choices.religion.'.$r) }}</option>@endforeach
                        </select>
                    </div>
                    <fieldset x-show="religion === 'Other'" :disabled="religion !== 'Other'" data-field>
                        <label for="religion_other" class="{{ $label }}">{{ __('apply.f.religion_other') }}</label>
                        <input id="religion_other" name="religion_other" value="{{ old('religion_other') }}" maxlength="60" class="{{ $input }} mt-1" data-label="{{ __('apply.f.religion_other') }}" data-review="text">
                    </fieldset>
                    <fieldset x-show="religion === 'Christian'" :disabled="religion !== 'Christian'" data-field data-conditional="christian">
                        <label for="denomination" class="{{ $label }}">{{ $bi('apply.f.denomination') }}</label>
                        <select id="denomination" name="denomination_choice" x-model="denomination" class="{{ $input }} mt-1" data-label="{{ __('apply.f.denomination') }}" data-review="text">
                            <option value="">{{ __('apply.choices.religion_none') }}</option>
                            @foreach (ApplicationForm::DENOMINATIONS as $d)<option value="{{ $d }}">{{ __('apply.choices.denomination.'.$d) }}</option>@endforeach
                        </select>
                    </fieldset>
                    <fieldset x-show="religion === 'Christian' && denomination === 'Other'" :disabled="religion !== 'Christian' || denomination !== 'Other'" data-field>
                        <label for="denomination_other" class="{{ $label }}">{{ __('apply.f.denomination_other') }}</label>
                        <input id="denomination_other" name="denomination_other" value="{{ old('denomination_other') }}" maxlength="60" class="{{ $input }} mt-1" data-label="{{ __('apply.f.denomination_other') }}" data-review="text">
                    </fieldset>
                    <fieldset x-show="religion === 'Christian' && denomination === @js(ApplicationForm::SDA)" :disabled="religion !== 'Christian' || denomination !== @js(ApplicationForm::SDA)" data-field data-review="date" data-label="{{ __('apply.f.baptism_date') }}" data-conditional="sda">
                        <label for="baptism_date" class="{{ $label }}">{{ $bi('apply.f.baptism_date') }}</label>
                        <x-date-parts name="baptism_date" :value="old('baptism_date')" :from-year="now()->year - 25" :to-year="now()->year" :label="__('apply.f.baptism_date')" />
                        {!! $serverError('baptism_date') !!}
                    </fieldset>
                </div>
            </div>
        </section>

        {{-- Step 2: parents (Part III, 3.11 to 3.20) --}}
        <section x-show="step === 2" x-cloak data-step="2" class="bg-white rounded-2xl border border-neutral-200 px-5 py-5 sm:px-8 sm:py-6 space-y-5">
            <h2 class="text-lg font-bold text-ink">{{ __('apply.parents.title') }}</h2>
            <p class="text-sm text-neutral-700">{{ __('apply.parents.intro') }}</p>
            @if ($err('father.phone') && ! old('father.phone'))<p class="text-sm text-danger" data-server-error>{{ $err('father.phone') }}</p>@endif

            @foreach (['father', 'mother', 'other'] as $role)
                <fieldset class="rounded-xl border border-neutral-200 p-4 space-y-3" data-contact="{{ $role }}">
                    <legend class="px-1 text-base font-bold text-ink">{{ __('apply.parents.'.$role) }}</legend>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div data-field>
                            <label for="{{ $role }}-name" class="{{ $label }}">{!! $role === 'other' ? e(__('apply.f.name')) : $bi("apply.f.{$role}_name") !!}</label>
                            <input id="{{ $role }}-name" name="{{ $role }}[name]" value="{{ old($role.'.name') }}" maxlength="255" class="{{ $input }} mt-1" data-contact-name data-label="{{ __('apply.choices.contact.'.$role) }}: {{ __('apply.f.name') }}" data-review="text">
                            {!! $serverError($role.'.name') !!}
                        </div>
                        @if ($role === 'other')
                            <div data-field>
                                <label for="other-relationship" class="{{ $label }}">{{ __('apply.f.relationship') }}</label>
                                <input id="other-relationship" name="other[relationship]" value="{{ old('other.relationship') }}" maxlength="50" placeholder="{{ __('apply.parents.relationship_placeholder') }}" class="{{ $input }} mt-1" data-label="{{ __('apply.f.relationship') }}" data-review="text">
                                {!! $serverError('other.relationship') !!}
                            </div>
                        @endif
                        <div data-field>
                            <label for="{{ $role }}-occupation" class="{{ $label }}">{!! $role === 'other' ? e(__('apply.f.occupation')) : $bi("apply.f.{$role}_occupation") !!}</label>
                            <input id="{{ $role }}-occupation" name="{{ $role }}[occupation]" value="{{ old($role.'.occupation') }}" maxlength="100" class="{{ $input }} mt-1" data-label="{{ __('apply.choices.contact.'.$role) }}: {{ __('apply.f.occupation') }}" data-review="text">
                        </div>
                        <div data-field>
                            <label for="{{ $role }}-phone" class="{{ $label }}">{!! $role === 'other' ? e(__('apply.f.phone')) : $bi("apply.f.{$role}_phone") !!}</label>
                            <input id="{{ $role }}-phone" name="{{ $role }}[phone]" type="tel" inputmode="tel" value="{{ old($role.'.phone') }}" maxlength="30" placeholder="09 …" aria-describedby="{{ $role }}-phone-hint" class="{{ $input }} mt-1" data-contact-phone data-phone data-label="{{ __('apply.choices.contact.'.$role) }}: {{ __('apply.f.phone') }}" data-review="text">
                            <p id="{{ $role }}-phone-hint" class="text-xs text-neutral-500 mt-1">{{ __('apply.parents.phone_hint') }}</p>
                            {!! $serverError($role.'.phone') !!}
                        </div>
                        <div data-field>
                            <label for="{{ $role }}-viber" class="{{ $label }}">{{ __('apply.f.viber') }}</label>
                            <input id="{{ $role }}-viber" name="{{ $role }}[viber]" type="tel" inputmode="tel" value="{{ old($role.'.viber') }}" maxlength="30" placeholder="09 …" class="{{ $input }} mt-1" data-phone data-label="{{ __('apply.choices.contact.'.$role) }}: {{ __('apply.f.viber') }}" data-review="text">
                            {!! $serverError($role.'.viber') !!}
                        </div>
                        <div data-field>
                            <label for="{{ $role }}-email" class="{{ $label }}">{!! $role === 'other' ? e(__('apply.f.email')) : $bi("apply.f.{$role}_email") !!} <span class="text-xs font-normal text-neutral-500">({{ __('apply.optional') }})</span></label>
                            <input id="{{ $role }}-email" name="{{ $role }}[email]" type="email" value="{{ old($role.'.email') }}" maxlength="255" class="{{ $input }} mt-1" data-label="{{ __('apply.choices.contact.'.$role) }}: {{ __('apply.f.email') }}" data-review="text">
                            {!! $serverError($role.'.email') !!}
                        </div>
                        <div class="sm:col-span-2" data-field>
                            <label for="{{ $role }}-address" class="{{ $label }}">{!! $role === 'other' ? e(__('apply.f.address')) : $bi("apply.f.{$role}_address") !!}</label>
                            @if ($role === 'mother')
                                <label class="flex items-center gap-2 text-sm mt-1 min-h-[44px]"><input type="checkbox" name="mother[same_address_as_father]" value="1" x-model="sameAddress" class="w-5 h-5" data-same-address data-same-address-default="{{ $sameAddressDefault ? 1 : 0 }}"> {{ __('apply.parents.same_address') }}</label>
                            @endif
                            <textarea id="{{ $role }}-address" name="{{ $role }}[address]" rows="2" maxlength="500" class="{{ $input }} mt-1" data-label="{{ __('apply.choices.contact.'.$role) }}: {{ __('apply.f.address') }}" data-review="text" @if ($role === 'mother') x-show="! sameAddress" :disabled="sameAddress" @endif>{{ old($role.'.address') }}</textarea>
                        </div>
                    </div>
                </fieldset>
            @endforeach

            <fieldset data-field data-review="radio" data-label="{{ __('apply.parents.main_contact') }}">
                <legend class="{{ $label }}">{{ __('apply.parents.main_contact') }} {!! $star !!}</legend>
                <div class="mt-2 flex flex-col sm:flex-row gap-2">
                    @foreach (array_keys(ApplicationForm::CONTACT_ROLES) as $value)
                        <label class="flex items-center gap-2 rounded-lg border border-neutral-300 px-3 py-2 min-h-[44px]">
                            <input type="radio" name="main_contact" value="{{ $value }}" required class="w-5 h-5" @checked(old('main_contact', 'father') === $value) data-label="{{ __('apply.parents.main_contact') }}"> <span>{{ __('apply.choices.contact.'.$value) }}</span>
                        </label>
                    @endforeach
                </div>
                {!! $serverError('main_contact') !!}
            </fieldset>
        </section>

        {{-- Step 3: Part II --}}
        <section x-show="step === 3" x-cloak data-step="3" class="bg-white rounded-2xl border border-neutral-200 px-5 py-5 sm:px-8 sm:py-6 space-y-4">
            <h2 class="text-lg font-bold text-ink">{{ $bi('apply.part2.title') }}</h2>
            <p class="text-sm text-neutral-700">{{ __('apply.part2.intro') }}</p>
            @if ($err('checklist') || $err('documents'))
                <div class="text-sm text-danger" data-server-error>@foreach (array_merge($errors->get('checklist'), $errors->get('documents')) as $m)<p>{{ $m }}</p>@endforeach</div>
            @endif
            <ul class="divide-y divide-neutral-200">
                @foreach (ApplicationForm::CHECKLIST as $code => $item)
                    @php
                        $show = match (true) {
                            $code === '2.3' => 'isKg',
                            in_array($code, ApplicationForm::NEW_ONLY, true) => "type !== 'returning'",
                            default => null,
                        };
                        $required = in_array($code, ApplicationForm::REQUIRED_TICKS, true);
                    @endphp
                    <li class="py-3" data-item="{{ $code }}" data-review="check" data-label="{{ $code }} {{ ApplicationForm::itemText($code) }}"
                        @if ($show) x-show="{{ $show }}" @endif>
                        <fieldset @if ($show) :disabled="!({{ $show }})" @endif data-field>
                            <label class="flex items-start gap-3 min-h-[44px]">
                                <input type="checkbox" name="checklist[]" value="{{ $code }}" class="mt-1 w-5 h-5 shrink-0" @checked(in_array($code, $checked, true)) @required($required) data-label="{{ $code }} {{ ApplicationForm::itemText($code) }}">
                                <span class="text-sm"><span class="font-semibold">{{ $code }}</span> {{ ApplicationForm::itemText($code) }} @if ($required){!! $star !!}@endif
                                    <span class="block text-xs text-neutral-500">{{ ApplicationForm::itemText($code, 'applies') }} · {{ $required ? __('apply.required') : __('apply.part2.will_bring') }}</span></span>
                            </label>
                            @if ($item['upload'])
                                <div class="mt-2 ml-8">
                                    <label class="text-xs font-semibold text-neutral-600" for="doc-{{ $item['upload'] }}">{{ __('apply.part2.attach') }}</label>
                                    <input id="doc-{{ $item['upload'] }}" type="file" name="documents[{{ $item['upload'] }}][]" multiple accept=".jpg,.jpeg,.png,.pdf,image/jpeg,image/png,application/pdf"
                                           @change="files($event)" class="block w-full text-sm mt-1 file:mr-3 file:rounded-lg file:border-0 file:bg-brand-soft file:px-3 file:py-2 file:font-semibold file:min-h-[40px]" data-label="{{ $code }} {{ __('apply.part2.attach') }}">
                                    <p class="text-xs mt-1" data-file-note></p>
                                </div>
                            @endif
                        </fieldset>
                    </li>
                @endforeach
            </ul>
            <p class="text-sm" :class="fileCount > {{ ApplicationForm::MAX_FILES }} ? 'text-danger font-semibold' : 'text-neutral-500'" x-text="msg('files_count', { n: fileCount, max: {{ ApplicationForm::MAX_FILES }} })" data-file-count></p>
        </section>

        {{-- Step 4: Parts III and IV. In Myanmar the Myanmar wording comes first. --}}
        <section x-show="step === 4" x-cloak data-step="4" class="bg-white rounded-2xl border border-neutral-200 px-5 py-5 sm:px-8 sm:py-6 space-y-4">
            <h2 class="text-lg font-bold text-ink">{{ $bi('apply.part3.title') }}</h2>
            @if ($err('agree_student'))<p class="text-sm text-danger" data-server-error>{{ $err('agree_student') }}</p>@endif
            @if ($err('wording_hash'))<p class="text-sm text-danger" data-server-error>{{ $err('wording_hash') }}</p>@endif
            <ul class="space-y-2" data-review="statements" data-label="{{ __('apply.part3.title') }}">
                @foreach ($period->agreement_texts['student'] as $statement)
                    @php [$first, $then] = $locale === 'my' && filled($statement['my']) ? [$statement['my'], $statement['en']] : [$statement['en'], $statement['my']]; @endphp
                    <li data-field>
                        <label class="flex items-start gap-3 rounded-lg border border-neutral-200 px-3 py-2.5 min-h-[44px]">
                            <input type="checkbox" name="agree_student[]" value="{{ $statement['code'] }}" required class="mt-1 w-5 h-5 shrink-0" @checked(in_array($statement['code'], $agreed, true)) data-label="{{ __('apply.part3.title') }} {{ $statement['code'] }}">
                            <span class="text-sm"><span class="font-semibold">{{ $statement['code'] }}</span> <span data-agreement-first>{{ ApplicationForm::emphasis($first) }}</span>
                                @if ($then)<span class="block text-neutral-600 mt-0.5">{{ ApplicationForm::emphasis($then) }}</span>@endif</span>
                        </label>
                    </li>
                @endforeach
            </ul>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div data-field>
                    <label for="student_signature_name" class="{{ $label }}">{{ __('apply.f.student_signature') }} {!! $star !!}</label>
                    <input id="student_signature_name" name="student_signature_name" value="{{ old('student_signature_name') }}" required maxlength="255" autocomplete="off" class="{{ $input }} mt-1" data-label="{{ __('apply.f.student_signature') }}" data-review="text">
                    {!! $serverError('student_signature_name') !!}
                </div>
                <div data-field>
                    <label for="nrc_number" class="{{ $label }}">{{ __('apply.f.nrc_number') }} <span class="text-xs font-normal text-neutral-500">({{ __('apply.optional') }})</span></label>
                    <input id="nrc_number" name="nrc_number" maxlength="40" autocomplete="off" class="{{ $input }} mt-1" data-label="{{ __('apply.f.nrc_number') }}" data-review="text">
                    <p class="text-xs text-neutral-500 mt-1">{{ __('apply.f.nrc_note') }}</p>
                </div>
            </div>

            <h2 class="text-lg font-bold text-ink pt-2">{{ $bi('apply.part4.title') }}</h2>
            @php
                $parent = $period->agreement_texts['parent'];
                [$first, $then] = $locale === 'my' && filled($parent['my']) ? [$parent['my'], $parent['en']] : [$parent['en'], $parent['my']];
            @endphp
            <div data-field data-review="tick" data-label="{{ __('apply.review.parent_agreement') }}">
                <label class="flex items-start gap-3 rounded-lg border border-neutral-200 px-3 py-2.5">
                    <input type="checkbox" name="agree_parent" value="1" required class="mt-1 w-5 h-5 shrink-0" @checked(old('agree_parent')) data-label="{{ __('apply.part4.title') }}">
                    <span class="text-sm"><span data-agreement-first>{{ ApplicationForm::emphasis($first) }}</span>
                        @if ($then)<span class="block text-neutral-600 mt-1">{{ ApplicationForm::emphasis($then) }}</span>@endif</span>
                </label>
                {!! $serverError('agree_parent') !!}
            </div>
            <div class="sm:w-1/2" data-field>
                <label for="parent_signature_name" class="{{ $label }}">{{ __('apply.f.parent_signature') }} {!! $star !!}</label>
                <input id="parent_signature_name" name="parent_signature_name" value="{{ old('parent_signature_name') }}" required maxlength="255" autocomplete="off" class="{{ $input }} mt-1" data-label="{{ __('apply.f.parent_signature') }}" data-review="text">
                {!! $serverError('parent_signature_name') !!}
            </div>
            <p class="text-xs text-neutral-500">{{ __('apply.f.signed_time_note') }}</p>
        </section>

        {{-- Step 5: review everything, then send. --}}
        <section x-show="step === 5" x-cloak data-step="5" class="bg-white rounded-2xl border border-neutral-200 px-5 py-5 sm:px-8 sm:py-6 space-y-4" data-review-step>
            <h2 class="text-lg font-bold text-ink">{{ __('apply.review.title') }}</h2>
            <p class="text-sm text-neutral-700">{{ __('apply.review.intro') }}</p>
            <template x-for="part in review" :key="part.step">
                <div class="rounded-xl border border-neutral-200 p-4" :data-review-part="part.step">
                    <div class="flex items-center justify-between gap-2">
                        <h3 class="font-bold text-ink" x-text="part.title"></h3>
                        <button type="button" @click="go(part.step)" class="rounded-lg border border-neutral-300 bg-white px-4 py-2 text-sm font-semibold min-h-[44px]" :data-review-edit="part.step">{{ __('apply.buttons.edit') }}</button>
                    </div>
                    <dl class="mt-2 grid grid-cols-1 sm:grid-cols-[14rem_1fr] gap-x-4 gap-y-1 text-sm">
                        <template x-for="row in part.rows">
                            <div class="contents">
                                <dt class="text-neutral-500" x-text="row.label"></dt>
                                <dd class="break-words" :class="row.empty ? 'text-neutral-400' : 'text-neutral-900'" x-text="row.value"></dd>
                            </div>
                        </template>
                    </dl>
                </div>
            </template>
        </section>


        <div class="flex flex-wrap items-center gap-3 no-print">
            <button type="button" x-show="step > 1" x-cloak @click="go(step - 1)" class="rounded-lg border border-neutral-300 bg-white px-5 py-3 text-sm font-semibold min-h-[44px]" data-back>{{ __('apply.buttons.back') }}</button>
            <button type="button" x-show="step < 4" @click="next()" class="bg-brand text-white font-semibold rounded-lg px-6 py-3 text-sm min-h-[44px]" data-next>{{ __('apply.buttons.next') }}</button>
            <button type="button" x-show="step === 4" x-cloak @click="next()" class="bg-brand text-white font-semibold rounded-lg px-6 py-3 text-sm min-h-[44px]" data-next data-to-review>{{ __('apply.buttons.review') }}</button>
            <button type="submit" x-show="step === 5" x-cloak :disabled="sending || ! canSubmit" aria-describedby="submit-why" class="bg-brand text-white font-semibold rounded-lg px-6 py-3 text-sm min-h-[44px] disabled:opacity-60 disabled:cursor-not-allowed" data-submit>
                <span x-text="sending ? msg('sending') : msg('send')">{{ __('apply.buttons.send') }}</span>
            </button>
        </div>

        {{-- What is still missing, by step. The region is always in the page (so a screen reader announces
             what appears in it); it fills only on the last step. Each item opens its step and focuses the field. --}}
        <div aria-live="polite" class="no-print" data-missing-live>
            <template x-if="step === 5">
                <div class="rounded-xl border px-4 py-3 space-y-3" :class="canSubmit ? 'border-brand-soft bg-brand-soft text-brand' : 'border-warning-line bg-warning-soft text-ink'" data-missing-list tabindex="-1">
                    <p id="submit-why" class="text-sm font-semibold" x-text="submitWhy" data-submit-why></p>
                    <template x-if="missingGroups.length">
                        <div class="space-y-3">
                            <h3 class="text-sm font-bold" x-show="! canSubmit" x-text="msg('missing_title')"></h3>
                            <template x-for="group in missingGroups" :key="group.step">
                                <div :data-missing-step="group.step">
                                    <p class="text-sm font-semibold" x-text="group.title"></p>
                                    <ul class="mt-1 space-y-1 text-sm list-disc list-inside">
                                        <template x-for="item in group.items">
                                            <li><a href="#" class="underline font-semibold text-brand min-h-[44px] inline-flex items-center" @click.prevent="focusItem(item)" x-text="item.text" data-missing-item></a></li>
                                        </template>
                                        <template x-for="note in group.notes">
                                            <li class="text-neutral-700" x-text="note" data-missing-note></li>
                                        </template>
                                    </ul>
                                </div>
                            </template>
                        </div>
                    </template>
                </div>
            </template>
        </div>
    </form>

    <script>
        // QA finding 12: keep the session alive while the form is open (every 10 minutes, and when
        // the page comes back into view, since phones pause timers), and refresh the form's token.
        (() => {
            const form = document.querySelector('[data-apply-form]');
            const ping = () => fetch(@js(route('apply.keep-alive')), { credentials: 'same-origin', headers: { Accept: 'application/json' }, cache: 'no-store' })
                .then((r) => (r.ok ? r.json() : null))
                .then((data) => {
                    if (data && data.token && form) {
                        form.querySelectorAll('input[name="_token"]').forEach((input) => { input.value = data.token; });
                    }
                })
                .catch(() => {});
            setInterval(ping, 10 * 60 * 1000);
            document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'visible') ping(); });
        })();
        window.applyMessages = @js(array_merge(__('apply.js'), [
            'files_count' => __('apply.part2.files_count'),
            'sending' => __('apply.buttons.sending'),
            'send' => __('apply.buttons.send'),
            'step_of' => __('apply.steps.step_of'),
            'restored' => __('apply.draft.restored'),
            'not_given' => __('apply.review.not_given'),
            'ticked' => __('apply.review.ticked'),
            'not_ticked' => __('apply.review.not_ticked'),
            'no_files' => __('apply.review.no_files'),
            'statements' => __('apply.review.statements'),
            'same_address' => __('apply.parents.same_address'),
            'titles' => [1 => __('apply.part1.title'), 2 => __('apply.parents.title'), 3 => __('apply.part2.title'), 4 => __('apply.part3.title').' / '.__('apply.part4.title')],
        ]));
    </script>
    @endif
</x-layouts.public>
