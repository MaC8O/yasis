<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * The day's periods, breaks and lunch for a school year (timetable PR 1): for the whole school (no
 * grade levels) or for some grades, which then use it instead. Dated: a change to a schedule already
 * in effect is a new row from a date (`replaces_id` points back), so any past day's bell times can
 * still be found. Defaults awaiting the school carry their questions in `pending_question`.
 */
class BellSchedule extends Model
{
    public const KINDS = ['period' => 'Period', 'break' => 'Break', 'lunch' => 'Lunch', 'assembly' => 'Assembly'];

    /** The defaults (L23 periods and times, L24 breaks and lunch, L26 every day the same). */
    public const DEFAULT_QUESTIONS = 'L23, L24, L26';

    /** @var list<array{0: string, 1: string, 2: string}> kind, start, end */
    public const DEFAULT_SLOTS = [
        ['period', '08:00', '08:45'], ['period', '08:45', '09:30'], ['period', '09:30', '10:15'],
        ['break', '10:15', '10:30'],
        ['period', '10:30', '11:15'], ['period', '11:15', '12:00'],
        ['lunch', '12:00', '12:45'],
        ['period', '12:45', '13:30'], ['period', '13:30', '14:15'], ['period', '14:15', '15:00'],
    ];

    protected $fillable = ['academic_year_id', 'name', 'effective_from', 'effective_until', 'replaces_id', 'pending_question', 'created_by'];

    protected function casts(): array
    {
        return ['effective_from' => 'date', 'effective_until' => 'date'];
    }

    public function academicYear()
    {
        return $this->belongsTo(AcademicYear::class);
    }

    public function gradeLevels()
    {
        return $this->belongsToMany(GradeLevel::class);
    }

    public function slots()
    {
        return $this->hasMany(BellSlot::class)->orderBy('sequence');
    }

    public function replaces()
    {
        return $this->belongsTo(self::class, 'replaces_id');
    }

    public function isWholeSchool(): bool
    {
        return $this->gradeLevels->isEmpty();
    }

    public function pendingQuestions(): array
    {
        return $this->pending_question ? array_values(array_filter(array_map('trim', explode(',', $this->pending_question)))) : [];
    }

    /** In effect on the date: from on or before it, and no end or an end on or after it. */
    public function scopeOn($query, Carbon|string $date)
    {
        $d = Carbon::parse($date)->toDateString();

        return $query->whereDate('effective_from', '<=', $d)->where(fn ($q) => $q->whereNull('effective_until')->orWhereDate('effective_until', '>=', $d));
    }

    /**
     * The schedule a grade follows on a date: its grade schedule if one covers it then, else the
     * whole school's. Null when the year has none in effect that day.
     */
    public static function for(int $academicYearId, ?int $gradeLevelId, Carbon|string $date): ?self
    {
        $inEffect = self::with(['gradeLevels', 'slots'])->where('academic_year_id', $academicYearId)->on($date)->orderByDesc('effective_from')->get();

        return ($gradeLevelId ? $inEffect->first(fn (self $s) => $s->gradeLevels->contains('id', $gradeLevelId)) : null)
            ?? $inEffect->first(fn (self $s) => $s->gradeLevels->isEmpty());
    }
}
