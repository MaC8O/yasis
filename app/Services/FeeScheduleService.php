<?php

namespace App\Services;

use App\Exceptions\ActionRefused;
use App\Models\AcademicYear;
use App\Models\Enrollment;
use App\Models\FeeSchedule;
use App\Models\FeeScheduleItem;
use App\Models\GradeLevel;
use App\Models\Student;
use App\Models\User;
use App\Support\FeeInstalments;
use App\Support\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * §10: the fee schedule, reference data only (the ISMS never records payments). The Treasurer
 * edits amounts per school year, every change audited (with a reason once families can see it),
 * and publishes it; families see the published schedule for their child's grade. Amounts are
 * whole kyats. Tuition is paid in instalments, one row each with its amount and due month; their
 * amounts must add up to the year's tuition. The yearly fee is due with the first instalment and
 * the deposit at registration. The family card shows the schedule only: the Sun ledger doesn't say
 * which instalment a payment was for, so there is no paid or overdue status per instalment.
 */
class FeeScheduleService
{
    public function __construct(private AuditService $audit) {}

    public function forYear(AcademicYear $year): ?FeeSchedule
    {
        return FeeSchedule::with(['items.gradeLevel', 'items.instalmentRows', 'publishedBy'])->where('academic_year_id', $year->id)->first();
    }

    /**
     * One grade level's fees for a year, by type: amount, due month and, for tuition, each
     * instalment's amount and due month. Null when there is no schedule (or, with $publishedOnly,
     * no published one) for the year, or the level has no fees in it. Used by the family view and
     * the import check (8b).
     *
     * @return array<string, array<string, mixed>>|null
     */
    public function forLevel(?GradeLevel $level, AcademicYear $year, bool $publishedOnly = false): ?array
    {
        if (! $level) {
            return null;
        }
        $schedule = FeeSchedule::where('academic_year_id', $year->id)->when($publishedOnly, fn ($q) => $q->whereNotNull('published_at'))->first();
        $items = $schedule?->items()->with('instalmentRows')->where('grade_level_id', $level->id)->get()->keyBy('fee_type');
        if (! $items || $items->isEmpty()) {
            return null;
        }

        return collect(FeeScheduleItem::TYPES)->filter(fn ($label, $type) => $items->has($type))
            ->map(fn ($label, $type) => $this->line($items[$type]))->all();
    }

    /**
     * The family's card: this school year's published fees for the child's grade, with the
     * schedule's payment and discount notes, or null (no enrollment this year, a level without
     * fees, or no published schedule). No question flags, and no paid or overdue status.
     *
     * @return array{year: string, grade: string, lines: array, payment_note: ?string, discount_notes: list<string>}|null
     */
    public function familyCard(Student $student): ?array
    {
        $year = AcademicYear::where('is_active', true)->first();
        $level = $year ? Enrollment::with('section.gradeLevel')->where('student_id', $student->id)->whereIn('status', ['Active', 'Left'])
            ->whereHas('section', fn ($q) => $q->where('academic_year_id', $year->id))->latest('id')->first()?->section?->gradeLevel : null;
        $lines = $year ? $this->forLevel($level, $year, publishedOnly: true) : null;
        if (! $lines) {
            return null;
        }
        $schedule = FeeSchedule::where('academic_year_id', $year->id)->first();

        return ['year' => $year->year_label, 'grade' => $level->name, 'lines' => $lines, 'payments' => self::payments($lines),
            'payment_note' => $schedule?->payment_note ?: null, 'discount_notes' => self::noteLines($schedule?->discount_notes)];
    }

    /**
     * L12: when the family pays, one row per tuition instalment. The yearly fee is paid with the
     * instalment due the same month (the first, on registration day in June), so that row shows
     * both: 490,000 = yearly fee 250,000 + tuition 240,000. The deposit (new students only) is apart.
     *
     * @return list<array{due_month: \Carbon\CarbonInterface, first: bool, total: string, yearly: ?string, tuition: string}>
     */
    public static function payments(array $lines): array
    {
        $instalments = $lines['tuition']['instalments'] ?? [];
        $yearly = $lines['yearly'] ?? null;
        $out = [];
        foreach ($instalments as $i => $inst) {
            $withYearly = $yearly && $yearly['due_month'] && $inst['due_month']->format('Y-m') === $yearly['due_month']->format('Y-m');
            $out[] = [
                'due_month' => $inst['due_month'], 'first' => $i === 0,
                'total' => $withYearly ? (string) ((int) $inst['amount'] + (int) $yearly['amount']) : $inst['amount'],
                'yearly' => $withYearly ? $yearly['amount'] : null, 'tuition' => $inst['amount'],
            ];
        }

        return $out;
    }

    /** @return list<string> the non-empty lines of a note */
    public static function noteLines(?string $text): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R/', (string) $text))));
    }

    /** A schedule row as shown: the amount in whole kyats, its due month and, for tuition, its instalments. */
    public function line(FeeScheduleItem $item): array
    {
        return [
            'label' => FeeScheduleItem::TYPES[$item->fee_type] ?? $item->fee_type,
            'amount' => $this->kyats((string) $item->amount),
            'due_month' => $item->due_month,
            'instalments' => $item->fee_type === 'tuition' ? $item->instalmentRows->map(fn ($r) => [
                'number' => $r->number, 'ordinal' => $r->ordinal(), 'amount' => $this->kyats((string) $r->amount), 'due_month' => $r->due_month,
            ])->values()->all() : [],
            'new_students_only' => (bool) $item->new_students_only,
            'pending' => $item->pending_question,
        ];
    }

    /**
     * The schedule as on the school's sheet: for each fee type, runs of consecutive grade levels
     * with the same amount, e.g. ["KG1 to Grade 6", "250000"].
     *
     * @return array<string, list<array{levels: string, amount: string, instalments: list<string>}>>
     */
    public function summary(FeeSchedule $schedule): array
    {
        $items = $schedule->items->sortBy(fn ($i) => $i->gradeLevel->sort_order);
        $out = [];
        foreach (array_keys(FeeScheduleItem::TYPES) as $type) {
            $runs = [];
            foreach ($items->where('fee_type', $type) as $item) {
                $amount = $this->kyats((string) $item->amount);
                $parts = $item->instalmentRows->map(fn ($r) => $this->kyats((string) $r->amount))->all();
                $last = array_key_last($runs);
                if ($last !== null && $runs[$last]['amount'] === $amount && $runs[$last]['instalments'] === $parts) {
                    $runs[$last]['to'] = $item->gradeLevel->name;
                } else {
                    $runs[] = ['from' => $item->gradeLevel->name, 'to' => null, 'amount' => $amount, 'instalments' => $parts];
                }
            }
            $out[$type] = array_map(fn ($r) => [
                'levels' => $r['to'] ? "{$r['from']} to {$r['to']}" : $r['from'],
                'amount' => $r['amount'], 'instalments' => $r['instalments'],
            ], $runs);
        }

        return $out;
    }

    /**
     * Save the Treasurer's edits: $values item id => [amount], $instalments instalment id =>
     * amount, $notes [payment_note, discount_notes] (null: not sent), and $confirmed the question
     * numbers the school has confirmed (e.g. ['FQ6']), cleared from every row. Refused unless each
     * grade's tuition instalments add up to its tuition for the year. Once the schedule is published
     * a reason is required; it goes into the audit entry with each change's before and after values.
     */
    public function save(FeeSchedule $schedule, array $values, array $confirmed, ?string $reason, User $actor, array $instalments = [], ?array $notes = null): int
    {
        return DB::transaction(function () use ($schedule, $values, $confirmed, $reason, $actor, $instalments, $notes) {
            $schedule = FeeSchedule::with('academicYear')->lockForUpdate()->findOrFail($schedule->id);
            $reason = trim((string) $reason);
            if ($schedule->isPublished() && $reason === '') {
                throw new ActionRefused('Families can see this schedule, so give a short reason for the change.');
            }

            $changes = [];
            $mismatches = [];
            foreach ($schedule->items()->with(['gradeLevel', 'instalmentRows'])->lockForUpdate()->get() as $item) {
                $input = $values[$item->id] ?? null;
                if ($input !== null && array_key_exists('amount', $input) && BigDecimal::of((string) $input['amount'])->compareTo((string) $item->amount) !== 0) {
                    $item->amount = (string) $input['amount'];
                }
                if ($item->pending_question && $confirmed !== []) {
                    $left = array_diff(array_map('trim', explode(',', $item->pending_question)), $confirmed);
                    $item->pending_question = $left === [] ? null : implode(', ', $left);
                }

                $rowChanges = [];
                if ($item->fee_type === 'tuition') {
                    $sum = BigDecimal::zero();
                    foreach ($item->instalmentRows as $row) {
                        if (array_key_exists($row->id, $instalments) && BigDecimal::of((string) $instalments[$row->id])->compareTo((string) $row->amount) !== 0) {
                            $rowChanges[$row->ordinal().' instalment ('.$row->due_month->format('M Y').')'] = [
                                'from' => $this->kyats((string) $row->amount), 'to' => $this->kyats((string) $instalments[$row->id]),
                            ];
                            $row->amount = (string) $instalments[$row->id];
                            $row->save();
                        }
                        $sum = $sum->plus((string) $row->amount);
                    }
                    if ($item->instalmentRows->isNotEmpty() && ! $sum->isEqualTo((string) $item->amount)) {
                        $mismatches[] = $item->gradeLevel->name.': the instalments add up to '.Money::format($this->kyats((string) $sum))
                            .' Ks, the tuition is '.Money::format($this->kyats((string) $item->amount)).' Ks';
                    }
                }

                if ($item->isDirty() || $rowChanges) {
                    $changes[] = [
                        'grade' => $item->gradeLevel->name, 'fee' => FeeScheduleItem::TYPES[$item->fee_type],
                        'changes' => collect($item->getDirty())->map(fn ($to, $field) => [
                            'from' => $field === 'amount' ? $this->kyats((string) $item->getOriginal($field)) : $item->getOriginal($field),
                            'to' => $field === 'amount' ? $this->kyats((string) $to) : $to,
                        ])->all() + $rowChanges,
                    ];
                    $item->save();
                }
            }
            if ($mismatches) {
                throw new ActionRefused('Not saved: each grade'."'".'s instalments must add up to its tuition for the year. '.implode('; ', $mismatches).'.');
            }

            if ($notes !== null) {
                foreach (['payment_note', 'discount_notes'] as $field) {
                    // Browsers send textarea lines with CRLF: stored with LF, so an unchanged note isn't a change.
                    $value = trim(str_replace(["\r\n", "\r"], "\n", (string) ($notes[$field] ?? ''))) ?: null;
                    if ($value !== $schedule->{$field}) {
                        $changes[] = ['note' => $field, 'from' => $schedule->{$field}, 'to' => $value];
                        $schedule->{$field} = $value;
                    }
                }
                $schedule->save();
            }
            if ($changes === []) {
                throw new ActionRefused('Nothing was changed.');
            }

            $this->audit->log($actor, 'Updated fee schedule', 'FeeSchedule', $schedule->id, array_filter([
                'school_year' => $schedule->academicYear->year_label,
                'published' => $schedule->isPublished(),
                'reason' => $reason !== '' ? $reason : null,
                'changes' => $changes,
            ], fn ($v) => $v !== null));

            return count($changes);
        });
    }

    /**
     * Start a year's schedule from the latest earlier one: amounts, instalments and notes copied,
     * every due month a year later, unpublished, and no question flags (the school's questions were
     * about that year only). With no earlier schedule, every grade level starts at 0 with the
     * default four instalments and notes.
     */
    public function start(AcademicYear $year, User $actor): FeeSchedule
    {
        return DB::transaction(function () use ($year, $actor) {
            if (FeeSchedule::where('academic_year_id', $year->id)->lockForUpdate()->exists()) {
                throw new ActionRefused("{$year->year_label} already has a fee schedule.");
            }
            $source = FeeSchedule::with(['items.instalmentRows', 'academicYear'])
                ->whereHas('academicYear', fn ($q) => $q->where('year_label', '<', $year->year_label))
                ->get()->sortByDesc(fn ($s) => $s->academicYear->year_label)->first();

            $schedule = FeeSchedule::create(['academic_year_id' => $year->id, 'currency' => $source?->currency ?? 'MMK',
                'payment_note' => $source ? $source->payment_note : FeeInstalments::PAYMENT_NOTE,
                'discount_notes' => $source ? $source->discount_notes : FeeInstalments::DISCOUNT_NOTES]);
            if ($source) {
                foreach ($source->items as $i) {
                    $item = $schedule->items()->create([
                        'grade_level_id' => $i->grade_level_id, 'fee_type' => $i->fee_type, 'amount' => $i->amount,
                        'instalments' => $i->instalments, 'new_students_only' => $i->new_students_only,
                        'due_month' => $i->due_month?->copy()->addYear(), 'pending_question' => null,
                    ]);
                    foreach ($i->instalmentRows as $r) {
                        $item->instalmentRows()->create(['number' => $r->number, 'amount' => $r->amount, 'due_month' => $r->due_month->copy()->addYear()]);
                    }
                }
            } else {
                foreach (GradeLevel::active()->ordered()->get() as $level) {
                    foreach (array_keys(FeeScheduleItem::TYPES) as $type) {
                        $item = $schedule->items()->create([
                            'grade_level_id' => $level->id, 'fee_type' => $type, 'amount' => 0,
                            'instalments' => $type === 'tuition' ? 4 : 1, 'new_students_only' => $type === 'deposit',
                            'due_month' => $type === 'yearly' ? FeeInstalments::dueDate($year->year_label, FeeInstalments::YEARLY_DUE) : null,
                            'pending_question' => null,
                        ]);
                        if ($type === 'tuition') {
                            foreach (FeeInstalments::defaults($year->year_label, '0') as $r) {
                                $item->instalmentRows()->create($r);
                            }
                        }
                    }
                }
            }

            $this->audit->log($actor, 'Started fee schedule', 'FeeSchedule', $schedule->id, [
                'school_year' => $year->year_label, 'copied_from' => $source?->academicYear->year_label,
            ]);

            return $schedule;
        });
    }

    public function publish(FeeSchedule $schedule, bool $publish, User $actor): void
    {
        DB::transaction(function () use ($schedule, $publish, $actor) {
            $schedule = FeeSchedule::with('academicYear')->lockForUpdate()->findOrFail($schedule->id);
            if ($schedule->isPublished() === $publish) {
                throw new ActionRefused($publish ? 'This schedule is already published.' : 'This schedule is not published.');
            }
            $schedule->update($publish ? ['published_at' => now(), 'published_by' => $actor->id] : ['published_at' => null, 'published_by' => null]);
            $this->audit->log($actor, $publish ? 'Published fee schedule' : 'Unpublished fee schedule', 'FeeSchedule', $schedule->id,
                ['school_year' => $schedule->academicYear->year_label]);
        });
    }

    /** "2550000.00" as "2550000": schedule amounts are whole kyats. */
    private function kyats(string $amount): string
    {
        return (string) BigDecimal::of($amount)->toScale(0, RoundingMode::DOWN);
    }

    /** The question numbers still flagged anywhere in a schedule, e.g. ['FQ5', 'FQ6']. */
    public function pendingQuestions(FeeSchedule $schedule): array
    {
        return $schedule->items->pluck('pending_question')->filter()
            ->flatMap(fn ($q) => array_map('trim', explode(',', $q)))->unique()->sort(SORT_NATURAL)->values()->all();
    }

    /** Grade levels a schedule covers, in order, for the grid. */
    public function levels(FeeSchedule $schedule): Collection
    {
        return $schedule->items->pluck('gradeLevel')->unique('id')->sortBy('sort_order')->values();
    }
}
