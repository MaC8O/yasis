<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A signature on the report card (§7.1): the class teacher's confirmation, the Principal's release
 * of the term (one row per term, student null), the guardian's acknowledgement or the Registrar's
 * review of a class (one row per class and term, student null). Withdrawn, never deleted.
 */
class ReportAcknowledgement extends Model
{
    public const CLASS_TEACHER = 'class_teacher';

    public const PRINCIPAL = 'principal';

    public const GUARDIAN = 'guardian';

    /** Phase 10b: the Registrar reviewed a class's results for a term (section set, no student; the freeze reviewed). */
    public const REGISTRAR = 'registrar';

    /** The note of a Principal row written when an older release without a sign-off is withdrawn. */
    public const NO_SIGN_OFF = 'Released without a recorded sign-off';

    protected $fillable = ['term_id', 'student_id', 'section_id', 'role', 'user_id', 'acknowledged_at', 'note', 'result_freeze_id', 'withdrawn_at', 'withdrawn_by'];

    protected function casts(): array
    {
        return ['acknowledged_at' => 'datetime', 'withdrawn_at' => 'datetime'];
    }

    public function scopeCurrent($query)
    {
        return $query->whereNull('withdrawn_at');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
