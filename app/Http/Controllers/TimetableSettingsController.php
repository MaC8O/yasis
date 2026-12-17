<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\BellSchedule;
use App\Models\Division;
use App\Models\GradeLevel;
use App\Models\ReportRule;
use App\Models\TimetableRule;
use App\Services\DivisionService;
use App\Services\SchoolDays;
use App\Services\TimetableSettingsService;
use Illuminate\Http\Request;

/**
 * Timetable PR 1: Timetable Settings. The Registrar edits the bell schedules, the periods a week per
 * subject and the timetable rules; the Principal and the VP Academic see the same page read-only.
 * PR B: the divisions (named groups of grades) and their own bell schedules.
 */
class TimetableSettingsController extends Controller
{
    public function index(Request $request)
    {
        $portal = $request->user()->hasRole('registrar') ? 'registrar' : ($request->user()->hasRole('principal') ? 'principal' : 'vp_academic');
        $years = AcademicYear::orderByDesc('year_label')->get();
        $year = $years->firstWhere('id', (int) $request->query('year')) ?? $years->firstWhere('is_active', true) ?? $years->first();
        [$start] = $year ? TimetableSettingsService::yearSpan($year) : [null];
        $schedules = $year ? BellSchedule::with(['gradeLevels' => fn ($q) => $q->ordered(), 'slots', 'division'])->where('academic_year_id', $year->id)
            ->orderBy('effective_from')->get() : collect();

        return view('timetable-settings.index', [
            'portal' => $portal,
            'readOnly' => $portal !== 'registrar',
            'years' => $years,
            'year' => $year,
            'editable' => $year && ($year->is_active || ($start && $start->gt(today()))),
            'current' => $schedules->filter(fn ($s) => ! $s->effective_until || $s->effective_until->gte(today()))->values(),
            'earlier' => $schedules->filter(fn ($s) => $s->effective_until && $s->effective_until->lt(today()))->sortByDesc('effective_from')->values(),
            'defaultFrom' => max(today()->toDateString(), $start?->toDateString() ?? today()->toDateString()),
            'schoolWeek' => ReportRule::firstWhere('key', 'school_week'),
            'schoolDays' => SchoolDays::weekDays(),
            'grades' => GradeLevel::active()->ordered()->with(['offerings' => fn ($q) => $q->active()->ordered()->with('subject')])->get(),
            'divisions' => Division::ordered()->with('gradeLevels')->withCount('bellSchedules')->get(),
            'rules' => TimetableRule::all()->sortBy(fn ($r) => array_search($r->key, array_keys(TimetableRule::RULES), true))->values(),
        ]);
    }

    public function startDefaults(Request $request, AcademicYear $academicYear, TimetableSettingsService $service)
    {
        $service->startDefaults($academicYear, $request->user());

        return $this->back($academicYear, "{$academicYear->year_label} now has the default bell schedule. Its times wait for the school (L23, L24, L26).");
    }

    public function updateSchedule(Request $request, BellSchedule $bellSchedule, TimetableSettingsService $service)
    {
        $data = $request->validate([
            'slots' => ['array'],
            'effective_from' => ['required', 'date'],
            'confirmed' => ['nullable', 'boolean'],
        ], ['effective_from.required' => 'Say from which day the change takes effect.']);
        $saved = $service->saveSchedule($bellSchedule, $data['slots'] ?? [], $data['effective_from'], (bool) ($data['confirmed'] ?? false), $request->user());

        return $this->back($bellSchedule->academicYear, $saved->id === $bellSchedule->id
            ? "{$bellSchedule->name} saved."
            : "{$bellSchedule->name} changes from {$saved->effective_from->format('j M Y')}; the earlier times stay in the history.");
    }

    public function storeGradeSchedule(Request $request, AcademicYear $academicYear, TimetableSettingsService $service)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'grades' => ['array'],
            'grades.*' => ['integer', 'exists:grade_levels,id'],
            'effective_from' => ['required', 'date'],
        ], ['name.required' => 'Give the schedule a name, for example "Middle School".']);
        $schedule = $service->addGradeSchedule($academicYear, $data['name'], $data['grades'] ?? [], $data['effective_from'], $request->user());

        return $this->back($academicYear, "{$schedule->name} added, starting as a copy of the whole-school times. Change its rows below.");
    }

    public function storeDivision(Request $request, DivisionService $service)
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:60']], ['name.required' => 'Give the division a name.']);
        $division = $service->create($data['name'], $request->user());

        return back()->with('status', "{$division->name} added. Choose its grades.");
    }

    public function updateDivision(Request $request, Division $division, DivisionService $service)
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:60'], 'confirmed' => ['nullable', 'boolean']], ['name.required' => 'Give the division a name.']);
        $service->update($division, $data['name'], (bool) ($data['confirmed'] ?? false), $request->user());

        return back()->with('status', 'Division saved.');
    }

    public function updateDivisionGrades(Request $request, Division $division, DivisionService $service)
    {
        $data = $request->validate([
            'grades' => ['array'], 'grades.*' => ['integer', 'exists:grade_levels,id'], 'effective_from' => ['nullable', 'date'],
        ]);
        $versions = $service->setGrades($division, $data['grades'] ?? [], $data['effective_from'] ?? null, $request->user());

        return back()->with('status', "{$division->name}: grades saved".($versions ? "; {$versions} bell schedule(s) follow from {$data['effective_from']}" : '').'.');
    }

    public function destroyDivision(Request $request, Division $division, DivisionService $service)
    {
        $service->delete($division, $request->user());

        return back()->with('status', "{$division->name} deleted.");
    }

    public function storeDivisionSchedule(Request $request, AcademicYear $academicYear, DivisionService $service)
    {
        $data = $request->validate(['division_id' => ['required', 'integer', 'exists:divisions,id'], 'effective_from' => ['required', 'date']]);
        $schedule = $service->addSchedule($academicYear, Division::findOrFail($data['division_id']), $data['effective_from'], $request->user());

        return $this->back($academicYear, "{$schedule->name} has its own times from {$schedule->effective_from->format('j M Y')}, starting as a copy of the whole-school times. Change its rows below.");
    }

    public function endSchedule(Request $request, BellSchedule $bellSchedule, TimetableSettingsService $service)
    {
        $data = $request->validate(['effective_from' => ['required', 'date']]);
        $service->endSchedule($bellSchedule, $data['effective_from'], $request->user());

        return $this->back($bellSchedule->academicYear, "{$bellSchedule->name} stopped.");
    }

    public function updatePeriods(Request $request, GradeLevel $gradeLevel, TimetableSettingsService $service)
    {
        $data = $request->validate(['periods' => ['array'], 'periods.*' => ['nullable', 'integer', 'min:0', 'max:40'], 'grade_periods' => ['nullable', 'integer', 'min:0', 'max:40']], [
            'periods.*.integer' => 'Periods a week must be a whole number.', 'periods.*.max' => 'Periods a week can be at most 40.', 'periods.*.min' => 'Periods a week can\'t be negative.',
            'grade_periods.integer' => 'Periods a week must be a whole number.', 'grade_periods.max' => 'Periods a week can be at most 40.', 'grade_periods.min' => 'Periods a week can\'t be negative.',
        ]);
        $grade = $request->has('grade_periods') ? ($data['grade_periods'] ?? null) : false;
        $changed = $service->savePeriodsPerWeek($gradeLevel, $data['periods'] ?? [], $request->user(), $grade === false ? false : ($grade === null ? null : (int) $grade));

        return back()->with('status', "{$gradeLevel->name}: {$changed} subject(s) updated.");
    }

    public function updateRules(Request $request, TimetableSettingsService $service)
    {
        $data = $request->validate(['values' => ['array'], 'values.*' => ['string', 'max:120'], 'confirmed' => ['array'], 'confirmed.*' => ['string']]);
        $service->updateRules($data['values'] ?? [], $data['confirmed'] ?? [], $request->user());

        return back()->with('status', 'Timetable rules saved.');
    }

    private function back(AcademicYear $year, string $message)
    {
        return redirect()->route('registrar.timetable-settings.index', ['year' => $year->id])->with('status', $message);
    }
}
