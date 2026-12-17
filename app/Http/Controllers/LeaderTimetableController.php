<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\Section;
use App\Models\StaffProfile;
use App\Models\TimetableVersion;
use App\Services\TimetableClock;
use App\Services\TimetableWeek;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Timetable PR 3: the Principal's and the VP Academic's timetables, read-only. "Timetable on [date]"
 * picks the day: the whole school that day, one class's week, or one teacher's week. A class with an
 * unpublished draft says "Draft waiting", and the draft can be looked at (L28: leaders see drafts).
 */
class LeaderTimetableController extends Controller
{
    private TimetableWeek $weeks;

    public function callAction($method, $parameters)
    {
        $this->weeks = new TimetableWeek(app(TimetableClock::class), app(\App\Services\SchoolDays::class));

        return $this->{$method}(...array_values($parameters));
    }

    public function index(Request $request)
    {
        [$portal, $date, $year] = $this->context($request);
        // The class and teacher pickers send ?section= or ?teacher= here.
        if ($request->filled('section')) {
            return redirect()->route($portal.'.timetables.class', [Section::findOrFail($request->integer('section')), 'date' => $date->toDateString()]);
        }
        if ($request->filled('teacher')) {
            return redirect()->route($portal.'.timetables.teacher', [StaffProfile::findOrFail($request->integer('teacher')), 'date' => $date->toDateString()]);
        }

        return view('timetables.leaders.day', compact('portal', 'date', 'year') + [
            'day' => $year ? $this->weeks->forDay($date, $year->id) : null,
            'sections' => $this->sections($year),
            'teachers' => $this->teachers(),
        ]);
    }

    public function section(Request $request, Section $section)
    {
        [$portal, $date, $year] = $this->context($request);
        // L28: leaders see drafts only while the rule says so; otherwise only what is published.
        $draft = \App\Models\TimetableRule::allows('leaders_see_drafts')
            ? TimetableVersion::with('entries.subject')->where('section_id', $section->id)->where('status', 'draft')->first() : null;
        $showDraft = $draft && $request->boolean('draft');

        return view('timetables.leaders.section', compact('portal', 'date', 'year', 'section', 'draft', 'showDraft') + [
            'week' => $this->weeks->forSection($section, TimetableWeek::weekOf($date), null, $showDraft ? $draft : null),
            'sections' => $this->sections($year),
            'teachers' => $this->teachers(),
        ]);
    }

    public function teacher(Request $request, StaffProfile $staffProfile)
    {
        [$portal, $date, $year] = $this->context($request);
        abort_unless($staffProfile->user?->hasRole('teacher'), 404);

        return view('timetables.leaders.teacher', compact('portal', 'date', 'year') + [
            'teacher' => $staffProfile,
            'week' => $this->weeks->forTeacher($staffProfile, TimetableWeek::weekOf($date)),
            'sections' => $this->sections($year),
            'teachers' => $this->teachers(),
        ]);
    }

    /** @return array{0: string, 1: Carbon, 2: ?AcademicYear} */
    private function context(Request $request): array
    {
        $request->validate(['date' => ['nullable', 'date']]);
        $portal = $request->user()->hasRole('principal') ? 'principal' : 'vp_academic';

        return [$portal, Carbon::parse($request->query('date') ?: today())->startOfDay(), AcademicYear::where('is_active', true)->first()];
    }

    private function sections(?AcademicYear $year)
    {
        return $year ? Section::with('gradeLevel')->where('academic_year_id', $year->id)->active()->orderByGradeLevel()->get() : collect();
    }

    private function teachers()
    {
        return StaffProfile::with('user')->whereHas('user', fn ($q) => $q->role('teacher'))->get()->sortBy(fn ($s) => $s->user?->name)->values();
    }
}
