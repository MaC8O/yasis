<?php

namespace App\Services\Admissions;

use App\Exceptions\ActionRefused;
use App\Models\AcademicYear;
use App\Models\AdmissionPeriod;
use App\Models\GradeLevel;
use App\Models\User;
use App\Services\AuditService;
use App\Support\Admissions\ApplicationForm;
use App\Support\Admissions\PublicDate;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Registration periods (R1). The Registrar or the Admin creates, edits, closes early and archives
 * them; each step is audited. Periods that aren't archived may not overlap, so at most one is
 * open at any time. A new period copies the previous period's agreement wording.
 */
class AdmissionPeriodService
{
    public function __construct(private AuditService $audit) {}

    /** The period taking applications now, if any. */
    public function open(): ?AdmissionPeriod
    {
        $now = now();

        return AdmissionPeriod::notArchived()->with(['academicYear', 'gradeLevels'])
            ->where('opens_at', '<=', $now)->where('closes_at', '>', $now)
            ->where(fn ($q) => $q->whereNull('closed_early_at')->orWhere('closed_early_at', '>', $now))
            ->orderBy('opens_at')->first();
    }

    /**
     * What the public form shows: the open period, or the message when there is none.
     *
     * @return array{period: ?AdmissionPeriod, message: ?string}
     */
    public function publicState(): array
    {
        if ($open = $this->open()) {
            return ['period' => $open, 'message' => null];
        }

        $next = AdmissionPeriod::notArchived()->with('academicYear')->where('opens_at', '>', now())->orderBy('opens_at')->first();
        if ($next) {
            return ['period' => null, 'message' => __('apply.closed.opens_on', ['year' => $next->academicYear->year_label, 'date' => PublicDate::dateTime($next->opens_at)])];
        }

        $last = AdmissionPeriod::notArchived()->with('academicYear')->where('opens_at', '<=', now())->orderByDesc('opens_at')->first();
        if ($last) {
            return ['period' => null, 'message' => __('apply.closed.closed_year', ['year' => $last->academicYear->year_label])];
        }

        return ['period' => null, 'message' => __('apply.closed.closed_none')];
    }

    /** The wording a new period starts from: the latest period's, or the form's. */
    public function startingAgreementTexts(): array
    {
        return AdmissionPeriod::orderByDesc('id')->value('agreement_texts') ?? ApplicationForm::defaultAgreementTexts();
    }

    /**
     * @param  array{academic_year_id: int, opens_at: string, closes_at: string, note: ?string, grade_level_ids: list<int>, agreement_texts: array}  $data
     */
    public function create(array $data, User $actor): AdmissionPeriod
    {
        return DB::transaction(function () use ($data, $actor) {
            [$opens, $closes] = $this->dates($data);
            $this->assertNoOverlap($opens, $closes, null);

            $period = AdmissionPeriod::create([
                'academic_year_id' => AcademicYear::findOrFail($data['academic_year_id'])->id,
                'opens_at' => $opens,
                'closes_at' => $closes,
                'note' => $data['note'] ?? null,
                'agreement_texts' => $this->agreementTexts($data['agreement_texts'] ?? null),
                'created_by' => $actor->id,
            ]);
            $period->gradeLevels()->sync($this->gradeLevelIds($data['grade_level_ids'] ?? []));

            $this->audit->log($actor, 'Created registration period', 'AdmissionPeriod', $period->id, ['to' => $this->describe($period->fresh(['academicYear', 'gradeLevels']))]);

            return $period;
        });
    }

    public function update(AdmissionPeriod $period, array $data, User $actor): AdmissionPeriod
    {
        if ($period->archived_at) {
            throw new ActionRefused('This period is archived and can no longer be changed.');
        }

        return DB::transaction(function () use ($period, $data, $actor) {
            $period->load(['academicYear', 'gradeLevels']);
            $before = $this->describe($period);
            [$opens, $closes] = $this->dates($data);
            $this->assertNoOverlap($opens, $closes, $period);

            $period->update([
                'academic_year_id' => AcademicYear::findOrFail($data['academic_year_id'])->id,
                'opens_at' => $opens,
                'closes_at' => $closes,
                'note' => $data['note'] ?? null,
                'agreement_texts' => $this->agreementTexts($data['agreement_texts'] ?? null),
                // Moving the closing date reopens a period that was closed by hand.
                'closed_early_at' => ! $period->closes_at->eq($closes) && $closes->isFuture() ? null : $period->closed_early_at,
                'updated_by' => $actor->id,
            ]);
            $period->gradeLevels()->sync($this->gradeLevelIds($data['grade_level_ids'] ?? []));

            $after = $this->describe($period->fresh(['academicYear', 'gradeLevels']));
            if ($after === $before) {
                throw new ActionRefused('Nothing was changed.');
            }
            $this->audit->log($actor, 'Changed registration period', 'AdmissionPeriod', $period->id, ['from' => $before, 'to' => $after]);

            return $period;
        });
    }

    public function closeEarly(AdmissionPeriod $period, User $actor): void
    {
        if (! $period->isOpen()) {
            throw new ActionRefused('Only an open period can be closed early. This one is '.strtolower($period->status()).'.');
        }
        $period->update(['closed_early_at' => now(), 'updated_by' => $actor->id]);
        $this->audit->log($actor, 'Closed registration period early', 'AdmissionPeriod', $period->id, ['closes_at' => $period->closes_at->toDateTimeString()]);
    }

    /** A planned period opens now (R4b): its opening becomes this minute. */
    public function openNow(AdmissionPeriod $period, User $actor): void
    {
        if ($period->status() !== AdmissionPeriod::PLANNED) {
            throw new ActionRefused('Only a planned period can be opened now. This one is '.strtolower($period->status()).'.');
        }
        DB::transaction(function () use ($period, $actor) {
            // To the second, not the minute: a period closed early a moment ago ends just before this one opens.
            $now = now()->startOfSecond();
            $this->assertNoOverlap($now, $period->closes_at, $period);
            $before = $period->opens_at->toDateTimeString();
            $period->update(['opens_at' => $now, 'updated_by' => $actor->id]);
            $this->audit->log($actor, 'Opened registration period now', 'AdmissionPeriod', $period->id, ['opens_at' => ['from' => $before, 'to' => $now->toDateTimeString()]]);
        });
    }

    /** An open period gets a later closing date (R4b). */
    public function extend(AdmissionPeriod $period, string $closesAt, User $actor): void
    {
        if (! $period->isOpen()) {
            throw new ActionRefused('Only an open period can be extended. This one is '.strtolower($period->status()).'.');
        }
        $this->moveClose($period, $closesAt, $actor, 'Extended registration period', fn (Carbon $c) => $c->lte($period->effectiveClose())
            ? 'The new closing time must be later than the current one ('.$period->effectiveClose()->format('j M Y, g:i A').').' : null);
    }

    /** A closed period opens again until a new closing date in the future (R4b). */
    public function reopen(AdmissionPeriod $period, string $closesAt, User $actor): void
    {
        if ($period->status() !== AdmissionPeriod::CLOSED) {
            throw new ActionRefused('Only a closed period can be reopened. This one is '.strtolower($period->status()).'.');
        }
        $this->moveClose($period, $closesAt, $actor, 'Reopened registration period', fn () => null);
    }

    private function moveClose(AdmissionPeriod $period, string $closesAt, User $actor, string $action, \Closure $extraCheck): void
    {
        $closes = Carbon::parse($closesAt, config('app.timezone'))->seconds(0);
        if (! $closes->isFuture()) {
            throw new ActionRefused('The new closing time must be in the future.');
        }
        if ($problem = $extraCheck($closes)) {
            throw new ActionRefused($problem);
        }
        DB::transaction(function () use ($period, $closes, $actor, $action) {
            // Reopening checks from now: the period's past days don't clash with anything.
            $this->assertNoOverlap($period->isOpen() ? $period->opens_at : now(), $closes, $period);
            $before = ['closes_at' => $period->closes_at->toDateTimeString(), 'closed_early_at' => $period->closed_early_at?->toDateTimeString()];
            $period->update(['closes_at' => $closes, 'closed_early_at' => null, 'updated_by' => $actor->id]);
            $this->audit->log($actor, $action, 'AdmissionPeriod', $period->id, ['from' => $before, 'to' => ['closes_at' => $closes->toDateTimeString()]]);
        });
    }

    /**
     * The state in words for staff, in Yangon time: "Opens in 2 hours (3 Dec, 6:00 PM)",
     * "Open, closes in 5 days (12 Dec, 6:00 PM)", "Closed early on 3 Dec, 6:00 PM".
     */
    public static function stateLabel(AdmissionPeriod $period): string
    {
        $at = fn (CarbonInterface $d) => $d->copy()->setTimezone(config('app.timezone'))->format('j M, g:i A');
        $in = fn (CarbonInterface $d) => $d->diffForHumans(now(), ['syntax' => CarbonInterface::DIFF_ABSOLUTE, 'parts' => 1, 'options' => CarbonInterface::ROUND]);

        return match ($period->status()) {
            AdmissionPeriod::PLANNED => 'Opens in '.$in($period->opens_at).' ('.$at($period->opens_at).')',
            AdmissionPeriod::OPEN => 'Open, closes in '.$in($period->effectiveClose()).' ('.$at($period->effectiveClose()).')',
            AdmissionPeriod::CLOSED => $period->closed_early_at && $period->closed_early_at->lt($period->closes_at)
                ? 'Closed early on '.$at($period->closed_early_at)
                : 'Closed on '.$at($period->closes_at),
            default => 'Archived on '.$at($period->archived_at),
        };
    }

    public function archive(AdmissionPeriod $period, User $actor): void
    {
        if ($period->archived_at) {
            throw new ActionRefused('This period is already archived.');
        }
        if ($period->isOpen()) {
            throw new ActionRefused('Close the period before archiving it.');
        }
        $period->update(['archived_at' => now(), 'updated_by' => $actor->id]);
        $this->audit->log($actor, 'Archived registration period', 'AdmissionPeriod', $period->id);
    }

    /** @return array{0: Carbon, 1: Carbon} */
    private function dates(array $data): array
    {
        $tz = config('app.timezone');
        $opens = Carbon::parse($data['opens_at'], $tz)->seconds(0);
        $closes = Carbon::parse($data['closes_at'], $tz)->seconds(0);
        if ($closes->lte($opens)) {
            throw new ActionRefused('The closing date and time must be after the opening.');
        }

        return [$opens, $closes];
    }

    private function assertNoOverlap(CarbonInterface $opens, CarbonInterface $closes, ?AdmissionPeriod $except): void
    {
        $clash = AdmissionPeriod::notArchived()->with('academicYear')->lockForUpdate()
            ->when($except, fn ($q) => $q->whereKeyNot($except->id))
            ->get()
            ->first(fn (AdmissionPeriod $p) => $opens->lt($p->effectiveClose()) && $p->opens_at->lt($closes));

        if ($clash) {
            throw new ActionRefused('These dates overlap '.$clash->label().'. Only one period can be open at a time.');
        }
    }

    private function gradeLevelIds(array $ids): array
    {
        $valid = GradeLevel::active()->whereIn('id', $ids)->pluck('id')->all();
        if ($valid === []) {
            throw new ActionRefused('Tick at least one grade open for application.');
        }

        return $valid;
    }

    /** The submitted wording, trimmed; every English statement is required. */
    private function agreementTexts(?array $texts): array
    {
        $base = $this->startingAgreementTexts();
        $texts ??= $base;

        $student = collect($base['student'])->map(function ($item, $i) use ($texts) {
            $sent = $texts['student'][$i] ?? [];
            $en = trim((string) ($sent['en'] ?? ''));
            if ($en === '') {
                throw new ActionRefused("Statement {$item['code']} needs its English wording.");
            }

            return ['code' => $item['code'], 'en' => $en, 'my' => trim((string) ($sent['my'] ?? ''))];
        })->values()->all();

        $parentEn = trim((string) ($texts['parent']['en'] ?? ''));
        if ($parentEn === '') {
            throw new ActionRefused("The parent's agreement needs its English wording.");
        }

        return ['student' => $student, 'parent' => ['en' => $parentEn, 'my' => trim((string) ($texts['parent']['my'] ?? ''))]];
    }

    private function describe(AdmissionPeriod $period): array
    {
        return [
            'year' => $period->academicYear?->year_label,
            'opens_at' => $period->opens_at->toDateTimeString(),
            'closes_at' => $period->closes_at->toDateTimeString(),
            'grades' => $period->gradeLevels->pluck('code')->implode(', '),
            'note' => $period->note,
            'wording' => md5(json_encode($period->agreement_texts)),
        ];
    }
}
