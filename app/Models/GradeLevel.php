<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A school grade level (KG1, KG2, 1 … 12). Grading, curriculum, report card and fee rules are
 * keyed by `code`, which never changes once created; the Admin may rename, reorder and retire.
 */
class GradeLevel extends Model
{
    /** The school's four report cards (§7.1): layout => [title, accent colour]. */
    public const REPORT_CARD_LAYOUTS = [
        'kg4' => ['KG to Grade 4', 'blue'],
        'g5_9' => ['Grades 5 to 9', 'green'],
        'g10' => ['Grade 10', 'yellow'],
        'g11_12' => ['Grades 11 and 12', 'yellow'],
    ];

    /** §7.2: the Statement of Marks layouts. A level without one (Grade 10, Q11) gets no statement. */
    public const STATEMENT_LAYOUTS = [
        'kg9' => 'KG1 to Grade 9',
        'g11_12' => 'Grades 11 and 12',
    ];

    protected $fillable = ['code', 'name', 'division_id', 'sort_order', 'grading_scheme_id', 'report_card_layout', 'statement_layout', 'archived_at'];

    protected function casts(): array
    {
        return ['sort_order' => 'integer', 'periods_per_week' => 'integer', 'archived_at' => 'datetime'];
    }

    /** Levels that can be chosen for a section (not retired). */
    public function scopeActive($query)
    {
        return $query->whereNull('archived_at');
    }

    public function scopeOrdered($query)
    {
        return $query->orderBy('sort_order');
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    public function sections()
    {
        return $this->hasMany(Section::class);
    }

    public function gradingScheme()
    {
        return $this->belongsTo(GradingScheme::class);
    }

    public function division()
    {
        return $this->belongsTo(Division::class);
    }

    public function offerings()
    {
        return $this->hasMany(SubjectOffering::class);
    }

    /** The tracks this level's active curriculum offers, e.g. ['arts', 'science'] (Grade 10, Grades 11-12). */
    public function tracks(): array
    {
        return $this->offerings()->active()->whereNotNull('track')
            ->orderBy('track')->distinct()->pluck('track')->all();
    }
}
