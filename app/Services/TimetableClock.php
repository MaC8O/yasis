<?php

namespace App\Services;

use App\Models\AcademicYear;
use App\Models\BellSchedule;
use App\Models\BellSlot;
use App\Models\Section;
use App\Models\StaffProfile;
use App\Models\TeachingAssignment;
use App\Models\TimetableEntry;
use App\Models\TimetableVersion;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Timetable PR 2: when each placed period meets, and who teaches it, over a range of days. Bell times
 * come from the bell schedule the class's grade follows on each day (dated), the teacher from the
 * dated teaching assignment. A "segment" is one entry over the days where both stay the same:
 *
 *   ['teacher' => id, 'day' => 1-7, 'start' => 'HH:MM', 'end' => 'HH:MM', 'from' => Carbon, 'to' => Carbon,
 *    'section' => Section, 'entry' => TimetableEntry, 'version' => TimetableVersion]
 *
 * Teacher clashes compare segments: the same teacher, the same weekday, clock times that overlap and
 * date ranges that share at least one such weekday. Different bell schedules are compared by time, not
 * by period number. It also answers the history lookup: a class's periods on one date.
 */
class TimetableClock
{
    /** @var array<int, Collection<int, BellSchedule>> */
    private array $schedules = [];

    /** @var array<string, Collection<int, TeachingAssignment>> */
    private array $assignments = [];

    /** @var array<int, array{0: ?Carbon, 1: ?Carbon}> */
    private array $spans = [];

    /** @var array<int, ?string> */
    private array $names = [];

    /** A school year's first and last day; open ends are far away. */
    public function span(int $yearId): array
    {
        if (! array_key_exists($yearId, $this->spans)) {
            $year = AcademicYear::find($yearId);
            $this->spans[$yearId] = $year ? SchoolYearPlanningService::range($year) : [null, null];
        }
        [$start, $end] = $this->spans[$yearId] + [null, null];

        return [$start?->copy()->startOfDay() ?? Carbon::create(1900, 1, 1), $end?->copy()->startOfDay() ?? Carbon::create(2999, 12, 31)];
    }

    /** The bell schedule a grade follows on the date (cached per year). */
    public function scheduleOn(int $yearId, ?int $gradeLevelId, Carbon $date): ?BellSchedule
    {
        $this->schedules[$yearId] ??= BellSchedule::with(['gradeLevels', 'slots'])->where('academic_year_id', $yearId)->orderByDesc('effective_from')->get();
        $inEffect = $this->schedules[$yearId]->filter(fn (BellSchedule $s) => $s->effective_from->lte($date) && (! $s->effective_until || $s->effective_until->gte($date)));

        return ($gradeLevelId ? $inEffect->first(fn (BellSchedule $s) => $s->gradeLevels->contains('id', $gradeLevelId)) : null)
            ?? $inEffect->first(fn (BellSchedule $s) => $s->gradeLevels->isEmpty());
    }

    /** The schedule's period row for the day and number, or null if that period doesn't meet that day. */
    public static function slot(?BellSchedule $schedule, int $day, int $period): ?BellSlot
    {
        return $schedule?->slots->first(fn (BellSlot $s) => $s->kind === 'period' && $s->period_number === $period && (! $s->days || in_array($day, array_map('intval', $s->days), true)));
    }

    /** The schedule's rows that meet on the day, in order. */
    public static function rowsOn(?BellSchedule $schedule, int $day): Collection
    {
        return $schedule ? $schedule->slots->filter(fn (BellSlot $s) => ! $s->days || in_array($day, array_map('intval', $s->days), true))->values() : collect();
    }

    /** Who teaches the subject in the class on the date: the latest assignment started by then and not ended before. */
    public function teacherOn(int $sectionId, int $subjectId, Carbon $date): ?int
    {
        foreach ($this->assignmentRanges($sectionId, $subjectId) as [$teacher, $from, $to]) {
            if ($from->lte($date) && $to->gte($date)) {
                return $teacher;
            }
        }

        return null;
    }

    public function teacherName(?int $teacherId): string
    {
        if (! $teacherId) {
            return 'No teacher';
        }
        if (! array_key_exists($teacherId, $this->names)) {
            $this->names[$teacherId] = StaffProfile::with('user')->find($teacherId)?->user?->name;
        }

        return $this->names[$teacherId] ?? 'A teacher';
    }

    /** Forget cached assignments (after one is written in the same request). */
    public function forgetAssignments(): void
    {
        $this->assignments = [];
    }

    /**
     * The entries' segments from $from to $to (both days included), within the version's own dates.
     *
     * @param  iterable<TimetableEntry>  $entries
     * @return list<array<string, mixed>>
     */
    public function segments(TimetableVersion $version, iterable $entries, Carbon $from, Carbon $to): array
    {
        $section = $version->relationLoaded('section') ? $version->section : $version->section()->first();
        [, $yearEnd] = $this->span($section->academic_year_id);
        $from = $from->copy()->max($version->effective_from ?? $from);
        $to = $to->copy()->min($version->effective_until ?? $yearEnd)->min($yearEnd);
        if ($from->gt($to)) {
            return [];
        }
        $out = [];
        foreach ($this->bellRanges($section, $from, $to) as [$schedule, $bFrom, $bTo]) {
            foreach ($entries as $entry) {
                $slot = self::slot($schedule, $entry->day, $entry->period_number);
                if (! $slot) {
                    continue;
                }
                foreach ($this->assignmentRanges($section->id, $entry->subject_id) as [$teacher, $aFrom, $aTo]) {
                    $sFrom = $bFrom->copy()->max($aFrom);
                    $sTo = $bTo->copy()->min($aTo);
                    if ($sFrom->lte($sTo) && self::meets($entry->day, $sFrom, $sTo)) {
                        $out[] = ['teacher' => $teacher, 'day' => $entry->day, 'start' => $slot->start(), 'end' => $slot->end(), 'from' => $sFrom, 'to' => $sTo,
                            'section' => $section, 'entry' => $entry, 'version' => $version];
                    }
                }
            }
        }

        return $out;
    }

    /**
     * Published periods of other classes from $from to $to.
     *
     * @return list<array<string, mixed>>
     */
    public function publishedSegments(Carbon $from, Carbon $to, array $exceptSectionIds = [], ?int $teacherId = null): array
    {
        $out = [];
        $versions = TimetableVersion::with(['section', 'entries'])->inForceFrom($from)->whereDate('effective_from', '<=', $to->toDateString())
            ->when($exceptSectionIds, fn ($q) => $q->whereNotIn('section_id', $exceptSectionIds))->get();
        foreach ($versions as $version) {
            foreach ($this->segments($version, $version->entries, $from, $to) as $segment) {
                if ($teacherId === null || $segment['teacher'] === $teacherId) {
                    $out[] = $segment;
                }
            }
        }

        return $out;
    }

    /**
     * Drafts of other classes, as if they took effect from $from.
     *
     * @return list<array<string, mixed>>
     */
    public function draftSegments(Carbon $from, Carbon $to, array $exceptSectionIds = []): array
    {
        $out = [];
        foreach (TimetableVersion::with(['section', 'entries'])->where('status', 'draft')->whereNotIn('section_id', $exceptSectionIds)->get() as $version) {
            array_push($out, ...$this->segments($version, $version->entries, $from, $to));
        }

        return $out;
    }

    /**
     * Each pair of $mine and $others where one teacher is in two places at once.
     *
     * @return list<array{0: array, 1: array}>
     */
    public static function clashes(array $mine, array $others): array
    {
        $found = [];
        $seen = [];
        foreach ($mine as $a) {
            foreach ($others as $b) {
                if ($a['teacher'] === null || $a['teacher'] !== $b['teacher'] || $a['day'] !== $b['day'] || self::same($a['entry'], $b['entry'])) {
                    continue;
                }
                if (! ($a['start'] < $b['end'] && $b['start'] < $a['end'])) {
                    continue;
                }
                $oFrom = $a['from']->copy()->max($b['from']);
                $oTo = $a['to']->copy()->min($b['to']);
                if ($oFrom->gt($oTo) || ! self::meets($a['day'], $oFrom, $oTo)) {
                    continue;
                }
                $key = implode('-', array_merge([$a['teacher']], collect([$a['entry']->id ?? spl_object_id($a['entry']), $b['entry']->id ?? spl_object_id($b['entry'])])->sort()->all()));
                if (isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                $found[] = [$a, $b, $oFrom];
            }
        }

        return $found;
    }

    private static function same(TimetableEntry $a, TimetableEntry $b): bool
    {
        return $a === $b || ($a->id !== null && $a->id === $b->id);
    }

    /**
     * What a teaching assignment from a date would clash with in published timetables: the class's
     * periods of the subject (from the date, with the assignments as they now stand) against every
     * other published period of the same teacher.
     *
     * @return list<string>
     */
    public function assignmentClashes(Section $section, int $subjectId, int $teacherId, Carbon $from): array
    {
        $this->forgetAssignments();
        $far = Carbon::create(2999, 12, 31);
        $mine = [];
        foreach (TimetableVersion::with(['section', 'entries' => fn ($q) => $q->where('subject_id', $subjectId)->with('subject')])
            ->where('section_id', $section->id)->inForceFrom($from)->get() as $version) {
            foreach ($this->segments($version, $version->entries, $from, $far) as $segment) {
                if ($segment['teacher'] === $teacherId) {
                    $mine[] = $segment;
                }
            }
        }
        if ($mine === []) {
            return [];
        }
        $others = $this->publishedSegments($from, $far, [], $teacherId);
        foreach ($others as $o) {
            $o['entry']->loadMissing('subject');
        }

        return array_values(array_unique(array_map(fn ($c) => "{$c[0]['section']->name} ".($c[0]['entry']->subject?->name ?? '')
            .' on '.(BellSlot::DAY_NAMES[$c[0]['day']] ?? $c[0]['day'])." {$c[0]['start']}-{$c[0]['end']}: ".$this->describe($c),
            self::clashes($mine, $others))));
    }

    /** "Ms Thida already teaches Grade 9-B Mathematics on Tue 08:00-08:45 (from 3 Mar 2027)." */
    public function describe(array $clash, string $prefix = ''): string
    {
        [$a, $b, $from] = $clash;

        return $prefix.$this->teacherName($a['teacher'])." already teaches {$b['section']->name} ".($b['entry']->subject?->name ?? 'a subject')
            .' on '.(BellSlot::DAY_NAMES[$b['day']] ?? $b['day'])." {$b['start']}-{$b['end']}"
            .($b['version']->isDraft() ? ' in its draft' : '').' (from '.$from->format('j M Y').').';
    }

    /**
     * The class's periods on one date: the version in force, and for each entry its bell row and teacher.
     *
     * @return array{version: ?TimetableVersion, schedule: ?BellSchedule, periods: list<array<string, mixed>>}
     */
    public function on(Section $section, Carbon|string $date): array
    {
        $date = Carbon::parse($date)->startOfDay();
        $version = TimetableVersion::with('entries.subject')->where('section_id', $section->id)->on($date)->orderByDesc('effective_from')->first();

        return ['version' => $version] + $this->resolve($section, $version, $date);
    }

    /**
     * A version's entries as they meet on the date (bell row, teacher); entries whose period doesn't
     * meet then are skipped (rule 3: they are listed by the check at publish instead).
     */
    public function resolve(Section $section, ?TimetableVersion $version, Carbon $date): array
    {
        $schedule = $this->scheduleOn($section->academic_year_id, $section->grade_level_id, $date);
        $periods = [];
        foreach ($version?->entries ?? [] as $entry) {
            $slot = self::slot($schedule, $entry->day, $entry->period_number);
            if ($slot) {
                $teacher = $this->teacherOn($section->id, $entry->subject_id, $date);
                $periods[] = ['entry' => $entry, 'slot' => $slot, 'teacher_id' => $teacher, 'teacher' => $teacher ? $this->teacherName($teacher) : null];
            }
        }

        return ['schedule' => $schedule, 'periods' => $periods];
    }

    /** True when the weekday falls on at least one date from $from to $to. */
    public static function meets(int $day, Carbon $from, Carbon $to): bool
    {
        if ($from->diffInDays($to) >= 6) {
            return true;
        }
        for ($d = $from->copy(); $d->lte($to); $d->addDay()) {
            if ($d->dayOfWeekIso === $day) {
                return true;
            }
        }

        return false;
    }

    /**
     * The days from $from to $to split where the class's bell schedule changes.
     *
     * @return list<array{0: ?BellSchedule, 1: Carbon, 2: Carbon}>
     */
    private function bellRanges(Section $section, Carbon $from, Carbon $to): array
    {
        $this->scheduleOn($section->academic_year_id, null, $from);
        $cuts = collect([$from->copy()]);
        foreach ($this->schedules[$section->academic_year_id] as $s) {
            foreach ([$s->effective_from, $s->effective_until?->copy()->addDay()] as $d) {
                if ($d && $d->gt($from) && $d->lte($to)) {
                    $cuts->push($d->copy()->startOfDay());
                }
            }
        }
        $cuts = $cuts->unique(fn ($d) => $d->toDateString())->sortBy(fn ($d) => $d->toDateString())->values();
        $ranges = [];
        foreach ($cuts as $i => $start) {
            $end = isset($cuts[$i + 1]) ? $cuts[$i + 1]->copy()->subDay() : $to->copy();
            $ranges[] = [$this->scheduleOn($section->academic_year_id, $section->grade_level_id, $start), $start, $end];
        }

        return $ranges;
    }

    /**
     * Each teacher of the class and subject with the days they teach it: from the assignment's start to
     * its end, or the day before the next one starts (a change of teacher ends one and starts the next
     * on the same day; the new one takes that day).
     *
     * @return list<array{0: int, 1: Carbon, 2: Carbon}>
     */
    private function assignmentRanges(int $sectionId, int $subjectId): array
    {
        $key = "{$sectionId}-{$subjectId}";
        $this->assignments[$key] ??= TeachingAssignment::where('section_id', $sectionId)->where('subject_id', $subjectId)->orderBy('starts_on')->orderBy('id')->get();
        $rows = $this->assignments[$key]->values();
        $ranges = [];
        foreach ($rows as $i => $a) {
            $to = $a->ended_on?->copy() ?? Carbon::create(2999, 12, 31);
            if (isset($rows[$i + 1])) {
                $to = $to->min($rows[$i + 1]->starts_on->copy()->subDay());
            }
            if ($a->starts_on->lte($to)) {
                $ranges[] = [(int) $a->teacher_id, $a->starts_on->copy()->startOfDay(), $to->startOfDay()];
            }
        }

        return $ranges;
    }
}
