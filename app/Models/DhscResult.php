<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A Grade 10 student's DHSC result from MYUM (L5), entered by the Registrar: a mark per counted
 * subject, with the letters, points, total and class worked out from the Grade 10 scheme. The
 * class can be set by hand to MYUM's printed one (`class_reason`). It decides the Grade 10
 * promotion recommendation: Promote on a pass, otherwise Retain.
 */
class DhscResult extends Model
{
    protected $fillable = [
        'student_id', 'academic_year_id', 'section_id', 'grading_scheme_id', 'total_points', 'calculated_class',
        'class_label', 'passed', 'class_reason', 'entered_by', 'updated_by',
    ];

    protected function casts(): array
    {
        // Always two decimals, so the printed figures trim cleanly ("60.00" to "60").
        return ['passed' => 'boolean', 'total_points' => 'decimal:2'];
    }

    public function student()
    {
        return $this->belongsTo(Student::class);
    }

    public function section()
    {
        return $this->belongsTo(Section::class);
    }

    public function subjects()
    {
        return $this->hasMany(DhscResultSubject::class)->orderBy('sort_order');
    }

    public function enteredBy()
    {
        return $this->belongsTo(User::class, 'entered_by');
    }

    public function updatedBy()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * Why a result is Fail while its class reads a passing class (QA suggestion, 4 December 2026):
     * "Fail because MORAL/VALUES EDU is below the pass mark." Null when the class itself is a fail
     * class, the result passed, or no subject is below the pass mark.
     */
    public function failNote(): ?string
    {
        $failing = $this->subjects->where('is_fail', true)->pluck('report_label');
        if ($this->passed || $failing->isEmpty() || ! $this->grading_scheme_id) {
            return null;
        }
        static $bands = [];
        $bands[$this->grading_scheme_id] ??= \App\Services\Results\SchemeRules::fromScheme(GradingScheme::findOrFail($this->grading_scheme_id))->resultBands;
        $class = collect($bands[$this->grading_scheme_id])->firstWhere('label', $this->class_label);
        if (! $class || ($class['is_fail'] ?? false)) {
            return null;
        }

        return 'Fail because '.$failing->join(', ', ' and ').' '.($failing->count() === 1 ? 'is' : 'are').' below the pass mark.';
    }

    /** The total as printed ("56", not "56.00"). */
    public function total(): string
    {
        return rtrim(rtrim((string) $this->total_points, '0'), '.');
    }

    /** "56 points · First", with "(set by hand)" when the class isn't the calculated one. */
    public function summary(): string
    {
        return $this->total().' points · '.($this->class_label ?? '—').($this->isClassSetByHand() ? ' (set by hand)' : '');
    }

    public function isClassSetByHand(): bool
    {
        return $this->class_reason !== null;
    }
}
