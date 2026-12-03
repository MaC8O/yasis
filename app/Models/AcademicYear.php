<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * A school year. One is active (is_active): every "current year" lookup uses that flag. A planned
 * year (R4b, section 11.4) is one that isn't active and hasn't begun: its own start date is in
 * the future, or none of its terms has started (a year created ahead has no terms at all). Staff
 * prepare a planned year (fee schedule, calendar, registration periods, classes and teaching
 * assignments); results, Statements of Marks and documents leave it out. Activating it stays
 * the Admin's job on the Academic Year page.
 */
class AcademicYear extends Model
{
    protected $fillable = ['year_label', 'is_active', 'starts_on', 'ends_on'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'starts_on' => 'date', 'ends_on' => 'date'];
    }

    public function terms()
    {
        return $this->hasMany(Term::class);
    }

    public function sections()
    {
        return $this->hasMany(Section::class);
    }

    public function scopePlanned(Builder $query): Builder
    {
        $today = today()->toDateString();

        return $query->where('is_active', false)->where(fn ($q) => $q->where('starts_on', '>', $today)
            ->orWhereDoesntHave('terms', fn ($t) => $t->where('start_date', '<=', $today)));
    }

    public function scopeNotPlanned(Builder $query): Builder
    {
        return $query->whereNotIn('id', static::query()->planned()->select('id'));
    }

    public function isPlanned(): bool
    {
        return static::query()->planned()->whereKey($this->id)->exists();
    }

    /** "2026-2027" plus " (planned)" for a planned year, for the year lists that show both. */
    public function listLabel(): string
    {
        return $this->year_label.($this->isPlanned() ? ' (planned)' : '');
    }
}
