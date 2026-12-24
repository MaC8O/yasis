<?php

namespace App\Services;

use App\Exceptions\ActionRefused;
use App\Models\Enrollment;
use App\Models\PromotionBatch;
use App\Models\PromotionBatchItem;
use App\Models\Section;
use App\Models\Student;
use App\Models\TermReopening;
use App\Models\User;
use App\Notifications\ResultsNotice;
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
     * it, or added to the class later. Worked out from the records, so a student leaves the list when
     * a later batch decides them, they get a class in a later school year, or they leave the school.
     * (Students held by SUPW are not here: Hold is a decision.)
     *
     * @return Collection<int, array{student: Student, section: \App\Models\Section, class: ?\App\Models\Section, reason: string, todo: string}>
     */
    public function waiting(): Collection
    {
        $skipped = PromotionBatchItem::with(['student', 'batch.fromSection.academicYear'])->where('outcome', PromotionBatchItem::SKIPPED)
            ->whereHas('batch', fn ($q) => $q->where('status', 'Applied'))
            ->whereHas('student', fn ($q) => $q->where('enrollment_status', 'Enrolled'))
            ->orderByDesc('id')->get()->map(fn ($item) => ['student' => $item->student, 'section' => $item->batch->fromSection, 'item' => $item]);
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
        $decided = PromotionBatchItem::with('batch.fromSection')->notSkipped()->whereIn('student_id', $ids)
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
                'reason' => $item ? PromotionBatchItem::skipText($item->skip_reason) : 'was not in the batch',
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
