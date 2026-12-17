<?php

namespace App\Services;

use App\Exceptions\ActionRefused;
use App\Models\AcademicYear;
use App\Models\BellSchedule;
use App\Models\BellSlot;
use App\Models\GradeLevel;
use App\Models\SubjectOffering;
use App\Models\TimetableRule;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Timetable PR 1: the Registrar's settings behind the timetable. Bell schedules (whole school, or
 * some grades), the planned periods a week per subject, and the timetable rules. Every change is
 * audited; schedules are dated, so a change to one already in effect starts from a date.
 *
 * The edit rule: a schedule not yet in effect, or a change from the day it starts, is edited in place;
 * a change from a later day ends the schedule the day before and starts a new one from that day.
 * Changes take effect from today or later unless the school allows past dates (L29).
 */
class TimetableSettingsService
{
    public function __construct(private AuditService $audit) {}

    /** A year's first and last day (its own dates, else its terms'), or null. */
    public static function yearSpan(AcademicYear $year): array
    {
        return SchoolYearPlanningService::range($year);
    }

    /** The whole-school schedule a year starts with: the defaults, flagged L23, L24 and L26. */
    public function startDefaults(AcademicYear $year, User $actor): BellSchedule
    {
        return DB::transaction(function () use ($year, $actor) {
            if (BellSchedule::where('academic_year_id', $year->id)->exists()) {
                throw new ActionRefused("{$year->year_label} already has a bell schedule.");
            }
            [$start] = self::yearSpan($year);
            $schedule = BellSchedule::create([
                'academic_year_id' => $year->id, 'name' => 'Whole school', 'effective_from' => ($start ?? now())->toDateString(),
                'pending_question' => BellSchedule::DEFAULT_QUESTIONS, 'created_by' => $actor->id,
            ]);
            $period = 0;
            foreach (BellSchedule::DEFAULT_SLOTS as $i => $row) {
                [$kind, $from, $to] = $row;
                $schedule->slots()->create(['sequence' => $i + 1, 'kind' => $kind, 'period_number' => $kind === 'period' ? ++$period : null, 'starts_at' => $from, 'ends_at' => $to, 'days' => $row[3] ?? null]);
            }
            $this->audit->log($actor, 'Set up bell schedule', 'BellSchedule', $schedule->id, [
                'year' => $year->year_label, 'schedule' => $schedule->name, 'from' => $schedule->effective_from->toDateString(),
                'changes' => $this->slotLines(collect(), $schedule->slots()->get()),
            ]);

            return $schedule;
        });
    }

    /**
     * Saves a schedule's rows from a date: in place when the date is the day it starts, else as a new
     * version from that date. $confirmed clears its questions.
     *
     * @param  list<array<string, mixed>>  $rows
     */
    public function saveSchedule(BellSchedule $schedule, array $rows, string $from, bool $confirmed, User $actor): BellSchedule
    {
        return DB::transaction(function () use ($schedule, $rows, $from, $confirmed, $actor) {
            $schedule = BellSchedule::with(['gradeLevels', 'slots', 'academicYear'])->lockForUpdate()->findOrFail($schedule->id);
            if ($schedule->effective_until) {
                throw new ActionRefused("This version of {$schedule->name} ended on {$schedule->effective_until->format('j M Y')}. Change the one in effect now.");
            }
            $date = Carbon::parse($from)->startOfDay();
            $this->checkDate($schedule->academicYear, $date, $schedule->effective_from);
            $slots = $this->cleanRows($rows);
            $before = $schedule->slots;
            $lines = $this->slotLines($before, collect($slots)->map(fn ($s) => new BellSlot($s)));
            $flags = $schedule->pending_question;
            $clearFlags = $confirmed && $flags;
            if ($lines === [] && ! $clearFlags) {
                throw new ActionRefused('Nothing was changed.');
            }

            $inPlace = $date->equalTo($schedule->effective_from);
            $target = $schedule;
            if (! $inPlace) {
                $schedule->update(['effective_until' => $date->copy()->subDay()->toDateString()]);
                $target = BellSchedule::create([
                    'academic_year_id' => $schedule->academic_year_id, 'division_id' => $schedule->division_id, 'name' => $schedule->name, 'effective_from' => $date->toDateString(),
                    'replaces_id' => $schedule->id, 'pending_question' => $schedule->pending_question, 'created_by' => $actor->id,
                ]);
                $target->gradeLevels()->sync($schedule->gradeLevels->pluck('id'));
            }
            if ($clearFlags) {
                $target->update(['pending_question' => null]);
            }
            if ($lines !== [] || ! $inPlace) {
                $target->slots()->delete();
                foreach ($slots as $slot) {
                    $target->slots()->create($slot);
                }
            }

            $this->audit->log($actor, 'Updated bell schedule', 'BellSchedule', $target->id, array_filter([
                'year' => $schedule->academicYear->year_label, 'schedule' => $schedule->name, 'from' => $date->toDateString(),
                'version' => $inPlace ? 'edited in place' : "new version, replacing #{$schedule->id}",
                'confirmed' => $clearFlags ? $flags : null,
                'changes' => $lines ?: null,
            ]));

            return $target->fresh();
        });
    }

    /** A schedule for some grades from a date, starting as a copy of the whole school's then. */
    public function addGradeSchedule(AcademicYear $year, string $name, array $gradeIds, string $from, User $actor): BellSchedule
    {
        return DB::transaction(function () use ($year, $name, $gradeIds, $from, $actor) {
            $date = Carbon::parse($from)->startOfDay();
            $whole = BellSchedule::with(['gradeLevels', 'slots'])->where('academic_year_id', $year->id)->on($date)->get()->first(fn ($s) => $s->isWholeSchool());
            if (! $whole) {
                throw new ActionRefused("{$year->year_label} has no whole-school bell schedule on {$date->format('j M Y')}. Start it from the defaults first.");
            }
            $this->checkDate($year, $date, null);
            $this->checkGrades($year, $gradeIds, $date, null);
            $schedule = BellSchedule::create([
                'academic_year_id' => $year->id, 'name' => trim($name), 'effective_from' => $date->toDateString(),
                'pending_question' => $whole->pending_question, 'created_by' => $actor->id,
            ]);
            $schedule->gradeLevels()->sync($gradeIds);
            foreach ($whole->slots as $slot) {
                $schedule->slots()->create($slot->only(['sequence', 'kind', 'period_number', 'label', 'starts_at', 'ends_at', 'days']));
            }
            $grades = GradeLevel::whereIn('id', $gradeIds)->ordered()->pluck('name')->all();
            $this->audit->log($actor, 'Added grade bell schedule', 'BellSchedule', $schedule->id, [
                'year' => $year->year_label, 'schedule' => $schedule->name, 'grades' => $grades, 'from' => $date->toDateString(),
            ]);

            return $schedule;
        });
    }

    /**
     * A grade schedule stops from a date (its grades go back to the whole school's). One that hasn't
     * started by then is removed; a change not yet in effect is cancelled, bringing back the version
     * it replaced.
     */
    public function endSchedule(BellSchedule $schedule, string $from, User $actor): void
    {
        DB::transaction(function () use ($schedule, $from, $actor) {
            $schedule = BellSchedule::with(['gradeLevels', 'academicYear'])->lockForUpdate()->findOrFail($schedule->id);
            $date = Carbon::parse($from)->startOfDay();
            if ($schedule->effective_until) {
                throw new ActionRefused("This version of {$schedule->name} has already ended.");
            }
            if ($schedule->isWholeSchool() && ! $schedule->replaces_id) {
                throw new ActionRefused('The whole-school schedule stays; change its times instead.');
            }
            $this->checkDate($schedule->academicYear, $date, null);
            $details = ['year' => $schedule->academicYear->year_label, 'schedule' => $schedule->name, 'from' => $date->toDateString()];
            if ($date->lte($schedule->effective_from)) {
                if ($schedule->replaces_id) {
                    BellSchedule::whereKey($schedule->replaces_id)->update(['effective_until' => null]);
                }
                $this->audit->log($actor, $schedule->replaces_id ? 'Cancelled upcoming bell schedule change' : ($schedule->division_id ? 'Removed division bell schedule' : 'Removed grade bell schedule'), 'BellSchedule', $schedule->id, $details);
                $schedule->delete();

                return;
            }
            if ($schedule->isWholeSchool()) {
                throw new ActionRefused('The whole-school schedule stays; change its times instead.');
            }
            $schedule->update(['effective_until' => $date->copy()->subDay()->toDateString()]);
            $this->audit->log($actor, $schedule->division_id ? 'Ended division bell schedule' : 'Ended grade bell schedule', 'BellSchedule', $schedule->id, $details);
        });
    }

    /**
     * The planned periods a week for one grade: the grade's number for every subject ($gradeValue; false
     * leaves it as it is), and any subject's own number (L25; a subject with neither isn't planned yet).
     *
     * @param  array<int, int|string|null>  $values  subject offering id => periods
     */
    public function savePeriodsPerWeek(GradeLevel $grade, array $values, User $actor, int|null|false $gradeValue = false): int
    {
        return DB::transaction(function () use ($grade, $values, $actor, $gradeValue) {
            $changes = [];
            $grade = GradeLevel::lockForUpdate()->findOrFail($grade->id);
            if ($gradeValue !== false && $gradeValue !== $grade->periods_per_week) {
                $changes[] = ['label' => "{$grade->name}: every subject", 'from' => $grade->periods_per_week, 'to' => $gradeValue];
                $grade->forceFill(['periods_per_week' => $gradeValue])->save();
            }
            foreach (SubjectOffering::with('subject')->where('grade_level_id', $grade->id)->active()->ordered()->lockForUpdate()->get() as $offering) {
                if (! array_key_exists($offering->id, $values)) {
                    continue;
                }
                $new = $values[$offering->id] === null || $values[$offering->id] === '' ? null : (int) $values[$offering->id];
                if ($new !== $offering->periods_per_week) {
                    $changes[] = ['label' => "{$grade->name}: ".($offering->report_label ?: $offering->subject?->name), 'from' => $offering->periods_per_week, 'to' => $new];
                    $offering->forceFill(['periods_per_week' => $new])->save();
                }
            }
            if ($changes === []) {
                throw new ActionRefused('Nothing was changed.');
            }
            $this->audit->log($actor, 'Updated periods per week', 'TimetableRule', null, ['grade' => $grade->name, 'changes' => $changes]);

            return count($changes);
        });
    }

    /** @param  array<string, string>  $values  key => value; $confirmed lists keys the school has confirmed */
    public function updateRules(array $values, array $confirmed, User $actor): void
    {
        DB::transaction(function () use ($values, $confirmed, $actor) {
            $changes = [];
            foreach (TimetableRule::lockForUpdate()->get() as $rule) {
                if (array_key_exists($rule->key, $values) && array_key_exists($values[$rule->key], TimetableRule::RULES[$rule->key][1] ?? [])) {
                    $rule->value = $values[$rule->key];
                }
                if (in_array($rule->key, $confirmed, true)) {
                    $rule->pending_question = null;
                }
                if ($rule->isDirty()) {
                    foreach ($rule->getDirty() as $field => $to) {
                        if ($field !== 'updated_at') {
                            $changes[] = ['field' => "{$rule->key} {$field}", 'from' => $rule->getOriginal($field), 'to' => $to];
                        }
                    }
                    $rule->save();
                }
            }
            if ($changes === []) {
                throw new ActionRefused('Nothing was changed.');
            }
            $this->audit->log($actor, 'Updated timetable rules', 'TimetableRule', null, ['changes' => $changes]);
        });
    }

    /**
     * The form's rows as slots: in time order, numbered, every problem listed at once.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    public function cleanRows(array $rows): array
    {
        $schoolDays = SchoolDays::weekDays();
        $dayNames = fn (array $days) => implode(', ', array_map(fn ($d) => BellSlot::DAY_NAMES[$d] ?? $d, $days));
        $problems = [];
        $slots = [];
        foreach (array_values($rows) as $i => $row) {
            $n = $i + 1;
            $kind = (string) ($row['kind'] ?? '');
            $start = trim((string) ($row['starts_at'] ?? ''));
            $end = trim((string) ($row['ends_at'] ?? ''));
            if ($kind === '' && $start === '' && $end === '') {
                continue; // a blank row the form offered
            }
            if (! array_key_exists($kind, BellSchedule::KINDS)) {
                $problems[] = "Row {$n}: choose period, break, lunch or assembly.";

                continue;
            }
            if (! preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $start) || ! preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $end)) {
                $problems[] = "Row {$n}: give a start and an end time (for example 08:00 and 08:45).";

                continue;
            }
            $days = array_values(array_unique(array_map('intval', array_filter((array) ($row['days'] ?? []), fn ($d) => $d !== '' && $d !== null))));
            sort($days);
            $outside = array_diff($days, $schoolDays);
            if ($outside) {
                $problems[] = "Row {$n} applies to {$dayNames($outside)}, but the school meets {$dayNames($schoolDays)}.";
            }
            $number = ($row['period_number'] ?? '') === '' || $row['period_number'] === null ? null : (int) $row['period_number'];
            $slots[] = [
                'kind' => $kind, 'period_number' => $kind === 'period' ? $number : null,
                'label' => trim((string) ($row['label'] ?? '')) ?: null, 'starts_at' => $start, 'ends_at' => $end,
                'days' => $days && $days !== $schoolDays ? $days : null, '_row' => $n,
            ];
        }
        usort($slots, fn ($a, $b) => [$a['starts_at'], $a['_row']] <=> [$b['starts_at'], $b['_row']]);
        $periods = array_filter($slots, fn ($s) => $s['kind'] === 'period');
        if ($periods === []) {
            $problems[] = 'A schedule needs at least one period.';
        }
        // No numbers given at all: number the periods in time order.
        if ($periods && collect($periods)->every(fn ($s) => $s['period_number'] === null)) {
            $k = 0;
            foreach ($slots as &$s) {
                if ($s['kind'] === 'period') {
                    $s['period_number'] = ++$k;
                }
            }
            unset($s);
        }
        $name = fn (array $s) => ($s['label'] ?? null) ?: ($s['kind'] === 'period' ? 'Period '.($s['period_number'] ?? '?') : BellSchedule::KINDS[$s['kind']]);
        $span = fn (array $s) => "{$name($s)} ({$s['starts_at']}-{$s['ends_at']})";
        foreach ($slots as $i => $s) {
            if ($s['ends_at'] <= $s['starts_at']) {
                $problems[] = "{$span($s)} ends before it starts.";
            }
            if ($s['kind'] === 'period' && $s['period_number'] === null) {
                $problems[] = "Row {$s['_row']}: give the period a number.";
            }
            foreach (array_slice($slots, 0, $i) as $earlier) {
                $shared = array_intersect($s['days'] ?? $schoolDays, $earlier['days'] ?? $schoolDays);
                if ($shared && $s['starts_at'] < $earlier['ends_at'] && $earlier['starts_at'] < $s['ends_at']) {
                    $problems[] = "{$span($s)} overlaps {$span($earlier)}".(count($shared) < count($schoolDays) ? " on {$dayNames($shared)}" : '').'.';
                }
            }
        }
        // On each school day, the periods are numbered 1, 2, 3... in time order.
        foreach ($schoolDays as $day) {
            $numbers = array_values(array_map(fn ($s) => $s['period_number'], array_filter($periods ? $slots : [], fn ($s) => $s['kind'] === 'period' && in_array($day, $s['days'] ?? $schoolDays, true))));
            if ($numbers && $numbers !== range(1, count($numbers)) && ! in_array(null, $numbers, true)) {
                $problems[] = 'On '.BellSlot::DAY_NAMES[$day].', the periods must be numbered 1 to '.count($numbers).' in time order; they are '.implode(', ', $numbers).'.';
            }
        }
        if ($problems) {
            throw ValidationException::withMessages(['slots' => array_values(array_unique($problems))]);
        }

        return array_map(function ($s, $i) {
            unset($s['_row']);

            return $s + ['sequence' => $i + 1];
        }, $slots, array_keys($slots));
    }

    /** The date is within the year, not before the schedule starts, and today or later unless L29 allows. */
    private function checkDate(AcademicYear $year, Carbon $date, ?Carbon $notBefore): void
    {
        self::checkScheduleDate($year, $date, $notBefore);
    }

    /** The same check, for division schedules (DivisionService). */
    public static function checkScheduleDate(AcademicYear $year, Carbon $date, ?Carbon $notBefore): void
    {
        [$start, $end] = self::yearSpan($year);
        $problems = [];
        if ($notBefore && $date->lt($notBefore)) {
            $problems[] = "The change can't start before the schedule does ({$notBefore->format('j M Y')}).";
        }
        if (! TimetableRule::allows('past_effective_dates') && $date->lt(today())) {
            $problems[] = 'Changes take effect from today or later (L29).';
        }
        if (($start && $date->lt($start)) || ($end && $date->gt($end))) {
            $problems[] = "The date must fall within {$year->year_label}".($start && $end ? " ({$start->format('j M Y')} to {$end->format('j M Y')})" : '').'.';
        }
        if ($problems) {
            throw ValidationException::withMessages(['effective_from' => $problems]);
        }
    }

    /** No grade is covered by two grade schedules on the same day. */
    private function checkGrades(AcademicYear $year, array $gradeIds, Carbon $from, ?int $ignore): void
    {
        if ($gradeIds === []) {
            throw ValidationException::withMessages(['grades' => 'Choose the grades that follow this schedule.']);
        }
        $clashes = BellSchedule::with('gradeLevels')->where('academic_year_id', $year->id)->when($ignore, fn ($q) => $q->whereKeyNot($ignore))
            ->where(fn ($q) => $q->whereNull('effective_until')->orWhereDate('effective_until', '>=', $from->toDateString()))->get()
            ->flatMap(fn (BellSchedule $s) => $s->gradeLevels->whereIn('id', $gradeIds)->map(fn ($g) => "{$g->name} already follows {$s->name} from {$s->effective_from->format('j M Y')}."));
        if ($clashes->isNotEmpty()) {
            throw ValidationException::withMessages(['grades' => $clashes->values()->all()]);
        }
    }

    /**
     * The audit's change lines: each row added, removed or changed, by its place in the day.
     *
     * @return list<array{label: string, from: ?string, to: ?string}>
     */
    private function slotLines(Collection $before, Collection $after): array
    {
        // Periods by number (and days); breaks, lunches and assemblies by their place among their kind.
        $keyed = function (Collection $slots): Collection {
            $seen = [];

            return $slots->values()->keyBy(function (BellSlot $s) use (&$seen) {
                $days = $s->days ? ' ('.implode(',', $s->days).')' : '';
                if ($s->kind === 'period') {
                    return 'period '.$s->period_number.$days;
                }
                $seen[$s->kind.$days] = ($seen[$s->kind.$days] ?? 0) + 1;

                return $s->kind.' '.$seen[$s->kind.$days].$days;
            });
        };
        $text = fn (BellSlot $s) => $s->name().' '.$s->describe();
        $old = $keyed($before);
        $new = $keyed($after);
        $lines = [];
        foreach ($new as $k => $s) {
            if (! isset($old[$k])) {
                $lines[] = ['label' => $s->name(), 'from' => null, 'to' => $text($s)];
            } elseif ($text($old[$k]) !== $text($s)) {
                $lines[] = ['label' => $s->name(), 'from' => $text($old[$k]), 'to' => $text($s)];
            }
        }
        foreach ($old as $k => $s) {
            if (! isset($new[$k])) {
                $lines[] = ['label' => $s->name(), 'from' => $text($s), 'to' => null];
            }
        }

        return $lines;
    }
}
