<?php

namespace App\Services;

use App\Models\BellSlot;
use App\Models\Section;
use App\Models\StaffProfile;
use App\Models\StudentTrack;
use App\Models\Subject;
use App\Models\TimetableVersion;
use App\Support\SubjectPalette;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Timetable PR 3: the timetable as people read it. One shape for every view, so one Blade component
 * draws them all:
 *
 *   ['days' => [ ['date' => Carbon, 'name' => 'Mon', 'closed' => ?string, 'today' => bool] ... ],
 *    'rows' => [ ['key' => string, 'label' => string, 'time' => ?string] ... ],
 *    'cells' => [rowKey => [date => [items]]]]
 *
 * Each item: kind (period / break), title, detail, time (set when it differs from the row's), style.
 *
 * Every day is worked out on its own date: the timetable version in force that day, the bell schedule
 * the class's grade follows that day (its division's, its grade's, or the whole school's), and the
 * teacher assigned that day. A day the calendar closes (Holiday, Term Break) shows "No school"; a day
 * the school doesn't meet isn't shown.
 */
class TimetableWeek
{
    public function __construct(private TimetableClock $clock, private SchoolDays $schoolDays) {}

    /** Monday of the date's week. */
    public static function weekOf(Carbon|string|null $date): Carbon
    {
        return Carbon::parse($date ?: today())->startOfDay()->startOfWeek(Carbon::MONDAY);
    }

    /** The school days of the week, each with its "No school" reason. */
    public function days(Carbon $monday): array
    {
        $sunday = $monday->copy()->addDays(6);
        $closed = $this->schoolDays->closedOn($monday, $sunday);
        $days = [];
        foreach (SchoolDays::weekDays() as $iso) {
            $date = $monday->copy()->addDays($iso - 1);
            $days[] = ['date' => $date, 'iso' => $iso, 'name' => BellSlot::DAY_NAMES[$iso], 'closed' => $closed[$date->toDateString()] ?? null, 'today' => $date->isToday()];
        }

        return $days;
    }

    /**
     * A class's week. $track keeps only the subjects for everyone and that track's (a Grade 10-12
     * student); $draft shows the draft instead of the published timetable (leaders, L28); $teachers
     * false leaves the teacher's name out (families, when L31 says no).
     */
    public function forSection(Section $section, Carbon $monday, ?string $track = null, ?TimetableVersion $draft = null, bool $teachers = true): array
    {
        $days = $this->days($monday);
        $rows = [];
        $cells = [];
        $only = $this->timetableOnly();
        $effective = [];
        foreach ($days as $day) {
            if ($day['closed']) {
                continue;
            }
            $date = $day['date'];
            $resolved = $draft ? ['version' => $draft] + $this->clock->resolve($section, $draft->loadMissing('entries.subject'), $date) : $this->clock->on($section, $date);
            if ($resolved['version']?->effective_from) {
                $effective[] = $resolved['version']->effective_from->toDateString();
            }
            $seen = [];
            foreach (TimetableClock::rowsOn($resolved['schedule'], $day['iso']) as $slot) {
                // Two breaks of the same name in a day are two rows (the first, the second...).
                $key = $slot->kind === 'period' ? 'p'.$slot->period_number : $slot->kind.'|'.$slot->name().'|'.($seen[$slot->name()] = ($seen[$slot->name()] ?? 0) + 1);
                $rows[$key] ??= ['key' => $key, 'label' => $slot->name(), 'time' => $slot->start().'-'.$slot->end(), 'start' => $slot->start()];
                $time = $slot->start().'-'.$slot->end();
                $differs = $time !== $rows[$key]['time'] ? $time : null;
                if ($slot->kind !== 'period') {
                    $cells[$key][$date->toDateString()] = [['kind' => 'break', 'title' => $slot->name(), 'detail' => null, 'time' => $differs, 'style' => null]];

                    continue;
                }
                $items = [];
                foreach ($resolved['periods'] as $p) {
                    $e = $p['entry'];
                    if ($e->day !== $day['iso'] || $p['slot']->id !== $slot->id || ($track && $e->track && $e->track !== $track)) {
                        continue;
                    }
                    $teacher = ! $teachers || in_array($e->subject_id, $only, true) ? null : ($p['teacher'] ?? 'No teacher assigned');
                    $items[] = ['kind' => 'period', 'title' => ($e->subject?->name ?? 'Subject').($e->track ? ' ('.ucfirst($e->track).')' : ''),
                        'detail' => implode(' · ', array_filter([$teacher, $e->room ?: $section->home_room])), 'time' => $differs,
                        'style' => SubjectPalette::style($e->subject?->colour), 'subject_id' => $e->subject_id, 'joins' => (bool) $e->joins_previous];
                }
                $cells[$key][$date->toDateString()] = $items;
            }
        }

        return ['days' => $days, 'rows' => $this->ordered($rows), 'cells' => $cells, 'effective' => $effective ? max($effective) : null];
    }

    /**
     * A teacher's week: every period they teach (published timetables, the teacher on each day's
     * assignments), and the breaks of the classes they teach that day. When those classes follow
     * different times (divisions), each break says whose it is.
     */
    public function forTeacher(StaffProfile $teacher, Carbon $monday): array
    {
        $days = $this->days($monday);
        $rows = [];
        $cells = [];
        $sections = Section::with('gradeLevel.division')->whereHas('academicYear', fn ($q) => $q->where('is_active', true))->active()->orderByGradeLevel()->get();
        $effective = [];
        foreach ($days as $day) {
            if ($day['closed']) {
                continue;
            }
            $date = $day['date'];
            $items = [];
            $breaks = [];
            foreach ($sections as $section) {
                $resolved = $this->clock->on($section, $date);
                // on() lists the whole version; keep this weekday's periods.
                $mine = array_filter($resolved['periods'], fn ($p) => $p['entry']->day === $day['iso'] && $p['teacher_id'] === $teacher->id);
                if ($mine && $resolved['version']?->effective_from) {
                    $effective[] = $resolved['version']->effective_from->toDateString();
                }
                foreach ($mine as $p) {
                    $e = $p['entry'];
                    $items[] = ['kind' => 'period', 'start' => $p['slot']->start(), 'end' => $p['slot']->end(),
                        'title' => ($e->subject?->name ?? 'Subject').($e->track ? ' ('.ucfirst($e->track).')' : ''),
                        'detail' => implode(' · ', array_filter([$section->name, $p['slot']->name(), $e->room ?: $section->home_room])),
                        'style' => SubjectPalette::style($e->subject?->colour), 'subject_id' => $e->subject_id,
                        'joins' => (bool) $e->joins_previous, 'section_id' => $section->id, 'period' => $p['slot']->period_number];
                }
                if ($mine && $resolved['schedule']) {
                    foreach (TimetableClock::rowsOn($resolved['schedule'], $day['iso'])->where('kind', '!=', 'period') as $slot) {
                        $owner = $section->gradeLevel?->division?->name ?? $resolved['schedule']->name;
                        $breaks[$slot->name().'|'.$slot->start().'|'.$slot->end()][$owner] = $slot;
                    }
                }
            }
            $owners = collect($breaks)->flatMap(fn ($o) => array_keys($o))->unique();
            $timesDiffer = collect($breaks)->groupBy(fn ($o, $k) => explode('|', $k)[0])->contains(fn ($g) => $g->count() > 1);
            foreach ($breaks as $key => $byOwner) {
                [$name, $start, $end] = explode('|', $key);
                $whose = $timesDiffer && $owners->count() > 1 ? implode(', ', array_keys($byOwner)) : null;
                $items[] = ['kind' => 'break', 'start' => $start, 'end' => $end, 'title' => $name, 'detail' => $whose, 'style' => null];
            }
            foreach ($items as $item) {
                $key = $item['start'].'-'.$item['end'];
                $rows[$key] ??= ['key' => $key, 'label' => $key, 'time' => null, 'start' => $item['start']];
                $cells[$key][$date->toDateString()][] = $item + ['time' => null];
            }
        }

        return ['days' => $days, 'rows' => $this->ordered($rows), 'cells' => $cells, 'effective' => $effective ? max($effective) : null];
    }

    /**
     * The whole school on one day, one table per bell schedule in use: classes down, that schedule's
     * rows across. Each class says whether a draft is waiting.
     *
     * @return array{closed: ?string, meets: bool, groups: list<array<string, mixed>>}
     */
    public function forDay(Carbon $date, int $yearId): array
    {
        $date = $date->copy()->startOfDay();
        $closed = $this->schoolDays->closedOn($date, $date)[$date->toDateString()] ?? null;
        $meets = in_array($date->dayOfWeekIso, SchoolDays::weekDays(), true);
        $groups = [];
        if ($closed || ! $meets) {
            return ['closed' => $closed, 'meets' => $meets, 'groups' => []];
        }
        $only = $this->timetableOnly();
        $drafts = \App\Models\TimetableRule::allows('leaders_see_drafts') ? TimetableVersion::where('status', 'draft')->pluck('section_id')->all() : [];
        $sections = Section::with('gradeLevel')->where('academic_year_id', $yearId)->active()->orderByGradeLevel()->get();
        foreach ($sections as $section) {
            $resolved = $this->clock->on($section, $date);
            $schedule = $resolved['schedule'];
            $gkey = $schedule?->id ?? 0;
            $groups[$gkey] ??= ['schedule' => $schedule, 'rows' => TimetableClock::rowsOn($schedule, $date->dayOfWeekIso), 'classes' => []];
            $cells = [];
            foreach ($resolved['periods'] as $p) {
                $e = $p['entry'];
                if ($e->day !== $date->dayOfWeekIso) {
                    continue;
                }
                $cells[$p['slot']->id][] = ['title' => ($e->subject?->name ?? 'Subject').($e->track ? ' ('.ucfirst($e->track).')' : ''),
                    'detail' => in_array($e->subject_id, $only, true) ? null : ($p['teacher'] ?? 'No teacher assigned'),
                    'style' => SubjectPalette::style($e->subject?->colour)];
            }
            $groups[$gkey]['classes'][] = ['section' => $section, 'published' => (bool) $resolved['version'], 'draft' => in_array($section->id, $drafts, true), 'cells' => $cells];
        }

        return ['closed' => null, 'meets' => true, 'groups' => array_values($groups)];
    }

    /** The student's track in the class's year (Grades 10 to 12), or null. */
    public static function trackOf(int $studentId, Section $section): ?string
    {
        return StudentTrack::where('academic_year_id', $section->academic_year_id)->where('student_id', $studentId)->value('track');
    }

    /** @return list<int> */
    private function timetableOnly(): array
    {
        return Subject::where('timetable_only', true)->pluck('id')->all();
    }

    private function ordered(array $rows): array
    {
        uasort($rows, fn ($a, $b) => [$a['start'], $a['key']] <=> [$b['start'], $b['key']]);

        return array_values($rows);
    }
}
