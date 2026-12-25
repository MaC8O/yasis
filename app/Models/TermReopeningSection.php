<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One class of a reopening. `done_subjects`: subject id => who pressed "Corrections done" and when.
 * `counted_students` ("Count this student again"): student id => the ids of their undone leavings.
 */
class TermReopeningSection extends Model
{
    protected $fillable = ['term_reopening_id', 'section_id', 'done_subjects', 'counted_students'];

    protected function casts(): array
    {
        return ['done_subjects' => 'array', 'counted_students' => 'array'];
    }

    /**
     * The students counted again in these classes' stored results: only from reopens locked again since
     * the freeze was made. The year's results follow the year's last term, whose card prints them.
     *
     * @param  iterable<int>  $sectionIds
     * @return array<int, list<int>> student id => leaving ids
     */
    public static function countedAgain(ResultFreeze $freeze, iterable $sectionIds): array
    {
        $termId = $freeze->term_id ?? Term::where('academic_year_id', $freeze->academic_year_id)->orderByDesc('sequence')->value('id');
        $counted = [];
        foreach (self::whereIn('section_id', collect($sectionIds)->all())->whereNotNull('counted_students')
            ->whereHas('reopening', fn ($q) => $q->where('term_id', $termId)->where('status', TermReopening::CLOSED)->where('closed_at', '>=', $freeze->created_at))
            ->get() as $row) {
            foreach ($row->counted_students as $studentId => $leavings) {
                $counted[(int) $studentId] = array_merge($counted[(int) $studentId] ?? [], array_map('intval', $leavings));
            }
        }

        return $counted;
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
