<?php

namespace App\Http\Controllers\Registrar;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Section;
use App\Models\TimetableEntry;
use App\Models\TimetableRule;
use App\Models\TimetableVersion;
use App\Services\SchoolDays;
use App\Services\TimetableBuilderService;
use App\Services\TimetableClock;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Timetable PR 2: Registrar → Timetables. The classes of a year with their timetable status, and one
 * class's grid: the draft to edit, the live timetable, any version, or the timetable on a date.
 */
class TimetableController extends Controller
{
    private TimetableBuilderService $builder;

    private TimetableClock $clock;

    /** Fresh services per request: a route keeps its controller, and the clock caches lookups. */
    public function callAction($method, $parameters)
    {
        $this->clock = app(TimetableClock::class);
        $this->builder = app(TimetableBuilderService::class, ['clock' => $this->clock]);

        return $this->{$method}(...array_values($parameters));
    }

    public function index(Request $request)
    {
        // Timetable PR 4: "Print a teacher's week" sends ?teacher= here.
        if ($request->filled('teacher')) {
            $request->validate(['teacher' => ['integer'], 'week' => ['nullable', 'date']]);

            return redirect()->route('registrar.timetables.teacher.pdf', [\App\Models\StaffProfile::findOrFail($request->integer('teacher')), 'week' => $request->query('week')]);
        }
        $years = AcademicYear::orderByDesc('year_label')->get();
        $year = $years->firstWhere('id', (int) $request->query('year')) ?? $years->firstWhere('is_active', true) ?? $years->first();
        $sections = $year ? Section::with('gradeLevel')->where('academic_year_id', $year->id)->active()->orderByGradeLevel()->get() : collect();
        $versions = TimetableVersion::whereIn('section_id', $sections->pluck('id'))->whereIn('status', ['draft', 'published'])->get()->groupBy('section_id');
        $rows = $sections->map(function (Section $section) use ($versions) {
            $draft = $versions->get($section->id, collect())->firstWhere('status', 'draft');
            $draft?->setRelation('section', $section);

            return [
                'section' => $section,
                'live' => $this->builder->live($section),
                'draft' => $draft,
                'problems' => $draft ? count($this->builder->check($draft, $this->builder->earliest($section))['problems']) : null,
            ];
        });

        $teachers = \App\Models\StaffProfile::with('user')->whereHas('user', fn ($q) => $q->role('teacher'))->get()->sortBy(fn ($s) => $s->user?->name)->values();

        return view('registrar.timetables.index', ['years' => $years, 'year' => $year, 'rows' => $rows, 'teachers' => $teachers]);
    }

    public function show(Request $request, Section $section)
    {
        $section->load('gradeLevel', 'academicYear');
        $draft = $this->builder->draft($section);
        $live = $this->builder->live($section);
        $history = TimetableVersion::with('publisher')->where('section_id', $section->id)->whereIn('status', ['published', 'withdrawn'])->orderByDesc('effective_from')->orderByDesc('id')->get();
        $editable = $this->builder->editable($section);

        // What to show: ?on=date (the timetable in force that day), ?version=id, else the draft, else the live one.
        $on = $request->query('on') ? rescue(fn () => Carbon::parse($request->query('on'))->startOfDay(), null, false) : null;
        if ($on) {
            $shown = TimetableVersion::with('entries.subject')->where('section_id', $section->id)->on($on)->first();
            $date = $on;
        } else {
            $shown = $request->query('version') ? $history->firstWhere('id', (int) $request->query('version')) : ($draft ?? $live);
            $date = $shown && ! $shown->isDraft() && $shown->status === 'published' ? $shown->effective_from->copy()->max(today())->min($shown->effective_until ?? today()->addYears(5)) : $this->builder->earliest($section);
            if ($shown && $shown->status === 'withdrawn') {
                $date = $shown->effective_from->copy();
            }
            $shown?->load('entries.subject');
        }
        $shown?->setRelation('section', $section);
        $isDraft = $shown?->isDraft() ?? false;
        $resolved = $this->clock->resolve($section, $shown, $date);
        $offerings = $this->builder->offerings($section);
        $entries = $shown?->entries ?? collect();

        return view('registrar.timetables.show', [
            'section' => $section,
            'draft' => $draft,
            'live' => $live,
            'shown' => $shown,
            'isDraft' => $isDraft,
            'canEdit' => $isDraft && $editable,
            'editable' => $editable,
            'date' => $date,
            'on' => $on,
            'schedule' => $resolved['schedule'],
            'periods' => collect($resolved['periods']),
            'entries' => $entries,
            'days' => SchoolDays::weekDays(),
            'offerings' => $offerings,
            'teachers' => $offerings->mapWithKeys(fn ($o) => [$o->subject_id => ($t = $this->clock->teacherOn($section->id, $o->subject_id, $date)) ? $this->clock->teacherName($t) : null]),
            'placed' => $entries->countBy('subject_id'),
            'moving' => $isDraft && $request->query('move') ? $entries->firstWhere('id', (int) $request->query('move')) : null,
            'check' => $isDraft ? $this->builder->check($shown, $this->builder->earliest($section)) : null,
            'earliest' => $this->builder->earliest($section),
            'history' => $history,
            'sources' => $editable && ! $draft ? $this->sources($section) : collect(),
            'rooms' => TimetableRule::value('rooms') !== 'none',
            'homeRooms' => TimetableRule::value('rooms') === 'home_room',
            'planned' => $offerings->mapWithKeys(fn ($o) => [$o->subject_id => $this->builder->planned($o, $section)]),
        ]);
    }

    public function startDraft(Request $request, Section $section)
    {
        $draft = $this->builder->startDraft($section, $request->user());

        return $this->toGrid($section, $draft->copied_from_version_id ? 'Draft started as a copy of the live timetable. Changes stay in the draft until you publish it.' : 'Empty draft started.');
    }

    public function copy(Request $request, Section $section)
    {
        $data = $request->validate(['source_version_id' => ['required', 'integer', 'exists:timetable_versions,id']], ['source_version_id.required' => 'Choose the class to copy from.']);
        [, $dropped] = $this->builder->copyFrom($section, TimetableVersion::findOrFail($data['source_version_id']), $request->user());

        return $this->toGrid($section, 'Draft started as a copy.'.($dropped ? " {$dropped} period(s) didn't fit this class (a subject outside its curriculum, or a day or period its bell schedule doesn't have) and were left out." : ''));
    }

    public function place(Request $request, Section $section)
    {
        $data = $request->validate([
            'day' => ['required', 'integer', 'between:1,7'], 'period' => ['required', 'integer', 'between:1,30'],
            'subject_id' => ['required', 'integer'], 'room' => ['nullable', 'string', 'max:40'],
        ], ['subject_id.required' => 'Choose a subject.']);
        $draft = $this->builder->draft($section) ?? abort(404);
        $warnings = $this->builder->place($draft, $data['day'], $data['period'], $data['subject_id'], $data['room'] ?? null, $request->user());

        return $this->toGrid($section, 'Period placed.', $warnings);
    }

    public function move(Request $request, TimetableEntry $entry)
    {
        $data = $request->validate(['day' => ['required', 'integer', 'between:1,7'], 'period' => ['required', 'integer', 'between:1,30']]);
        $warnings = $this->builder->move($entry, $data['day'], $data['period'], $request->user());

        return $this->toGrid($entry->version->section, 'Period moved.', $warnings);
    }

    public function double(Request $request, TimetableEntry $entry)
    {
        $warnings = $this->builder->makeDouble($entry, $request->user());

        return $this->toGrid($entry->version->section, 'Double period made.', $warnings);
    }

    public function split(Request $request, TimetableEntry $entry)
    {
        $this->builder->split($entry, $request->user());

        return $this->toGrid($entry->version->section, 'Double split into two periods.');
    }

    public function room(Request $request, TimetableEntry $entry)
    {
        $data = $request->validate(['room' => ['nullable', 'string', 'max:40']]);
        $this->builder->setRoom($entry, $data['room'] ?? null, $request->user());

        return $this->toGrid($entry->version->section, 'Room saved.');
    }

    public function remove(Request $request, TimetableEntry $entry)
    {
        $section = $entry->version->section;
        $this->builder->remove($entry, $request->user());

        return $this->toGrid($section, 'Period removed.');
    }

    public function publish(Request $request, Section $section)
    {
        $data = $request->validate(['effective_from' => ['required', 'date'], 'note' => ['nullable', 'string', 'max:255']], ['effective_from.required' => 'Say from which day the timetable takes effect.']);
        $draft = $this->builder->draft($section) ?? abort(404);
        $version = $this->builder->publish($draft, $data['effective_from'], $data['note'] ?? null, $request->user());

        return redirect()->route('registrar.timetables.show', $section)->with('status', "{$section->name}'s timetable is published from {$version->effective_from->format('j M Y')}. {$this->builder->noticesSent} notice(s) sent to its students, their guardians and its teachers.");
    }

    public function discard(Request $request, Section $section)
    {
        $draft = $this->builder->draft($section) ?? abort(404);
        $this->builder->discard($draft, $request->user());

        return redirect()->route('registrar.timetables.show', $section)->with('status', 'Draft discarded. The live timetable is unchanged.');
    }

    /**
     * Timetables to copy from (suggestion D): other classes this year and the classes of the year
     * before, each with its live timetable; last year's class of the same grade and letter first.
     */
    private function sources(Section $section)
    {
        $years = AcademicYear::orderBy('year_label')->get()->values();
        $i = $years->search(fn ($y) => $y->id === $section->academic_year_id);
        $last = $i ? $years[$i - 1] : null;
        $sections = Section::with('gradeLevel', 'academicYear')->whereIn('academic_year_id', array_filter([$section->academic_year_id, $last?->id]))
            ->whereKeyNot($section->id)->orderByGradeLevel()->get();

        return $sections->map(fn (Section $s) => ['section' => $s, 'version' => $this->builder->live($s), 'last_year' => $s->academic_year_id !== $section->academic_year_id,
            'match' => $last && $s->academic_year_id === $last->id && $s->grade_level_id === $section->grade_level_id && $s->letter === $section->letter])
            ->filter(fn ($row) => $row['version'])
            ->sortByDesc('match')->values();
    }

    private function toGrid(Section $section, string $message, array $warnings = [])
    {
        $redirect = redirect()->route('registrar.timetables.show', $section)->with('status', $message);

        return $warnings ? $redirect->with('warning', $warnings) : $redirect;
    }
}
