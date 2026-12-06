<?php

namespace App\Http\Controllers\Admissions;

use App\Exceptions\ActionRefused;
use App\Http\Controllers\Controller;
use App\Models\AdmissionApplication;
use App\Services\Admissions\AdmissionPeriodService;
use App\Services\Admissions\ApplicationSubmissionService;
use App\Support\Admissions\ApplicationForm;
use App\Support\Admissions\DateParts;
use App\Support\PhoneNumber;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The public application form (/apply), its receipt and the status page (/apply/status). No
 * account is needed. Rate-limited by IP (routes), with a honeypot field and a request size limit.
 * Nothing from an application is written to the log. Every word comes from lang/<locale>/apply.php
 * (English or Myanmar, SetPublicLocale). R4: dates as day/month/year drop-downs (DateParts), fields
 * that apply only to some children validated only when they apply, phone numbers normalised.
 */
class PublicApplicationController extends Controller
{
    private const RECEIPT = 'apply.receipt';

    private const RECEIPT_MINUTES = 30;

    public function __construct(private AdmissionPeriodService $periods, private ApplicationSubmissionService $submissions) {}

    public function create()
    {
        $state = $this->periods->publicState();

        return view('apply.form', [
            'period' => $state['period'],
            'message' => $state['message'],
            'wordingHash' => $state['period'] ? $this->wordingHash($state['period']->agreement_texts) : null,
        ]);
    }

    /**
     * Keeps an open application form's session alive (QA finding 12) and hands back the current
     * form token, so a form left open, or a phone that slept past the session, can still be sent.
     */
    public function keepAlive(Request $request)
    {
        return response()->json(['token' => csrf_token()])
            ->header('Cache-Control', 'no-store, private, max-age=0');
    }

    public function store(Request $request)
    {
        // A filled honeypot is a bot: answer as if all went well, store nothing.
        if (filled($request->input('website'))) {
            return redirect()->route('apply.submitted');
        }

        $period = $this->periods->open();
        if (! $period) {
            return redirect()->route('apply.create')->with('warning', $this->periods->publicState()['message']);
        }

        $hadFiles = collect($request->allFiles())->flatten()->isNotEmpty();
        // Neither files nor the NRC number come back with the form (the NRC is never kept): the notice says so.
        $hadNrc = filled($request->input('nrc_number'));

        try {
            if ($request->input('wording_hash') !== $this->wordingHash($period->agreement_texts)) {
                throw ValidationException::withMessages(['wording_hash' => __('apply.errors.wording_changed')]);
            }
            $this->prepare($request, $period);
            $data = $this->validated($request, $period);
            $application = $this->submissions->submit($period, $data, $this->files($request, $data), $request->ip());
        } catch (ValidationException $e) {
            return $this->refused(redirect()->route('apply.create')->withErrors($e->errors())->withInput($request->except(['website', 'nrc_number'])), $hadFiles, $hadNrc);
        } catch (ActionRefused $e) {
            return $this->refused(redirect()->route('apply.create')->with('warning', $e->getMessage())->withInput($request->except(['website', 'nrc_number'])), $hadFiles, $hadNrc);
        }

        $request->session()->put(self::RECEIPT, ['id' => $application->id, 'until' => now()->addMinutes(self::RECEIPT_MINUTES)->timestamp]);

        return redirect()->route('apply.submitted');
    }

    /** Back to the form: everything typed stays, except what the browser can't or mustn't keep. */
    private function refused($back, bool $hadFiles, bool $hadNrc)
    {
        if ($hadFiles) {
            $back->with('reattach', true);
        }
        if ($hadNrc) {
            $back->with('reattach_nrc', true);
        }

        return $back;
    }

    /** The reference and a printable summary, for the browser that submitted it, for a short time. */
    public function submitted(Request $request)
    {
        $receipt = $request->session()->get(self::RECEIPT);
        $application = $receipt && $receipt['until'] >= now()->timestamp
            ? AdmissionApplication::with(['period.academicYear', 'gradeLevel', 'contacts', 'checklist', 'documents'])->find($receipt['id'])
            : null;

        return response()->view('apply.submitted', ['application' => $application])
            ->header('Cache-Control', 'no-store, private, max-age=0');
    }

    public function status()
    {
        return view('apply.status', ['result' => null]);
    }

    /** Only the status and the date of its last change. The same answer for any wrong detail. */
    public function lookup(Request $request)
    {
        DateParts::merge($request, 'date_of_birth');
        $data = $request->validate([
            'reference' => ['required', 'string', 'max:20'],
            'date_of_birth' => ['required', 'date'],
        ], ['date_of_birth.date' => __('apply.errors.date_invalid')], ['reference' => __('apply.attributes.reference'), 'date_of_birth' => __('apply.status_page.date_of_birth')]);

        $reference = strtoupper(trim($data['reference']));
        $key = 'apply-status-ref:'.sha1($reference);
        if (RateLimiter::tooManyAttempts($key, 5)) {
            return back()->withInput()->withErrors(['reference' => __('apply.status_page.too_many', ['minutes' => ceil(RateLimiter::availableIn($key) / 60)])]);
        }

        $application = AdmissionApplication::where('reference', $reference)->first();
        if (! $application || $application->date_of_birth->toDateString() !== \Illuminate\Support\Carbon::parse($data['date_of_birth'])->toDateString()) {
            RateLimiter::hit($key, 600);

            return back()->withInput()->withErrors(['reference' => __('apply.status_page.not_found')]);
        }

        return response()->view('apply.status', ['result' => [
            'reference' => $application->reference,
            'status' => $application->status,
            'changed' => $application->status_changed_at ?? $application->submitted_at,
        ]])->header('Cache-Control', 'no-store, private, max-age=0');
    }

    private function wordingHash(array $texts): string
    {
        return md5(json_encode($texts));
    }

    /**
     * Uploads by checklist item code. Items that don't apply to this child (section 11.2: 2.3 for
     * KG only, 2.5 for new students only) are hidden in the form; anything sent for them is ignored.
     *
     * @return array<string, list<\Illuminate\Http\UploadedFile>>
     */
    private function files(Request $request, array $data): array
    {
        $files = [];
        $shown = ApplicationForm::checklistFor($data['applicant_type'], $data['grade_code'] ?? null);
        foreach (ApplicationForm::uploadFields() as $field => $code) {
            if (! in_array($code, $shown, true)) {
                $files[$code] = [];

                continue;
            }
            $sent = $request->file("documents.{$field}");
            $files[$code] = array_values(array_filter(is_array($sent) ? $sent : [$sent]));
        }

        return $files;
    }

    /**
     * Puts the form's parts together before validation: the day/month/year drop-downs, the
     * religion and denomination choices ("Other" with its own text), phone numbers in one form,
     * and the checklist items that apply to this child.
     */
    private function prepare(Request $request, $period): void
    {
        DateParts::merge($request, 'date_of_birth');
        DateParts::merge($request, 'baptism_date');

        foreach (['religion', 'denomination'] as $field) {
            if ($request->has("{$field}_choice")) {
                $choice = (string) $request->input("{$field}_choice");
                $request->merge([$field => $choice === 'Other' ? trim((string) $request->input("{$field}_other")) : $choice]);
            }
        }
        // The denomination belongs to a Christian family only; without it there's no baptism date either.
        if ($request->input('religion') !== 'Christian') {
            $request->merge(['denomination' => null]);
        }

        foreach (['father', 'mother', 'other'] as $role) {
            foreach (['phone', 'viber'] as $field) {
                $value = $request->input("{$role}.{$field}");
                if (is_string($value) && trim($value) !== '') {
                    $request->merge([$role => array_merge((array) $request->input($role), [$field => self::phone($value)])]);
                }
            }
        }

        $grade = $period->gradeLevels->firstWhere('id', (int) $request->input('grade_level_id'));
        $shown = ApplicationForm::checklistFor((string) $request->input('applicant_type'), $grade?->code);
        $request->merge(['checklist' => array_values(array_intersect((array) $request->input('checklist', []), $shown)), 'grade_code' => $grade?->code]);
    }

    /**
     * One form for a phone number, as at sign-in: "+95 9 400 111 222" and "09 400 111 222" are both
     * 09400111222. A number from another country keeps its +. Anything else is left for the rule.
     */
    public static function phone(string $value): string
    {
        $trimmed = trim($value);
        if (str_starts_with($trimmed, '+') && ! str_starts_with(preg_replace('/\D+/', '', $trimmed), '95')) {
            return '+'.preg_replace('/\D+/', '', $trimmed);
        }
        $normal = PhoneNumber::normalize($trimmed);

        return $normal !== null && preg_match('/^[\d\s\-+().]+$/', $trimmed) ? $normal : $trimmed;
    }

    private function validated(Request $request, $period): array
    {
        // A Myanmar number (a leading 0 and 7 to 11 more digits) or another country's (+ and 8 to 15 digits).
        $phone = ['nullable', 'string', 'max:30', 'regex:/^(0\d{7,11}|\+\d{8,15})$/'];
        $contact = fn (string $role) => [
            "{$role}.name" => ['nullable', 'string', 'max:255'],
            "{$role}.occupation" => ['nullable', 'string', 'max:100'],
            "{$role}.address" => ['nullable', 'string', 'max:500'],
            "{$role}.phone" => $phone,
            "{$role}.viber" => $phone,
            "{$role}.email" => ['nullable', 'email:rfc', 'max:255'],
        ];
        $statementCodes = collect($period->agreement_texts['student'])->pluck('code')->all();

        $validator = Validator::make($request->all(), [
            'grade_level_id' => ['required', 'integer', Rule::in($period->gradeLevels->pluck('id')->all())],
            'grade_code' => ['nullable', 'string'],
            'student_name' => ['required', 'string', 'max:255'],
            'student_name_my' => ['required', 'string', 'max:255'],
            'date_of_birth' => ['required', 'date', 'before:today', 'after:1990-01-01'],
            'nationality' => ['required', 'string', 'max:60'],
            'ethnicity' => ['nullable', 'string', 'max:60'],
            'gender' => ['required', Rule::in(ApplicationForm::GENDERS)],
            'applicant_type' => ['required', Rule::in(array_keys(ApplicationForm::APPLICANT_TYPES))],
            // Shown, and so checked, only for the kind of applicant they belong to.
            'last_school' => ['exclude_unless:applicant_type,new', 'required', 'string', 'max:255'],
            'last_attended_yas' => ['exclude_unless:applicant_type,returning', 'required', 'string', 'max:40'],
            'blood_type' => ['nullable', Rule::in(ApplicationForm::BLOOD_TYPES)],
            'religion' => ['nullable', 'string', 'max:60'],
            'denomination' => ['exclude_unless:religion,Christian', 'nullable', 'string', 'max:60'],
            'baptism_date' => ['exclude_unless:denomination,'.ApplicationForm::SDA, 'nullable', 'date', 'before_or_equal:today'],
            'nrc_number' => ['nullable', 'string', 'max:40'],
            'checklist' => ['nullable', 'array'],
            'checklist.*' => ['string', Rule::in(array_keys(ApplicationForm::CHECKLIST))],
            'other.relationship' => ['nullable', 'string', 'max:50'],
            'mother.same_address_as_father' => ['nullable', 'boolean'],
            'main_contact' => ['required', Rule::in(array_keys(ApplicationForm::CONTACT_ROLES))],
            'agree_student' => ['required', 'array'],
            'agree_student.*' => ['string'],
            'agree_parent' => ['accepted'],
            'student_signature_name' => ['required', 'string', 'max:255'],
            'parent_signature_name' => ['required', 'string', 'max:255'],
            'documents' => ['nullable', 'array'],
        ] + $contact('father') + $contact('mother') + $contact('other'), [
            'last_school.required' => __('apply.errors.last_school'),
            'last_attended_yas.required' => __('apply.errors.last_attended_yas'),
            'date_of_birth.date' => __('apply.errors.date_invalid'),
            'baptism_date.date' => __('apply.errors.date_invalid'),
            'date_of_birth.before' => __('apply.errors.dob_past'),
            '*.phone.regex' => __('apply.errors.phone'),
            '*.viber.regex' => __('apply.errors.viber'),
            'agree_parent.accepted' => __('apply.errors.agree_parent'),
            'main_contact.required' => __('apply.errors.main_contact_required'),
        ], __('apply.attributes'));

        $validator->after(function ($v) use ($request, $statementCodes) {
            $agreed = (array) $request->input('agree_student', []);
            if (array_diff($statementCodes, $agreed)) {
                $v->errors()->add('agree_student', __('apply.errors.statements', ['codes' => implode(', ', array_diff($statementCodes, $agreed))]));
            }
            foreach (ApplicationForm::REQUIRED_TICKS as $code) {
                if (! in_array($code, (array) $request->input('checklist', []), true)) {
                    $v->errors()->add('checklist', __('apply.errors.checklist_tick', ['code' => $code, 'label' => ApplicationForm::itemText($code)]));
                }
            }
            $withPhone = collect(['father', 'mother', 'other'])->filter(fn ($r) => filled($request->input("{$r}.name")) && filled($request->input("{$r}.phone")));
            if ($withPhone->isEmpty()) {
                $v->errors()->add('father.phone', __('apply.errors.one_phone'));
            }
            foreach (['father', 'mother', 'other'] as $role) {
                $any = collect(['occupation', 'address', 'phone', 'viber', 'email', 'relationship'])->contains(fn ($f) => filled($request->input("{$role}.{$f}")));
                if ($any && blank($request->input("{$role}.name"))) {
                    $v->errors()->add("{$role}.name", __('apply.errors.contact_name', ['role' => mb_strtolower(__("apply.choices.contact.{$role}"))]));
                }
            }
            $main = $request->input('main_contact');
            if ($main && (blank($request->input("{$main}.name")) || blank($request->input("{$main}.phone")))) {
                $v->errors()->add('main_contact', __('apply.errors.main_contact'));
            }
            if (filled($request->input('other.name')) && blank($request->input('other.relationship'))) {
                $v->errors()->add('other.relationship', __('apply.errors.relationship'));
            }
        });

        $data = $validator->validate();

        $contacts = [];
        foreach (['father', 'mother', 'other'] as $role) {
            $c = $data[$role] ?? [];
            if (blank($c['name'] ?? null)) {
                continue;
            }
            $sameAddress = $role === 'mother' && $request->boolean('mother.same_address_as_father');
            $contacts[$role] = [
                'name' => trim($c['name']),
                'relationship' => $role === 'other' ? ($data['other']['relationship'] ?? null) : ucfirst($role),
                'occupation' => $c['occupation'] ?? null,
                'address' => $sameAddress ? ($data['father']['address'] ?? null) : ($c['address'] ?? null),
                'same_address_as_father' => $sameAddress,
                'phone' => $c['phone'] ?? null,
                'viber' => $c['viber'] ?? null,
                'email' => $c['email'] ?? null,
            ];
        }

        return array_merge($data, ['contacts' => $contacts]);
    }
}
