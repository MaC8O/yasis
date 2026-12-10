<?php

namespace App\Http\Requests\Principal;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The Principal's governance controls (promotion window, transcripts, assisted registration and the
 * release of term results). Locking a term has its own section and request (LockTermRequest,
 * usability review LEAD-1): this form never locks or unlocks.
 */
class UpdateGovernanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // the route is limited to the Principal role
    }

    public function rules(): array
    {
        return [
            'promotion_window_open' => ['nullable', 'boolean'],
            'transcript_issuance_enabled' => ['nullable', 'boolean'],
            'principal_may_assist_registration' => ['nullable', 'boolean'],
            'results_released' => ['nullable', 'boolean'],
        ];
    }
}
