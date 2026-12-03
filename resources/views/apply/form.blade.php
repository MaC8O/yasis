{{--
    The public application form (R1), in the order of the school's paper form. One page in four
    steps in the browser, sent once. The browser checks each step before moving on and before
    sending, so the server rarely refuses a submit (files can't be refilled after a refusal).
--}}
@php
    use App\Support\Admissions\ApplicationForm;

    $input = 'w-full rounded-lg border border-neutral-300 bg-white px-3 py-2 text-base min-h-[44px] focus:border-brand focus:ring-brand';
    $label = 'block text-sm font-semibold text-neutral-800';
    $my = 'block text-xs font-normal text-neutral-500';
    $err = fn (string $key) => $errors->first($key);

    $stepOf = function (string $key): int {
        return match (true) {
            str_starts_with($key, 'checklist'), str_starts_with($key, 'documents') => 2,
            str_starts_with($key, 'father'), str_starts_with($key, 'mother'), str_starts_with($key, 'other'), $key === 'main_contact' => 3,
            str_starts_with($key, 'agree'), str_contains($key, 'signature'), $key === 'nrc_number', $key === 'wording_hash' => 4,
            default => 1,
        };
    };
    $firstStep = $errors->any() ? collect($errors->keys())->map($stepOf)->min() : 1;
    $checked = old('checklist', []);
    $agreed = old('agree_student', []);
@endphp
<x-layouts.public title="Application Form — Yangon Adventist Seminary">
    <section class="bg-white rounded-2xl border border-neutral-200 px-5 py-5 sm:px-8 sm:py-6">
        <h1 class="text-2xl font-bold text-ink">Application Form <span class="block text-base font-semibold text-neutral-500">ကျောင်းလျှောက်လွှာပုံစံ</span></h1>
        @if ($period)
            <p class="mt-2 text-sm text-neutral-700"><span class="font-semibold">Academic year {{ $period->academicYear->year_label }}</span> · {{ now()->format('j F Y') }} · Open until {{ $period->effectiveClose()->format('j F Y, g:i A') }}</p>
            <p class="mt-3 text-sm text-neutral-700">Please read the form carefully and ensure to fill all the blanks and get ready for the required documents for admission.</p>
            @if ($period->note)
                <div class="mt-3 rounded-xl bg-info-soft border border-info-line text-sm px-4 py-3 whitespace-pre-line" data-period-note>{{ $period->note }}</div>
            @endif
        @else
            <p class="mt-4 text-base font-semibold text-neutral-800" data-closed>{{ $message }}</p>
            <p class="mt-2 text-sm text-neutral-600">Already applied? <a href="{{ route('apply.status') }}" class="text-brand font-semibold underline">Check your application</a>.</p>
        @endif
    </section>

    @if ($period)
    <form method="POST" action="{{ route('apply.store') }}" enctype="multipart/form-data" novalidate
          x-data="applyForm({{ $firstStep }})" @submit="submit($event)" class="space-y-4" data-apply-form>
        @csrf
        <input type="hidden" name="wording_hash" value="{{ $wordingHash }}">
        {{-- Honeypot: people never see or fill this. --}}
        <div class="hidden" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>

        {{-- Step indicator --}}
        <ol class="grid grid-cols-4 gap-1 text-xs font-semibold no-print" aria-label="Steps">
            @foreach (['Student', 'Documents', 'Parents', 'Agreement'] as $i => $name)
                <li>
                    <button type="button" @click="go({{ $i + 1 }})" class="w-full rounded-lg px-2 py-2 text-left border min-h-[44px]"
                            :class="step === {{ $i + 1 }} ? 'bg-brand text-white border-brand' : 'bg-white text-neutral-600 border-neutral-200'">
                        <span class="block opacity-80">Step {{ $i + 1 }}</span>{{ $name }}
                    </button>
                </li>
            @endforeach
        </ol>

        {{-- Step 1: Part I --}}
        <section x-show="step === 1" data-step="1" class="bg-white rounded-2xl border border-neutral-200 px-5 py-5 sm:px-8 sm:py-6 space-y-4">
            <h2 class="text-lg font-bold text-ink">Part I. Student information <span class="{{ $my }} text-sm">ကျောင်းသူ၊ ကျောင်းသား၏ သတင်းအချက်အလက်များ</span></h2>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label for="student_name" class="{{ $label }}">1.1 Name of Student (English)</label>
                    <input id="student_name" name="student_name" value="{{ old('student_name') }}" required maxlength="255" autocomplete="off" class="{{ $input }} mt-1">
                    @if ($err('student_name'))<p class="text-xs text-danger mt-1">{{ $err('student_name') }}</p>@endif
                </div>
                <div>
                    <label for="student_name_my" class="{{ $label }}">1.2 Name of Student (Myanmar) <span class="{{ $my }}">ကျောင်းသူ၊ ကျောင်းသားအမည် (မြန်မာဘာသာဖြင့်)</span></label>
                    <input id="student_name_my" name="student_name_my" value="{{ old('student_name_my') }}" required maxlength="255" autocomplete="off" class="{{ $input }} mt-1">
                    @if ($err('student_name_my'))<p class="text-xs text-danger mt-1">{{ $err('student_name_my') }}</p>@endif
                </div>
                <div>
                    <label for="date_of_birth" class="{{ $label }}">1.3 Date of Birth <span class="{{ $my }}">မွေးသက္ကရာဇ်</span></label>
                    <input id="date_of_birth" name="date_of_birth" type="date" value="{{ old('date_of_birth') }}" required max="{{ now()->subDay()->toDateString() }}" class="{{ $input }} mt-1">
                    @if ($err('date_of_birth'))<p class="text-xs text-danger mt-1">{{ $err('date_of_birth') }}</p>@endif
                </div>
                <div>
                    <label for="gender" class="{{ $label }}">1.5 Gender <span class="{{ $my }}">လိင်</span></label>
                    <select id="gender" name="gender" required class="{{ $input }} mt-1">
                        <option value="">Choose</option>
                        @foreach (ApplicationForm::GENDERS as $g)<option @selected(old('gender') === $g)>{{ $g }}</option>@endforeach
                    </select>
                </div>
                <div>
                    <label for="nationality" class="{{ $label }}">1.4 Nationality <span class="{{ $my }}">နိုင်ငံသား</span></label>
                    <input id="nationality" name="nationality" value="{{ old('nationality', 'Myanmar') }}" required maxlength="60" class="{{ $input }} mt-1">
                </div>
                <div>
                    <label for="ethnicity" class="{{ $label }}">1.4 Ethnicity (optional) <span class="{{ $my }}">လူမျိုး</span></label>
                    <input id="ethnicity" name="ethnicity" value="{{ old('ethnicity') }}" maxlength="60" class="{{ $input }} mt-1">
                </div>
                <div class="sm:col-span-2">
                    <label for="grade_level_id" class="{{ $label }}">1.8 Grade to attend <span class="{{ $my }}">တက်ရောက်လိုသည့် အတန်း</span></label>
                    <select id="grade_level_id" name="grade_level_id" required class="{{ $input }} mt-1">
                        <option value="">Choose a grade</option>
                        @foreach ($period->gradeLevels as $level)<option value="{{ $level->id }}" @selected((int) old('grade_level_id') === $level->id)>{{ $level->name }}</option>@endforeach
                    </select>
                    @if ($err('grade_level_id'))<p class="text-xs text-danger mt-1">{{ $err('grade_level_id') }}</p>@endif
                </div>
            </div>

            <fieldset>
                <legend class="{{ $label }}">1.6 Has the child studied at YAS before?</legend>
                <div class="mt-2 flex flex-col sm:flex-row gap-2">
                    @foreach (ApplicationForm::APPLICANT_TYPES as $value => $text)
                        <label class="flex items-center gap-2 rounded-lg border border-neutral-300 px-3 py-2 min-h-[44px]">
                            <input type="radio" name="applicant_type" value="{{ $value }}" x-model="type" required> {{ $text }}
                        </label>
                    @endforeach
                </div>
            </fieldset>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label for="last_school" class="{{ $label }}">1.6 Last school attended <span class="{{ $my }}">နောက်ဆုံးတက်ရောက်ခဲ့သည့် ကျောင်း</span></label>
                    <input id="last_school" name="last_school" value="{{ old('last_school') }}" maxlength="255" :required="type === 'new'" class="{{ $input }} mt-1">
                    <p class="text-xs text-neutral-500 mt-1" x-show="type === 'new'">Required for a new student.</p>
                    @if ($err('last_school'))<p class="text-xs text-danger mt-1">{{ $err('last_school') }}</p>@endif
                </div>
                <div x-show="type === 'returning'">
                    <label for="last_attended_yas" class="{{ $label }}">Last attended YAS (when)</label>
                    <input id="last_attended_yas" name="last_attended_yas" value="{{ old('last_attended_yas') }}" maxlength="40" placeholder="For example: March 2024, or Grade 5 in 2023-2024" :required="type === 'returning'" class="{{ $input }} mt-1">
                    @if ($err('last_attended_yas'))<p class="text-xs text-danger mt-1">{{ $err('last_attended_yas') }}</p>@endif
                </div>
            </div>

            <div class="rounded-xl bg-neutral-50 border border-neutral-200 p-4 space-y-4">
                <p class="text-xs text-neutral-600">The next items are optional. Only the Registrar and the Principal see them.</p>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="blood_type" class="{{ $label }}">1.7 Blood Type <span class="{{ $my }}">သွေးအမျိုးအစား</span></label>
                        <select id="blood_type" name="blood_type" class="{{ $input }} mt-1">
                            <option value="">Not given</option>
                            @foreach (ApplicationForm::BLOOD_TYPES as $b)<option @selected(old('blood_type') === $b)>{{ $b }}</option>@endforeach
                        </select>
                    </div>
                    <div>
                        <label for="religion" class="{{ $label }}">1.9 Religion/Church <span class="{{ $my }}">ကိုးကွယ်ယုံကြည့်သည့်ဘာသာ</span></label>
                        <input id="religion" name="religion" value="{{ old('religion') }}" maxlength="60" class="{{ $input }} mt-1">
                    </div>
                    <div>
                        <label for="denomination" class="{{ $label }}">Denomination (if Christian)</label>
                        <input id="denomination" name="denomination" value="{{ old('denomination') }}" maxlength="60" class="{{ $input }} mt-1">
                    </div>
                    <div>
                        <label for="baptism_date" class="{{ $label }}">1.10 Date of Baptism (if SDA)</label>
                        <input id="baptism_date" name="baptism_date" type="date" value="{{ old('baptism_date') }}" max="{{ now()->toDateString() }}" class="{{ $input }} mt-1">
                    </div>
                </div>
            </div>
        </section>

        {{-- Step 2: Part II --}}
        <section x-show="step === 2" data-step="2" class="bg-white rounded-2xl border border-neutral-200 px-5 py-5 sm:px-8 sm:py-6 space-y-4">
            <h2 class="text-lg font-bold text-ink">Part II. Checklist for admission <span class="{{ $my }} text-sm">ကျောင်းဝင်ခွင့်ရရေး စိစစ်ရန်</span></h2>
            <p class="text-sm text-neutral-700">Tick what you will bring on registration day. The originals still come to the school then. You may also attach a copy now (optional): JPG, PNG or PDF, at most 5 MB each and 10 files in all. Large phone photos are made smaller before sending; a PDF over 5 MB must be scanned again at a lower resolution.</p>
            @if ($err('checklist') || $err('documents'))
                <div class="text-sm text-danger">@foreach (array_merge($errors->get('checklist'), $errors->get('documents')) as $m)<p>{{ $m }}</p>@endforeach</div>
            @endif
            <ul class="divide-y divide-neutral-200">
                @foreach (ApplicationForm::CHECKLIST as $code => $item)
                    <li class="py-3" data-item="{{ $code }}">
                        <label class="flex items-start gap-3">
                            <input type="checkbox" name="checklist[]" value="{{ $code }}" class="mt-1 w-5 h-5 shrink-0" @checked(in_array($code, $checked, true)) @required(in_array($code, ApplicationForm::REQUIRED_TICKS, true))>
                            <span class="text-sm"><span class="font-semibold">{{ $code }}</span> {{ $item['label'] }}
                                <span class="block text-xs text-neutral-500">{{ $item['applies'] }}{{ in_array($code, ApplicationForm::REQUIRED_TICKS, true) ? ' · Required' : ' · I will bring this on registration day' }}</span></span>
                        </label>
                        @if ($item['upload'])
                            <div class="mt-2 ml-8">
                                <label class="text-xs font-semibold text-neutral-600" for="doc-{{ $item['upload'] }}">Attach a copy (optional)</label>
                                <input id="doc-{{ $item['upload'] }}" type="file" name="documents[{{ $item['upload'] }}][]" multiple accept=".jpg,.jpeg,.png,.pdf,image/jpeg,image/png,application/pdf"
                                       @change="files($event)" class="block w-full text-sm mt-1 file:mr-3 file:rounded-lg file:border-0 file:bg-brand-soft file:px-3 file:py-2 file:font-semibold">
                                <p class="text-xs mt-1" data-file-note></p>
                            </div>
                        @endif
                    </li>
                @endforeach
            </ul>
            <p class="text-sm" :class="fileCount > {{ ApplicationForm::MAX_FILES }} ? 'text-danger font-semibold' : 'text-neutral-500'" x-text="fileCount + ' of {{ ApplicationForm::MAX_FILES }} files attached'"></p>
        </section>

        {{-- Step 3: parents (Part III, 3.11 to 3.20) --}}
        <section x-show="step === 3" data-step="3" class="bg-white rounded-2xl border border-neutral-200 px-5 py-5 sm:px-8 sm:py-6 space-y-5">
            <h2 class="text-lg font-bold text-ink">Parents and guardian</h2>
            <p class="text-sm text-neutral-700">Give at least one parent's name and phone number. Phone numbers are expected to be active and working for emergency communication. E-mail is optional.</p>
            @if ($err('father.phone') && ! old('father.phone'))<p class="text-sm text-danger">{{ $err('father.phone') }}</p>@endif

            @foreach (['father' => ['Father', 'ဖခင်အမည်', '3.11', '3.12', '3.15', '3.16', '3.17'], 'mother' => ['Mother', 'မိခင်အမည်', '3.13', '3.14', '3.18', '3.19', '3.20'], 'other' => ['Other guardian (if the child\'s guardian is not a parent)', null, null, null, null, null, null]] as $role => [$title, $myName, $nName, $nJob, $nAddress, $nPhone, $nEmail])
                <fieldset class="rounded-xl border border-neutral-200 p-4 space-y-3" data-contact="{{ $role }}">
                    <legend class="px-1 text-base font-bold text-ink">{{ $title }}</legend>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="{{ $role }}-name" class="{{ $label }}">{{ $nName }} Name @if ($myName)<span class="{{ $my }}">{{ $myName }}</span>@endif</label>
                            <input id="{{ $role }}-name" name="{{ $role }}[name]" value="{{ old($role.'.name') }}" maxlength="255" class="{{ $input }} mt-1" data-contact-name>
                            @if ($err($role.'.name'))<p class="text-xs text-danger mt-1">{{ $err($role.'.name') }}</p>@endif
                        </div>
                        @if ($role === 'other')
                            <div>
                                <label for="other-relationship" class="{{ $label }}">Relationship to the child</label>
                                <input id="other-relationship" name="other[relationship]" value="{{ old('other.relationship') }}" maxlength="50" placeholder="For example: grandmother, uncle" class="{{ $input }} mt-1">
                                @if ($err('other.relationship'))<p class="text-xs text-danger mt-1">{{ $err('other.relationship') }}</p>@endif
                            </div>
                        @endif
                        <div>
                            <label for="{{ $role }}-occupation" class="{{ $label }}">{{ $nJob }} Occupation</label>
                            <input id="{{ $role }}-occupation" name="{{ $role }}[occupation]" value="{{ old($role.'.occupation') }}" maxlength="100" class="{{ $input }} mt-1">
                        </div>
                        <div>
                            <label for="{{ $role }}-phone" class="{{ $label }}">{{ $nPhone }} Phone</label>
                            <input id="{{ $role }}-phone" name="{{ $role }}[phone]" type="tel" inputmode="tel" value="{{ old($role.'.phone') }}" maxlength="30" pattern="\+?[0-9][0-9 \-]{5,24}" class="{{ $input }} mt-1" data-contact-phone>
                            @if ($err($role.'.phone'))<p class="text-xs text-danger mt-1">{{ $err($role.'.phone') }}</p>@endif
                        </div>
                        <div>
                            <label for="{{ $role }}-viber" class="{{ $label }}">Viber (if different)</label>
                            <input id="{{ $role }}-viber" name="{{ $role }}[viber]" type="tel" inputmode="tel" value="{{ old($role.'.viber') }}" maxlength="30" pattern="\+?[0-9][0-9 \-]{5,24}" class="{{ $input }} mt-1">
                        </div>
                        <div>
                            <label for="{{ $role }}-email" class="{{ $label }}">{{ $nEmail }} E-mail (optional)</label>
                            <input id="{{ $role }}-email" name="{{ $role }}[email]" type="email" value="{{ old($role.'.email') }}" maxlength="255" class="{{ $input }} mt-1">
                            @if ($err($role.'.email'))<p class="text-xs text-danger mt-1">{{ $err($role.'.email') }}</p>@endif
                        </div>
                        <div class="sm:col-span-2">
                            <label for="{{ $role }}-address" class="{{ $label }}">{{ $nAddress }} Address</label>
                            @if ($role === 'mother')
                                <label class="flex items-center gap-2 text-sm mt-1"><input type="checkbox" name="mother[same_address_as_father]" value="1" x-model="sameAddress" class="w-5 h-5"> Same as the father's address</label>
                            @endif
                            <textarea id="{{ $role }}-address" name="{{ $role }}[address]" rows="2" maxlength="500" class="{{ $input }} mt-1" @if ($role === 'mother') x-show="! sameAddress" @endif>{{ old($role.'.address') }}</textarea>
                        </div>
                    </div>
                </fieldset>
            @endforeach

            <fieldset>
                <legend class="{{ $label }}">Who should the school contact first?</legend>
                <div class="mt-2 flex flex-col sm:flex-row gap-2">
                    @foreach (ApplicationForm::CONTACT_ROLES as $value => $text)
                        <label class="flex items-center gap-2 rounded-lg border border-neutral-300 px-3 py-2 min-h-[44px]">
                            <input type="radio" name="main_contact" value="{{ $value }}" required @checked(old('main_contact', 'father') === $value)> {{ $text }}
                        </label>
                    @endforeach
                </div>
                @if ($err('main_contact'))<p class="text-xs text-danger mt-1">{{ $err('main_contact') }}</p>@endif
            </fieldset>
        </section>

        {{-- Step 4: Parts III and IV --}}
        <section x-show="step === 4" data-step="4" class="bg-white rounded-2xl border border-neutral-200 px-5 py-5 sm:px-8 sm:py-6 space-y-4">
            <h2 class="text-lg font-bold text-ink">Part III. Agreement by the student <span class="{{ $my }} text-sm">ကျောင်းသား၊ ကျောင်းသူ၏ သဘောတူညီချက်</span></h2>
            @if ($err('agree_student'))<p class="text-sm text-danger">{{ $err('agree_student') }}</p>@endif
            @if ($err('wording_hash'))<p class="text-sm text-danger">{{ $err('wording_hash') }}</p>@endif
            <ul class="space-y-2">
                @foreach ($period->agreement_texts['student'] as $statement)
                    <li>
                        <label class="flex items-start gap-3 rounded-lg border border-neutral-200 px-3 py-2.5">
                            <input type="checkbox" name="agree_student[]" value="{{ $statement['code'] }}" required class="mt-1 w-5 h-5 shrink-0" @checked(in_array($statement['code'], $agreed, true))>
                            <span class="text-sm"><span class="font-semibold">{{ $statement['code'] }}</span> {{ \App\Support\Admissions\ApplicationForm::emphasis($statement['en']) }}
                                @if ($statement['my'])<span class="block text-neutral-600 mt-0.5">{{ \App\Support\Admissions\ApplicationForm::emphasis($statement['my']) }}</span>@endif</span>
                        </label>
                    </li>
                @endforeach
            </ul>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label for="student_signature_name" class="{{ $label }}">Student's signature: type the student's full name</label>
                    <input id="student_signature_name" name="student_signature_name" value="{{ old('student_signature_name') }}" required maxlength="255" autocomplete="off" class="{{ $input }} mt-1">
                </div>
                <div>
                    <label for="nrc_number" class="{{ $label }}">NRC number (if any, optional)</label>
                    <input id="nrc_number" name="nrc_number" maxlength="40" autocomplete="off" class="{{ $input }} mt-1">
                    <p class="text-xs text-neutral-500 mt-1">Kept encrypted. Only the Registrar and the Principal see it.</p>
                </div>
            </div>

            <h2 class="text-lg font-bold text-ink pt-2">Part IV. Agreement by parent/guardian <span class="{{ $my }} text-sm">မိဘ/အုပ်ထိန်းသူ၏ သဘောတူညီချက်</span></h2>
            <label class="flex items-start gap-3 rounded-lg border border-neutral-200 px-3 py-2.5">
                <input type="checkbox" name="agree_parent" value="1" required class="mt-1 w-5 h-5 shrink-0" @checked(old('agree_parent'))>
                <span class="text-sm">{{ \App\Support\Admissions\ApplicationForm::emphasis($period->agreement_texts['parent']['en']) }}
                    @if ($period->agreement_texts['parent']['my'])<span class="block text-neutral-600 mt-1">{{ \App\Support\Admissions\ApplicationForm::emphasis($period->agreement_texts['parent']['my']) }}</span>@endif</span>
            </label>
            @if ($err('agree_parent'))<p class="text-xs text-danger">{{ $err('agree_parent') }}</p>@endif
            <div class="sm:w-1/2">
                <label for="parent_signature_name" class="{{ $label }}">Parent's or guardian's signature: type your full name</label>
                <input id="parent_signature_name" name="parent_signature_name" value="{{ old('parent_signature_name') }}" required maxlength="255" autocomplete="off" class="{{ $input }} mt-1">
            </div>
            <p class="text-xs text-neutral-500">The date and time are recorded when you send the application.</p>
        </section>

        <p class="text-sm text-danger font-semibold" x-show="problem" x-text="problem" role="alert" data-client-error></p>

        <div class="flex flex-wrap items-center gap-3 no-print">
            <button type="button" x-show="step > 1" @click="go(step - 1)" class="rounded-lg border border-neutral-300 bg-white px-5 py-3 text-sm font-semibold min-h-[44px]">Back</button>
            <button type="button" x-show="step < 4" @click="next()" class="bg-brand text-white font-semibold rounded-lg px-6 py-3 text-sm min-h-[44px]">Next</button>
            <button type="submit" x-show="step === 4" :disabled="sending" class="bg-brand text-white font-semibold rounded-lg px-6 py-3 text-sm min-h-[44px] disabled:opacity-60" data-submit>
                <span x-text="sending ? 'Sending…' : 'Send application'">Send application</span>
            </button>
        </div>
    </form>

    <script>
        function applyForm(firstStep) {
            const MAX = {{ ApplicationForm::MAX_FILE_BYTES }};
            const MAX_FILES = {{ ApplicationForm::MAX_FILES }};
            return {
                step: firstStep,
                type: @json(old('applicant_type')),
                sameAddress: @json((bool) old('mother.same_address_as_father')),
                fileCount: 0,
                problem: '',
                sending: false,
                section(n) { return this.$root.querySelector('[data-step="' + n + '"]'); },
                go(n) { this.problem = ''; this.step = n; window.scrollTo({ top: 0, behavior: 'smooth' }); },
                // The first field in a step that the browser says is not valid.
                invalidIn(n) {
                    this.customChecks();
                    return [...this.section(n).querySelectorAll('input, select, textarea')].find((el) => !el.disabled && !el.checkValidity());
                },
                customChecks() {
                    const phone = this.$root.querySelector('#father-phone');
                    const any = ['father', 'mother', 'other'].some((r) => this.$root.querySelector('#' + r + '-name').value.trim() && this.$root.querySelector('#' + r + '-phone').value.trim());
                    phone.setCustomValidity(any ? '' : "Give at least one parent's name and phone number.");
                    const main = this.$root.querySelector('input[name="main_contact"]:checked');
                    const radios = this.$root.querySelectorAll('input[name="main_contact"]');
                    let msg = '';
                    if (main && !(this.$root.querySelector('#' + main.value + '-name').value.trim() && this.$root.querySelector('#' + main.value + '-phone').value.trim())) {
                        msg = 'The main contact needs a name and a phone number.';
                    }
                    radios.forEach((r) => r.setCustomValidity(msg));
                    const other = this.$root.querySelector('#other-name').value.trim();
                    this.$root.querySelector('#other-relationship').setCustomValidity(other && !this.$root.querySelector('#other-relationship').value.trim() ? 'Say how the other guardian is related to the child.' : '');
                    this.$root.querySelector('#doc-cpr').setCustomValidity(this.fileCount > MAX_FILES ? 'Attach at most ' + MAX_FILES + ' files in all.' : '');
                },
                show(n, el) {
                    this.step = n;
                    this.problem = el.validationMessage || 'Please complete this step.';
                    this.$nextTick(() => { el.focus(); el.reportValidity(); });
                },
                next() {
                    const bad = this.invalidIn(this.step);
                    if (bad) { this.show(this.step, bad); return; }
                    this.go(this.step + 1);
                },
                submit(event) {
                    for (let n = 1; n <= 4; n++) {
                        const bad = this.invalidIn(n);
                        if (bad) { event.preventDefault(); this.show(n, bad); return; }
                    }
                    this.sending = true;
                },
                countFiles() {
                    this.fileCount = [...this.$root.querySelectorAll('input[type=file]')].reduce((n, el) => n + el.files.length, 0);
                },
                // Photos over 5 MB are made smaller here; a PDF over 5 MB, or any other file type, is refused.
                async files(event) {
                    const input = event.target;
                    const note = input.parentElement.querySelector('[data-file-note]');
                    const kept = new DataTransfer();
                    const messages = [];
                    for (const file of input.files) {
                        const isImage = ['image/jpeg', 'image/png'].includes(file.type);
                        if (!isImage && file.type !== 'application/pdf') { messages.push(file.name + ' is not a JPG, PNG or PDF file.'); continue; }
                        if (file.size <= MAX) { kept.items.add(file); continue; }
                        if (!isImage) { messages.push(file.name + ' is larger than 5 MB. Scan it again at a lower resolution.'); continue; }
                        const smaller = await this.shrink(file);
                        if (smaller && smaller.size <= MAX) { kept.items.add(smaller); messages.push(file.name + ' was made smaller to send.'); }
                        else { messages.push(file.name + ' is too large even when made smaller. Take the photo again at a lower size.'); }
                    }
                    input.files = kept.files;
                    note.textContent = messages.join(' ');
                    note.className = 'text-xs mt-1 ' + (messages.some((m) => !m.endsWith('to send.')) ? 'text-danger' : 'text-neutral-500');
                    this.countFiles();
                },
                async shrink(file) {
                    try {
                        const bitmap = await createImageBitmap(file);
                        for (const [side, quality] of [[2400, 0.85], [1800, 0.75], [1400, 0.7]]) {
                            const scale = Math.min(1, side / Math.max(bitmap.width, bitmap.height));
                            const canvas = document.createElement('canvas');
                            canvas.width = Math.round(bitmap.width * scale);
                            canvas.height = Math.round(bitmap.height * scale);
                            canvas.getContext('2d').drawImage(bitmap, 0, 0, canvas.width, canvas.height);
                            const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', quality));
                            if (blob && blob.size <= MAX) {
                                return new File([blob], file.name.replace(/\.[^.]+$/, '') + '.jpg', { type: 'image/jpeg' });
                            }
                        }
                    } catch (e) { /* the browser can't read it: refused below */ }
                    return null;
                },
            };
        }
    </script>
    @endif
</x-layouts.public>
