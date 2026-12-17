<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One period, break, lunch or assembly of a bell schedule; `days` null means every school day. */
class BellSlot extends Model
{
    public const DAY_NAMES = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'];

    protected $fillable = ['bell_schedule_id', 'sequence', 'kind', 'period_number', 'label', 'starts_at', 'ends_at', 'days'];

    protected function casts(): array
    {
        return ['days' => 'array', 'sequence' => 'integer', 'period_number' => 'integer'];
    }

    public function schedule()
    {
        return $this->belongsTo(BellSchedule::class, 'bell_schedule_id');
    }

    /** "Period 3", or the row's own label, or the kind ("Break"). */
    public function name(): string
    {
        if ($this->label) {
            return $this->label;
        }

        return $this->kind === 'period' ? 'Period '.$this->period_number : (BellSchedule::KINDS[$this->kind] ?? $this->kind);
    }

    public function start(): string
    {
        return substr((string) $this->starts_at, 0, 5);
    }

    public function end(): string
    {
        return substr((string) $this->ends_at, 0, 5);
    }

    /** "08:00-08:45", plus "(Mon, Fri)" when the row applies to some days only. */
    public function describe(): string
    {
        $days = $this->days ? ' ('.implode(', ', array_map(fn ($d) => self::DAY_NAMES[$d] ?? $d, $this->days)).')' : '';

        return $this->start().'-'.$this->end().$days;
    }
}
