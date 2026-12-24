<?php

namespace App\Support;

use App\Models\AcademicYear;
use App\Models\Enrollment;
use App\Models\Student;
use App\Models\StudentLeaving;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * What a family keeps after a student leaves: read-only pages until the next school year is made
 * active. The year switch closes the accounts (YearStartAccounts); a guardian who still has a child at
 * the school keeps theirs, so the child who left drops off their list here. The limit is per child.
 */
final class FamilyAccess
{
    /**
     * The children a guardian's pages list: those at the school first, without the ones whose school
     * year is over. When that would leave none, the Registrar reactivated the account by hand: all stay.
     *
     * @param  Collection<int, Student>  $children
     * @return Collection<int, Student>
     */
    public static function children(Collection $children): Collection
    {
        $left = $children->filter->hasLeft();
        if ($left->isEmpty()) {
            return $children;
        }
        $over = self::over($left->pluck('id'));
        $open = $children->reject(fn (Student $c) => $over->contains($c->id));

        return ($open->isEmpty() ? $children : $open)->sortBy(fn (Student $c) => $c->hasLeft() ? 1 : 0)->values();
    }

    /** The last school day of a student who left, when it is recorded. */
    public static function lastDay(Student $student): ?Carbon
    {
        return $student->hasLeft() ? StudentLeaving::open()->where('student_id', $student->id)->latest('id')->first()?->last_day : null;
    }

    /** Of these students who left, the ones who left in a school year before the active one. */
    private static function over(Collection $studentIds): Collection
    {
        $year = AcademicYear::where('is_active', true)->first();
        if (! $year) {
            return collect();
        }
        $places = Enrollment::whereIn('student_id', $studentIds)->where('status', '!=', 'Withdrawn')->with('section:id,academic_year_id')->get()->groupBy('student_id');
        $last = StudentLeaving::inForce()->whereIn('student_id', $studentIds)->groupBy('student_id')->selectRaw('student_id, max(last_day) as last_day')->pluck('last_day', 'student_id');
        $start = $year->starts_on ?? $year->terms()->min('start_date');
        $start = $start ? Carbon::parse($start)->toDateString() : null;

        return $studentIds->filter(function ($id) use ($year, $places, $last, $start) {
            $theirs = $places->get($id, collect());
            if ($theirs->contains(fn ($e) => $e->section?->academic_year_id === $year->id)) {
                return false;
            }

            return $start && isset($last[$id]) ? substr($last[$id], 0, 10) < $start : $theirs->isNotEmpty();
        })->values();
    }
}
