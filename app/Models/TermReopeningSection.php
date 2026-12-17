<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One class of a reopening. `done_subjects`: subject id => who pressed "Corrections done" and when. */
class TermReopeningSection extends Model
{
    protected $fillable = ['term_reopening_id', 'section_id', 'done_subjects'];

    protected function casts(): array
    {
        return ['done_subjects' => 'array'];
    }

    public function reopening()
    {
        return $this->belongsTo(TermReopening::class, 'term_reopening_id');
    }

    public function section()
    {
        return $this->belongsTo(Section::class);
    }
}
