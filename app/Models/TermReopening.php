<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A controlled reopen of classes of a locked term (defence follow-up): the Principal asks with a
 * reason, the VP approves or rejects, teachers correct, the Principal freezes the classes again.
 * The term stays locked throughout, so families keep the frozen report card until then.
 */
class TermReopening extends Model
{
    public const REQUESTED = 'Requested';

    public const APPROVED = 'Approved';

    public const REJECTED = 'Rejected';

    public const CANCELLED = 'Cancelled';

    public const CLOSED = 'Closed';

    /** Requested or Approved: the classes can't be reopened again, confirmed, reviewed or promoted. */
    public const OPEN = [self::REQUESTED, self::APPROVED];

    protected $fillable = [
        'term_id', 'reason', 'status', 'requested_by', 'requested_at', 'decided_by', 'decided_at', 'decision_note',
        'closed_by', 'closed_at', 'close_summary',
    ];

    protected function casts(): array
    {
        return [
            'requested_at' => 'datetime',
            'decided_at' => 'datetime',
            'closed_at' => 'datetime',
            'close_summary' => 'array',
        ];
    }

    public function scopeOpen($query)
    {
        return $query->whereIn('status', self::OPEN);
    }

    public function term()
    {
        return $this->belongsTo(Term::class);
    }

    public function sections()
    {
        return $this->hasMany(TermReopeningSection::class);
    }

    public function requestedBy()
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function decidedBy()
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function closedBy()
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    /** The open reopening that covers this class, any term (or one term), if there is one. */
    public static function openFor(int $sectionId, ?int $termId = null, array $statuses = self::OPEN): ?self
    {
        return self::whereIn('status', $statuses)->when($termId, fn ($q) => $q->where('term_id', $termId))
            ->whereHas('sections', fn ($q) => $q->where('section_id', $sectionId))->latest('id')->first();
    }

    /** An open reopening of any class the student is (or was) enrolled in, optionally in one school year. */
    public static function openForStudent(int $studentId, ?int $academicYearId = null): ?self
    {
        $sections = Enrollment::where('student_id', $studentId)
            ->when($academicYearId, fn ($q) => $q->whereHas('section', fn ($s) => $s->where('academic_year_id', $academicYearId)))
            ->pluck('section_id');

        return self::open()->whereHas('sections', fn ($q) => $q->whereIn('section_id', $sections))->latest('id')->first();
    }

    /** The approved reopening that lets the class's marks, comments and ratings be corrected now. */
    public static function approvedFor(int $sectionId, int $termId): ?self
    {
        return self::openFor($sectionId, $termId, [self::APPROVED]);
    }

    /** "Reopened for corrections by …, approved by …: reason" */
    public function banner(): string
    {
        return "Reopened for corrections by {$this->requestedBy?->name}"
            .($this->status === self::APPROVED ? ", approved by {$this->decidedBy?->name}" : ', waiting for the VP Academic')
            .": {$this->reason}";
    }
}
