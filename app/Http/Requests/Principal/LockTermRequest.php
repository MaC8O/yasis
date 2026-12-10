<?php

namespace App\Http\Requests\Principal;

use App\Models\ResultFreeze;
use App\Services\GradebookTemplateService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Locking the current term from its own section (usability review LEAD-1). Before the term has
 * ended a reason is required, as for a late lock. Locking again after an unlock may use the rules
 * it was locked with (the default) or the current rules, which needs a written reason. Gradebooks
 * with an empty items category must be acknowledged with "Lock anyway".
 */
class LockTermRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // the route is limited to the Principal role
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'reason' => trim((string) $this->input('reason')) ?: null,
            'relock_rules' => $this->input('relock_rules') ?: ResultFreeze::RULES_PREVIOUS,
            'relock_reason' => trim((string) $this->input('relock_reason')) ?: null,
        ]);
    }

    public function rules(): array
    {
        $early = $this->route('term')?->end_date?->gte(today()) ?? false;

        return [
            'reason' => [$early ? 'required' : 'nullable', 'string', 'max:1000'],
            'relock_rules' => [Rule::in([ResultFreeze::RULES_PREVIOUS, ResultFreeze::RULES_CURRENT])],
            'relock_reason' => ['nullable', 'required_if:relock_rules,'.ResultFreeze::RULES_CURRENT, 'string', 'max:1000'],
            'acknowledge_empty_categories' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        $term = $this->route('term');

        return [
            'reason.required' => "{$term?->name} ends on {$term?->end_date?->format('j M Y')}. Say why it is being locked before it ends.",
            'relock_reason.required_if' => 'Say why the term is being recalculated with the current rules.',
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            $term = $this->route('term');
            if (! $term || $term->is_locked || $this->boolean('acknowledge_empty_categories')) {
                return;
            }
            $empty = app(GradebookTemplateService::class)->emptyItemCategories($term);
            if ($empty !== []) {
                $validator->errors()->add('acknowledge_empty_categories', count($empty).' '.(count($empty) === 1 ? 'gradebook has' : 'gradebooks have')
                    .' an empty category in '.$term->name.'. Tick "Lock anyway" to lock it.');
            }
        }];
    }
}
