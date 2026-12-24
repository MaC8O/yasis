<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class PromotionBatchItem extends Model
{
    /** L3: the student stays in the class until SUPW is Complete; a later batch decides them. */
    public const HOLD = 'Hold';

    // What happened when the batch was applied (null: applied before this was recorded, or not applied yet).
    public const APPLIED = 'Applied';

    /** Already placed in a later school year: that class is kept (kept_section_id), not the batch's. */
    public const KEPT = 'Kept';

    /** Nothing was changed for this student; skip_reason says why. */
    public const SKIPPED = 'Skipped';

    public const SKIP_REASONS = [
        'transferred' => 'has transferred',
        'graduated' => 'has already graduated',
        'dropped' => 'has left the school',
        'not_in_class' => 'is no longer in this class',
        'placed_later' => "already has a class in a later school year, so can't be graduated by this batch",
        'earlier_record' => 'has an earlier, closed record in the class chosen',
    ];

    protected $fillable = ['promotion_batch_id', 'student_id', 'action', 'to_section_id', 'recommended_action', 'recommendation_basis', 'override_reason',
        'outcome', 'skip_reason', 'kept_section_id'];

    public function batch()
    {
        return $this->belongsTo(PromotionBatch::class, 'promotion_batch_id');
    }

    public function student()
    {
        return $this->belongsTo(Student::class);
    }

    public function toSection()
    {
        return $this->belongsTo(Section::class, 'to_section_id');
    }

    public function keptSection()
    {
        return $this->belongsTo(Section::class, 'kept_section_id');
    }

    /** Decisions that weren't skipped: a skipped one changed nothing, so no page may read it as made. */
    public function scopeNotSkipped(Builder $query): Builder
    {
        return $query->where(fn ($q) => $q->whereNull('outcome')->orWhere('outcome', '!=', self::SKIPPED));
    }

    public function isSkipped(): bool
    {
        return $this->outcome === self::SKIPPED;
    }

    public static function skipText(?string $reason): string
    {
        return self::SKIP_REASONS[$reason] ?? 'could not be promoted';
    }
}
