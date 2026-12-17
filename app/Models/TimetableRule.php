<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A timetable rule (timetable PR 1): the Registrar edits the value; the Principal and the VP read it.
 * Defaults awaiting the school carry their question number in `pending_question`. Each rule says
 * which part of the timetable work uses it.
 */
class TimetableRule extends Model
{
    /** key => [label, allowed values (value => description), used by] */
    public const RULES = [
        'double_across_break' => ['A double period can run across a break or lunch', [
            'short_breaks' => 'Across a short break, but not lunch or an assembly',
            'no' => 'No: the two halves follow each other with no break or lunch between',
            'yes' => 'Yes, across a break or lunch',
        ], 'the timetable builder (Registrar → Timetables)'],
        'leaders_see_drafts' => ['The Principal and the VP see a timetable while it is still a draft', [
            'yes' => 'Yes, read-only',
            'no' => 'No, only once it is published',
        ], 'the Principal and VP timetable views (third part)'],
        'past_effective_dates' => ['A change can take effect from a past date (for corrections)', [
            'no' => 'No: today or later',
            'yes' => 'Yes',
        ], 'bell schedules and timetables'],
        'track_subjects_share_period' => ['In Grades 10-12, a science and an arts track subject can share a period (different teachers)', [
            'yes' => 'Yes',
            'no' => 'No: one subject per period for the whole class',
        ], 'the timetable builder (Registrar → Timetables)'],
        'families_see_teacher' => ['Families see the teacher\'s name on the timetable', [
            'yes' => 'Yes',
            'no' => 'No',
        ], 'the student, guardian and teacher pages (third part)'],
        'rooms' => ['Rooms on the timetable', [
            'home_room' => 'Each class has a fixed home room; only track subjects name another room. No booking',
            'text' => 'An optional room on each period, not checked for clashes',
            'none' => 'No rooms',
        ], 'the timetable builder (Registrar → Timetables)'],
        'periods_per_week_basis' => ['Periods a week', [
            'same' => 'Every subject in a grade has the same number (set per grade; a subject can still differ)',
            'per_subject' => 'Each subject has its own number',
        ], 'the periods-a-week check when a timetable is published'],
    ];

    protected $fillable = ['key', 'value', 'pending_question'];

    public static function value(string $key): string
    {
        return (string) (static::where('key', $key)->value('value') ?? array_key_first(self::RULES[$key][1] ?? ['' => '']));
    }

    public static function allows(string $key): bool
    {
        return self::value($key) === 'yes';
    }
}
