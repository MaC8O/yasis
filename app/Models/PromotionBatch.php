<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PromotionBatch extends Model
{
    protected $fillable = [
        'from_section_id', 'prepared_by', 'status',
        'vp_approved_by', 'vp_approved_at', 'principal_approved_by', 'principal_approved_at', 'applied_at', 'return_reason',
    ];

    protected function casts(): array
    {
        return ['vp_approved_at' => 'datetime', 'principal_approved_at' => 'datetime', 'applied_at' => 'datetime'];
    }

    public function fromSection()
    {
        return $this->belongsTo(Section::class, 'from_section_id');
    }

    public function preparedBy()
    {
        return $this->belongsTo(StaffProfile::class, 'prepared_by');
    }

    public function vpApprovedBy()
    {
        return $this->belongsTo(StaffProfile::class, 'vp_approved_by');
    }

    public function principalApprovedBy()
    {
        return $this->belongsTo(StaffProfile::class, 'principal_approved_by');
    }

    public function items()
    {
        return $this->hasMany(PromotionBatchItem::class);
    }

    /**
     * L3: once a class has an applied batch, a later batch is for its held students only: those
     * whose latest applied decision is Hold (SUPW Incomplete) and who are still in the class. Null
     * when the class has no applied batch yet (the batch covers the whole class).
     *
     * @return ?\Illuminate\Support\Collection<int, int>
     */
    public static function heldStudentIds(int $sectionId): ?\Illuminate\Support\Collection
    {
        $items = PromotionBatchItem::whereHas('batch', fn ($q) => $q->where('from_section_id', $sectionId)->where('status', 'Applied'))
            ->orderBy('id')->get(['student_id', 'action']);
        if ($items->isEmpty()) {
            return null;
        }
        $active = Enrollment::where('section_id', $sectionId)->where('status', 'Active')->pluck('student_id')->all();

        return $items->groupBy('student_id')->filter(fn ($rows) => $rows->last()->action === PromotionBatchItem::HOLD)
            ->keys()->map(fn ($id) => (int) $id)->filter(fn ($id) => in_array($id, $active))->values();
    }
}
