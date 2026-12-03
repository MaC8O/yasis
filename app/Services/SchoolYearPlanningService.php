<?php

namespace App\Services;

use App\Exceptions\ActionRefused;
use App\Models\AcademicYear;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * "Create the next school year" (R4b, section 11.4): the Registrar or the Admin creates the coming
 * year ahead, as a planned year: not active, no terms. Its name follows the latest year's
 * ("2026-2027" suggests "2027-2028"). Activating it, and adding its terms, stay the Admin's job.
 */
class SchoolYearPlanningService
{
    public function __construct(private AuditService $audit) {}

    /** The name the form suggests: one year after the latest year's. */
    public function suggestedLabel(): string
    {
        $latest = AcademicYear::orderByDesc('year_label')->value('year_label');
        if ($latest && preg_match('/^(\d{4})\s*-\s*(\d{4})$/', $latest, $m)) {
            return ((int) $m[1] + 1).'-'.((int) $m[2] + 1);
        }

        return now()->year.'-'.(now()->year + 1);
    }

    public function createPlanned(string $label, string $startsOn, string $endsOn, User $actor): AcademicYear
    {
        $label = trim($label);
        if (! preg_match('/^(\d{4})-(\d{4})$/', $label, $m) || (int) $m[2] !== (int) $m[1] + 1) {
            throw new ActionRefused('Write the school year as two years in a row, for example 2027-2028.');
        }
        if (AcademicYear::where('year_label', $label)->exists()) {
            throw new ActionRefused("{$label} already exists.");
        }
        $starts = Carbon::parse($startsOn)->startOfDay();
        $ends = Carbon::parse($endsOn)->startOfDay();
        if ($ends->lte($starts)) {
            throw new ActionRefused('The school year must end after it starts.');
        }
        if (! $starts->isFuture()) {
            throw new ActionRefused('A planned school year starts in the future.');
        }

        $year = AcademicYear::create(['year_label' => $label, 'is_active' => false, 'starts_on' => $starts, 'ends_on' => $ends]);
        $this->audit->log($actor, 'Created planned school year', 'AcademicYear', $year->id,
            ['year' => $label, 'starts_on' => $starts->toDateString(), 'ends_on' => $ends->toDateString()]);

        return $year;
    }
}
