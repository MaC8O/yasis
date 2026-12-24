<?php

namespace App\Services;

use App\Exceptions\ActionRefused;
use App\Models\BellSlot;
use App\Models\Section;
use App\Models\Subject;
use App\Models\SubjectOffering;
use App\Models\TimetableEntry;
use App\Models\TimetableRule;
use App\Models\TimetableVersion;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Timetable PR 2: the Registrar's timetable builder.
 *
 * - A class has at most one draft. It starts as a copy of the class's live timetable (or empty), of
 *   another class's this year, or of a class's last year (suggestion D). Only the draft is edited.
 * - Placing, moving (a filled target swaps), doubling and removing are checked on the spot: the class
 *   cell (two subjects share a cell only when their tracks differ, L30) and the teacher (busy in another
 *   class at an overlapping clock time, in a timetable published for any day from the earliest day the
 *   draft could take effect). Another class's draft overlapping is a warning, not a refusal.
 * - Publishing from a date (today or later, L29) runs the full check and refuses with every problem
 *   listed. The version in force before that date ends the day before; one published to start on or
 *   after it is withdrawn.
 * - Every change is audited under the class's version.
 */
class TimetableBuilderService
{
    /** How many in-app notices the last publish sent (suggestion F). */
    public int $noticesSent = 0;

    public function __construct(private AuditService $audit, private TimetableClock $clock) {}

    /**
     * Suggestion F: tells the class's students, their guardians and the teachers of its subjects on the
     * start date that the timetable was published, each with a link to their own week.
     *
     * @return int notices sent
     */
    private function notifyPublished(TimetableVersion $version, Section $section, Carbon $date): int
    {
        $title = "{$section->name} has a new timetable from {$date->format('j M Y')}";
        $week = $date->toDateString();
        $sent = 0;
        $students = \App\Models\Student::with(['user', 'guardians.user'])->where('enrollment_status', 'Enrolled')
            ->whereHas('enrollments', fn ($q) => $q->where('section_id', $section->id)->where('status', 'Active'))->get();
        foreach ($students as $student) {
            if ($student->user) {
                $student->user->notify(new \App\Notifications\TimetableNotice($title, 'Your week is on My Schedule.', route('student.schedule.index', ['week' => $week])));
                $sent++;
            }
            foreach ($student->guardians as $guardian) {
                if ($guardian->user) {
                    $guardian->user->notify(new \App\Notifications\TimetableNotice($title, "{$student->name}'s week is on Schedule.", route('guardian.schedule.index', ['child' => $student->id, 'week' => $week])));
                    $sent++;
                }
            }
        }
        $teacherIds = $version->entries()->pluck('subject_id')->unique()
            ->map(fn ($subjectId) => $this->clock->teacherOn($section->id, $subjectId, $date))->filter()->unique();
        foreach (\App\Models\StaffProfile::with('user')->whereIn('id', $teacherIds)->get() as $teacher) {
            if ($teacher->user) {
                $teacher->user->notify(new \App\Notifications\TimetableNotice($title, 'Your periods are on My Timetable.', route('teacher.timetable.index', ['week' => $week])));
                $sent++;
            }
        }

        return $sent;
    }

    /** The class's live timetable: the one in force today, else the next to start, else the last one. */
    public function live(Section $section): ?TimetableVersion
    {
        $published = TimetableVersion::where('section_id', $section->id)->published()->orderBy('effective_from')->get();

        return $published->first(fn ($v) => $v->effective_from->lte(today()) && (! $v->effective_until || $v->effective_until->gte(today())))
            ?? $published->first(fn ($v) => $v->effective_from->gt(today()))
            ?? $published->last();
    }

    public function draft(Section $section): ?TimetableVersion
    {
        return TimetableVersion::where('section_id', $section->id)->where('status', 'draft')->first();
    }

    /** The earliest day a draft of the class could take effect: today (or the year's start if past dates are allowed, L29), not before the year starts. */
    public function earliest(Section $section): Carbon
    {
        [$start] = $this->clock->span($section->academic_year_id);

        return TimetableRule::allows('past_effective_dates') ? $start->copy() : today()->max($start);
    }

    /** Only classes of a school year that hasn't ended can be built. */
    public function editable(Section $section): bool
    {
        [, $end] = $this->clock->span($section->academic_year_id);

        return ! $section->isArchived() && $end->gte(today());
    }

    /** A draft from the class's live timetable, or empty. */
    public function startDraft(Section $section, User $actor): TimetableVersion
    {
        return $this->newDraft($section, $this->live($section), $actor, 'Started timetable draft');
    }

    /**
     * A draft copied from another class's timetable (this year or last year; suggestion D). Periods
     * that don't fit this class are dropped: a subject outside its grade's curriculum, or a day or
     * period its bell schedule doesn't have.
     *
     * @return array{0: TimetableVersion, 1: int} the draft and how many periods were dropped
     */
    public function copyFrom(Section $section, TimetableVersion $source, User $actor): array
    {
        if ($source->section_id === $section->id) {
            throw new ActionRefused('Choose another class to copy from.');
        }
        if ($source->isDraft()) {
            throw new ActionRefused('Copy from a published timetable, not a draft.');
        }
        $dropped = 0;
        $draft = $this->newDraft($section, $source, $actor, 'Copied timetable', $dropped);

        return [$draft, $dropped];
    }

    private function newDraft(Section $section, ?TimetableVersion $source, User $actor, string $action, int &$dropped = 0): TimetableVersion
    {
        $this->assertEditable($section);
        try {
            return DB::transaction(function () use ($section, $source, $actor, $action, &$dropped) {
                if ($this->draft($section)) {
                    throw new ActionRefused("{$section->name} already has a draft. Edit it, or discard it first.");
                }
                $draft = TimetableVersion::create(['section_id' => $section->id, 'status' => 'draft', 'copied_from_version_id' => $source?->id, 'created_by' => $actor->id]);
                $kept = $source ? $this->fitting($section, $source) : collect();
                $dropped = $source ? $source->entries()->count() - $kept->count() : 0;
                foreach ($kept as $e) {
                    $draft->entries()->create($e);
                }
                $source?->loadMissing('section');
                $this->audit->log($actor, $action, 'TimetableVersion', $draft->id, array_filter([
                    'class' => $section->name,
                    'copied_from' => $source ? "{$source->section->name}, {$source->describe()}" : null,
                    'periods' => $kept->count(),
                    'dropped' => $source && $source->section_id !== $section->id ? $dropped : null,
                ], fn ($v) => $v !== null));

                return $draft;
            });
        } catch (QueryException $e) {
            if (($e->errorInfo[1] ?? null) === 1062) {
                throw new ActionRefused("{$section->name} already has a draft. Edit it, or discard it first.");
            }
            throw $e;
        }
    }

    /** The source's entries that fit the class: its grade's subjects (track from its own curriculum), its school days and bell periods. */
    private function fitting(Section $section, TimetableVersion $source): Collection
    {
        $offerings = $this->offerings($section)->keyBy('subject_id');
        $schedule = $this->clock->scheduleOn($section->academic_year_id, $section->grade_level_id, $this->earliest($section));
        $days = SchoolDays::weekDays();
        $kept = collect();
        foreach ($source->entries()->get() as $e) {
            $offering = $offerings->get($e->subject_id);
            if (! $offering || ! in_array($e->day, $days, true) || ! TimetableClock::slot($schedule, $e->day, $e->period_number)) {
                continue;
            }
            $joins = $e->joins_previous && $kept->contains(fn ($k) => $k['day'] === $e->day && $k['period_number'] === $e->period_number - 1 && $k['subject_id'] === $e->subject_id);
            $kept->push(['day' => $e->day, 'period_number' => $e->period_number, 'subject_id' => $e->subject_id, 'track' => $offering->track, 'joins_previous' => $joins, 'room' => $e->room]);
        }

        return $kept;
    }

    /**
     * Places a subject in an empty cell, or next to a different track's subject (L30).
     *
     * @return list<string> warnings (another class's draft overlapping)
     */
    public function place(TimetableVersion $draft, int $day, int $period, int $subjectId, ?string $room, User $actor): array
    {
        return DB::transaction(function () use ($draft, $day, $period, $subjectId, $room, $actor) {
            $draft = $this->lockDraft($draft);
            $section = $draft->section;
            $offering = $this->offerings($section)->firstWhere('subject_id', $subjectId);
            if (! $offering) {
                throw ValidationException::withMessages(['subject_id' => "That subject isn't in {$section->gradeLevel?->name}'s curriculum."]);
            }
            $this->checkCell($draft, $day, $period);
            $entry = new TimetableEntry(['timetable_version_id' => $draft->id, 'day' => $day, 'period_number' => $period, 'subject_id' => $subjectId,
                'track' => $offering->track, 'joins_previous' => false, 'room' => $this->room($room, $offering->track)]);
            $entry->setRelation('subject', $offering->subject);
            $this->checkSharing($draft, $entry);
            $warnings = $this->checkTeacher($draft, [$entry]);
            $entry->save();
            $this->log($actor, 'Placed timetable period', $draft, [['label' => $entry->cell(), 'from' => null, 'to' => $this->label($entry)]]);

            return $warnings;
        });
    }

    /**
     * Moves a period to another cell. A filled target swaps with it (when it holds one subject).
     * Moving one half of a double splits the double first.
     *
     * @return list<string> warnings
     */
    public function move(TimetableEntry $entry, int $day, int $period, User $actor): array
    {
        return DB::transaction(function () use ($entry, $day, $period, $actor) {
            $draft = $this->lockDraft($entry->version);
            $entry = $draft->entries()->with('subject')->findOrFail($entry->id);
            if ($entry->day === $day && $entry->period_number === $period) {
                throw new ActionRefused('That is where the period already is.');
            }
            $this->checkCell($draft, $day, $period);
            $changes = $this->unjoin($draft, $entry);
            $targets = $draft->entries()->with('subject')->where('day', $day)->where('period_number', $period)->get();
            $from = $entry->cell();
            $canShare = $targets->isEmpty() || $this->canShare($targets->push($this->moved($entry, $day, $period)));
            if ($targets->isNotEmpty() && ! $canShare) {
                $targets = $draft->entries()->with('subject')->where('day', $day)->where('period_number', $period)->get();
                if ($targets->count() > 1) {
                    throw new ActionRefused('That cell holds two track subjects. Move one of them first.');
                }
                $other = $targets->first();
                array_push($changes, ...$this->unjoin($draft, $other));
                $oldDay = $entry->day;
                $oldPeriod = $entry->period_number;
                $entry->fill(['day' => $day, 'period_number' => $period, 'joins_previous' => false]);
                $other->fill(['day' => $oldDay, 'period_number' => $oldPeriod, 'joins_previous' => false]);
                $this->checkSharing($draft, $other, [$entry->id, $other->id]);
                $this->checkSharing($draft, $entry, [$entry->id, $other->id]);
                $warnings = $this->checkTeacher($draft, [$entry, $other], [$entry->id, $other->id]);
                // Park one row first so the cell+subject key never collides mid-swap.
                $other->period_number = 0;
                $other->saveQuietly();
                $entry->save();
                $other->period_number = $oldPeriod;
                $other->save();
                $changes[] = ['label' => $this->label($entry), 'from' => $from, 'to' => $entry->cell()];
                $changes[] = ['label' => $this->label($other), 'from' => $entry->cell(), 'to' => $other->cell()];
                $this->log($actor, 'Swapped timetable periods', $draft, $changes);

                return $warnings;
            }
            $entry->fill(['day' => $day, 'period_number' => $period, 'joins_previous' => false]);
            $warnings = $this->checkTeacher($draft, [$entry], [$entry->id]);
            $entry->save();
            $changes[] = ['label' => $this->label($entry), 'from' => $from, 'to' => $entry->cell()];
            $this->log($actor, 'Moved timetable period', $draft, $changes);

            return $warnings;
        });
    }

    /**
     * Makes the period a double: the next period that day gets the same subject (or, holding it already,
     * is joined to it). Not across a break or lunch unless the school allows it (L27).
     *
     * @return list<string> warnings
     */
    public function makeDouble(TimetableEntry $entry, User $actor): array
    {
        return DB::transaction(function () use ($entry, $actor) {
            $draft = $this->lockDraft($entry->version);
            $entry = $draft->entries()->with('subject')->findOrFail($entry->id);
            $next = $entry->period_number + 1;
            if ($entry->joins_previous || $draft->entries()->where('day', $entry->day)->where('period_number', $next)->where('subject_id', $entry->subject_id)->where('joins_previous', true)->exists()) {
                throw new ActionRefused("{$this->label($entry)} on {$entry->cell()} is already a double.");
            }
            $schedule = $this->schedule($draft->section);
            $first = TimetableClock::slot($schedule, $entry->day, $entry->period_number);
            $second = TimetableClock::slot($schedule, $entry->day, $next);
            if (! $first || ! $second) {
                throw new ActionRefused("There is no period after {$entry->cell()} to join.");
            }
            $rule = TimetableRule::value('double_across_break');
            if ($rule !== 'yes') {
                $rows = TimetableClock::rowsOn($schedule, $entry->day);
                // L27: "short_breaks" lets a double cross a break, never lunch or an assembly.
                $between = $rows->filter(fn (BellSlot $s) => $s->sequence > $first->sequence && $s->sequence < $second->sequence
                    && ! ($rule === 'short_breaks' && $s->kind === 'break'));
                if ($between->isNotEmpty()) {
                    throw new ActionRefused('A double period can\'t run across '.strtolower($between->first()->name()).' (L27).');
                }
            }
            $existing = $draft->entries()->where('day', $entry->day)->where('period_number', $next)->get();
            $same = $existing->firstWhere('subject_id', $entry->subject_id);
            if ($same) {
                $same->update(['joins_previous' => true]);
                $warnings = [];
            } else {
                if ($existing->isNotEmpty() && ! $this->canShare($existing->push($this->moved($entry, $entry->day, $next)))) {
                    throw new ActionRefused('The next period already has '.$existing->first()->subject?->name.'. Move or remove it first.');
                }
                $half = new TimetableEntry(['timetable_version_id' => $draft->id, 'day' => $entry->day, 'period_number' => $next, 'subject_id' => $entry->subject_id,
                    'track' => $entry->track, 'joins_previous' => true, 'room' => $entry->room]);
                $half->setRelation('subject', $entry->subject);
                $warnings = $this->checkTeacher($draft, [$half]);
                $half->save();
            }
            $this->log($actor, 'Made double period', $draft, [['label' => $this->label($entry), 'from' => $entry->cell(), 'to' => "{$entry->cell()} and period {$next}"]]);

            return $warnings;
        });
    }

    /** Splits a double into two single periods (both stay). */
    public function split(TimetableEntry $entry, User $actor): void
    {
        DB::transaction(function () use ($entry, $actor) {
            $draft = $this->lockDraft($entry->version);
            $entry = $draft->entries()->with('subject')->findOrFail($entry->id);
            $changes = $this->unjoin($draft, $entry);
            if ($changes === []) {
                throw new ActionRefused("{$this->label($entry)} on {$entry->cell()} isn't a double.");
            }
            $this->log($actor, 'Split double period', $draft, $changes);
        });
    }

    public function remove(TimetableEntry $entry, User $actor): void
    {
        DB::transaction(function () use ($entry, $actor) {
            $draft = $this->lockDraft($entry->version);
            $entry = $draft->entries()->with('subject')->findOrFail($entry->id);
            $changes = $this->unjoin($draft, $entry);
            $changes[] = ['label' => $entry->cell(), 'from' => $this->label($entry), 'to' => null];
            $entry->delete();
            $this->log($actor, 'Removed timetable period', $draft, $changes);
        });
    }

    public function setRoom(TimetableEntry $entry, ?string $room, User $actor): void
    {
        DB::transaction(function () use ($entry, $room, $actor) {
            $draft = $this->lockDraft($entry->version);
            $entry = $draft->entries()->with('subject')->findOrFail($entry->id);
            $typed = trim((string) $room);
            $room = $this->room($room, $entry->track);
            if ($room === null && $typed !== '' && TimetableRule::value('rooms') === 'home_room') {
                throw new ActionRefused('Only track subjects name another room; the others use the class\'s home room (L32).');
            }
            if ($room === $entry->room) {
                throw new ActionRefused('Nothing was changed.');
            }
            $changes = [['label' => "{$entry->cell()} {$this->label($entry)} room", 'from' => $entry->room, 'to' => $room]];
            $entry->update(['room' => $room]);
            $this->log($actor, 'Changed timetable room', $draft, $changes);
        });
    }

    /** Removes the draft; the live timetable stays as it was. */
    public function discard(TimetableVersion $draft, User $actor): void
    {
        DB::transaction(function () use ($draft, $actor) {
            $draft = $this->lockDraft($draft);
            $count = $draft->entries()->count();
            $this->audit->log($actor, 'Discarded timetable draft', 'TimetableVersion', $draft->id, ['class' => $draft->section->name, 'periods' => $count]);
            $draft->delete();
        });
    }

    /**
     * Every problem that stops the draft taking effect from the date.
     *
     * @return array{problems: list<string>, notes: list<string>}
     */
    public function check(TimetableVersion $draft, Carbon $from): array
    {
        $section = $draft->section;
        [, $yearEnd] = $this->clock->span($section->academic_year_id);
        $entries = $draft->entries()->with('subject')->get();
        $offerings = $this->offerings($section)->keyBy('subject_id');
        $schedule = $this->clock->scheduleOn($section->academic_year_id, $section->grade_level_id, $from);
        $days = SchoolDays::weekDays();
        $problems = [];
        $notes = [];

        if (! $schedule) {
            $problems[] = "{$section->academicYear?->year_label} has no bell schedule on {$from->format('j M Y')}. Set one up on Timetable Settings.";
        }
        foreach ($entries as $e) {
            $where = "{$e->cell()}: {$this->label($e)}";
            if (! in_array($e->day, $days, true)) {
                $problems[] = "{$where}: the school doesn't meet on ".BellSlot::DAY_NAMES[$e->day].'. Move or remove it.';
            } elseif ($schedule && ! TimetableClock::slot($schedule, $e->day, $e->period_number)) {
                $problems[] = "{$where}: the bell schedule has no period {$e->period_number} that day. Move or remove it.";
            }
            if (! $offerings->has($e->subject_id)) {
                $problems[] = "{$where}: the subject is no longer in {$section->gradeLevel?->name}'s curriculum. Remove it.";
            } elseif (! $offerings[$e->subject_id]->timetable_only && ! $this->clock->teacherOn($section->id, $e->subject_id, $from)) {
                $problems[] = "{$where}: no teacher is assigned on {$from->format('j M Y')}. Assign one on the class's page.";
            }
        }
        foreach ($entries->groupBy(fn ($e) => "{$e->day}-{$e->period_number}") as $cell) {
            if ($cell->count() > 1 && ! $this->canShare($cell)) {
                $problems[] = "{$cell->first()->cell()}: ".$cell->map(fn ($e) => $this->label($e))->implode(' and ').' share the cell. Only subjects of different tracks can.';
            }
        }
        foreach ($offerings->reject(fn ($o) => $o->timetable_only) as $offering) {
            $placed = $entries->where('subject_id', $offering->subject_id)->count();
            $name = $offering->report_label ?: $offering->subject?->name;
            $planned = $this->planned($offering, $section);
            if ($planned === null) {
                $notes[] = "{$name}: {$placed} placed; periods a week not planned yet (L25).";
            } elseif ($placed !== $planned) {
                $problems[] = "{$name}: {$placed} placed, {$planned} planned a week.";
            }
        }
        $mine = $this->clock->segments($draft, $entries, $from, $yearEnd);
        foreach (TimetableClock::clashes($mine, $this->clock->publishedSegments($from, $yearEnd, [$section->id])) as $clash) {
            $problems[] = $this->clock->describe($clash, "{$clash[0]['entry']->cell()}: ");
        }
        foreach (TimetableClock::clashes($mine, $mine) as $clash) {
            $problems[] = $this->clock->describe($clash, "{$clash[0]['entry']->cell()}: ");
        }

        return ['problems' => array_values(array_unique($problems)), 'notes' => $notes];
    }

    /** Publishes the draft from the date, after the full check. */
    public function publish(TimetableVersion $draft, string $from, ?string $note, User $actor): TimetableVersion
    {
        return DB::transaction(function () use ($draft, $from, $note, $actor) {
            $draft = $this->lockDraft($draft);
            $section = $draft->section;
            $date = Carbon::parse($from)->startOfDay();
            [$start, $end] = $this->clock->span($section->academic_year_id);
            $dateProblems = [];
            if (! TimetableRule::allows('past_effective_dates') && $date->lt(today())) {
                $dateProblems[] = 'A timetable takes effect from today or later (L29).';
            }
            if ($date->lt($start) || $date->gt($end)) {
                $dateProblems[] = "The date must fall within {$section->academicYear?->year_label} ({$start->format('j M Y')} to {$end->format('j M Y')}).";
            }
            if ($dateProblems) {
                throw ValidationException::withMessages(['effective_from' => $dateProblems]);
            }
            $check = $this->check($draft, $date);
            if ($check['problems']) {
                throw ValidationException::withMessages(['publish' => $check['problems']]);
            }

            $before = TimetableVersion::with('entries.subject')->where('section_id', $section->id)->on($date->copy()->subDay())->first();
            $ended = TimetableVersion::where('section_id', $section->id)->published()->whereDate('effective_from', '<', $date->toDateString())
                ->where(fn ($q) => $q->whereNull('effective_until')->orWhereDate('effective_until', '>=', $date->toDateString()))->get();
            foreach ($ended as $v) {
                $v->update(['effective_until' => $date->copy()->subDay()->toDateString()]);
            }
            $withdrawn = TimetableVersion::where('section_id', $section->id)->published()->whereDate('effective_from', '>=', $date->toDateString())->get();
            foreach ($withdrawn as $v) {
                $v->update(['status' => 'withdrawn']);
            }
            $draft->forceFill(['status' => 'published', 'effective_from' => $date->toDateString(), 'note' => $note ? trim($note) : null,
                'published_by' => $actor->id, 'published_at' => now()])->save();

            $this->noticesSent = $this->notifyPublished($draft, $section, $date);
            $this->audit->log($actor, 'Published timetable', 'TimetableVersion', $draft->id, array_filter([
                'class' => $section->name, 'from' => $date->toDateString(), 'note' => $draft->note, 'notices' => $this->noticesSent,
                'replaces' => $ended->map(fn ($v) => "#{$v->id}, now until {$v->effective_until->toDateString()}")->merge($withdrawn->map(fn ($v) => "#{$v->id}, withdrawn"))->values()->all() ?: null,
                'changes' => $this->diff($before?->entries ?? collect(), $draft->entries()->with('subject')->get()),
            ], fn ($v) => $v !== null));

            return $draft;
        });
    }

    /** What changed cell by cell between two versions' periods. */
    public function diff(Collection $before, Collection $after): array
    {
        $text = fn (Collection $es) => $es->map(fn ($e) => $this->label($e).($e->joins_previous ? ' (double)' : '').($e->room ? " in {$e->room}" : ''))->sort()->implode(', ');
        $old = $before->groupBy(fn ($e) => $e->cell());
        $new = $after->groupBy(fn ($e) => $e->cell());
        $lines = [];
        foreach ($old->keys()->merge($new->keys())->unique() as $cell) {
            $a = $old->has($cell) ? $text($old[$cell]) : null;
            $b = $new->has($cell) ? $text($new[$cell]) : null;
            if ($a !== $b) {
                $lines[] = ['label' => $cell, 'from' => $a, 'to' => $b];
            }
        }

        return $lines;
    }

    /**
     * What can be placed in the class's timetable: its grade's active subjects, then the timetable-only
     * subjects (Chapel, L26), which need no teacher and aren't counted against the periods a week.
     */
    public function offerings(Section $section): Collection
    {
        $curriculum = $section->grade_level_id
            ? SubjectOffering::with('subject')->active()->ordered()->where('grade_level_id', $section->grade_level_id)->get()
            : collect();
        $extra = Subject::where('timetable_only', true)->whereNotIn('id', $curriculum->pluck('subject_id'))->orderBy('name')->get()
            ->map(fn (Subject $s) => (new SubjectOffering)->forceFill(['subject_id' => $s->id, 'report_label' => $s->name, 'track' => null, 'periods_per_week' => null])
                ->setRelation('subject', $s));

        return $curriculum->each(fn ($o) => $o->timetable_only = false)->concat($extra->each(fn ($o) => $o->timetable_only = true))->values();
    }

    /** The periods a week planned for a subject: its own number, else its grade's (L25), else null. */
    public function planned(SubjectOffering $offering, Section $section): ?int
    {
        if ($offering->timetable_only) {
            return null;
        }
        $own = $offering->periods_per_week ?? $section->gradeLevel?->periods_per_week;

        return $own === null ? null : (int) $own;
    }

    /** The bell schedule the draft is built on: the class's on the earliest day it could take effect. */
    public function schedule(Section $section)
    {
        return $this->clock->scheduleOn($section->academic_year_id, $section->grade_level_id, $this->earliest($section));
    }

    public function label(TimetableEntry $entry): string
    {
        return ($entry->subject?->name ?? Subject::whereKey($entry->subject_id)->value('name') ?? 'Subject').($entry->track ? ' ('.$entry->track.')' : '');
    }

    /**
     * Teacher clashes for the changed entries, refused against published timetables (any day from the
     * earliest the draft could take effect) and the draft itself; warned against other drafts.
     *
     * @param  list<TimetableEntry>  $changed
     * @param  list<int>  $replacing  entry ids whose saved rows the change replaces
     * @return list<string> warnings
     */
    private function checkTeacher(TimetableVersion $draft, array $changed, array $replacing = []): array
    {
        $section = $draft->section;
        $from = $this->earliest($section);
        [, $to] = $this->clock->span($section->academic_year_id);
        $mine = $this->clock->segments($draft, $changed, $from, $to);
        $changedIds = array_filter(array_map(fn ($e) => $e->id, $changed));
        $rest = $draft->entries()->with('subject')->whereNotIn('id', array_merge($replacing, $changedIds))->get();
        $problems = [];
        foreach (TimetableClock::clashes($mine, $this->clock->publishedSegments($from, $to, [$section->id])) as $clash) {
            $problems[] = $this->clock->describe($clash);
        }
        foreach (TimetableClock::clashes($mine, array_merge($this->clock->segments($draft, $rest, $from, $to), $mine)) as $clash) {
            $problems[] = $this->clock->describe($clash);
        }
        if ($problems) {
            throw ValidationException::withMessages(['teacher' => array_values(array_unique($problems))]);
        }

        return array_values(array_unique(array_map(fn ($c) => $this->clock->describe($c, 'Warning: '),
            TimetableClock::clashes($mine, $this->clock->draftSegments($from, $to, [$section->id])))));
    }

    /** The cell is a school day and a period of the class's bell schedule. */
    private function checkCell(TimetableVersion $draft, int $day, int $period): void
    {
        if (! in_array($day, SchoolDays::weekDays(), true) || ! TimetableClock::slot($this->schedule($draft->section), $day, $period)) {
            throw ValidationException::withMessages(['cell' => 'That cell isn\'t a period of the class\'s bell schedule.']);
        }
    }

    /** The entry can join what is already in its cell (L30: different tracks). */
    private function checkSharing(TimetableVersion $draft, TimetableEntry $entry, array $ignore = []): void
    {
        $there = $draft->entries()->with('subject')->where('day', $entry->day)->where('period_number', $entry->period_number)
            ->whereNotIn('id', array_filter(array_merge($ignore, [$entry->id])))->get();
        if ($there->isEmpty()) {
            return;
        }
        if ($there->contains('subject_id', $entry->subject_id)) {
            throw ValidationException::withMessages(['cell' => "{$this->label($entry)} is already in {$entry->cell()}."]);
        }
        if (! $this->canShare($there->push($entry))) {
            throw ValidationException::withMessages(['cell' => "{$entry->cell()} already has ".$there->map(fn ($e) => $this->label($e))->implode(' and ').'. '
                .(TimetableRule::allows('track_subjects_share_period') ? 'Only subjects of different tracks can share a period.' : 'One subject per period (L30).')]);
        }
    }

    /** Subjects of different tracks can share a cell, when the school allows it (L30). */
    private function canShare(Collection $entries): bool
    {
        if ($entries->count() < 2) {
            return true;
        }

        return TimetableRule::allows('track_subjects_share_period')
            && $entries->every(fn ($e) => $e->track !== null) && $entries->pluck('track')->unique()->count() === $entries->count();
    }

    private function moved(TimetableEntry $entry, int $day, int $period): TimetableEntry
    {
        $copy = $entry->replicate();
        $copy->day = $day;
        $copy->period_number = $period;

        return $copy;
    }

    /** Clears the double the entry is part of (as either half); returns the audit lines. */
    private function unjoin(TimetableVersion $draft, TimetableEntry $entry): array
    {
        $changes = [];
        if ($entry->joins_previous) {
            $entry->joins_previous = false;
            $entry->saveQuietly();
            $changes[] = ['label' => $this->label($entry), 'from' => "double ending {$entry->cell()}", 'to' => 'single'];
        }
        $second = $draft->entries()->where('day', $entry->day)->where('period_number', $entry->period_number + 1)
            ->where('subject_id', $entry->subject_id)->where('joins_previous', true)->first();
        if ($second) {
            $second->update(['joins_previous' => false]);
            $changes[] = ['label' => $this->label($entry), 'from' => "double from {$entry->cell()}", 'to' => 'single'];
        }

        return $changes;
    }

    private function lockDraft(TimetableVersion $draft): TimetableVersion
    {
        $draft = TimetableVersion::with('section.gradeLevel', 'section.academicYear')->lockForUpdate()->find($draft->id);
        if (! $draft || ! $draft->isDraft()) {
            throw new ActionRefused('Only a draft can be changed. Start a draft first.');
        }
        $this->assertEditable($draft->section);

        return $draft;
    }

    private function assertEditable(Section $section): void
    {
        if (! $this->editable($section)) {
            throw new ActionRefused("{$section->name}'s school year is over, or the class is archived, so its timetable can't be changed.");
        }
    }

    /** The room kept on a period: none when rooms are off, and with home rooms (L32) only on track subjects. */
    private function room(?string $room, ?string $track): ?string
    {
        $room = $room === null ? null : trim($room);
        $rule = TimetableRule::value('rooms');

        return $rule === 'none' || $room === null || $room === '' || ($rule === 'home_room' && $track === null) ? null : mb_substr($room, 0, 40);
    }

    private function log(User $actor, string $action, TimetableVersion $draft, array $changes): void
    {
        $this->audit->log($actor, $action, 'TimetableVersion', $draft->id, ['class' => $draft->section->name, 'changes' => $changes]);
    }
}
