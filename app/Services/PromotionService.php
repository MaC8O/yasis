<?php

namespace App\Services;

use App\Exceptions\ActionRefused;
use App\Models\AcademicYear;
use App\Models\DocumentRequest;
use App\Models\Enrollment;
use App\Models\PromotionBatch;
use App\Models\PromotionBatchItem;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentLeaving;
use App\Models\SystemSetting;
use App\Models\TermReopening;
use App\Models\User;
use App\Notifications\ResultsNotice;
use App\Support\StudentId;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The two keys of a promotion batch: the VP approves or returns it, then the Principal applies or
 * returns it. Each decision locks the batch and reads its status again, so the first one wins and
 * the second person sees what already happened.
 *
 * When the Principal applies a batch, every student is checked again, with their record locked:
 * - someone who left the school, or is no longer in the class, is skipped with the reason;
 * - someone already placed in a later school year keeps that class (never two classes);
 * - everyone else gets the batch's decision.
 * SUPW Incomplete or a wrong target class refuses the whole batch: those need a decision first.
 * Each item keeps what happened (PromotionBatchItem::outcome); waiting() lists who still needs one.
 * undoGraduation() takes back one student graduated by mistake, until the next school year is active.
 */
class PromotionService
{
    public function __construct(private AuditService $audit, private ResultService $results) {}

    public function vpApprove(PromotionBatch $batch, User $vp): void
    {
        DB::transaction(function () use ($batch, $vp) {
            $batch = $this->lock($batch, 'Pending');
            $this->refuseWhileReopened($batch);
            $batch->update(['status' => 'VP_Approved', 'vp_approved_by' => $vp->staffProfile->id, 'vp_approved_at' => now()]);
            $this->audit->log($vp, 'VP approved promotion batch (first key)', 'PromotionBatch', $batch->id);
        }, AuditService::ATTEMPTS);
    }

    public function vpReturn(PromotionBatch $batch, User $vp): void
    {
        DB::transaction(function () use ($batch, $vp) {
            $batch = $this->lock($batch, 'Pending');
            $batch->update(['status' => 'Rejected', 'vp_approved_by' => $vp->staffProfile->id, 'vp_approved_at' => now()]);
            $this->audit->log($vp, 'VP rejected promotion batch', 'PromotionBatch', $batch->id);
        }, AuditService::ATTEMPTS);
    }

    public function principalReturn(PromotionBatch $batch, User $principal, ?string $reason): void
    {
        DB::transaction(function () use ($batch, $principal, $reason) {
            $batch = $this->lock($batch, 'VP_Approved');
            $batch->update(['status' => 'Rejected', 'principal_approved_by' => $principal->staffProfile->id, 'principal_approved_at' => now(), 'return_reason' => $reason]);
            $this->audit->log($principal, 'Principal rejected promotion batch', 'PromotionBatch', $batch->id, $reason !== null ? ['reason' => $reason] : null);
        }, AuditService::ATTEMPTS);
    }

    /**
     * All or nothing: every student's decision, the batch, the notices and the audit entry, or none.
     *
     * @return array{applied: int, skipped: list<string>, kept: list<string>} the sentences name the students
     */
    public function apply(PromotionBatch $batch, User $principal): array
    {
        return DB::transaction(function () use ($batch, $principal) {
            // Locks before any plain read, so everything below is read as it is now.
            $batch = $this->lock($batch, 'VP_Approved');
            Student::lockForPlacement(DB::table('promotion_batch_items')->where('promotion_batch_id', $batch->id)->lockForUpdate()->pluck('student_id'));
            $this->refuseWhileReopened($batch);

            $batch->load(['items.student', 'fromSection.academicYear']);
            $plan = $this->plan($batch, lock: true);
            $going = $batch->items->filter(fn ($item) => $plan[$item->id]['outcome'] !== PromotionBatchItem::SKIPPED);
            if ($going->isEmpty()) {
                throw new ActionRefused('Not applied: every student in this batch would be skipped. '.implode(' ', $this->sentences($batch, $plan)['skipped'])
                    .' Return the batch to the Registrar.');
            }
            $this->refuseUndecidable($batch, $going, $plan);

            foreach ($batch->items as $item) {
                ['outcome' => $outcome, 'reason' => $reason, 'kept' => $kept] = $plan[$item->id];
                if ($outcome !== PromotionBatchItem::SKIPPED) {
                    $this->applyItem($batch, $item, $kept !== null);
                }
                $item->update(['outcome' => $outcome, 'skip_reason' => $reason, 'kept_section_id' => $kept?->id]);
            }
            $batch->update(['status' => 'Applied', 'principal_approved_by' => $principal->staffProfile->id, 'principal_approved_at' => now(), 'applied_at' => now()]);

            $sentences = $this->sentences($batch, $plan);
            $this->notify($batch, $sentences);

            // Last, so the audit chain's turn is held as briefly as possible.
            $skipped = $batch->items->filter->isSkipped();
            $keeping = $batch->items->where('outcome', PromotionBatchItem::KEPT);
            $this->audit->log($principal, 'Principal co-approved and applied promotion batch', 'PromotionBatch', $batch->id, array_filter([
                'skipped' => $skipped->map(fn ($i) => ['student_id' => $i->student_id, 'reason' => $i->skip_reason])->values()->all(),
                'kept_class' => $keeping->map(fn ($i) => ['student_id' => $i->student_id, 'section_id' => $i->kept_section_id])->values()->all(),
            ]) ?: null);

            return ['applied' => $going->count()] + $sentences;
        }, AuditService::ATTEMPTS); // a deadlock tries the whole batch again
    }

    // --- Undo graduation ------------------------------------------------------------------------

    /**
     * The students graduated by this school year's batches, for the Principal's page: each with the reason
     * their graduation can't be undone, or null, and the certificates prepared since.
     *
     * @return Collection<int, array{batch: PromotionBatch, rows: Collection<int, array{item: PromotionBatchItem, problem: ?string, documents: Collection}>}>
     */
    public function graduates(): Collection
    {
        $batches = PromotionBatch::where('status', 'Applied')->whereHas('fromSection.academicYear', fn ($q) => $q->where('is_active', true))
            ->with(['fromSection.academicYear', 'items' => fn ($q) => $q->graduations(), 'items.student' => fn ($q) => $q->select(Student::BASIC)])
            ->latest('applied_at')->latest('id')->get()->filter(fn ($b) => $b->items->isNotEmpty());
        $ids = $batches->flatMap(fn ($b) => $b->items->pluck('student_id'))->unique();
        $places = Enrollment::with('section.academicYear')->whereIn('student_id', $ids)->get()->groupBy('student_id');
        $left = StudentLeaving::open()->whereIn('student_id', $ids)->pluck('student_id')->flip();
        $documents = $this->certificates($ids)->groupBy('student_id');

        return $batches->map(fn ($batch) => ['batch' => $batch, 'rows' => $batch->items->sortBy('student.name')->map(fn ($item) => [
            'item' => $item,
            'problem' => $this->graduationProblem($batch, $item, $item->student, $places->get($item->student_id, collect()), $left->has($item->student_id)),
            'documents' => $documents->get($item->student_id, collect())->where('created_at', '>=', $batch->applied_at),
        ])->values()])->values();
    }

    /** The student's graduation by a batch of the active school year, if the Principal can still undo it. */
    public function undoableGraduation(Student $student): ?PromotionBatchItem
    {
        if ($student->enrollment_status !== 'Graduated') {
            return null;
        }
        $item = PromotionBatchItem::with('batch.fromSection.academicYear')->graduations()->standing()->where('student_id', $student->id)
            ->whereHas('batch', fn ($q) => $q->where('status', 'Applied'))->latest('id')->first();

        return $item && $this->graduationProblem($item->batch, $item, $student, Enrollment::with('section.academicYear')->where('student_id', $student->id)->get(),
            StudentLeaving::open()->where('student_id', $student->id)->exists()) === null ? $item : null;
    }

    /**
     * Take back one student's graduation by a batch, applied by mistake: Enrolled again, and their place in
     * the class Active again. Nobody else in the batch changes. The batch keeps the decision, marked undone,
     * and the student waits for a new one ({@see waiting()}). Results don't change: a finished place counts
     * like an active one.
     *
     * @return list<string> what the Principal still has to know
     */
    public function undoGraduation(PromotionBatch $batch, int $studentId, User $principal, string $reason): array
    {
        return DB::transaction(function () use ($batch, $studentId, $principal, $reason) {
            // Locks before any plain read, in apply()'s order. The year too: activating the next one ends the time to undo.
            $batch = PromotionBatch::lockForUpdate()->findOrFail($batch->id);
            $student = Student::lockForPlacement([$studentId])->first() ?? abort(404);
            $section = Section::lockForUpdate()->findOrFail($batch->from_section_id);
            $section->setRelation('academicYear', AcademicYear::sharedLock()->findOrFail($section->academic_year_id));
            $batch->setRelation('fromSection', $section);
            $places = Enrollment::with('section.academicYear')->where('student_id', $student->id)->orderBy('id')->lockForUpdate()->get();
            $item = PromotionBatchItem::where('promotion_batch_id', $batch->id)->where('student_id', $student->id)->graduations()->lockForUpdate()->first();
            abort_unless($item && $batch->status === 'Applied', 404);
            if ($problem = $this->graduationProblem($batch, $item, $student, $places, StudentLeaving::open()->where('student_id', $student->id)->exists())) {
                throw new ActionRefused($problem.' Nothing was changed.');
            }

            $student->update(['enrollment_status' => 'Enrolled']);
            $places->firstWhere('section_id', $section->id)->update(['status' => 'Active']);
            $item->update(['outcome' => PromotionBatchItem::UNDONE]);

            $notes = [];
            $taken = Enrollment::where('section_id', $section->id)->where('status', 'Active')->count();
            if ($taken > $section->capacity) {
                $notes[] = "{$section->name} now has {$taken} students for {$section->capacity} ".str('seat')->plural($section->capacity).'.';
            }
            if ($text = self::certificatesText($this->certificates([$student->id])->where('created_at', '>=', $batch->applied_at))) {
                $notes[] = $text;
            }
            // Prepared before the first one was applied: it would decide them again.
            $waiting = PromotionBatchItem::where('student_id', $student->id)->whereHas('batch', fn ($q) => $q->whereIn('status', ['Pending', 'VP_Approved']))->pluck('action');
            if ($waiting->isNotEmpty()) {
                $notes[] = "Another batch that waits for approval also names them ({$waiting->unique()->implode(', ')}). The VP or the Principal can return it if that is wrong.";
            }
            $this->notifyUndone($batch, $student, $reason, $notes);
            array_push($notes, ...$this->newBatchProblems($section));
            $this->audit->log($principal, 'Undid graduation', 'Student', $student->id, [
                'batch' => $batch->id, 'class' => $section->name, 'status' => ['from' => 'Graduated', 'to' => 'Enrolled'], 'reason' => $reason,
            ]);

            return $notes;
        }, AuditService::ATTEMPTS);
    }

    /** @return list<string> what has to happen before the Registrar can prepare the new batch */
    private function newBatchProblems(Section $section): array
    {
        $problems = [];
        if (SystemSetting::get('promotion_window_open', '1') !== '1') {
            $problems[] = 'The promotion window is closed. Open it on Setup & Controls, so the Registrar can prepare a new batch.';
        }
        if ($open = TermReopening::openFor($section->id)) {
            $problems[] = "The Registrar can prepare a new batch once the reopen of {$open->term->name} is finished.";
        } elseif ($this->results->promotionBlocker($section)) {
            $problems[] = 'The Registrar can prepare a new batch once every term of the year is locked.';
        }

        return $problems;
    }

    /**
     * Why this graduation can't be undone, or null.
     *
     * @param  Collection<int, Enrollment>  $places  all the student's places, with their section and its year
     */
    private function graduationProblem(PromotionBatch $batch, PromotionBatchItem $item, Student $student, Collection $places, bool $left): ?string
    {
        $section = $batch->fromSection;
        $year = (string) $section->academicYear?->year_label;
        $elsewhere = $places->first(fn ($e) => $e->status === 'Active' && ((string) $e->section->academicYear?->year_label >= $year));

        return match (true) {
            $item->isUndone() => "{$student->name}'s graduation was already undone.",
            StudentId::isErased($student->student_id_number), $student->enrollment_status !== 'Graduated' => "{$student->name} isn't marked Graduated any more.",
            // Marked Graduated or left on their record since: that has its own undo.
            $left => "{$student->name} was marked as left on their record. The Registrar can use \"Undo leaving\" there.",
            ! $section->academicYear?->is_active => "{$year} isn't the active school year any more. {$student->name} can come back through Student List Import or an application.",
            $section->isArchived() => "{$section->name} is archived. Restore the class first.",
            $elsewhere !== null => "{$student->name} already has a place in {$elsewhere->section->name} ({$elsewhere->section->academicYear?->year_label}).",
            $places->firstWhere('section_id', $section->id)?->status !== 'Completed' => "{$student->name}'s place in {$section->name} was changed since.",
            default => null,
        };
    }

    /** Certificates and transcripts, which a graduate gets. @param  iterable<int>  $studentIds */
    private function certificates(iterable $studentIds): Collection
    {
        return DocumentRequest::whereIn('student_id', collect($studentIds))->whereIn('type', ['Completion Certificate', 'Transcript'])->orderBy('id')->get();
    }

    /** What to do about the certificates prepared since the graduation; they are kept. */
    public static function certificatesText(Collection $documents): ?string
    {
        [$printed, $other] = $documents->partition(fn (DocumentRequest $d) => $d->generated_at !== null || $d->status === 'Printed');
        [$printed, $other] = [$printed->pluck('type')->unique(), $other->pluck('type')->unique()];

        return trim(($printed->isNotEmpty() ? $printed->implode(' and ').($printed->count() > 1 ? ' were already printed. Ask for the printed copies back. ' : ' was already printed. Ask for the printed copy back. ') : '')
            .($other->isNotEmpty() ? $other->implode(' and ').($other->count() > 1 ? ' are still on Documents. They are kept.' : ' is still on Documents. It is kept.') : '')) ?: null;
    }

    /** The Registrar and the VP with the reason; the class teacher without it. */
    private function notifyUndone(PromotionBatch $batch, Student $student, string $reason, array $notes): void
    {
        $section = $batch->fromSection;
        $title = "{$section->name}: graduation undone for {$student->name}";
        $body = "They are Enrolled in {$section->name} again and wait for a new promotion decision. Reason: {$reason}".(preg_match('/[.!?]$/', $reason) ? '' : '.').($notes ? ' '.implode(' ', $notes) : '');
        $pages = ['registrar' => 'registrar.promotions.index', 'vp_academic' => 'vp_academic.approvals.index'];
        $told = User::role(array_keys($pages))->where('status', 'Active')->get();
        foreach ($told as $user) {
            $page = collect($pages)->first(fn ($route, $role) => $user->hasRole($role));
            $user->notify(new ResultsNotice('graduation_undone', $title, $body, route($page), [$student->id]));
        }
        // A staff profile's id is its user's id.
        User::whereKey($section->homeroom_teacher_id)->whereNotIn('id', $told->modelKeys())->where('status', 'Active')->first()
            ?->notify(new ResultsNotice('graduation_undone', $title, "They were marked Graduated by mistake and are in {$section->name} again.", route('teacher.classes.index'), [$student->id]));
    }

    /**
     * What applying the batch would do to each student now: item id => outcome, skip reason and the
     * class kept. The approval pages show it; apply() works it out again with the records locked.
     *
     * @param  ?Collection  $enrollments  the students' enrolments by student id, when the caller has read them for many batches
     * @return array<int, array{outcome: string, reason: ?string, kept: ?Section, there: bool}> there: already in the class chosen
     */
    public function plan(PromotionBatch $batch, bool $lock = false, ?Collection $enrollments = null): array
    {
        $enrollments ??= Enrollment::with('section.academicYear')->whereIn('student_id', $batch->items->pluck('student_id'))
            ->when($lock, fn ($q) => $q->orderBy('id')->lockForUpdate())->get()->groupBy('student_id');
        $from = (string) $batch->fromSection->academicYear?->year_label;

        $plan = [];
        foreach ($batch->items as $item) {
            $rows = $enrollments->get($item->student_id, collect());
            $later = $rows->first(fn ($e) => $e->status === 'Active' && (string) $e->section->academicYear?->year_label > $from);
            $toRow = $item->to_section_id ? $rows->firstWhere('section_id', $item->to_section_id) : null;
            $reason = match (true) {
                $item->student->enrollment_status !== 'Enrolled' => strtolower($item->student->enrollment_status),
                ! $rows->contains(fn ($e) => $e->section_id === $batch->from_section_id && $e->status === 'Active') => 'not_in_class',
                $item->action === 'Graduate' && $later !== null => 'placed_later',
                $item->action === 'Promote' && $later === null && $toRow !== null => 'earlier_record',
                default => null,
            };
            // Already in the class the batch chose: nothing is different, so it reads as applied.
            $kept = $reason === null && $item->action === 'Promote' && $later && $later->section_id !== $item->to_section_id ? $later->section : null;
            $plan[$item->id] = [
                'outcome' => $reason !== null ? PromotionBatchItem::SKIPPED : ($kept ? PromotionBatchItem::KEPT : PromotionBatchItem::APPLIED),
                'reason' => $reason,
                'kept' => $kept,
                'there' => $toRow?->status === 'Active',
            ];
        }

        return $plan;
    }

    /**
     * The plan in words, for the approval pages, the Principal's message and the notices.
     *
     * @return array{skipped: list<string>, kept: list<string>}
     */
    public function sentences(PromotionBatch $batch, array $plan): array
    {
        $out = ['skipped' => [], 'kept' => []];
        foreach ($batch->items->sortBy('student.name') as $item) {
            ['outcome' => $outcome, 'reason' => $reason, 'kept' => $kept] = $plan[$item->id];
            if ($outcome === PromotionBatchItem::SKIPPED) {
                $out['skipped'][] = "{$item->student->name} ".PromotionBatchItem::skipText($reason).'.';
            } elseif ($kept) {
                $chosen = $item->toSection;
                $out['kept'][] = "{$item->student->name} is already in {$kept->name} ({$kept->academicYear?->year_label}) and stays there"
                    .($chosen ? ", not {$chosen->name}" : '').'.'
                    .($chosen && $chosen->grade_level_id !== $kept->grade_level_id ? ' That class is in another grade: please check it.' : '');
            }
        }

        return $out;
    }

    /**
     * Students who still need a promotion decision after their class's batch was applied: skipped by
     * it, graduated by it and undone, or added to the class later. Worked out from the records, so a student leaves the list when
     * a later batch decides them, they get a class in a later school year, or they leave the school.
     * (Students held by SUPW are not here: Hold is a decision.)
     *
     * @return Collection<int, array{student: Student, section: \App\Models\Section, class: ?\App\Models\Section, reason: string, todo: string}>
     */
    public function waiting(): Collection
    {
        $skipped = PromotionBatchItem::with(['student', 'batch.fromSection.academicYear'])->whereIn('outcome', [PromotionBatchItem::SKIPPED, PromotionBatchItem::UNDONE])
            ->whereHas('batch', fn ($q) => $q->where('status', 'Applied'))
            ->whereHas('student', fn ($q) => $q->where('enrollment_status', 'Enrolled'))
            ->orderByDesc('id')->get()
            // Undone, and skipped as "already graduated" by another batch before that: the undoing is the reason.
            ->sortBy(fn ($item) => $item->skip_reason === 'graduated' ? 1 : 0)
            ->map(fn ($item) => ['student' => $item->student, 'section' => $item->batch->fromSection, 'item' => $item]);
        // In a class whose batch was applied, but in no applied batch of that class.
        $added = Enrollment::with(['student', 'section.academicYear'])->where('status', 'Active')
            ->whereHas('student', fn ($q) => $q->where('enrollment_status', 'Enrolled'))
            ->whereIn('section_id', PromotionBatch::where('status', 'Applied')->select('from_section_id'))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('promotion_batch_items as i')->join('promotion_batches as b', 'b.id', '=', 'i.promotion_batch_id')
                ->where('b.status', 'Applied')->whereColumn('b.from_section_id', 'enrollments.section_id')->whereColumn('i.student_id', 'enrollments.student_id'))
            ->get()->map(fn ($e) => ['student' => $e->student, 'section' => $e->section, 'item' => null]);

        // Each school year is judged on its own (an old skip says nothing about this year), the newest skip first.
        $rows = $skipped->concat($added)->unique(fn ($row) => $row['student']->id.'-'.$row['section']->academic_year_id);
        if ($rows->isEmpty()) {
            return collect();
        }
        $ids = $rows->pluck('student.id')->unique();
        $active = Enrollment::with('section.academicYear')->whereIn('student_id', $ids)->where('status', 'Active')->get()->groupBy('student_id');
        $decided = PromotionBatchItem::with('batch.fromSection')->standing()->whereIn('student_id', $ids)
            ->whereHas('batch', fn ($q) => $q->where('status', 'Applied'))->get()->groupBy('student_id');

        return $rows->map(function ($row) use ($active, $decided) {
            ['student' => $student, 'section' => $section, 'item' => $item] = $row;
            $year = (string) $section->academicYear?->year_label;
            $places = $active->get($student->id, collect());
            // Graduate was refused because of that later class, so the class alone doesn't settle it.
            if ($item?->skip_reason !== 'placed_later' && $places->contains(fn ($e) => (string) $e->section->academicYear?->year_label > $year)) {
                return null;
            }
            // Decided since, in the same year's batches. A Hold from before doesn't count: it was still waiting.
            if ($decided->get($student->id, collect())->contains(fn ($d) => $d->batch->fromSection->academic_year_id === $section->academic_year_id
                && ($item ? $d->id > $item->id : $d->action !== PromotionBatchItem::HOLD))) {
                return null;
            }
            $class = $places->first(fn ($e) => $e->section->academic_year_id === $section->academic_year_id)?->section;

            return [
                'student' => $student,
                'section' => $section,
                'class' => $class,
                'reason' => match (true) {
                    $item === null => 'was not in the batch',
                    $item->isUndone() => 'their graduation was undone',
                    default => PromotionBatchItem::skipText($item->skip_reason),
                },
                'todo' => match (true) {
                    $item?->skip_reason === 'placed_later' => 'Prepare a batch with Promote to keep the later class, or mark the student Graduated on their record.',
                    $item?->skip_reason === 'earlier_record' && $class !== null => "Prepare a batch for {$class->name} and choose another class for them.",
                    $class !== null => "Prepare a batch for {$class->name}.",
                    default => 'Place the student in a class on Class Placement, or record that they left.',
                },
            ];
        })->filter()->sortByDesc(fn ($row) => $row['section']->academicYear?->year_label)->unique('student.id')
            ->sortBy(fn ($row) => $row['student']->name)->values();
    }

    /**
     * For the seats warning when a batch is prepared (owner's decision, 24 December 2026: warn and
     * allow). For each class: its seats, how many it has before this batch (in it now, or promoted
     * into it by another batch still waiting), and the sentence, with :total and :adding to fill in.
     *
     * @param  Collection<int, Section>  $targets
     * @param  Collection<int, int>  $studentIds  the students of this batch: another batch's decision for them isn't counted
     * @return Collection<int, array{seats: int, before: int, text: string}> by class id
     */
    public function seats(Collection $targets, Collection $studentIds, ?int $exceptBatchId = null): Collection
    {
        // The same count as on Classes and Class Placement.
        $taken = Enrollment::whereIn('section_id', $targets->pluck('id'))->where('status', 'Active')
            ->selectRaw('section_id, count(*) as n')->groupBy('section_id')->pluck('n', 'section_id');
        $batches = PromotionBatch::whereIn('status', ['Pending', 'VP_Approved'])->when($exceptBatchId, fn ($q) => $q->whereKeyNot($exceptBatchId))
            ->with(['items.student' => fn ($q) => $q->select(Student::BASIC), 'fromSection.academicYear'])->latest('id')->get();
        $enrollments = Enrollment::with('section.academicYear')->whereIn('student_id', $batches->flatMap(fn ($b) => $b->items->pluck('student_id'))->unique())->get()->groupBy('student_id');
        // student => class: a student promoted by two waiting batches counts once, by the newer. Any waiting
        // batch can still be applied, so an older Promote counts even beside a newer Retain.
        $elsewhere = [];
        foreach ($batches as $batch) {
            $elsewhere += $this->newPlaces($batch, $enrollments)->all();
        }
        $waiting = collect($elsewhere)->except($studentIds->all())->countBy();

        return $targets->mapWithKeys(function (Section $section) use ($taken, $waiting) {
            $in = (int) ($taken[$section->id] ?? 0);
            $others = (int) ($waiting[$section->id] ?? 0);

            return [$section->id => [
                'seats' => (int) $section->capacity,
                'before' => $in + $others,
                'text' => "{$section->name} ({$section->academicYear?->year_label}) would have :total students for {$section->capacity} ".Str::plural('seat', $section->capacity)
                    .": {$in} already in it".($others ? ", {$others} in other batches waiting for approval" : '').' and :adding from this batch.',
            ]];
        });
    }

    /**
     * The classes this batch would take over their seats, in words. Nothing is blocked.
     *
     * @return list<string>
     */
    public function overSeats(PromotionBatch $batch): array
    {
        $adding = $this->newPlaces($batch)->countBy();
        $targets = Section::with('academicYear')->whereIn('id', $adding->keys())->orderBy('name')->get();

        return $this->seats($targets, $batch->items->pluck('student_id'), $batch->id)
            ->filter(fn ($s, $id) => $s['before'] + $adding[$id] > $s['seats'])
            ->map(fn ($s, $id) => strtr($s['text'], [':total' => $s['before'] + $adding[$id], ':adding' => $adding[$id]]))->values()->all();
    }

    /** Who the batch would put into a new class if it were applied now: student id => class id. Not those skipped, or kept in a class they have. */
    private function newPlaces(PromotionBatch $batch, ?Collection $enrollments = null): Collection
    {
        $batch->loadMissing(['items.student' => fn ($q) => $q->select(Student::BASIC), 'fromSection.academicYear']);
        $plan = $this->plan($batch, enrollments: $enrollments);

        return $batch->items->filter(fn ($i) => $i->action === 'Promote' && $i->to_section_id && $plan[$i->id]['outcome'] === PromotionBatchItem::APPLIED
            && ! $plan[$i->id]['there'])->pluck('to_section_id', 'student_id');
    }

    /** The batch, locked and read again. Decided meanwhile: refused, saying what already happened. */
    private function lock(PromotionBatch $batch, string $expected): PromotionBatch
    {
        $batch = PromotionBatch::lockForUpdate()->findOrFail($batch->id);
        if ($batch->status !== $expected) {
            // Not this person's turn yet: the VP signs first.
            abort_if($batch->status === 'Pending', 403);
            throw new ActionRefused($batch->decidedText().' Nothing was changed.');
        }

        return $batch;
    }

    private function refuseWhileReopened(PromotionBatch $batch): void
    {
        TermReopeningService::refuseIfOpen(TermReopening::openFor($batch->from_section_id), 'This promotion batch');
    }

    /** SUPW Incomplete (L3) or a class that can't be promoted into: someone has to decide again, so nothing is applied. */
    private function refuseUndecidable(PromotionBatch $batch, Collection $going, array $plan): void
    {
        $names = fn (Collection $items) => $items->map(fn ($item) => $item->student->name)->implode(', ');

        $moving = $going->whereIn('action', ['Promote', 'Graduate']);
        $recommendations = $moving->isEmpty() ? [] : $this->results->promotionRecommendations($batch->fromSection);
        $held = $moving->filter(fn ($item) => ($recommendations[$item->student_id]['action'] ?? null) === ResultService::HOLD);
        if ($held->isNotEmpty()) {
            throw new ActionRefused("Not applied: SUPW is still Incomplete for {$names($held)}, so promotion is held until it is Complete."
                .' Reject the batch so the Registrar can prepare it again.');
        }

        // A batch prepared earlier can still name a class of the same or an older year, or one archived since.
        $targets = PromotionBatch::targetSections($batch->fromSection)->pluck('id')->all();
        $wrong = $going->filter(fn ($item) => $item->action === 'Promote' && $item->to_section_id
            && $plan[$item->id]['outcome'] === PromotionBatchItem::APPLIED && ! in_array($item->to_section_id, $targets, true));
        if ($wrong->isNotEmpty()) {
            throw new ActionRefused("Not applied: the class chosen for {$names($wrong)} isn't a class in use in a later school year."
                .' Reject the batch so the Registrar can prepare it again.');
        }
    }

    private function applyItem(PromotionBatch $batch, PromotionBatchItem $item, bool $kept): void
    {
        // Retain, Hold, and Promote without a class are left for the Registrar to place by hand.
        if ($item->action !== 'Graduate' && ! ($item->action === 'Promote' && ($item->to_section_id || $kept))) {
            return;
        }
        Enrollment::where('student_id', $item->student_id)->where('section_id', $batch->from_section_id)->where('status', 'Active')->first()
            ?->update(['status' => 'Completed']);
        if ($item->action === 'Graduate') {
            $item->student->update(['enrollment_status' => 'Graduated']);
        } elseif (! $kept) {
            // Already there and Active is fine; a closed record there was skipped by plan().
            Enrollment::firstOrCreate(['student_id' => $item->student_id, 'section_id' => $item->to_section_id], ['status' => 'Active']);
        }
    }

    /** Who was skipped or kept another class, to the Principal, the VP and the Registrar. */
    private function notify(PromotionBatch $batch, array $sentences): void
    {
        if ($sentences['skipped'] === [] && $sentences['kept'] === []) {
            return;
        }
        $title = "{$batch->fromSection->name}: promotion applied, some students not as planned";
        $body = trim(($sentences['skipped'] ? 'Skipped: '.implode(' ', $sentences['skipped']).' ' : '')
            .($sentences['kept'] ? 'Kept their class: '.implode(' ', $sentences['kept']) : ''));
        $about = $batch->items->filter(fn ($i) => in_array($i->outcome, [PromotionBatchItem::SKIPPED, PromotionBatchItem::KEPT], true))->pluck('student_id')->values()->all();
        $pages = ['registrar' => 'registrar.promotions.index', 'vp_academic' => 'vp_academic.approvals.index', 'principal' => 'principal.approvals.index'];
        foreach (User::role(array_keys($pages))->where('status', 'Active')->get() as $user) {
            $page = collect($pages)->first(fn ($route, $role) => $user->hasRole($role));
            $user->notify(new ResultsNotice('promotion_applied', $title, $body, route($page), $about));
        }
    }
}
