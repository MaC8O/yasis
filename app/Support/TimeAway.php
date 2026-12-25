<?php

namespace App\Support;

use App\Models\Enrollment;
use App\Models\ResultFreeze;
use App\Models\StudentLeaving;
use App\Models\Term;
use App\Models\TermReopeningSection;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Who was away from the school, and when: the one place that decides whether a day counts for a
 * student who left. The last school day counts; the days after it don't, until the return date.
 *
 * With $asOf, the leavings as they were known at that moment. A locked term always uses the moment
 * it was locked, so a leaving recorded, undone or ended later never changes its results. The one
 * exception is "Count this student again", which the VP approves with a reopen.
 */
final class TimeAway
{
    /**
     * @param  array<int, list<array{last: string, back: ?string}>>  $periods  by student id
     * @param  ?array{0: string, 1: string}  $counted  a freeze's own first and last day, kept when it was made
     */
    private function __construct(private readonly array $periods, private readonly ?array $counted = null) {}

    /** @param  iterable<int>  $studentIds */
    public static function forStudents(iterable $studentIds, ?CarbonInterface $asOf = null): self
    {
        return self::load(StudentLeaving::whereIn('student_id', collect($studentIds)->all()), $asOf);
    }

    /** Everyone with a place, past or present, in these classes. @param  iterable<int>  $sectionIds */
    public static function forSections(iterable $sectionIds, ?CarbonInterface $asOf = null): self
    {
        return self::load(self::inSections($sectionIds), $asOf);
    }

    /**
     * As known when the results were locked. By created_at, not frozen_at: on MariaDB
     * 10.4 updating the row moved frozen_at until 2027_09_20_090000 (older rows can still have a wrong one). The period's dates are the freeze's too, so editing a locked term's
     * dates doesn't change who had left. Left out: the undone leavings of students counted again.
     *
     * @param  iterable<int>  $sectionIds
     * @param  list<int>  $without  more leaving ids to leave out, to ask what counting a student again would do
     */
    public static function forFreeze(ResultFreeze $freeze, iterable $sectionIds, array $without = []): self
    {
        [$from, $to] = [$freeze->result_rules['counted_from'] ?? null, $freeze->result_rules['counted_to'] ?? null];
        $away = self::load(self::inSections($sectionIds), $freeze->created_at,
            fn () => array_merge($without, ...array_values(TermReopeningSection::countedAgain($freeze, $sectionIds))));

        return $from && $to ? new self($away->periods, [$from, $to]) : $away;
    }

    /** The leavings of everyone with a place, past or present, in these classes. @param  iterable<int>  $sectionIds */
    private static function inSections(iterable $sectionIds)
    {
        return StudentLeaving::whereIn('student_id', Enrollment::whereIn('section_id', collect($sectionIds)->all())->select('student_id'));
    }

    /**
     * Strictly before $asOf: the lock and a leaving wait for each other, so one in the same second is read
     * the same way every time. $without gives leaving ids to leave out; asked only when one was undone since.
     */
    private static function load($query, ?CarbonInterface $asOf, ?\Closure $without = null): self
    {
        $asOf ? $query->where('created_at', '<', $asOf)->where(fn ($q) => $q->whereNull('undone_at')->orWhere('undone_at', '>=', $asOf)) : $query->inForce();
        $periods = [];
        $rows = $query->orderBy('last_day')->get(['id', 'student_id', 'last_day', 'return_date', 'returned_at', 'undone_at']);
        if ($without && $rows->contains(fn ($row) => $row->undone_at !== null)) {
            $rows = $rows->whereNotIn('id', $without());
        }
        foreach ($rows as $row) {
            $known = ! $asOf || ($row->returned_at && $row->returned_at->lt($asOf));
            $periods[(int) $row->student_id][] = ['last' => $row->last_day->toDateString(), 'back' => $known ? $row->return_date?->toDateString() : null];
        }

        return new self($periods);
    }

    /** @return list<int> the students with any time away */
    public function studentIds(): array
    {
        return array_keys($this->periods);
    }

    /** The last school day before the time away that covers the date, or null when the student was at school. */
    public function leftBefore(int $studentId, CarbonInterface|string $date): ?string
    {
        $date = self::day($date);
        foreach ($this->periods[$studentId] ?? [] as $p) {
            if ($date > $p['last'] && ($p['back'] === null || $date < $p['back'])) {
                return $p['last'];
            }
        }

        return null;
    }

    /** The last school day of a student who was away at the end of the term (or of the year, ending with $last). */
    public function leftBeforeEnd(int $studentId, Term $last): ?string
    {
        return $this->leftBefore($studentId, $this->counted[1] ?? $last->end_date);
    }

    /** Away from the first day of $first to the last of $last: not in the class for that period at all. */
    public function missedPeriod(int $studentId, Term $first, Term $last): bool
    {
        return $this->throughout($studentId, $this->counted[0] ?? $first->start_date, $this->counted[1] ?? $last->end_date);
    }

    /** Away on every day from $from to $to: not in the class for that term at all. */
    public function throughout(int $studentId, CarbonInterface|string $from, CarbonInterface|string $to): bool
    {
        [$from, $to] = [self::day($from), self::day($to)];
        foreach ($this->periods[$studentId] ?? [] as $p) {
            if ($from > $p['last'] && ($p['back'] === null || $to < $p['back'])) {
                return true;
            }
        }

        return false;
    }

    /** Leave out the rows dated while the student was away (attendance_records, lesson_attendance). */
    public function exclude($query, string $dateColumn, string $studentColumn = 'student_id')
    {
        foreach ($this->periods as $studentId => $periods) {
            foreach ($periods as $p) {
                $query->whereNot(fn ($q) => $q->where($studentColumn, $studentId)->where($dateColumn, '>', $p['last'])
                    ->when($p['back'], fn ($q, $back) => $q->where($dateColumn, '<', $back)));
            }
        }

        return $query;
    }

    /** The same for a school-wide query, checked by the database row by row instead of listing every leaver. */
    public static function excludeAll($query, string $dateColumn, string $studentColumn)
    {
        return $query->whereNotExists(fn ($q) => $q->selectRaw('1')->from('student_leavings')->whereNull('student_leavings.undone_at')
            ->whereColumn('student_leavings.student_id', $studentColumn)->whereColumn('student_leavings.last_day', '<', $dateColumn)
            ->where(fn ($q) => $q->whereNull('student_leavings.return_date')->orWhereColumn('student_leavings.return_date', '>', $dateColumn)));
    }

    /** @return Collection<int, string> dates the student was at school, of those given */
    public function present(int $studentId, Collection $dates): Collection
    {
        return $dates->filter(fn ($date) => $this->leftBefore($studentId, $date) === null);
    }

    private static function day(CarbonInterface|string $date): string
    {
        return $date instanceof CarbonInterface ? $date->toDateString() : substr($date, 0, 10);
    }
}
