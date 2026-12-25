<?php

namespace App\Services;

use App\Exceptions\ActionRefused;
use App\Models\AcademicYear;
use App\Models\AssessmentCategory;
use App\Models\AttendanceRecord;
use App\Models\AuditLog;
use App\Models\DocumentRequest;
use App\Models\Enrollment;
use App\Models\LessonAttendance;
use App\Models\PromotionBatchItem;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentExitRequest;
use App\Models\StudentLeaving;
use App\Models\SubjectStatus;
use App\Models\TeachingAssignment;
use App\Models\Term;
use App\Models\User;
use App\Notifications\StudentLeavingNotice;
use App\Services\Behavior\StudentExitRequestService;
use App\Support\StudentId;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A student leaves the school (Transfer / Drop, or Mark Graduated), Undo for a mistake, and coming
 * back in the same school year or a later one.
 *
 * Leaving marks the student Transferred or Graduated and their class place Left, and records the
 * last school day (StudentLeaving). TimeAway decides from it which days count. A place in a later
 * school year is given up (Withdrawn), as is one in a class the student never came to.
 *
 * Locked terms never change here: their stored results use who had left when they were locked.
 */
class StudentLeavingService
{
    /** Per kind: the student's new status, the drafts it makes, and the audit action. */
    public const KINDS = [
        'Transferred' => ['documents' => ['Transfer/Leaving Certificate'], 'action' => 'Transferred/dropped student'],
        'Graduated' => ['documents' => ['Completion Certificate', 'Transcript'], 'action' => 'Processed graduation/exit'],
    ];

    public function __construct(
        private AuditService $audit, private StudentExitRequestService $exits, private ClassPlacementService $placement, private ResultService $results,
    ) {}

    // --- What leaving would do ------------------------------------------------------------------

    /** Why this can't be the last school day, or null. */
    public function dateProblem(Student $student, Carbon $lastDay): ?string
    {
        if ($lastDay->gt(today())) {
            return "The last school day can't be in the future. Record the leaving on or after that day.";
        }
        if ($student->admission_date && $lastDay->lt($student->admission_date)) {
            return "The last school day can't be before the student's admission date, {$student->admission_date->format('j M Y')}.";
        }
        $back = StudentLeaving::inForce()->where('student_id', $student->id)->whereDate('return_date', '<=', today())->max('return_date');
        if ($back && $lastDay->lt($back)) {
            return 'The student came back on '.Carbon::parse($back)->format('j M Y').", so the last school day can't be before that.";
        }
        foreach ($this->places($student) as $place) {
            $start = $this->yearStart($place->section->academic_year_id);
            if (! $start || $lastDay->gte($start) || $this->isLaterYear($place->section)) {
                continue;
            }
            if ($kinds = $this->placement->blockersIn($place->section, [$student->id])[$student->id]) {
                return "The student has ".ClassPlacementService::describe($kinds)." in {$place->section->name}, so the last school day can't be before that school year began, {$start->format('j M Y')}.";
            }
        }

        return null;
    }

    /**
     * What the Registrar sees before confirming.
     *
     * @return array{places: list<array{name: string, year: ?string, left: bool}>, later_days: int, later_lessons: int, terms: list<array>, documents: list<string>}
     */
    public function preview(Student $student, string $kind, Carbon $lastDay): array
    {
        $places = $this->places($student);
        $left = $places->filter(fn (Enrollment $e) => $this->becomesLeft($e, $lastDay));
        $terms = [];
        foreach ($left as $place) {
            foreach (Term::where('academic_year_id', $place->section->academic_year_id)->whereDate('start_date', '<=', $lastDay)->orderBy('sequence')->get() as $term) {
                $terms[] = ['name' => $term->name, 'section' => $place->section->name, 'locked' => (bool) $term->is_locked, 'ends' => $term->end_date,
                    'counts' => $lastDay->gte($term->end_date), 'blank' => $term->is_locked ? [] : $this->blankMarks($student, $place->section, $term)];
            }
        }

        return [
            'places' => $places->map(fn (Enrollment $e) => ['name' => $e->section->name, 'year' => $e->section->academicYear?->year_label, 'left' => $left->contains($e)])->values()->all(),
            'later_days' => AttendanceRecord::where('student_id', $student->id)->whereDate('attendance_date', '>', $lastDay)->count(),
            'later_lessons' => LessonAttendance::where('student_id', $student->id)->whereDate('lesson_date', '>', $lastDay)->count(),
            'terms' => $terms,
            'documents' => self::KINDS[$kind]['documents'],
        ];
    }

    /**
     * The student's blank marks in an open term, for the subjects they take: gradebook items with no
     * score, and SUPW without a word.
     *
     * @return array<string, array{blank: int, of: int}> subject name => counts, only those with a blank
     */
    private function blankMarks(Student $student, Section $section, Term $term): array
    {
        $taken = collect($this->results->liveSectionTerm($section, $term)->for($student)?->subjects ?? [])->filter->taken;
        $categories = AssessmentCategory::where('section_id', $section->id)->where('term_id', $term->id)->active()
            ->with(['activeAssessments' => fn ($q) => $q->withCount(['grades as marked' => fn ($g) => $g->where('student_id', $student->id)])])->get()
            ->reject->isAttendance()->groupBy('subject_id');
        $out = [];
        foreach ($taken as $subject) {
            if ($subject->usesCompletion()) {
                $word = SubjectStatus::where('term_id', $term->id)->where('student_id', $student->id)->where('subject_id', $subject->subjectId)->exists();
                $counts = ['blank' => $word ? 0 : 1, 'of' => 1];
            } else {
                $items = $categories->get($subject->subjectId, collect())->flatMap->activeAssessments;
                $counts = ['blank' => $items->where('marked', 0)->count(), 'of' => $items->count()];
            }
            if ($counts['blank'] > 0) {
                $out[$subject->name] = $counts;
            }
        }

        return $out;
    }

    // --- Leaving --------------------------------------------------------------------------------

    public function leave(User $registrar, Student $student, string $kind, Carbon $lastDay, ?int $exitRequestId = null): StudentLeaving
    {
        $years = $this->yearIds($student);

        return DB::transaction(function () use ($registrar, $student, $kind, $lastDay, $exitRequestId, $years) {
            $student = $this->lock($student, $years);
            if ($student->enrollment_status !== 'Enrolled') {
                throw new ActionRefused("{$student->name} is already marked {$student->enrollment_status}. Nothing was changed.");
            }
            if ($problem = $this->dateProblem($student, $lastDay)) {
                throw new ActionRefused($problem.' Nothing was changed.');
            }

            $student->update(['enrollment_status' => $kind]);
            $places = $this->places($student, lock: true);
            foreach ($places as $place) {
                $place->update(['status' => $this->becomesLeft($place, $lastDay) ? 'Left' : 'Withdrawn']);
            }
            $documents = array_map(fn ($type) => DocumentRequest::create([
                'student_id' => $student->id, 'type' => $type, 'status' => 'Draft', 'prepared_by' => $registrar->id,
            ])->id, self::KINDS[$kind]['documents']);
            // Linked only when the Registrar confirmed this exit is that pending request.
            if ($exitRequestId) {
                $this->exits->markProcessed($registrar, StudentExitRequest::findOrFail($exitRequestId), $student->id);
            }
            $leaving = StudentLeaving::create([
                'student_id' => $student->id, 'kind' => $kind, 'last_day' => $lastDay->toDateString(), 'places' => $places->pluck('id')->all(),
                'documents' => $documents, 'exit_request_id' => $exitRequestId, 'recorded_by' => $registrar->id,
            ]);

            $left = $places->where('status', 'Left');
            $this->notifyTeachers($left, $student, 'student_left', fn ($class) => "{$student->name} left {$class}",
                "Last school day: {$lastDay->format('j M Y')}. They stay on the attendance lists up to that day. Their marks stay in the gradebook under Left, and new ones can't be entered.");
            $this->audit->log($registrar, self::KINDS[$kind]['action'], 'Student', $student->id, array_filter([
                'last_day' => $lastDay->toDateString(), 'leaving' => $leaving->id,
                'left' => $left->map(fn ($e) => $e->section->name)->values()->all(),
                'given_up' => $places->where('status', 'Withdrawn')->map(fn ($e) => $e->section->name)->values()->all(),
                'exit_request_id' => $exitRequestId,
            ]));

            return $leaving;
        }, AuditService::ATTEMPTS);
    }

    // --- Undo -----------------------------------------------------------------------------------

    /** The leaving Undo would take back: the student is marked as left by it and isn't back. */
    public function undoable(Student $student): ?StudentLeaving
    {
        return $student->enrollment_status === 'Enrolled' || StudentId::isErased($student->student_id_number) ? null
            : StudentLeaving::open()->where('student_id', $student->id)->latest('id')->first();
    }

    /**
     * Terms locked while the student was marked as left, in which they stay without a position.
     * $canReopen: only those the Principal can still reopen, in the active school year.
     *
     * @return list<string>
     */
    public function lockedWithout(StudentLeaving $leaving, bool $canReopen = false): array
    {
        $years = Section::whereIn('id', Enrollment::whereIn('id', $leaving->places)->select('section_id'))->pluck('academic_year_id');

        return Term::whereIn('academic_year_id', $years)->where('is_locked', true)->whereDate('end_date', '>', $leaving->last_day)
            ->when($canReopen, fn ($q) => $q->whereIn('academic_year_id', AcademicYear::where('is_active', true)->select('id')))
            ->whereHas('resultFreezes', fn ($q) => $q->whereNull('lifted_at')->where('created_at', '>', $leaving->created_at))
            ->orderBy('sequence')->pluck('name')->all();
    }

    /**
     * A leaving recorded by mistake: the student, their class and the exit request go back to how they
     * were (one class only, see laterPlacesToDrop()), and the drafts it made are cancelled unless one was printed.
     *
     * @return list<string> what the Registrar still has to know
     */
    public function undo(User $registrar, Student $student, string $reason): array
    {
        $years = $this->yearIds($student);

        return DB::transaction(function () use ($registrar, $student, $reason, $years) {
            $student = $this->lock($student, $years);
            $leaving = $this->undoable($student);
            if (! $leaving) {
                throw new ActionRefused("There is no leaving to undo for {$student->name}. Nothing was changed.");
            }
            $places = Enrollment::with('section.academicYear')->whereIn('id', $leaving->places)->orderBy('id')->lockForUpdate()->get();
            // One class at a time: with a place this year, a later year's isn't given back.
            $spare = $this->laterPlacesToDrop($places);
            $places = $places->diff($spare)->values();
            if ($problem = $this->otherPlaceProblem($student, $leaving)) {
                throw new ActionRefused($problem.' Nothing was changed.');
            }
            $sections = Section::whereIn('id', $places->pluck('section_id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            if ($archived = $sections->first->isArchived()) {
                throw new ActionRefused("{$archived->name} is archived. Restore it first, then undo the leaving. Nothing was changed.");
            }

            $student->update(['enrollment_status' => 'Enrolled']);
            $notes = [];
            foreach ($places as $place) {
                $place->update(['status' => 'Active']);
                $taken = Enrollment::where('section_id', $place->section_id)->where('status', 'Active')->count();
                $seats = $sections[$place->section_id]->capacity;
                if ($taken > $seats) {
                    $notes[] = "{$place->section->name} now has {$taken} students for {$seats} ".str('seat')->plural($seats).'.';
                }
            }
            $dropped = $this->dropLaterPlaces($spare, $notes);
            $cancelled = $this->cancelDrafts($leaving, $notes);
            if ($leaving->exit_request_id) {
                $this->exits->reopenAfterUndo($registrar, StudentExitRequest::findOrFail($leaving->exit_request_id));
                $notes[] = 'The exit request is pending again.';
            }
            if ($locked = $this->lockedWithout($leaving)) {
                $notes[] = implode(' and ', $locked).(count($locked) === 1 ? ' was' : ' were').' locked in the meantime, so the student has no position there.'
                    .($this->lockedWithout($leaving, canReopen: true) ? ' The Principal can ask to count them again, with a reopen.' : '');
            }
            $leaving->update(['undone_by' => $registrar->id, 'undone_at' => now(), 'undo_reason' => $reason]);

            $this->notifyTeachers($places->filter(fn ($e) => ! $this->isLaterYear($e->section)), $student, 'student_leaving_undone', fn ($class) => "{$student->name} is back in {$class}",
                "They were marked as left by mistake (last school day {$leaving->last_day->format('j M Y')}). Check their attendance and marks since then.");
            $this->audit->log($registrar, 'Undid leaving', 'Student', $student->id, array_filter([
                'leaving' => $leaving->id, 'last_day' => $leaving->last_day->toDateString(), 'status' => ['from' => $leaving->kind, 'to' => 'Enrolled'],
                'reason' => $reason, 'classes' => $places->map(fn ($e) => $e->section->name)->all(), 'places_not_given_back' => $dropped, 'drafts_cancelled' => $cancelled,
            ]));

            return $notes;
        }, AuditService::ATTEMPTS);
    }

    /** @return list<string> the types removed: drafts nobody has decided on. What was sent for approval or printed is kept. */
    private function cancelDrafts(StudentLeaving $leaving, array &$notes): array
    {
        $documents = DocumentRequest::whereIn('id', $leaving->documents)->orderBy('id')->lockForUpdate()->get();
        $printed = $documents->filter(fn (DocumentRequest $d) => $d->generated_at !== null || $d->status === 'Printed');
        if ($printed->isNotEmpty()) {
            $notes[] = $printed->pluck('type')->implode(' and ').' was already printed, so the documents were kept. Ask for the printed copy back.';

            return [];
        }
        [$drafts, $sent] = $documents->partition(fn (DocumentRequest $d) => $d->status === 'Draft');
        if ($sent->isNotEmpty()) {
            $notes[] = $sent->pluck('type')->implode(' and ').' was already sent for approval, so it was kept on Documents.';
        }
        $drafts->each->delete();

        return $drafts->pluck('type')->values()->all();
    }

    // --- Coming back ----------------------------------------------------------------------------

    /** Why a student who left, or finished their class, can't be put in a class of this school year here, or null. */
    public function returnProblem(Student $student, int $academicYearId): ?string
    {
        $leaving = $this->undoable($student);
        $place = $leaving ? Enrollment::with('section')->whereIn('id', $leaving->places)->where('status', 'Left')
            ->whereHas('section', fn ($q) => $q->where('academic_year_id', $academicYearId))->first() : null;

        if (! $place) {
            return $this->endedPlaceProblem($student, $academicYearId, $leaving !== null);
        }
        $on = $leaving->last_day->format('j M Y');

        return $student->enrollment_status === 'Graduated'
            ? "the student is marked Graduated from {$place->section->name} this school year (last school day {$on}). If that was a mistake, use Undo leaving on the student's record"
            : "the student left {$place->section->name} this school year (last school day {$on}). If that was a mistake, use Undo leaving on the student's record. If they came back, use Enrol again there";
    }

    /**
     * A student whose place in that year has ended, finished (Completed) or left (Left, and they came back
     * since): it is never opened again. Graduated by a promotion batch there is no leaving record; promoted
     * first and marked as left later ($undoable), there is one.
     */
    private function endedPlaceProblem(Student $student, int $academicYearId, bool $undoable): ?string
    {
        $places = Enrollment::with('section.academicYear')->where('student_id', $student->id)->whereIn('status', ['Active', 'Completed', 'Left'])
            ->whereHas('section', fn ($q) => $q->where('academic_year_id', $academicYearId))->latest('id')->get();
        $place = $places->firstWhere('status', 'Completed') ?? $places->firstWhere('status', 'Left');

        if (! $place || $places->contains('status', 'Active')) {
            return null;
        }
        if ($place->status === 'Left') {
            return "the student left {$place->section->name} in {$place->section->academicYear->year_label}, and a class place that has ended isn't opened again";
        }
        if ($student->enrollment_status !== 'Graduated') {
            return "the student finished {$place->section->name} in {$place->section->academicYear->year_label}, and a finished class isn't opened again"
                .($undoable ? ". If marking them as left was a mistake, use Undo leaving on the student's record" : '');
        }

        return $undoable
            ? "the student finished {$place->section->name} in {$place->section->academicYear->year_label} and is marked Graduated. If that was a mistake, use Undo leaving on the student's record"
            : "the student graduated from {$place->section->name} in {$place->section->academicYear->year_label}, so they can't be enrolled again in that school year. They can come back in a later one"
                .(app(PromotionService::class)->undoableGraduation($student) ? '. If that was a mistake, the Principal can undo the graduation on Approvals' : '');
    }

    /**
     * Of these places (with their section), the active one in another year than this, unless that year is
     * over, that is, before the active one: a place left active there (a student held or never promoted)
     * doesn't count. A new place would be the student's second.
     *
     * @param  Collection<int, Enrollment>  $places
     */
    public function placeElsewhere(Collection $places, int $academicYearId): ?Enrollment
    {
        $others = $places->filter(fn ($e) => $e->status === 'Active' && (int) $e->section->academic_year_id !== $academicYearId);
        if ($others->isEmpty()) {
            return null;
        }
        $active = (string) AcademicYear::where('is_active', true)->value('year_label');

        return $others->first(fn ($e) => $e->section->academicYear?->year_label >= $active);
    }

    /** The class place in the active school year that the student left and can come back to, or null. */
    public function returnPlace(Student $student): ?Enrollment
    {
        $leaving = $this->undoable($student);

        return $leaving ? Enrollment::with('section.academicYear')->whereIn('id', $leaving->places)->where('status', 'Left')
            ->whereHas('section.academicYear', fn ($q) => $q->where('is_active', true))->latest('id')->first() : null;
    }

    /** Why a student marked Graduated this school year can't be enrolled again in it, or null. Their way back is undo(). */
    public function graduatedProblem(Student $student): ?string
    {
        return $student->enrollment_status === 'Graduated' && $this->returnPlace($student)
            ? "{$student->name} is marked Graduated, so they can't be enrolled again this school year. If that was a mistake, use \"Undo leaving\"." : null;
    }

    /**
     * The classes the student can come back to: their own, and the others of the grade when nothing is
     * recorded for them in it (Class Placement's rule for a move).
     *
     * @return array{place: Enrollment, sections: Collection<int, Section>, recorded: ?string}|null
     */
    public function returnChoices(Student $student): ?array
    {
        if ($this->graduatedProblem($student) || ! $place = $this->returnPlace($student)) {
            return null;
        }
        $kinds = $this->placement->blockersIn($place->section, [$student->id])[$student->id];
        $others = $kinds === [] && $place->section->grade_level_id ? Section::active()->where('academic_year_id', $place->section->academic_year_id)
            ->where('grade_level_id', $place->section->grade_level_id)->whereKeyNot($place->section_id)->orderByGradeLevel()->get() : collect();

        return ['place' => $place, 'sections' => collect([$place->section])->concat($others), 'recorded' => $kinds === [] ? null : ClassPlacementService::describe($kinds)];
    }

    /**
     * A student who left is back in the same school year, from $firstDay. The days between don't count
     * (TimeAway), and a term locked meanwhile stays as it was locked. Not for a mistake: that is undo().
     *
     * @return list<string> what the Registrar still has to know
     */
    public function comeBack(User $registrar, Student $student, Carbon $firstDay, Section $target): array
    {
        $years = $this->yearIds($student);

        return DB::transaction(function () use ($registrar, $student, $firstDay, $target, $years) {
            $student = $this->lock($student, $years);
            if ($problem = $this->graduatedProblem($student)) {
                throw new ActionRefused($problem.' Nothing was changed.');
            }
            $leaving = $this->undoable($student);
            $place = $leaving ? $this->returnPlace($student) : null;
            if (! $place) {
                throw new ActionRefused("{$student->name} has no class to come back to this school year. For a later year, use Student List Import or an application. Nothing was changed.");
            }
            if ($problem = $this->returnDateProblem($leaving, $place, $firstDay) ?? $this->otherPlaceProblem($student, $leaving)) {
                throw new ActionRefused($problem.' Nothing was changed.');
            }
            $from = $place->section;
            $target = Section::whereKey($target->id)->lockForUpdate()->firstOrFail();
            $student->update(['enrollment_status' => 'Enrolled']);
            if ($problem = $this->returnClassProblem($student, $from, $target)) {
                throw new ActionRefused($problem.' Nothing was changed.');
            }

            $locked = $this->lockedWithout($leaving);
            $place->update(['status' => 'Active', 'section_id' => $target->id]);
            $leaving->update(['return_date' => $firstDay->toDateString(), 'returned_by' => $registrar->id, 'returned_at' => now()]);

            $notes = [];
            $dropped = $this->dropLaterPlaces($this->laterPlacesToDrop(Enrollment::with('section.academicYear')->whereIn('id', $leaving->places)->orderBy('id')->lockForUpdate()->get()), $notes);
            if ($locked) {
                $notes[] = implode(' and ', $locked).(count($locked) === 1 ? ' was' : ' were').' locked while the student was away, so they have no position there.';
            }

            $place->setRelation('section', $target);
            $this->notifyTeachers(collect([$place]), $student, 'student_returned', fn ($class) => "{$student->name} is back in {$class}",
                "First day back: {$firstDay->format('j M Y')}. The days since {$leaving->last_day->format('j M Y')} don't count. Attendance and marks can be entered for them again.");
            $this->audit->log($registrar, 'Enrolled student again', 'Student', $student->id, array_filter([
                'leaving' => $leaving->id, 'last_day' => $leaving->last_day->toDateString(), 'first_day_back' => $firstDay->toDateString(),
                'status' => ['from' => $leaving->kind, 'to' => 'Enrolled'], 'class' => $target->name,
                'class_left' => $from->id === $target->id ? null : $from->name, 'places_not_given_back' => $dropped,
            ]));

            return $notes;
        }, AuditService::ATTEMPTS);
    }

    private function returnDateProblem(StudentLeaving $leaving, Enrollment $place, Carbon $firstDay): ?string
    {
        $yearEnd = Term::where('academic_year_id', $place->section->academic_year_id)->max('end_date');

        return match (true) {
            $firstDay->lte($leaving->last_day) => "The first day back must be after the last school day, {$leaving->last_day->format('j M Y')}.",
            $firstDay->gt(today()) => "The first day back can't be in the future. Enrol the student again on or after that day.",
            $yearEnd !== null && $firstDay->gt($yearEnd) => 'This school year ended on '.Carbon::parse($yearEnd)->format('j M Y').'. Enrol the student in the next school year instead.',
            default => null,
        };
    }

    /** The same class again, or another of the grade by Class Placement's rules. Read under the class's lock. */
    private function returnClassProblem(Student $student, Section $from, Section $target): ?string
    {
        if ($target->isArchived()) {
            return "{$target->name} is archived. Restore it first.";
        }
        if ($target->id !== $from->id) {
            if ($target->academic_year_id !== $from->academic_year_id || ! $target->grade_level_id || $target->grade_level_id !== $from->grade_level_id) {
                return "{$target->name} isn't a class of the same grade this school year.";
            }
            if ($kinds = $this->placement->blockersIn($from, [$student->id])[$student->id]) {
                return "{$student->name} has ".ClassPlacementService::describe($kinds)." in {$from->name} this year, so can only come back to that class.";
            }
            if ($earlier = Enrollment::where('section_id', $target->id)->where('student_id', $student->id)->sharedLock()->value('status')) {
                return "{$student->name} has an earlier {$earlier} enrolment in {$target->name}, so can't be placed there.";
            }
            if ($problem = $this->placement->refusalFor($student, $target)) {
                return $problem;
            }
        }

        return $this->seatsTaken($target) >= $target->capacity
            ? "{$target->name} has no open seat. Raise its seats on Sections first." : null;
    }

    /** A locking read: a plain one would miss a place given while this waited for the class's lock. */
    private function seatsTaken(Section $section): int
    {
        return Enrollment::where('section_id', $section->id)->where('status', 'Active')->sharedLock()->pluck('id')->count();
    }

    /**
     * Of the places a leaving ended, those of a later school year that can't come back with this year's:
     * a student has one class at a time. Without a place this year (promoted, then left), theirs is the
     * later one, and it does come back. A place in a year before the active one doesn't count.
     *
     * @param  Collection<int, Enrollment>  $places  with their section and its year
     * @return Collection<int, Enrollment>
     */
    public function laterPlacesToDrop(Collection $places): Collection
    {
        $active = (string) AcademicYear::where('is_active', true)->value('year_label');
        $later = $places->filter(fn ($e) => $this->isLaterYear($e->section))->sortBy(fn ($e) => $e->section->academicYear?->year_label)->values();

        return $places->contains(fn ($e) => $e->section->academicYear?->year_label === $active) ? $later : $later->slice(1)->values();
    }

    /**
     * The place never began, so its row goes: left as given up, it would keep the student out of that same
     * class when they are promoted. With anything recorded in it, it stays. @return list<string> for the audit
     */
    private function dropLaterPlaces(Collection $places, array &$notes): array
    {
        $stuck = false;
        $dropped = $places->map(function (Enrollment $place) use (&$notes, &$stuck) {
            [$class, $year] = [$place->section->name, $place->section->academicYear->year_label];
            $unused = $this->placement->blockersIn($place->section, [$place->student_id])[$place->student_id] === [];
            $notes[] = "Their place in {$class} for {$year} isn't given back: a student has one class at a time. Choose ".($unused ? 'a' : 'another').' class for that year with their promotion.';
            // Prepared while they had that place, so without a class, or for one that stays closed to them.
            $stuck = $stuck || PromotionBatchItem::where('student_id', $place->student_id)->where('action', 'Promote')
                ->where(fn ($q) => $q->whereNull('to_section_id')->when(! $unused, fn ($q) => $q->orWhere('to_section_id', $place->section_id)))
                ->whereHas('batch', fn ($q) => $q->whereIn('status', ['Pending', 'VP_Approved']))->exists();
            if ($unused) {
                $place->delete();
            }

            return "{$class} ({$year}), enrolment {$place->id}, ".($unused ? 'removed' : 'kept as given up');
        })->all();
        if ($stuck) {
            $notes[] = 'A promotion batch that waits for approval has no class they can go to. Ask the VP or the Principal to return it.';
        }

        return $dropped;
    }

    /** A place this leaving didn't end, active in this year or a later one: giving one back would make two. */
    private function otherPlaceProblem(Student $student, StudentLeaving $leaving): ?string
    {
        $active = (string) AcademicYear::where('is_active', true)->value('year_label');
        $other = Enrollment::with('section.academicYear')->where('student_id', $student->id)->where('status', 'Active')->whereNotIn('id', $leaving->places)->sharedLock()->get()
            ->first(fn ($e) => $e->section->academicYear?->year_label >= $active);

        return $other ? "{$student->name} already has a place in {$other->section->name} ({$other->section->academicYear?->year_label}), so can't be given a second one." : null;
    }

    // --- Left before the last school day was recorded -------------------------------------------

    /**
     * Students marked as left before this system recorded the last school day (December 2026): their
     * class place is still Active and nothing says when they left. Not a student graduated by a promotion
     * batch of the active year who still has an old place from an earlier one: while that graduation can be
     * undone, a leaving would get in the way.
     */
    public static function withoutLastDay()
    {
        return Student::query()->where('enrollment_status', '!=', 'Enrolled')
            ->where('student_id_number', 'not like', StudentId::ERASED_PREFIX.'%')
            ->whereHas('enrollments', fn ($q) => $q->where('status', 'Active'))
            ->whereDoesntHave('leavings', fn ($q) => $q->open())
            ->where(fn ($q) => $q->where('enrollment_status', '!=', 'Graduated')
                ->orWhereNotIn('students.id', PromotionBatchItem::graduations()->standing()->whereHas('batch', fn ($b) => $b->where('status', 'Applied')
                    ->whereHas('fromSection.academicYear', fn ($y) => $y->where('is_active', true)))->select('student_id')));
    }

    /**
     * Add the missing last school day: the class place becomes Left (a later year's is given up). No
     * drafts and no notices: those belong to the day they left. Locked terms keep who had left as
     * known when they were locked.
     */
    public function recordLastDay(User $actor, Student $student, Carbon $lastDay, array $details = []): StudentLeaving
    {
        $years = $this->yearIds($student);

        return DB::transaction(function () use ($actor, $student, $lastDay, $details, $years) {
            $student = $this->lock($student, $years);
            if (! self::withoutLastDay()->whereKey($student->id)->exists()) {
                throw new ActionRefused("{$student->name} has no last school day to add. Nothing was changed.");
            }
            if ($problem = $this->dateProblem($student, $lastDay)) {
                throw new ActionRefused($problem.' Nothing was changed.');
            }
            $places = $this->places($student, lock: true);
            foreach ($places as $place) {
                $place->update(['status' => $this->becomesLeft($place, $lastDay) ? 'Left' : 'Withdrawn']);
            }
            $leaving = StudentLeaving::create([
                'student_id' => $student->id, 'kind' => $student->enrollment_status === 'Graduated' ? 'Graduated' : 'Transferred',
                'last_day' => $lastDay->toDateString(), 'places' => $places->pluck('id')->all(), 'documents' => [], 'recorded_by' => $actor->id,
            ]);
            $this->audit->log($actor, 'Recorded last school day', 'Student', $student->id, array_filter([
                'last_day' => $lastDay->toDateString(), 'leaving' => $leaving->id,
                'left' => $places->where('status', 'Left')->map(fn ($e) => $e->section->name)->values()->all(),
                'given_up' => $places->where('status', 'Withdrawn')->map(fn ($e) => $e->section->name)->values()->all(),
            ]) + $details);

            return $leaving;
        }, AuditService::ATTEMPTS);
    }

    /** @return array{0: string, 1: int}|null the day the audit log says they were marked as left, and that entry's id */
    public function dayFromAudit(Student $student): ?array
    {
        $entry = AuditLog::where('entity_type', 'Student')->where('entity_id', $student->id)
            ->whereIn('action', array_column(self::KINDS, 'action'))->latest('id')->first(['id', 'created_at', 'action']);
        // Only the entry that gave the student the status they have now.
        $kind = $student->enrollment_status === 'Graduated' ? 'Graduated' : 'Transferred';

        return $entry && $entry->action === self::KINDS[$kind]['action'] ? [$entry->created_at->toDateString(), $entry->id] : null;
    }

    /**
     * A student who left starts again in a later school year. The time away ends when that year begins,
     * never before the year they left is over: a planned year may have no dates or terms yet.
     */
    public function returned(User $actor, Student $student, int $academicYearId): void
    {
        $start = AcademicYear::find($academicYearId)?->starts_on ?? $this->yearStart($academicYearId);
        foreach (StudentLeaving::open()->where('student_id', $student->id)->get() as $leaving) {
            $yearEnd = Term::whereIn('academic_year_id', Section::whereIn('id', Enrollment::whereIn('id', $leaving->places)->where('status', 'Left')->select('section_id'))->select('academic_year_id'))->max('end_date');
            $earliest = Carbon::parse($yearEnd ?? $leaving->last_day)->startOfDay()->max($leaving->last_day)->addDay();
            $leaving->update(['return_date' => ($start ? $earliest->max($start) : $earliest)->toDateString(), 'returned_by' => $actor->id, 'returned_at' => now()]);
        }
    }

    // --------------------------------------------------------------------------------------------

    /**
     * The student, locked, after the terms of their classes' years: a term being locked at this moment
     * finishes first (or waits), so its results clearly come before or after the leaving.
     */
    private function lock(Student $student, Collection $years): Student
    {
        Term::whereIn('academic_year_id', $years)->orderBy('id')->sharedLock()->get(['id']);

        return Student::lockForPlacement([$student->id])->first() ?? abort(404);
    }

    /** Read before the transaction, so its first read is already the locked one. */
    private function yearIds(Student $student): Collection
    {
        return Section::whereIn('id', Enrollment::where('student_id', $student->id)->select('section_id'))->distinct()->pluck('academic_year_id');
    }

    /** @return Collection<int, Enrollment> the places the student holds now, newest school year first */
    private function places(Student $student, bool $lock = false): Collection
    {
        return Enrollment::with('section.academicYear')->where('student_id', $student->id)->where('status', 'Active')
            ->when($lock, fn ($q) => $q->orderBy('id')->lockForUpdate())->get()
            ->sortByDesc(fn ($e) => $e->section->academicYear?->year_label, SORT_STRING)->values();
    }

    /** Left when the student was in the class at all; a place that never began is given up. */
    private function becomesLeft(Enrollment $place, Carbon $lastDay): bool
    {
        $start = $this->yearStart($place->section->academic_year_id);

        return ! $this->isLaterYear($place->section) && (! $start || $lastDay->gte($start));
    }

    private function isLaterYear(Section $section): bool
    {
        $active = AcademicYear::where('is_active', true)->value('year_label');

        return $active !== null && $section->academicYear?->year_label > $active;
    }

    private function yearStart(int $academicYearId): ?Carbon
    {
        $start = Term::where('academic_year_id', $academicYearId)->min('start_date');

        return $start ? Carbon::parse($start)->startOfDay() : null;
    }

    /** The homeroom teacher and the current subject teachers of each class, once per person and class. */
    private function notifyTeachers(Collection $places, Student $student, string $kind, callable $title, string $body): void
    {
        foreach ($places as $place) {
            $ids = TeachingAssignment::current()->where('section_id', $place->section_id)->pluck('teacher_id')->push($place->section->homeroom_teacher_id)->filter()->unique();
            // A staff profile's id is its user's id.
            foreach (User::whereIn('id', $ids)->where('status', 'Active')->get() as $teacher) {
                $teacher->notify(new StudentLeavingNotice($kind, $student->id, $title($place->section->name), $body));
            }
        }
    }
}
