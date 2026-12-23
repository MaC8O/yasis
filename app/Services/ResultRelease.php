<?php

namespace App\Services;

use App\Exceptions\ActionRefused;
use App\Http\Controllers\Principal\GovernanceController;
use App\Models\AcademicYear;
use App\Models\ReportAcknowledgement;
use App\Models\Term;
use App\Models\TermReopening;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The Principal releases a term's results to families, or withdraws the release (Setup & Controls,
 * Academic calendar). Any term of the active year, not only the current one. Every release needs a
 * locked term (L41, decided by the owner on 23 December 2026): unlocked marks can still change after
 * families see them. The term must have ended, except the current one when it was locked early.
 */
class ResultRelease
{
    public function __construct(private ReportCardActionsService $reports, private RegistrarReviewService $reviews, private ResultRevisionService $revisions) {}

    /** Why the term can't be released now, or null. The Registrar's review is checked apart (missing()). */
    public function refusal(Term $term): ?string
    {
        if (! $term->is_locked) {
            return "Lock {$term->name} before you release it.";
        }
        if ($term->start_date->gt(today())) {
            return "{$term->name} hasn't started yet (it starts on {$term->start_date->format('j M Y')}).";
        }
        if ($term->end_date->gte(today()) && $term->id !== GovernanceController::currentTermFor()?->id) {
            return "{$term->name} hasn't ended yet (it ends on {$term->end_date->format('j M Y')}).";
        }

        return null;
    }

    /**
     * What the Principal is told before and after a release.
     *
     * @return array{earlier: Collection<int, string>, unconfirmed: array, unreviewed: array}
     */
    public function missing(Term $term): array
    {
        return [
            'earlier' => Term::where('academic_year_id', $term->academic_year_id)->where('sequence', '<', $term->sequence)
                ->where('results_released', false)->orderBy('sequence')->pluck('name'),
            'unconfirmed' => $this->reports->unconfirmedSections($term),
            // The Registrar reviews a locked term only.
            'unreviewed' => $term->is_locked ? $this->reviews->unreviewedSections($term) : [],
        ];
    }

    /** @return array{warnings: list<string>, revised: int} the warnings to show (released anyway), and the cards marked "Revised" */
    public function release(Term $term, User $actor): array
    {
        $lastYear = $this->reports->unconfirmedLastYear(); // before the transaction: the audit chain is held until it ends

        return DB::transaction(function () use ($term, $actor, $lastYear) {
            $term = $this->lockedForChange($term);
            if ($term->results_released) {
                throw new ActionRefused("{$term->name}'s results are already released.");
            }
            if ($why = $this->refusal($term)) {
                throw new ActionRefused($why);
            }
            $missing = $this->missing($term);
            $unreviewed = collect($missing['unreviewed'])->pluck('section')->implode(', ');
            if ($unreviewed && RegistrarReviewService::required()) {
                throw new ActionRefused("{$term->name} results can't be released yet: the Registrar hasn't reviewed these classes: {$unreviewed}.");
            }

            // Released before: cards corrected since the withdrawal are marked "Revised" and their families told.
            $revised = $this->revisions->publish($term, $actor);
            $term->update(['results_released' => true]);
            // The release is the Principal's sign-off on every report card (§7.1).
            $this->reports->setPrincipalRelease($term, true, $actor);

            // One line per kind of problem, so none gets lost among the others.
            $warnings = [];
            if ($missing['earlier']->isNotEmpty()) {
                $warnings[] = self::earlierLine($term, $missing['earlier']);
            }
            if ($missing['unconfirmed']) {
                $warnings[] = $term->name.' results are released, but these classes have report cards the class teacher has not confirmed: '
                    .collect($missing['unconfirmed'])->map(fn ($s) => "{$s['section']} ({$s['unconfirmed']} of {$s['total']})")->implode(', ').'.';
            }
            if ($unreviewed) {
                $warnings[] = "{$term->name} results are released, but the Registrar hasn't reviewed these classes: {$unreviewed}.";
            }
            if ($lastYear['rows']) {
                // Last year's class teachers can no longer confirm: the Principal's release is the sign-off.
                $warnings[] = "From {$lastYear['year']}, these classes still have report cards their class teacher never confirmed, and they can no longer be confirmed: "
                    .collect($lastYear['rows'])->map(fn ($s) => "{$s['section']}, {$s['term']} ({$s['unconfirmed']} of {$s['total']})")->implode('; ').'.';
            }

            return ['warnings' => $warnings, 'revised' => $revised];
        });
    }

    public function withdraw(Term $term, User $actor, string $reason): void
    {
        DB::transaction(function () use ($term, $actor, $reason) {
            $term = $this->lockedForChange($term);
            if (! $term->results_released) {
                throw new ActionRefused("{$term->name}'s results aren't released.");
            }
            if (! $term->is_locked) {
                // Released before a lock was needed (older data): its marks could change with nothing to compare them to.
                throw new ActionRefused("Lock {$term->name} before you withdraw its release.");
            }
            $this->reports->setPrincipalRelease($term, false, $actor, $reason);
            $term->update(['results_released' => false]);
        });
    }

    /** @param  Collection<int, string>  $earlier */
    public static function earlierLine(Term $term, Collection $earlier): string
    {
        return $earlier->join(', ', ' and ').($earlier->count() === 1 ? " isn't" : " aren't")." released yet. {$term->name}'s report card leaves "
            .($earlier->count() === 1 ? 'that term' : 'those terms').' empty.';
    }

    /** Ended terms of the active year that families are still waiting for, for the Principal's dashboard. */
    public static function waiting(): Collection
    {
        return Term::whereHas('academicYear', fn ($q) => $q->where('is_active', true))->where('results_released', false)
            ->where('end_date', '<', today())->orderBy('sequence')->get();
    }

    /**
     * When each released term was released: the Principal's current sign-off.
     *
     * @param  Collection<int, Term>  $terms
     * @return Collection<int, Carbon> by term id
     */
    public static function dates(Collection $terms): Collection
    {
        return ReportAcknowledgement::current()->where('role', ReportAcknowledgement::PRINCIPAL)->whereNull('student_id')
            ->whereIn('term_id', $terms->where('results_released', true)->pluck('id'))->orderBy('id')->get()
            ->mapWithKeys(fn ($row) => [$row->term_id => $row->acknowledged_at]);
    }

    /** The term's row held until the change is saved, so a reopen or an unlock can't slip in between. */
    private function lockedForChange(Term $term): Term
    {
        $term = Term::lockForUpdate()->findOrFail($term->id);
        if (! AcademicYear::whereKey($term->academic_year_id)->where('is_active', true)->exists()) {
            throw new ActionRefused("{$term->name} isn't in the current school year.");
        }
        TermReopeningService::refuseIfOpen(TermReopening::open()->where('term_id', $term->id)->latest('id')->first(), "Changing {$term->name}'s release");

        return $term;
    }
}
