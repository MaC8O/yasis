<?php

namespace App\Http\Controllers\Admissions;

use App\Http\Controllers\Controller;
use App\Models\AdmissionApplication;
use App\Models\AdmissionApplicationSignoff;
use App\Models\Department;
use App\Models\Section;
use App\Services\Admissions\AdmissionReviewService;
use App\Services\Admissions\ApplicationConversionService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The office review (R2): Start review (Registrar), the Part V sign-offs, the Principal's
 * decision, returning a withheld application to review, and turning a granted application into a
 * student. Refusals come back as a warning on the application page (ActionRefused).
 */
class ApplicationReviewController extends Controller
{
    public function __construct(private AdmissionReviewService $review, private ApplicationConversionService $conversion) {}

    public function start(Request $request, AdmissionApplication $application)
    {
        $this->review->startReview($application, $request->user());

        return back()->with('status', "{$application->reference} is now under review.");
    }

    public function signOff(Request $request, AdmissionApplication $application)
    {
        $data = $request->validate([
            'box' => ['required', Rule::in(array_keys(AdmissionApplicationSignoff::BOXES))],
            'signed_for_name' => ['nullable', 'string', 'max:255'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $signoff = $this->review->signOff($application, $data['box'], $request->user(), $data['signed_for_name'] ?? null, $data['note'] ?? null);

        return back()->with('status', "{$signoff->label()} box signed.");
    }

    public function decide(Request $request, AdmissionApplication $application)
    {
        $data = $request->validate([
            'decision' => ['required', Rule::in([AdmissionApplication::GRANTED, AdmissionApplication::WITHHELD, AdmissionApplication::DENIED])],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $missing = $this->review->decide($application, $data['decision'], $data['note'] ?? null, $request->user());

        $back = back()->with('status', "{$application->reference}: {$data['decision']}.");

        return $missing ? $back->with('warning', 'Decided with these boxes not signed: '.implode(', ', $missing).'.') : $back;
    }

    public function returnToReview(Request $request, AdmissionApplication $application)
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);
        $this->review->returnToReview($application, $data['note'] ?? null, $request->user());

        return back()->with('status', "{$application->reference} is back under review.");
    }

    public function convertForm(Request $request, AdmissionApplication $application)
    {
        $application->load(['period.academicYear', 'gradeLevel', 'contacts']);
        if ($application->isConverted()) {
            return redirect()->route('registrar.students.show', $application->converted_student_id);
        }
        if ($application->status !== AdmissionApplication::GRANTED) {
            return redirect()->route('admissions.applications.show', $application)->with('warning', 'Only a granted application can become a student.');
        }

        $sections = Section::with('department')->withCount(['enrollments as taken' => fn ($q) => $q->where('status', 'Active')])->active()->where('grade_level_id', $application->grade_level_id)
            ->where('academic_year_id', $application->period->academic_year_id)->orderBy('name')->get();

        return response()->view('admissions.applications.convert', [
            'application' => $application,
            'returning' => $this->conversion->returningMatches($application),
            'matches' => $application->contacts->mapWithKeys(fn ($c) => [$c->role => $this->conversion->guardianMatches($c)]),
            'sections' => $sections,
            'departments' => Department::academic()->orderBy('name')->get(),
            'defaultDepartment' => $sections->first()?->department_id,
            // QA suggestion: an application for a planned year is admitted on that year's first day.
            'defaultAdmissionDate' => $this->defaultAdmissionDate($application),
        ])->header('Cache-Control', 'no-store, private, max-age=0');
    }

    private function defaultAdmissionDate(AdmissionApplication $application): string
    {
        $year = $application->period?->academicYear;
        if ($year && $year->isPlanned()) {
            $starts = $year->starts_on ?? $year->terms()->min('start_date');
            if ($starts) {
                return \Illuminate\Support\Carbon::parse($starts)->toDateString();
            }
        }

        return now()->toDateString();
    }

    public function convert(Request $request, AdmissionApplication $application)
    {
        $application->load('contacts');
        $rules = [
            'mode' => ['required', Rule::in(['new', 'reenrol'])],
            'student_id' => ['nullable', 'required_if:mode,reenrol', 'integer'],
            'student_id_number' => ['nullable', 'required_if:mode,new', 'string', 'max:30'],
            'department_id' => ['required', 'exists:departments,id'],
            'section_id' => ['nullable', 'integer'],
            'admission_date' => ['required', 'date'],
        ];
        foreach ($application->contacts as $c) {
            $rules["guardians.{$c->role}.action"] = ['required', Rule::in(['new', 'link'])];
            $rules["guardians.{$c->role}.guardian_id"] = ['nullable', "required_if:guardians.{$c->role}.action,link", 'integer'];
        }
        $data = $request->validate($rules, [
            'student_id_number.required_if' => 'Enter the student ID.',
            'student_id.required_if' => 'Choose the student record to re-enrol.',
            'guardians.*.guardian_id.required_if' => 'Choose the existing guardian to link.',
        ]);

        $result = $this->conversion->convert($application, $data, $request->user());

        return redirect()->route('registrar.students.show', $result['student'])->with('status', implode(' ', $result['notes']));
    }
}
