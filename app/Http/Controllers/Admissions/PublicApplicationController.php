<?php

namespace App\Http\Controllers\Admissions;

use App\Exceptions\ActionRefused;
use App\Http\Controllers\Controller;
use App\Models\AdmissionApplication;
use App\Services\Admissions\AdmissionPeriodService;
use App\Services\Admissions\ApplicationSubmissionService;
use App\Support\Admissions\ApplicationForm;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The public application form (/apply), its receipt and the status page (/apply/status). No
 * account is needed. Rate-limited by IP (routes), with a honeypot field and a request size limit.
 * Nothing from an application is written to the log.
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

        try {
            if ($request->input('wording_hash') !== $this->wordingHash($period->agreement_texts)) {
                throw ValidationException::withMessages(['wording_hash' => 'The agreement wording changed while you were filling in the form. Please read Parts III and IV and tick them again.']);
            }
            $data = $this->validated($request, $period);
            $application = $this->submissions->submit($period, $data, $this->files($request), $request->ip());
        } catch (ValidationException $e) {
            $back = redirect()->route('apply.create')->withErrors($e->errors())->withInput($request->except(['website', 'nrc_number']));

            return $hadFiles ? $back->with('reattach', true) : $back;
        } catch (ActionRefused $e) {
            $back = redirect()->route('apply.create')->with('warning', $e->getMessage())->withInput($request->except(['website', 'nrc_number']));

            return $hadFiles ? $back->with('reattach', true) : $back;
        }

        $request->session()->put(self::RECEIPT, ['id' => $application->id, 'until' => now()->addMinutes(self::RECEIPT_MINUTES)->timestamp]);

        return redirect()->route('apply.submitted');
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
        $data = $request->validate([
            'reference' => ['required', 'string', 'max:20'],
            'date_of_birth' => ['required', 'date'],
        ], [], ['date_of_birth' => "child's date of birth"]);

        $reference = strtoupper(trim($data['reference']));
        $key = 'apply-status-ref:'.sha1($reference);
        if (RateLimiter::tooManyAttempts($key, 5)) {
            return back()->withInput()->withErrors(['reference' => 'Too many tries for this reference number. Please wait '.ceil(RateLimiter::availableIn($key) / 60).' minutes and try again.']);
        }

        $application = AdmissionApplication::where('reference', $reference)->first();
        if (! $application || $application->date_of_birth->toDateString() !== \Illuminate\Support\Carbon::parse($data['date_of_birth'])->toDateString()) {
            RateLimiter::hit($key, 600);

            return back()->withInput()->withErrors(['reference' => 'No application matches this reference number and date of birth. Check both and try again.']);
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

    /** @return array<string, list<\Illuminate\Http\UploadedFile>> by checklist item code */
    private function files(Request $request): array
    {
        $files = [];
        foreach (ApplicationForm::uploadFields() as $field => $code) {
            $sent = $request->file("documents.{$field}");
            $files[$code] = array_values(array_filter(is_array($sent) ? $sent : [$sent]));
        }

        return $files;
    }

    private function validated(Request $request, $period): array
    {
        $phone = ['nullable', 'string', 'max:30', 'regex:/^\+?[0-9][0-9 \-]{5,24}$/'];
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
            'student_name' => ['required', 'string', 'max:255'],
            'student_name_my' => ['required', 'string', 'max:255'],
            'date_of_birth' => ['required', 'date', 'before:today', 'after:1990-01-01'],
            'nationality' => ['required', 'string', 'max:60'],
            'ethnicity' => ['nullable', 'string', 'max:60'],
            'gender' => ['required', Rule::in(ApplicationForm::GENDERS)],
            'applicant_type' => ['required', Rule::in(array_keys(ApplicationForm::APPLICANT_TYPES))],
            'last_school' => ['nullable', 'required_if:applicant_type,new', 'string', 'max:255'],
            'last_attended_yas' => ['nullable', 'required_if:applicant_type,returning', 'string', 'max:40'],
            'blood_type' => ['nullable', Rule::in(ApplicationForm::BLOOD_TYPES)],
            'religion' => ['nullable', 'string', 'max:60'],
            'denomination' => ['nullable', 'string', 'max:60'],
            'baptism_date' => ['nullable', 'date', 'before_or_equal:today'],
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
            'last_school.required_if' => 'Enter the last school attended (1.6) for a new student.',
            'last_attended_yas.required_if' => 'Enter when the child last attended YAS (1.6) for a former student.',
            'date_of_birth.before' => 'The date of birth must be in the past.',
            '*.phone.regex' => 'Enter the phone number with digits only, for example 09 123 456 789.',
            '*.viber.regex' => 'Enter the Viber number with digits only, for example 09 123 456 789.',
            'agree_parent.accepted' => "Tick the parent's or guardian's agreement (Part IV).",
            'main_contact.required' => 'Choose who the school should contact first.',
        ], [
            'grade_level_id' => 'grade to attend', 'student_name' => "student's name in English", 'student_name_my' => "student's name in Myanmar",
            'student_signature_name' => "student's signature (full name)", 'parent_signature_name' => "parent's or guardian's signature (full name)",
            'father.email' => "father's e-mail", 'mother.email' => "mother's e-mail", 'other.email' => "the other guardian's e-mail",
        ]);

        $validator->after(function ($v) use ($request, $statementCodes) {
            $agreed = (array) $request->input('agree_student', []);
            if (array_diff($statementCodes, $agreed)) {
                $v->errors()->add('agree_student', 'Tick every statement in Part III ('.implode(', ', array_diff($statementCodes, $agreed)).' not ticked).');
            }
            foreach (ApplicationForm::REQUIRED_TICKS as $code) {
                if (! in_array($code, (array) $request->input('checklist', []), true)) {
                    $v->errors()->add('checklist', "Tick item {$code}: ".ApplicationForm::CHECKLIST[$code]['label'].'.');
                }
            }
            $withPhone = collect(['father', 'mother', 'other'])->filter(fn ($r) => filled($request->input("{$r}.name")) && filled($request->input("{$r}.phone")));
            if ($withPhone->isEmpty()) {
                $v->errors()->add('father.phone', "Give at least one parent's (or the other guardian's) name and phone number, so the school can reach you.");
            }
            foreach (['father', 'mother', 'other'] as $role) {
                $any = collect(['occupation', 'address', 'phone', 'viber', 'email', 'relationship'])->contains(fn ($f) => filled($request->input("{$role}.{$f}")));
                if ($any && blank($request->input("{$role}.name"))) {
                    $v->errors()->add("{$role}.name", 'Enter the '.strtolower(ApplicationForm::CONTACT_ROLES[$role]).'\'s name, or leave that part empty.');
                }
            }
            $main = $request->input('main_contact');
            if ($main && (blank($request->input("{$main}.name")) || blank($request->input("{$main}.phone")))) {
                $v->errors()->add('main_contact', 'The main contact needs a name and a phone number.');
            }
            if (filled($request->input('other.name')) && blank($request->input('other.relationship'))) {
                $v->errors()->add('other.relationship', 'Say how the other guardian is related to the child.');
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
