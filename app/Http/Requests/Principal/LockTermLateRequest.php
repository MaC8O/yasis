<?php

namespace App\Http\Requests\Principal;

use App\Services\GradebookTemplateService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Locking a term that has already ended (finding 2 of the QA report of 4 December 2026): a reason
 * is required, and, as with the current-term lock, gradebooks with an empty items category must be
 * acknowledged with "Lock anyway". The controller checks that the term has ended and isn't locked.
 */
class LockTermLateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // the route is limited to the Principal role
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['reason' => trim((string) $this->input('reason')) ?: null]);
    }

    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'max:1000'],
            'acknowledge_empty_categories' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return ['reason.required' => 'Say why this term is being locked after it ended.'];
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
