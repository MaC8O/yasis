<?php

namespace App\Services;

use App\Exceptions\ActionRefused;
use App\Models\AcademicYear;
use App\Models\BellSchedule;
use App\Models\Division;
use App\Models\GradeLevel;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Timetable PR B: the school's divisions (Preschool, Elementary, Middle School, High School), named
 * groups of grades the Registrar edits, each able to have its own bell schedule.
 *
 * A division's schedule keeps its own dated grade list (`bell_schedule_grade_level`), copied from the
 * division. Changing a division's grades is therefore dated when a schedule is involved: a schedule
 * that hasn't started by then gets the new list in place; one already running ends the day before
 * and continues from that day with the new list. Past bell times never change.
 */
class DivisionService
{
    public function __construct(private AuditService $audit) {}

    public function create(string $name, User $actor): Division
    {
        return DB::transaction(function () use ($name, $actor) {
            $name = $this->checkName($name, null);
            $division = Division::create(['name' => $name, 'sort_order' => (int) Division::max('sort_order') + 1]);
            $this->audit->log($actor, 'Added division', 'Division', $division->id, ['division' => $name]);

            return $division;
        });
    }

    /** Renames the division and, with $confirmed, clears its L33 flag. A division schedule keeps its own name. */
    public function update(Division $division, string $name, bool $confirmed, User $actor): void
    {
        DB::transaction(function () use ($division, $name, $confirmed, $actor) {
            $division = Division::lockForUpdate()->findOrFail($division->id);
            $division->name = $this->checkName($name, $division->id);
            if ($confirmed) {
                $division->pending_question = null;
            }
            $changes = collect($division->getDirty())->except('updated_at')->map(fn ($to, $field) => ['field' => $field, 'from' => $division->getOriginal($field), 'to' => $to])->values()->all();
            if ($changes === []) {
                throw new ActionRefused('Nothing was changed.');
            }
            $division->save();
            $this->audit->log($actor, 'Updated division', 'Division', $division->id, ['division' => $division->name, 'changes' => $changes]);
        });
    }

    /** Only an empty division (no grades, no bell schedules) can be deleted. */
    public function delete(Division $division, User $actor): void
    {
        DB::transaction(function () use ($division, $actor) {
            $division = Division::withCount(['gradeLevels', 'bellSchedules'])->lockForUpdate()->findOrFail($division->id);
            $reasons = array_filter([
                $division->grade_levels_count ? "{$division->grade_levels_count} grade(s)" : null,
                $division->bell_schedules_count ? "{$division->bell_schedules_count} bell schedule(s), kept for the history" : null,
            ]);
            if ($reasons) {
                throw new ActionRefused("{$division->name} can't be deleted: it has ".implode(' and ', $reasons).'. Move its grades to another division first.');
            }
            $this->audit->log($actor, 'Deleted division', 'Division', $division->id, ['division' => $division->name]);
            $division->delete();
        });
    }

    /**
     * Sets the division's grades. Grades taken from another division leave it; grades left out belong
     * to no division. Every affected division's current and upcoming schedules follow from $from (needed
     * only when there are such schedules).
     *
     * @param  list<int>  $gradeIds
     * @return int how many schedules changed
     */
    public function setGrades(Division $division, array $gradeIds, ?string $from, User $actor): int
    {
        return DB::transaction(function () use ($division, $gradeIds, $from, $actor) {
            $division = Division::lockForUpdate()->findOrFail($division->id);
            $gradeIds = array_values(array_unique(array_map('intval', $gradeIds)));
            $before = GradeLevel::with('division')->lockForUpdate()->ordered()->get();
            $current = $before->where('division_id', $division->id)->pluck('id')->all();
            $leaving = array_diff($current, $gradeIds);
            $joining = array_diff($gradeIds, $current);
            if ($leaving === [] && $joining === []) {
                throw new ActionRefused('Nothing was changed.');
            }
            $affected = array_values(array_unique(array_merge([$division->id], $before->whereIn('id', $joining)->pluck('division_id')->filter()->all())));

            GradeLevel::whereIn('id', $leaving)->update(['division_id' => null]);
            GradeLevel::whereIn('id', $joining)->update(['division_id' => $division->id]);

            $date = $from ? Carbon::parse($from)->startOfDay() : null;
            $versioned = $this->followDivisions($affected, $date, $actor);

            $changes = [];
            foreach ($before->whereIn('id', array_merge($leaving, $joining)) as $g) {
                $changes[] = ['label' => $g->name, 'from' => $g->division?->name, 'to' => in_array($g->id, $joining, true) ? $division->name : null];
            }
            $this->audit->log($actor, 'Changed division grades', 'Division', $division->id, array_filter([
                'division' => $division->name, 'from' => $date?->toDateString(), 'schedules' => $versioned ?: null, 'changes' => $changes,
            ], fn ($v) => $v !== null));

            return count($versioned);
        });
    }

    /** A bell schedule for the division from a date, starting as a copy of the whole school's then. */
    public function addSchedule(AcademicYear $year, Division $division, string $from, User $actor): BellSchedule
    {
        return DB::transaction(function () use ($year, $division, $from, $actor) {
            $date = Carbon::parse($from)->startOfDay();
            $whole = BellSchedule::with(['gradeLevels', 'slots'])->where('academic_year_id', $year->id)->on($date)->get()->first(fn ($s) => $s->isWholeSchool());
            if (! $whole) {
                throw new ActionRefused("{$year->year_label} has no whole-school bell schedule on {$date->format('j M Y')}. Start it from the defaults first.");
            }
            TimetableSettingsService::checkScheduleDate($year, $date, null);
            if (BellSchedule::where('academic_year_id', $year->id)->where('division_id', $division->id)
                ->where(fn ($q) => $q->whereNull('effective_until')->orWhereDate('effective_until', '>=', $date->toDateString()))->exists()) {
                throw new ActionRefused("{$division->name} already has its own times in {$year->year_label}. Change them instead.");
            }
            $gradeIds = $division->gradeLevels()->pluck('id')->all();
            if ($gradeIds === []) {
                throw ValidationException::withMessages(['division_id' => "{$division->name} has no grades yet. Choose its grades first."]);
            }
            $this->checkOverlap($year, $gradeIds, $date, null);
            $schedule = BellSchedule::create([
                'academic_year_id' => $year->id, 'division_id' => $division->id, 'name' => $division->name, 'effective_from' => $date->toDateString(),
                'pending_question' => $whole->pending_question, 'created_by' => $actor->id,
            ]);
            $schedule->gradeLevels()->sync($gradeIds);
            foreach ($whole->slots as $slot) {
                $schedule->slots()->create($slot->only(['sequence', 'kind', 'period_number', 'label', 'starts_at', 'ends_at', 'days']));
            }
            $this->audit->log($actor, 'Added division bell schedule', 'BellSchedule', $schedule->id, [
                'year' => $year->year_label, 'schedule' => $schedule->name, 'grades' => GradeLevel::whereIn('id', $gradeIds)->ordered()->pluck('name')->all(), 'from' => $date->toDateString(),
            ]);

            return $schedule;
        });
    }

    /**
     * Brings the divisions' current and upcoming schedules in line with their grades from the date.
     *
     * @param  list<int>  $divisionIds
     * @return list<string> what changed, for the audit
     */
    private function followDivisions(array $divisionIds, ?Carbon $date, User $actor): array
    {
        $lines = [];
        $check = [];
        $grades = GradeLevel::whereIn('division_id', $divisionIds)->get()->groupBy('division_id');
        $schedules = BellSchedule::with(['gradeLevels', 'slots', 'academicYear'])->whereIn('division_id', $divisionIds)->whereNull('effective_until')->lockForUpdate()->get();
        foreach ($schedules as $schedule) {
            $want = ($grades->get($schedule->division_id) ?? collect())->pluck('id')->sort()->values()->all();
            $have = $schedule->gradeLevels->pluck('id')->sort()->values()->all();
            if ($want === $have) {
                continue;
            }
            [$start, $end] = TimetableSettingsService::yearSpan($schedule->academicYear);
            if ($end && $end->lt(today())) {
                continue; // a year that is over keeps its history as it was
            }
            $label = "{$schedule->name} ({$schedule->academicYear->year_label})";
            if (! $date) {
                throw ValidationException::withMessages(['effective_from' => "{$label} has its own bell times. Say from which day the change takes effect."]);
            }
            $from = $date->copy()->max($start ?? $date);
            TimetableSettingsService::checkScheduleDate($schedule->academicYear, $from, null);
            // An earlier version still running on that day would keep the old grades until it ends.
            $earlier = BellSchedule::where('academic_year_id', $schedule->academic_year_id)->where('division_id', $schedule->division_id)
                ->whereKeyNot($schedule->id)->whereNotNull('effective_until')->whereDate('effective_until', '>=', $from->toDateString())->exists();
            if ($earlier) {
                throw new ActionRefused("{$label} has a change starting {$schedule->effective_from->format('j M Y')}, after {$from->format('j M Y')}. Cancel that change first, or move the grades from {$schedule->effective_from->format('j M Y')}.");
            }
            if ($want === []) {
                // No grades left: the division's own times stop from that day.
                if ($from->lte($schedule->effective_from)) {
                    $schedule->delete();
                    $lines[] = "{$label}: removed (no grades left)";
                } else {
                    $schedule->update(['effective_until' => $from->copy()->subDay()->toDateString()]);
                    $lines[] = "{$label}: ended {$from->copy()->subDay()->toDateString()} (no grades left)";
                }

                continue;
            }
            if ($from->lte($schedule->effective_from)) {
                $schedule->gradeLevels()->sync($want);
                $lines[] = "{$label}: grades changed before it starts";
                $target = $schedule;
            } else {
                $schedule->update(['effective_until' => $from->copy()->subDay()->toDateString()]);
                $target = BellSchedule::create([
                    'academic_year_id' => $schedule->academic_year_id, 'division_id' => $schedule->division_id, 'name' => $schedule->name,
                    'effective_from' => $from->toDateString(), 'replaces_id' => $schedule->id, 'pending_question' => $schedule->pending_question, 'created_by' => $actor->id,
                ]);
                $target->gradeLevels()->sync($want);
                foreach ($schedule->slots as $slot) {
                    $target->slots()->create($slot->only(['sequence', 'kind', 'period_number', 'label', 'starts_at', 'ends_at', 'days']));
                }
                $lines[] = "{$label}: new version from {$from->toDateString()}";
            }
            $check[] = [$schedule->academicYear, $want, $from, $target->id];
        }
        // Checked once every division has moved, so a grade passing from one to the other isn't a clash.
        foreach ($check as [$year, $want, $from, $id]) {
            $this->checkOverlap($year, $want, $from, $id);
        }

        return $lines;
    }

    /** No grade follows two division or grade schedules on the same day. */
    private function checkOverlap(AcademicYear $year, array $gradeIds, Carbon $from, ?int $ignore): void
    {
        $clashes = BellSchedule::with('gradeLevels')->where('academic_year_id', $year->id)->when($ignore, fn ($q) => $q->whereKeyNot($ignore))
            ->where(fn ($q) => $q->whereNull('effective_until')->orWhereDate('effective_until', '>=', $from->toDateString()))->get()
            ->flatMap(fn (BellSchedule $s) => $s->gradeLevels->whereIn('id', $gradeIds)->map(fn ($g) => "{$g->name} already follows {$s->name} from {$s->effective_from->format('j M Y')}."));
        if ($clashes->isNotEmpty()) {
            throw ValidationException::withMessages(['grades' => $clashes->unique()->values()->all()]);
        }
    }

    private function checkName(string $name, ?int $ignore): string
    {
        $name = trim($name);
        if ($name === '') {
            throw ValidationException::withMessages(['name' => 'Give the division a name.']);
        }
        if (Division::where('name', $name)->when($ignore, fn ($q) => $q->whereKeyNot($ignore))->exists()) {
            throw ValidationException::withMessages(['name' => "There is already a division called {$name}."]);
        }

        return mb_substr($name, 0, 60);
    }
}
