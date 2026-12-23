<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class Term extends Model
{
    protected $fillable = ['academic_year_id', 'name', 'sequence', 'start_date', 'end_date', 'is_locked', 'results_released'];

    protected function casts(): array
    {
        return ['start_date' => 'date', 'end_date' => 'date', 'is_locked' => 'boolean', 'results_released' => 'boolean'];
    }

    /**
     * The term a family page opens on (usability review, item 1): the one asked for in the address,
     * else the latest term whose results are released, else the term in progress, else the last.
     *
     * @param  Collection<int, Term>  $terms  the active year's terms, by sequence
     */
    public static function familyDefault($terms, ?int $requested = null): ?self
    {
        return ($requested ? $terms->firstWhere('id', $requested) : null)
            ?? $terms->where('results_released', true)->sortBy('sequence')->last()
            ?? $terms->first(fn (Term $t) => $t->start_date->lte(today()) && $t->end_date->gte(today()))
            ?? $terms->last();
    }

    /**
     * This term, read again with every term of its year locked until the transaction ends. For work that
     * depends on which terms are released (releases, corrections): one order, before any audit row, so
     * two of them can't block each other. Call it first in the transaction, on a term loaded before it.
     */
    public function lockYear(): self
    {
        return self::where('academic_year_id', $this->academic_year_id)->orderBy('id')->lockForUpdate()->get()->firstOrFail('id', $this->id);
    }

    /**
     * Released to families at least once, also when the release was withdrawn since (the Principal's
     * sign-off is kept). Such a term is never unlocked again: its marks change only with the VP's approval.
     */
    public function everReleased(): bool
    {
        return $this->results_released
            || ReportAcknowledgement::where('term_id', $this->id)->where('role', ReportAcknowledgement::PRINCIPAL)->whereNull('student_id')->exists();
    }

    /**
     * Whether these terms were ever released all at the same time, so that families saw a column of one
     * on the card of another. Read from the Principal's sign-offs, withdrawn ones too. A release without
     * a recorded sign-off (older data) counts from the start.
     */
    public static function everReleasedTogether(Collection $terms): bool
    {
        $rows = ReportAcknowledgement::whereIn('term_id', $terms->pluck('id'))->where('role', ReportAcknowledgement::PRINCIPAL)
            ->whereNull('student_id')->get()->groupBy('term_id');
        $periods = $terms->map(function (self $t) use ($rows) {
            $list = $rows->get($t->id, collect())->map(fn ($r) => [
                $r->note === ReportAcknowledgement::NO_SIGN_OFF ? 0 : $r->acknowledged_at->timestamp, $r->withdrawn_at?->timestamp ?? PHP_INT_MAX,
            ]);

            return $t->results_released && ! $list->contains(fn ($p) => $p[1] === PHP_INT_MAX) ? $list->push([0, PHP_INT_MAX]) : $list;
        });

        // If they overlap, they do so when the last of them was released.
        return $periods->flatten(1)->pluck(0)->contains(
            fn ($at) => $periods->every(fn ($list) => $list->contains(fn ($p) => $p[0] <= $at && $at <= $p[1])));
    }

    public function academicYear()
    {
        return $this->belongsTo(AcademicYear::class);
    }

    public function attendanceRecords()
    {
        return $this->hasMany(AttendanceRecord::class);
    }

    public function assessmentCategories()
    {
        return $this->hasMany(AssessmentCategory::class);
    }

    public function resultFreezes()
    {
        return $this->hasMany(ResultFreeze::class);
    }
}
