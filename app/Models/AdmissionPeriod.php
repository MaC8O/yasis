<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * A registration period: when the public form is open, for which school year and grades, and the
 * agreement wording shown. Its status is worked out from the dates on each request (no cron):
 * Planned before opens_at, Open until it closes (closes_at, or earlier when closed by hand),
 * then Closed; Archived once archived.
 */
class AdmissionPeriod extends Model
{
    public const PLANNED = 'Planned';

    public const OPEN = 'Open';

    public const CLOSED = 'Closed';

    public const ARCHIVED = 'Archived';

    protected $fillable = ['academic_year_id', 'opens_at', 'closes_at', 'note', 'agreement_texts', 'closed_early_at', 'archived_at', 'created_by', 'updated_by'];

    protected function casts(): array
    {
        return [
            'opens_at' => 'datetime',
            'closes_at' => 'datetime',
            'closed_early_at' => 'datetime',
            'archived_at' => 'datetime',
            'agreement_texts' => 'array',
        ];
    }

    public function academicYear()
    {
        return $this->belongsTo(AcademicYear::class);
    }

    public function gradeLevels()
    {
        return $this->belongsToMany(GradeLevel::class, 'admission_period_grade_levels')->orderBy('sort_order');
    }

    public function applications()
    {
        return $this->hasMany(AdmissionApplication::class);
    }

    public function scopeNotArchived($query)
    {
        return $query->whereNull('archived_at');
    }

    /** When the form actually stops taking applications. */
    public function effectiveClose(): CarbonInterface
    {
        return $this->closed_early_at && $this->closed_early_at->lt($this->closes_at) ? $this->closed_early_at : $this->closes_at;
    }

    public function status(?CarbonInterface $at = null): string
    {
        $at ??= now();

        return match (true) {
            $this->archived_at !== null => self::ARCHIVED,
            $at->lt($this->opens_at) => self::PLANNED,
            $at->lt($this->effectiveClose()) => self::OPEN,
            default => self::CLOSED,
        };
    }

    public function isOpen(): bool
    {
        return $this->status() === self::OPEN;
    }

    /** "2026-2027" gives 2027: the year in its reference numbers. */
    public function referenceYear(): string
    {
        $label = (string) $this->academicYear?->year_label;

        return preg_match('/(\d{4})\D*$/', $label, $m) ? $m[1] : now()->format('Y');
    }

    public function label(): string
    {
        return 'Registration for '.$this->academicYear?->year_label.' ('.$this->opens_at->format('j M Y').' to '.$this->effectiveClose()->format('j M Y').')';
    }
}
