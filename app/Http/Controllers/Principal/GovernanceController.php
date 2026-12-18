<?php

namespace App\Http\Controllers\Principal;

use App\Exceptions\ActionRefused;
use App\Http\Controllers\Controller;
use App\Http\Requests\Principal\LockTermLateRequest;
use App\Http\Requests\Principal\LockTermRequest;
use App\Http\Requests\Principal\UpdateGovernanceRequest;
use App\Models\AcademicYear;
use App\Models\GradeLevel;
use App\Models\GradingScheme;
use App\Models\ResultFreeze;
use App\Models\SystemSetting;
use App\Models\Term;
use App\Models\TermReopening;
use App\Services\AuditService;
use App\Services\GradebookTemplateService;
use App\Services\RegistrarReviewService;
use App\Services\ReportCardActionsService;
use App\Services\ResultFreezeService;
use App\Services\TermReopeningService;
use App\Support\OnlineRegistration;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class GovernanceController extends Controller
{
    public function index(ResultFreezeService $freezes, GradebookTemplateService $templates)
    {
        $activeYear = AcademicYear::where('is_active', true)->first();
        $currentTerm = $this->currentTerm();

        return view('principal.governance.index', [
            'activeYear' => $activeYear,
            'terms' => $activeYear?->terms()->orderBy('sequence')->get() ?? collect(),
            // Ended, not locked and not the current term: each can be locked late (with a reason).
            'lateEmptyCategories' => $activeYear ? $activeYear->terms()->where('is_locked', false)->where('end_date', '<', today())
                ->where('id', '!=', $currentTerm?->id ?? 0)->get()
                ->mapWithKeys(fn (Term $t) => [$t->id => $templates->emptyItemCategories($t)])->all() : [],
            'currentTerm' => $currentTerm,
            'activeFreeze' => $currentTerm ? ResultFreeze::active()->where('term_id', $currentTerm->id)->latest('id')->first() : null,
            'previousFreeze' => $currentTerm && ! $currentTerm->is_locked ? $freezes->previousFreeze($currentTerm) : null,
            'emptyCategories' => $currentTerm && ! $currentTerm->is_locked ? $templates->emptyItemCategories($currentTerm) : [],
            'unconfirmedSections' => $currentTerm && ! $currentTerm->results_released ? app(ReportCardActionsService::class)->unconfirmedSections($currentTerm) : [],
            // Phase 10b: classes the Registrar hasn't reviewed (L9: warn by default, or require).
            'unreviewedSections' => $currentTerm && $currentTerm->is_locked && ! $currentTerm->results_released ? app(RegistrarReviewService::class)->unreviewedSections($currentTerm) : [],
            'reviewRequired' => RegistrarReviewService::required(),
            // After a rollover last year's cards can't be confirmed any more (phase 11b): shown, not skipped.
            'unconfirmedLastYear' => app(ReportCardActionsService::class)->unconfirmedLastYear(),
            'gradingSchemes' => GradingScheme::with([
                'gradeLevels' => fn ($q) => $q->ordered(),
                'bands' => fn ($q) => $q->active()->where('kind', 'result')->orderByDesc('min'),
            ])->withCount(['bands as flagged_bands_count' => fn ($q) => $q->active()->whereNotNull('pending_question')])
                ->orderBy('id')->get(),
            'gradeLevels' => GradeLevel::ordered()->withCount('sections')->get(),
            'settings' => [
                'promotion_window_open' => SystemSetting::get('promotion_window_open', '1'),
                'transcript_issuance_enabled' => SystemSetting::get('transcript_issuance_enabled', '0'),
                'principal_may_assist_registration' => SystemSetting::get('principal_may_assist_registration', '1'),
            ],
            'onlineRegistration' => OnlineRegistration::enabled(),
            // PR B: the controlled reopen.
            'reopenTerms' => $activeYear ? $activeYear->terms()->where('is_locked', true)->orderBy('sequence')->get() : collect(),
            'yearSections' => $activeYear ? \App\Models\Section::where('academic_year_id', $activeYear->id)->orderBy('name')->get() : collect(),
            'reopenings' => $activeYear ? TermReopening::with('term')->withCount('sections')
                ->whereHas('term', fn ($q) => $q->where('academic_year_id', $activeYear->id))->latest('id')->limit(10)->get() : collect(),
            // The calendar's tracker: each term's reopens waiting or in progress, with the subjects done.
            'trackers' => $activeYear ? TermReopening::open()->with(['requestedBy', 'decidedBy', 'sections.section'])
                ->whereHas('term', fn ($q) => $q->where('academic_year_id', $activeYear->id))->orderBy('id')->get()
                ->map(fn (TermReopening $r) => ['reopening' => $r, 'progress' => app(TermReopeningService::class)->progress($r)])
                ->groupBy(fn ($t) => $t['reopening']->term_id) : collect(),
        ]);
    }

    public function update(UpdateGovernanceRequest $request, AuditService $audit, ResultFreezeService $freezes, ReportCardActionsService $reports)
    {
        foreach (['promotion_window_open', 'transcript_issuance_enabled', 'principal_may_assist_registration'] as $key) {
            SystemSetting::set($key, $request->boolean($key) ? '1' : '0');
        }

        $currentTerm = $this->currentTerm();

        if ($currentTerm && $request->boolean('results_released') !== (bool) $currentTerm->results_released) {
            TermReopeningService::refuseIfOpen(TermReopening::open()->where('term_id', $currentTerm->id)->latest('id')->first(), "Changing {$currentTerm->name}'s release");
        }
        $releasing = $currentTerm && $request->boolean('results_released') && ! $currentTerm->results_released;
        $unconfirmed = $releasing ? $reports->unconfirmedSections($currentTerm) : [];
        $unreviewed = $releasing ? app(RegistrarReviewService::class)->unreviewedSections($currentTerm) : [];
        $unreviewedNames = collect($unreviewed)->pluck('section')->implode(', ');
        if ($unreviewed && RegistrarReviewService::required()) {
            // L9 = require: nothing is changed, not even the other controls on the form.
            throw new ActionRefused("{$currentTerm->name} results can't be released yet: the Registrar hasn't reviewed these classes: {$unreviewedNames}.");
        }

        DB::transaction(function () use ($request, $audit, $reports, $currentTerm) {
            // Locking and unlocking have their own section (usability review LEAD-1); this form never locks.
            if ($currentTerm) {
                // Releasing the term's results is the Principal's sign-off on every report card (§7.1).
                $reports->setPrincipalRelease($currentTerm, $request->boolean('results_released'), $request->user());
                $currentTerm->update(['results_released' => $request->boolean('results_released')]);
            }

            $audit->log($request->user(), 'Updated governance controls', 'SystemSetting', null);
        });

        // Released anyway, but the Principal is told which classes still have unconfirmed cards.
        $response = back()->with('status', 'Governance controls updated.');
        $lastYear = $releasing ? $reports->unconfirmedLastYear() : ['rows' => []];
        $warnings = [];
        if ($unconfirmed) {
            $warnings[] = $currentTerm->name.' results are released, but these classes have report cards the class teacher has not confirmed: '
                .collect($unconfirmed)->map(fn ($s) => "{$s['section']} ({$s['unconfirmed']} of {$s['total']})")->implode(', ').'.';
        }
        if ($unreviewed) {
            $warnings[] = "{$currentTerm->name} results are released, but the Registrar hasn't reviewed these classes: {$unreviewedNames}.";
        }
        if ($lastYear['rows']) {
            // Last year's class teachers can no longer confirm: the Principal's release is the sign-off.
            $warnings[] = "From {$lastYear['year']}, these classes still have report cards their class teacher never confirmed, and they can no longer be confirmed: "
                .collect($lastYear['rows'])->map(fn ($s) => "{$s['section']}, {$s['term']} ({$s['unconfirmed']} of {$s['total']})")->implode('; ').'.';
        }
        if ($warnings) {
            // One line per kind of problem, so the unreviewed classes don't get lost among the others.
            $response->with('warning', $warnings);
        }

        return $response;
    }

    /**
     * PR C2: the Principal turns online registration on or off (its own form, so the term controls
     * above are never sent with it). Audited; periods and applications are kept either way.
     */
    public function onlineRegistration(Request $request, AuditService $audit)
    {
        $data = $request->validate(['online_registration' => ['required', 'in:on,off']]);
        $on = $data['online_registration'] === 'on';

        if (! OnlineRegistration::set($on, $request->user(), $audit)) {
            return back()->with('status', 'Online registration is already '.($on ? 'on' : 'off').'. Nothing was changed.');
        }

        return back()->with('status', $on
            ? 'Online registration is on. The Admissions pages are back, and families can apply while a registration period is open.'
            : 'Online registration is off. The Admissions pages are hidden and /apply says online registration is not available. Periods and applications are kept.');
    }

    private function currentTerm(): ?Term
    {
        return self::currentTermFor();
    }

    /**
     * The term the Principal's grade lock and release apply to: the one running today; between two
     * terms (or after the year), the one that ended most recently; before the year starts, its last.
     */
    public static function currentTermFor(): ?Term
    {
        $activeYear = AcademicYear::where('is_active', true)->first();
        $terms = $activeYear?->terms()->orderBy('sequence')->get() ?? collect();
        $today = today();

        return $terms->first(fn (Term $t) => $t->start_date->lte($today) && $t->end_date->gte($today))
            ?? $terms->filter(fn (Term $t) => $t->end_date->lt($today))->sortBy('end_date')->last()
            ?? $terms->last();
    }

    /**
     * Finding 2 (QA 2026-12-04): a term that has ended without being locked can be locked late,
     * with a reason, so the year can still be frozen. The current term keeps its own toggle.
     */
    public function lockLate(LockTermLateRequest $request, Term $term, ResultFreezeService $freezes, AuditService $audit)
    {
        $activeYear = AcademicYear::where('is_active', true)->first();
        if (! $activeYear || $term->academic_year_id !== $activeYear->id) {
            throw new ActionRefused("{$term->name} isn't in the current school year.");
        }
        if ($term->is_locked) {
            throw new ActionRefused("{$term->name} is already locked.");
        }
        if (! $term->end_date->lt(today())) {
            throw new ActionRefused("{$term->name} hasn't ended yet (it ends on {$term->end_date->format('j M Y')}). Lock it with the current-term control once it is the term to lock.");
        }
        if ($term->id === $this->currentTerm()?->id) {
            throw new ActionRefused("{$term->name} is the current term: use the grade lock in Governance controls.");
        }

        DB::transaction(function () use ($request, $term, $freezes, $audit) {
            $freezes->lock($term, $request->user());
            $audit->log($request->user(), 'Locked term late', 'Term', $term->id, [
                'term' => $term->name,
                'ended' => $term->end_date->toDateString(),
                'reason' => $request->validated('reason'),
            ]);
        });

        return back()->with('status', "{$term->name} is locked and its results are frozen from today's marks.");
    }

    /**
     * Usability review LEAD-1: the current term is locked from its own section, after a confirmation.
     * Locking before the term has ended needs a reason (LockTermRequest), as a late lock does.
     */
    public function lockTerm(LockTermRequest $request, Term $term, ResultFreezeService $freezes, AuditService $audit)
    {
        if ($term->id !== $this->currentTerm()?->id) {
            throw new ActionRefused("{$term->name} isn't the term to lock now. An earlier term that ended without a lock is locked under Academic calendar.");
        }
        if ($term->is_locked) {
            throw new ActionRefused("{$term->name} is already locked.");
        }

        $early = $term->end_date->gte(today());
        DB::transaction(function () use ($request, $term, $freezes, $audit, $early) {
            $freezes->lock($term, $request->user(), $request->validated('relock_rules'), $request->validated('relock_reason'));
            if ($early) {
                $audit->log($request->user(), 'Locked term before it ended', 'Term', $term->id, [
                    'term' => $term->name, 'ends' => $term->end_date->toDateString(), 'reason' => $request->validated('reason'),
                ]);
            }
        });

        return back()->with('status', "{$term->name} is locked and its results are frozen.");
    }

    public function unlockTerm(Request $request, Term $term, ResultFreezeService $freezes)
    {
        if ($term->id !== $this->currentTerm()?->id || ! $term->is_locked) {
            throw new ActionRefused("{$term->name} isn't the locked current term.");
        }
        // Decision 3 (defence follow-up): a reason, kept in the audit log; refused once released (the service checks).
        $request->merge(['reason' => trim((string) $request->input('reason')) ?: null]);
        $reason = $request->validate(['reason' => ['required', 'string', 'max:1000']], ['reason.required' => "Say why {$term->name} is being unlocked."])['reason'];
        $freezes->unlock($term, $request->user(), $reason);

        return back()->with('status', "{$term->name} is unlocked: its results are calculated live again until it is locked.");
    }
}
