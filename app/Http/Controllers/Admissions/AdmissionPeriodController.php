<?php

namespace App\Http\Controllers\Admissions;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\AdmissionPeriod;
use App\Models\GradeLevel;
use App\Models\AdmissionApplication;
use App\Services\Admissions\AdmissionPeriodService;
use App\Services\SchoolYearPlanningService;
use Illuminate\Http\Request;

/**
 * Registration periods: the Registrar and the Admin create, edit, close early and archive them
 * (R1), and since R4b open a planned period now, extend an open one, reopen a closed one and
 * create the next school year ahead. Times are Yangon time. Every change is audited.
 */
class AdmissionPeriodController extends Controller
{
    public function __construct(private AdmissionPeriodService $periods) {}

    public function index(Request $request)
    {
        return view('admissions.periods.index', [
            'role' => $request->user()->getRoleNames()->first(),
            'periods' => AdmissionPeriod::with(['academicYear', 'gradeLevels'])->withCount('applications')->orderByDesc('opens_at')->get(),
            'plannedYearIds' => AcademicYear::planned()->pluck('id')->all(),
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

    public function openNow(Request $request, AdmissionPeriod $period)
    {
        $this->periods->openNow($period, $request->user());

        return back()->with('status', 'The period is open now. The public form takes applications.');
    }

    public function extend(Request $request, AdmissionPeriod $period)
    {
        $data = $request->validate(['closes_at' => ['required', 'date']], [], ['closes_at' => 'new closing date and time']);
        $this->periods->extend($period, $data['closes_at'], $request->user());

        return back()->with('status', 'The period now closes on '.$period->fresh()->closes_at->format('j M Y, g:i A').' (Yangon time).');
    }

    public function reopen(Request $request, AdmissionPeriod $period)
    {
        $data = $request->validate(['closes_at' => ['required', 'date']], [], ['closes_at' => 'new closing date and time']);
        $this->periods->reopen($period, $data['closes_at'], $request->user());

        return back()->with('status', 'The period is open again until '.$period->fresh()->closes_at->format('j M Y, g:i A').' (Yangon time).');
    }

    /** "Create the next school year" on the period form: a planned year, then back to the form with it chosen. */
    public function storeSchoolYear(Request $request, SchoolYearPlanningService $years)
    {
        $data = $request->validate([
            'year_label' => ['required', 'string', 'max:20'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date'],
            'back_to' => ['nullable', 'integer'],
        ], [], ['year_label' => 'school year', 'starts_on' => 'start date', 'ends_on' => 'end date']);
        $year = $years->createPlanned($data['year_label'], $data['starts_on'], $data['ends_on'], $request->user());

        $back = ! empty($data['back_to']) && AdmissionPeriod::whereKey($data['back_to'])->exists()
            ? route('admissions.periods.edit', $data['back_to']) : route('admissions.periods.create');

        return redirect($back.'?year='.$year->id)->with('status', "{$year->year_label} is created as a planned school year. The Admin adds its terms and activates it on Academic Year.");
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
            'plannedYearIds' => AcademicYear::planned()->pluck('id')->all(),
            'suggestedYear' => app(SchoolYearPlanningService::class)->suggestedLabel(),
            'chosenYear' => $request->integer('year') ?: null,
            'waiting' => $period->exists ? $period->applications()->whereIn('status', [AdmissionApplication::SUBMITTED, AdmissionApplication::UNDER_REVIEW])->count() : 0,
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
