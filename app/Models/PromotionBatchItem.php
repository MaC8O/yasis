<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PromotionBatchItem extends Model
{
    /** L3: the student stays in the class until SUPW is Complete; a later batch decides them. */
    public const HOLD = 'Hold';

    protected $fillable = ['promotion_batch_id', 'student_id', 'action', 'to_section_id', 'recommended_action', 'recommendation_basis', 'override_reason'];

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
}
