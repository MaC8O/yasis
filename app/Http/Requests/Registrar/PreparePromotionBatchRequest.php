<?php

namespace App\Http\Requests\Registrar;

use App\Exceptions\ActionRefused;
use App\Models\Enrollment;
use App\Models\PromotionBatch;
use App\Models\Student;
use App\Models\SystemSetting;
use App\Services\ResultService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Prepare a promotion batch for a section (route has {section}). Section 9: a decision that differs
 * from the calculated recommendation needs a reason. L3: a student held by SUPW Incomplete can't
 * be promoted (Hold, or Retain with a reason), and after an applied batch only students still
 * waiting for a decision can be in a new one. A student is promoted only into a class of a later school year.
 */
class PreparePromotionBatchRequest extends FormRequest
{
    /** @var array<int, array{action: ?string, basis: string}>|null */
    private ?array $recommendations = null;

    /**
     * The route is limited to the Registrar role. A closed promotion window is a 403, as before.
     * A year whose results aren't frozen yet is refused with the reason, before any validation:
     * the decisions would be made against provisional results.
     */
    public function authorize(): bool
    {
        if (SystemSetting::get('promotion_window_open', '1') !== '1') {
            return false;
        }
        if ($blocker = app(ResultService::class)->promotionBlocker($this->route('section'))) {
            throw new ActionRefused($blocker);
        }

        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'actions' => collect((array) $this->input('actions', []))->map(fn ($row) => is_array($row) ? array_merge($row, [
                'override_reason' => trim((string) ($row['override_reason'] ?? '')) ?: null,
            ]) : $row)->all(),
        ]);
    }

    public function rules(): array
    {
        return [
            'actions' => ['required', 'array'],
            'actions.*.student_id' => ['required', 'distinct', 'exists:students,id'],
            // "Choose…" sends an empty action; after() names the student (QA suggestion).
            'actions.*.action' => ['nullable', 'in:Promote,Retain,Graduate,Hold'],
            'actions.*.to_section_id' => ['nullable', 'exists:sections,id'],
            'actions.*.override_reason' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $names = Student::whereIn('id', collect($this->input('actions'))->pluck('student_id'))->pluck('name', 'id');
            $undecided = false;
            foreach ($this->input('actions') as $i => $row) {
                if (($row['action'] ?? null) === null || $row['action'] === '') {
                    $validator->errors()->add("actions.{$i}.action", "{$names[$row['student_id']]}: choose Promote, Retain or Graduate. Every student needs a decision before the batch is prepared.");
                    $undecided = true;
                }
            }
            if ($undecided) {
                return;
            }
            $undecidedIds = PromotionBatch::undecidedStudentIds($this->route('section')->id);
            $inClass = Enrollment::where('section_id', $this->route('section')->id)->where('status', 'Active')
                ->whereHas('student', fn ($q) => $q->where('enrollment_status', 'Enrolled'))->pluck('student_id')->all();
            $targets = PromotionBatch::targetSections($this->route('section'))->pluck('id')->all();
            foreach ($this->input('actions') as $i => $row) {
                if ($row['action'] === 'Promote' && ! empty($row['to_section_id']) && ! in_array((int) $row['to_section_id'], $targets, true)) {
                    $validator->errors()->add("actions.{$i}.to_section_id", "{$names[$row['student_id']]}: choose a class in use in a school year after {$this->route('section')->academicYear?->year_label}.");
                }
                $recommended = $this->recommendations()[(int) $row['student_id']]['action'] ?? null;
                $name = $names[$row['student_id']];
                if (! in_array((int) $row['student_id'], $inClass)) {
                    $validator->errors()->add("actions.{$i}.action", "{$name} is no longer in this class. Open the page again to prepare the batch without them.");

                    continue;
                }
                if ($undecidedIds !== null && ! $undecidedIds->contains((int) $row['student_id'])) {
                    $validator->errors()->add("actions.{$i}.action", "{$name}: this class's batch was already applied. A new batch is only for students still waiting for a decision.");

                    continue;
                }
                // L3: SUPW Incomplete holds promotion; no reason lets a batch promote past it.
                if ($recommended === ResultService::HOLD && in_array($row['action'], ['Promote', 'Graduate'], true)) {
                    $validator->errors()->add("actions.{$i}.action", "{$name}: SUPW is Incomplete, so {$name} can't be promoted until it is Complete. Choose Hold, or Retain with a reason.");

                    continue;
                }
                if ($row['action'] === ResultService::HOLD && $recommended !== ResultService::HOLD) {
                    $validator->errors()->add("actions.{$i}.action", "{$name}: Hold is only for a student whose SUPW is Incomplete at the end of the year.");

                    continue;
                }
                if ($recommended !== null && $row['action'] !== $recommended && $row['override_reason'] === null) {
                    $validator->errors()->add("actions.{$i}.override_reason",
                        "{$names[$row['student_id']]}: the recommendation is {$recommended}. Say why you chose {$row['action']}.");
                }
            }
        }];
    }

    /** @return array<int, array{action: ?string, basis: string}> student id => recommendation */
    public function recommendations(): array
    {
        return $this->recommendations ??= app(ResultService::class)->promotionRecommendations($this->route('section'));
    }
}
