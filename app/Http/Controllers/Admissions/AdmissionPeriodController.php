<?php

namespace App\Http\Controllers\Admissions;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\AdmissionPeriod;
use App\Models\GradeLevel;
use App\Services\Admissions\AdmissionPeriodService;
use Illuminate\Http\Request;

/**
 * Registration periods: the Registrar and the Admin create, edit, close early and archive them
 * (R1). Every change is audited by AdmissionPeriodService.
 */
class AdmissionPeriodController extends Controller
{
    public function __construct(private AdmissionPeriodService $periods) {}

    public function index(Request $request)
    {
        return view('admissions.periods.index', [
            'role' => $request->user()->getRoleNames()->first(),
            'periods' => AdmissionPeriod::with(['academicYear', 'gradeLevels'])->withCount('applications')->orderByDesc('opens_at')->get(),
        ]);
    }

    public function create(Request $request)
    {
        return $this->form($request, new AdmissionPeriod(['agreement_texts' => $this->periods->startingAgreementTexts()]));
    }

    public function store(Request $request)
    {
        $period = $this->periods->create($this->input($request), $request->user());

        return redirect()->route('admissions.periods.index')->with('status', $period->fresh('academicYear')->label().' is saved.');
    }

    public function edit(Request $request, AdmissionPeriod $period)
    {
        abort_if($period->archived_at, 404);

        return $this->form($request, $period->load('gradeLevels'));
    }

    public function update(Request $request, AdmissionPeriod $period)
    {
        $this->periods->update($period, $this->input($request), $request->user());

        return redirect()->route('admissions.periods.index')->with('status', $period->fresh('academicYear')->label().' is saved.');
    }

    public function close(Request $request, AdmissionPeriod $period)
    {
        $this->periods->closeEarly($period, $request->user());

        return back()->with('status', 'The period is closed. The form now says registration is closed.');
    }

    public function archive(Request $request, AdmissionPeriod $period)
    {
        $this->periods->archive($period, $request->user());

        return back()->with('status', 'The period is archived. Its applications are kept.');
    }

    private function form(Request $request, AdmissionPeriod $period)
    {
        return view('admissions.periods.form', [
            'role' => $request->user()->getRoleNames()->first(),
            'period' => $period,
            'years' => AcademicYear::orderByDesc('year_label')->get(),
            'gradeLevels' => GradeLevel::active()->ordered()->get(),
            'selected' => old('grade_level_ids', $period->exists ? $period->gradeLevels->pluck('id')->all() : GradeLevel::active()->pluck('id')->all()),
        ]);
    }

    private function input(Request $request): array
    {
        return $request->validate([
            'academic_year_id' => ['required', 'exists:academic_years,id'],
            'opens_at' => ['required', 'date'],
            'closes_at' => ['required', 'date'],
            'note' => ['nullable', 'string', 'max:2000'],
            'grade_level_ids' => ['required', 'array', 'min:1'],
            'grade_level_ids.*' => ['integer', 'exists:grade_levels,id'],
            'agreement_texts' => ['required', 'array'],
            'agreement_texts.student' => ['required', 'array'],
            'agreement_texts.student.*.en' => ['required', 'string', 'max:1000'],
            'agreement_texts.student.*.my' => ['nullable', 'string', 'max:2000'],
            'agreement_texts.parent.en' => ['required', 'string', 'max:3000'],
            'agreement_texts.parent.my' => ['nullable', 'string', 'max:5000'],
        ], ['grade_level_ids.required' => 'Tick at least one grade open for application.'], [
            'academic_year_id' => 'school year', 'opens_at' => 'opening date and time', 'closes_at' => 'closing date and time',
        ]);
    }
}
