<?php

namespace App\Http\Requests\Registrar;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Registrar → Transfer / Drop or Mark Graduated, sent from the page that shows what leaving on this
 * day does. When the student has a pending exit request, that page shows it and the Registrar ticks
 * it only if this exit is that request; otherwise the two stay unlinked.
 */
class LeaveStudentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // route is limited to the Registrar role
    }

    public function rules(): array
    {
        return [
            'last_day' => ['required', 'date_format:Y-m-d'],
            'exit_request_id' => ['nullable', 'integer', 'exists:student_exit_requests,id'],
        ];
    }

    public function messages(): array
    {
        return ['last_day.required' => 'Enter the last school day.', 'last_day.date_format' => 'Enter the last school day as a date.'];
    }
}
