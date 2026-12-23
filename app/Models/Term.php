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
     * Released to families at least once, also when the release was withdrawn since (the Principal's
     * sign-off is kept). Such a term is never unlocked again: its marks change only with the VP's approval.
     */
    public function everReleased(): bool
    {
        return $this->results_released
            || ReportAcknowledgement::where('term_id', $this->id)->where('role', ReportAcknowledgement::PRINCIPAL)->whereNull('student_id')->exists();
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
