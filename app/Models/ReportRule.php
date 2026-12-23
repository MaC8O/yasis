<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * A report card or attendance rule (§7.1, §8): the Admin edits the value; the Principal reads it.
 * Defaults awaiting the school carry their question number in `pending_question`.
 */
class ReportRule extends Model
{
    /**
     * key => [label, allowed values (value => description), null for a whole number 1-100, 'count' for
     * a whole number 0-10, or 'text' for a line of text]
     */
    public const RULES = [
        'min_attendance_pct' => ['Minimum attendance to sit examinations (%)', null],
        'excused_absences' => ['An excused absence (for the attendance mark, "Days absent" and the minimum attendance)', [
            'count_as_absent' => 'Counts as an absence',
            'leave_out' => 'Is left out: it neither counts as attended nor as absent',
        ]],
        'lates_per_absence' => ['Late arrivals that count as one absence (0 = late arrivals never count)', 'count'],
        'attendance_check_period' => ['The minimum attendance is checked over', [
            'year' => 'The school year so far',
            'term' => 'Each term on its own',
        ]],
        'max_subject_absence_pct' => ['Absence in a subject in a term above which a student is flagged (%)', null],
        'outstanding_fees_check' => ['Preparing a Statement of Marks for a student whose latest fee statement shows money owing', [
            'warn' => 'Shows a warning with the balance; the Registrar decides',
            'off' => 'Shows nothing',
        ]],
        'flag_basis' => ['Attendance flags fire', [
            'whole_period' => 'Once the limit is certainly broken for the whole term or year (school days from the dates and the calendar)',
            'so_far' => 'As soon as the days so far are over the limit',
        ]],
        'school_week' => ['The school meets', [
            'mon_fri' => 'Monday to Friday',
            'mon_sat' => 'Monday to Saturday',
            'sun_thu' => 'Sunday to Thursday',
        ]],
        'subject_attendance_source' => ['Attendance in each subject comes from', [
            'daily' => 'The daily attendance of the section (ISMS has no attendance per subject)',
        ]],
        'personality_shown' => ['The personality record prints', [
            'final_report' => 'On the final report only (traits are rated once a year, on the last term)',
            'latest_term' => 'The latest term with ratings (traits are rated every term)',
            'report_term' => 'The ratings of the report\'s own term',
        ]],
        'examination_centre' => ['Examination centre on the Statement of Marks', 'text'],
        'registrar_review' => ["Releasing a term's results while the Registrar hasn't reviewed every class", [
            'warn' => "Releases, and tells the Principal which classes weren't reviewed",
            'require' => 'Is refused until every class is reviewed',
        ]],
        'supw_incomplete_blocks_promotion' => ['SUPW Incomplete at the end of the year', [
            'hold' => 'Makes the result Incomplete and holds promotion until SUPW is Complete',
            'no' => 'Is shown beside the promotion recommendation, and does not change it',
        ]],
        'dhsc_eligibility_min_mark' => ['Grade 10: the year mark every counted subject needs to be eligible to sit the DHSC', null],
        'families_see_marks' => ['Families see marks during the term', [
            'yes' => 'Yes: item marks and each subject\'s running mark, marked provisional (no average, position, class of pass, or pass or fail)',
            'no' => 'No: nothing until the Principal releases the results',
        ]],
        // Lesson attendance: set by the school's administrator (not questions to the school).
        'lesson_edit_school_days' => ['Lesson attendance: school days after a lesson that its teacher can still record or change it (after that, only the Registrar)', 'count'],
        'lesson_homeroom_may_record' => ["Lesson attendance: the class's homeroom teacher", [
            'yes' => "Can record a lesson when its teacher can't (the record keeps who saved it)",
            'no' => 'Can only see the lessons',
        ]],
        'lesson_timetable_only' => ['Lesson attendance at Chapel and other timetable-only periods', [
            'no' => 'Is not taken',
            'yes' => 'Is taken',
        ]],
        'lesson_not_taken' => ['A lesson whose attendance was never taken', [
            'left_out' => 'Is left out of the figures and listed as "not taken"',
        ]],
        'lesson_family_view' => ['Families see lesson attendance as', [
            'summary' => 'A summary per subject',
        ]],
        'lesson_untracked_students' => ['A Grade 10 to 12 student with no track yet', [
            'both_tracks' => "Is on both tracks' lesson lists, and the Registrar is reminded to set the track",
        ]],
    ];

    /**
     * Rules added without a migration: key => [value, question number]. The rule has no row until the
     * Admin first saves a change to it; until then the pages show it with these.
     */
    public const CODE_DEFAULTS = ['families_see_marks' => ['yes', 'L40']];

    /** Rules set by the school's administrator, shown as such on Report Rules (never a question to the school). */
    public const ADMIN_SET = ['lesson_edit_school_days', 'lesson_homeroom_may_record', 'lesson_timetable_only', 'lesson_not_taken', 'lesson_family_view', 'lesson_untracked_students'];

    /** Q14: traits are rated once a year and printed on the final report only. */
    public static function personalityOncePerYear(): bool
    {
        return static::value('personality_shown', 'final_report') === 'final_report';
    }

    protected $fillable = ['key', 'value', 'pending_question'];

    public static function value(string $key, string $default = ''): string
    {
        return (string) (static::where('key', $key)->value('value') ?? $default);
    }

    /** L40: may families see provisional marks before the term ends? */
    public static function familiesSeeMarksDuringTerm(): bool
    {
        return static::value('families_see_marks', self::CODE_DEFAULTS['families_see_marks'][0]) === 'yes';
    }

    /** Every rule, with an unsaved one for each code default that has no row yet. */
    public static function allWithDefaults(bool $lock = false): Collection
    {
        $rules = static::orderBy('id')->when($lock, fn ($q) => $q->lockForUpdate())->get();
        foreach (self::CODE_DEFAULTS as $key => [$value, $question]) {
            if (! $rules->contains('key', $key)) {
                $rules->push((new static(['key' => $key, 'value' => $value, 'pending_question' => $question]))->syncOriginal());
            }
        }

        return $rules;
    }

    public static function minAttendancePct(): int
    {
        return (int) static::value('min_attendance_pct', '80');
    }

    /** Q15: the examination centre printed on the Statement of Marks. */
    public static function examinationCentre(): string
    {
        return static::value('examination_centre', 'YANGON ADVENTIST SEMINARY INTERNATIONAL SCHOOL');
    }

    public function pendingQuestions(): array
    {
        return $this->pending_question ? array_values(array_filter(array_map('trim', explode(',', $this->pending_question)))) : [];
    }
}
