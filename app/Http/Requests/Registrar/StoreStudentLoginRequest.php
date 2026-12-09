<?php

namespace App\Http\Requests\Registrar;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Registrar → Student record → Create sign-in. The account is always a student account; the
 * student signs in with their student ID (C5), so the e-mail is optional (kept for reset links).
 */
class StoreStudentLoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // route is limited to the Registrar role
    }

    public function rules(): array
    {
        return [
            'email' => ['nullable', 'email', 'max:255', 'unique:users,email'],
        ];
    }
}
