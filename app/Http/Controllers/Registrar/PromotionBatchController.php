<?php

namespace App\Http\Controllers\Registrar;

use App\Http\Controllers\Controller;
use App\Http\Requests\Registrar\PreparePromotionBatchRequest;
use App\Models\Enrollment;
use App\Models\PromotionBatch;
use App\Models\Section;
use App\Models\SystemSetting;
use App\Services\AuditService;
use App\Services\PromotionService;
use App\Services\ResultService;
use App\Support\OnlineRegistration;
use Illuminate\Support\Facades\DB;

class PromotionBatchController extends Controller
{
    /**
     * Governance control (§3.6): the Principal opens/closes the promotion window;
     * batches can only be prepared while it is open.
     */
    protected function promotionWindowOpen(): bool
    {
        return SystemSetting::get('promotion_window_open', '1') === '1';
    }

    public function index(PromotionService $promotions)
    {
        // This year's classes, and an earlier year's class that still has students waiting for a decision.
        $earlier = PromotionBatch::where('status', 'Applied')->whereHas('fromSection.academicYear', fn ($y) => $y->where('is_active', false))
            // Most have nobody left, so only those with someone still in the class are looked at.
            ->whereHas('fromSection.enrollments', fn ($q) => $q->where('status', 'Active')->whereHas('student', fn ($s) => $s->where('enrollment_status', 'Enrolled')))
            ->distinct()->pluck('from_section_id')
            ->filter(fn ($id) => PromotionBatch::undecidedStudentIds((int) $id)?->isNotEmpty());

        return view('registrar.promotions.index', [
            'batches' => PromotionBatch::with(['fromSection.department', 'fromSection.academicYear', 'preparedBy.user', 'items.student:id,name', 'items.keptSection.academicYear'])->latest()->get(),
            'sections' => Section::with(['department', 'academicYear'])
                ->where(fn ($q) => $q->whereHas('academicYear', fn ($y) => $y->where('is_active', true))->orWhereIn('id', $earlier))
                ->orderBy('name')->get()->sortByDesc('academicYear.year_label')->values(),
            'waiting' => $promotions->waiting(),
            'promotionWindowOpen' => $this->promotionWindowOpen(),
        ]);
    }

    public function create(Section $section, ResultService $results, PromotionService $promotions)
    {
        abort_unless($this->promotionWindowOpen(), 403, 'The promotion window is currently closed by the Principal.');
        \App\Services\TermReopeningService::refuseIfOpen(\App\Models\TermReopening::openFor($section->id), "A promotion batch for {$section->name}");

        // After a batch has been applied, a new one is for the students still waiting for a decision (held, skipped, added since).
        $undecided = PromotionBatch::undecidedStudentIds($section->id);
        $laterYears = PromotionBatch::laterYears($section)->orderBy('year_label')->pluck('year_label');

        $section->load(['enrollments' => fn ($q) => $q->where('status', 'Active')
            ->whereHas('student', fn ($s) => $s->where('enrollment_status', 'Enrolled'))
            ->when($undecided !== null, fn ($q) => $q->whereIn('student_id', $undecided))->with('student'), 'department', 'academicYear']);
        $targets = PromotionBatch::targetSections($section)->with('academicYear')->orderByGradeLevel()->get()
            ->sortByDesc('academicYear.year_label')->values();
        $roster = $section->enrollments->pluck('student_id');

        return view('registrar.promotions.create', [
            'section' => $section,
            'heldOnly' => $undecided !== null,
            'targetSections' => $targets,
            // The seats warning as classes are chosen; a student with a class in a later year keeps it, so isn't counted.
            'seats' => $promotions->seats($targets, $roster),
            // Nor is one with a closed record in the class chosen: the batch would skip them.
            'closedIn' => Enrollment::whereIn('student_id', $roster)->whereIn('section_id', $targets->pluck('id'))->where('status', '!=', 'Active')
                ->toBase()->get(['student_id', 'section_id'])->groupBy('student_id')->map->pluck('section_id'),
            'placedLater' => Enrollment::whereIn('student_id', $roster)->where('status', 'Active')
                ->whereHas('section.academicYear', fn ($q) => $q->where('year_label', '>', (string) $section->academicYear?->year_label))->pluck('student_id'),
            'laterYears' => $laterYears,
            'canCreateYear' => OnlineRegistration::enabled(),
            'recommendations' => $results->promotionRecommendations($section),
            'blocker' => $results->promotionBlocker($section),
        ]);
    }

    public function store(PreparePromotionBatchRequest $request, Section $section, AuditService $audit, PromotionService $promotions)
    {
        abort_unless($this->promotionWindowOpen(), 403, 'The promotion window is currently closed by the Principal.');
        \App\Services\TermReopeningService::refuseIfOpen(\App\Models\TermReopening::openFor($section->id), "A promotion batch for {$section->name}");

        $data = $request->validated();
        $recommendations = $request->recommendations();

        $batch = DB::transaction(function () use ($request, $section, $audit, $data, $recommendations) {
            $batch = PromotionBatch::create([
                'from_section_id' => $section->id,
                'prepared_by' => $request->user()->id,
                'status' => 'Pending',
            ]);

            $overrides = [];
            foreach ($data['actions'] as $item) {
                $recommendation = $recommendations[(int) $item['student_id']] ?? ['action' => null, 'basis' => null];
                $differs = $recommendation['action'] !== null && $item['action'] !== $recommendation['action'];
                $batch->items()->create([
                    'student_id' => $item['student_id'],
                    'action' => $item['action'],
                    'to_section_id' => $item['action'] === 'Promote' ? ($item['to_section_id'] ?? null) : null,
                    'recommended_action' => $recommendation['action'],
                    'recommendation_basis' => $recommendation['basis'] === null ? null : mb_substr($recommendation['basis'], 0, 255),
                    'override_reason' => $differs ? $item['override_reason'] : null,
                ]);
                if ($differs) {
                    $overrides[] = [
                        'student_id' => (int) $item['student_id'],
                        'recommended' => $recommendation['action'],
                        'decision' => $item['action'],
                        'reason' => $item['override_reason'],
                    ];
                }
            }

            $audit->log($request->user(), 'Prepared promotion batch', 'PromotionBatch', $batch->id, ['overrides' => $overrides]);

            return $batch;
        });
        $over = $promotions->overSeats($batch);

        return redirect()->route('registrar.promotions.index')
            ->with('status', "Promotion batch prepared for {$section->name} — awaiting VP + Principal co-approval.")
            ->with('warning', $over ? 'More students than seats. '.implode(' ', $over).' The batch was still prepared. You can raise the capacity on Classes.' : null);
    }
}
