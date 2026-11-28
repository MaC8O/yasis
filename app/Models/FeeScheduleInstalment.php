<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** §10: one tuition instalment of a schedule row: its number, amount (whole kyats) and due month. */
class FeeScheduleInstalment extends Model
{
    protected $fillable = ['fee_schedule_item_id', 'number', 'amount', 'due_month'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'due_month' => 'date', 'number' => 'integer'];
    }

    public function item()
    {
        return $this->belongsTo(FeeScheduleItem::class, 'fee_schedule_item_id');
    }

    /** "1st", "2nd", "3rd", "4th". */
    public function ordinal(): string
    {
        return $this->number.(['', 'st', 'nd', 'rd'][$this->number] ?? 'th');
    }
}
