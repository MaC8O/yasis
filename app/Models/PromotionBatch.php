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
     * The classes a batch can promote into: classes in use, in a school year after the class's own.
     * For a student held back in an earlier year that includes the current year.
     */
    public static function targetSections(Section $from): \Illuminate\Database\Eloquent\Builder
    {
        return Section::active()->whereIn('academic_year_id', self::laterYears($from)->select('id'));
    }

    /** School years after the class's own ("2027-2028" follows "2026-2027"). */
    public static function laterYears(Section $from): \Illuminate\Database\Eloquent\Builder
    {
        return AcademicYear::query()->where('year_label', '>', (string) $from->academicYear?->year_label);
    }

    /**
     * Once a class has an applied batch, a later batch is only for the students still waiting for a
     * decision: held by it (L3, SUPW Incomplete), skipped by it, or added to the class since. All are
     * still in the class and the school. Null when the class has no applied batch yet (the batch
     * covers the whole class).
     *
     * @return ?\Illuminate\Support\Collection<int, int>
     */
    public static function undecidedStudentIds(int $sectionId): ?\Illuminate\Support\Collection
    {
        $latest = PromotionBatchItem::whereHas('batch', fn ($q) => $q->where('from_section_id', $sectionId)->where('status', 'Applied'))
            ->orderBy('id')->get(['id', 'student_id', 'action', 'outcome', 'skip_reason'])->keyBy('student_id');
        if ($latest->isEmpty()) {
            return null;
        }

        $inClass = Enrollment::where('section_id', $sectionId)->where('status', 'Active')
            ->whereHas('student', fn ($q) => $q->where('enrollment_status', 'Enrolled'))->pluck('student_id')->map(fn ($id) => (int) $id);
        $year = Section::with('academicYear')->find($sectionId)?->academicYear?->year_label;
        $placedLater = Enrollment::whereIn('student_id', $inClass)->where('status', 'Active')
            ->whereHas('section.academicYear', fn ($q) => $q->where('year_label', '>', (string) $year))->pluck('student_id')->flip();

        return $inClass->filter(function ($id) use ($latest, $placedLater) {
            $item = $latest->get($id);
            if ($item && ! $item->isSkipped()) {
                return $item->action === PromotionBatchItem::HOLD;
            }

            // A class in a later year settles it, except a Graduate decision that class stood in the way of.
            return ! $placedLater->has($id) || $item?->skip_reason === 'placed_later';
        })->values();
    }

    /** "Already returned by the Principal (Daw Example) on 24 Dec 2026 at 10:32.", for someone who decides second. */
    public function decidedText(): string
    {
        $byPrincipal = $this->principal_approved_at !== null;
        $who = $byPrincipal ? $this->principalApprovedBy : $this->vpApprovedBy;
        $at = $byPrincipal ? $this->principal_approved_at : $this->vp_approved_at;
        $did = ['VP_Approved' => 'approved', 'Applied' => 'approved and applied', 'Rejected' => 'returned'][$this->status] ?? 'decided';

        return "This batch was already {$did} by the ".($byPrincipal ? 'Principal' : 'VP')
            .($who?->user ? " ({$who->user->name})" : '').($at ? ' on '.$at->format('j M Y').' at '.$at->format('H:i') : '').'.';
    }
}
