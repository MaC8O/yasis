<?php

namespace App\Services;

use App\Exceptions\ActionRefused;
use App\Models\Enrollment;
use App\Models\ReportAcknowledgement;
use App\Models\ReportRule;
use App\Models\ResultFreeze;
use App\Models\Section;
use App\Models\StudentResult;
use App\Models\Term;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Phase 10b: the Registrar's review of a class's results for a term, between the Principal's lock
 * and the release. A review is a report_acknowledgements row (role `registrar`, the section, no
 * student) with who, when, an optional note and the freeze it reviewed, audited in the same
 * transaction.
 *
 * A review covers the marks the Registrar actually saw (owner, 2026-12-02): it stops counting when
 * the term is unlocked and locked again (a new freeze) or the class is re-frozen after a grade
 * change (its stored rows superseded after the review). The class is then "not reviewed" again.
 *
 * L9: releasing with classes not reviewed warns (`registrar_review` = warn, the default) or is
 * refused (`require`).
 */
class RegistrarReviewService
{
    public function __construct(private AuditService $audit, private ReportCardActionsService $reports) {}

    public static function required(): bool
    {
        return ReportRule::value('registrar_review', 'warn') === 'require';
    }

    public function activeFreeze(Term $term): ?ResultFreeze
    {
        return ResultFreeze::active()->where('term_id', $term->id)->latest('id')->first();
    }

    /**
     * The class's review state for the term: the latest review not withdrawn, whether it still
     * counts, and why not.
     *
     * @return array{review: ?ReportAcknowledgement, current: bool, stale: ?string}
     */
    public function status(Section $section, Term $term): array
    {
        $review = ReportAcknowledgement::current()->with('user')->where('role', ReportAcknowledgement::REGISTRAR)
            ->where('term_id', $term->id)->where('section_id', $section->id)->latest('id')->first();
        if (! $review) {
            return ['review' => null, 'current' => false, 'stale' => null];
        }
        $freeze = $this->activeFreeze($term);
        $stale = match (true) {
            ! $freeze || $freeze->id !== $review->result_freeze_id => "{$term->name} was unlocked after this review, so the marks may have changed.",
            StudentResult::where('result_freeze_id', $freeze->id)->where('section_id', $section->id)
                ->whereNotNull('superseded_at')->where('superseded_at', '>=', $review->acknowledged_at)->exists() => "The class's results were re-frozen after a grade change since this review.",
            default => null,
        };

        return ['review' => $review, 'current' => $stale === null, 'stale' => $stale];
    }

    /** The Registrar marks a class's locked term results as reviewed. */
    public function review(Section $section, Term $term, User $actor, ?string $note): ReportAcknowledgement
    {
        return DB::transaction(function () use ($section, $term, $actor, $note) {
            $term = Term::lockForUpdate()->findOrFail($term->id);
            if ($section->academic_year_id !== $term->academic_year_id) {
                abort(404);
            }
            $freeze = $this->activeFreeze($term);
            if (! $term->is_locked || ! $freeze) {
                throw new ActionRefused("{$term->name} isn't locked yet. You review the results once the Principal has locked the term, so you see the final marks.");
            }
            if ($this->status($section, $term)['current']) {
                throw new ActionRefused("{$section->name}'s {$term->name} results are already reviewed.");
            }
            TermReopeningService::refuseIfOpen(\App\Models\TermReopening::openFor($section->id, $term->id), "Reviewing {$section->name}'s results");
            $note = trim((string) $note) ?: null;
            $row = ReportAcknowledgement::create([
                'term_id' => $term->id, 'section_id' => $section->id, 'role' => ReportAcknowledgement::REGISTRAR,
                'user_id' => $actor->id, 'acknowledged_at' => now(), 'note' => $note, 'result_freeze_id' => $freeze->id,
            ]);
            $this->audit->log($actor, 'Reviewed class results', 'Section', $section->id,
                ['term' => $term->name, 'freeze' => $freeze->id, 'note' => $note, 'acknowledgement' => $row->id]);

            return $row;
        });
    }

    /** The Registrar withdraws their review (before the term's results are released). */
    public function withdraw(Section $section, Term $term, User $actor): void
    {
        DB::transaction(function () use ($section, $term, $actor) {
            $term = Term::lockForUpdate()->findOrFail($term->id);
            if ($term->results_released) {
                throw new ActionRefused("{$term->name}'s results are released, so the review stays as it was.");
            }
            $rows = ReportAcknowledgement::current()->where('role', ReportAcknowledgement::REGISTRAR)
                ->where('term_id', $term->id)->where('section_id', $section->id)->get();
            if ($rows->isEmpty()) {
                throw new ActionRefused("{$section->name}'s {$term->name} results aren't reviewed.");
            }
            ReportAcknowledgement::whereIn('id', $rows->pluck('id'))->update(['withdrawn_at' => now(), 'withdrawn_by' => $actor->id]);
            $this->audit->log($actor, 'Withdrew class results review', 'Section', $section->id, ['term' => $term->name, 'acknowledgements' => $rows->pluck('id')->all()]);
        });
    }

    /**
     * Classes of the term's school year with students whose results the Registrar hasn't reviewed
     * (or whose review stopped counting), for the Principal's page and release.
     *
     * @return list<array{section_id: int, section: string, stale: ?string}>
     */
    public function unreviewedSections(Term $term): array
    {
        $list = [];
        $sections = Section::where('academic_year_id', $term->academic_year_id)->whereNull('archived_at')->orderByGradeLevel()->orderBy('name')->get();
        $withStudents = Enrollment::whereIn('section_id', $sections->pluck('id'))->where('status', 'Active')->distinct()->pluck('section_id')->flip();
        $reviewed = ReportAcknowledgement::current()->where('role', ReportAcknowledgement::REGISTRAR)->where('term_id', $term->id)->pluck('section_id')->flip();
        foreach ($sections as $section) {
            if (! $withStudents->has($section->id)) {
                continue;
            }
            $status = $reviewed->has($section->id) ? $this->status($section, $term) : ['current' => false, 'stale' => null];
            if (! $status['current']) {
                $list[] = ['section_id' => $section->id, 'section' => $section->name, 'stale' => $status['stale']];
            }
        }

        return $list;
    }
}
