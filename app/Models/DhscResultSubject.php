<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One subject of a DHSC result: MYUM's mark, and its letter and points from the Grade 10 scheme. */
class DhscResultSubject extends Model
{
    protected $fillable = ['dhsc_result_id', 'subject_id', 'report_label', 'sort_order', 'mark', 'letter', 'points', 'is_fail'];

    protected function casts(): array
    {
        return ['is_fail' => 'boolean', 'mark' => 'decimal:2', 'points' => 'decimal:2'];
    }

    public function subject()
    {
        return $this->belongsTo(Subject::class);
    }

    /** The mark as printed ("78"). */
    public function markText(): string
    {
        return rtrim(rtrim((string) $this->mark, '0'), '.');
    }

    /** The points as printed ("9"), or "" without any. */
    public function pointsText(): string
    {
        return $this->points === null ? '' : rtrim(rtrim((string) $this->points, '0'), '.');
    }
}
