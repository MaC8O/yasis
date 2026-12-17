<?php

namespace App\Http\Requests\Registrar;

use App\Models\AcademicYear;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Create or edit a class (§7.5, phase 11a). A class is a grade level and a letter in a school
 * year; its name is built from them (SectionService), never typed. The duplicate check (one level
 * and letter per year) and the "no level change once students are enrolled" rule live in the
 * service, so the seed and every caller get them too.
 */
class SectionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // route is already limited to the Registrar role
    }

    protected function prepareForValidation(): void
    {
        if ($this->isMethod('post') && ! $this->filled('academic_year_id')) {
            $this->merge(['academic_year_id' => AcademicYear::where('is_active', true)->value('id')]);
        }
        if ($this->filled('letter')) {
            $this->merge(['letter' => strtoupper(trim((string) $this->input('letter')))]);
        }
    }

    public function rules(): array
    {
        $section = $this->route('section');
        $editing = $section !== null;
        $required = $editing ? 'sometimes' : 'required';
        // A class from before grade levels (e.g. Nursery) can still be saved without one; once it
        // has a level, the level and letter can't be cleared.
        $legacy = $editing && $section->grade_level_id === null;
        $teacher = Rule::exists('staff_profiles', 'id')->where('role_type', 'Teacher');

        return [
            'academic_year_id' => $editing ? ['prohibited'] : ['required', Rule::exists('academic_years', 'id')],
            'grade_level_id' => [$required, $legacy ? 'nullable' : 'required', Rule::exists('grade_levels', 'id')->whereNull('archived_at')],
            'letter' => [$required, $legacy ? 'nullable' : 'required', 'string', 'regex:/^[A-Z0-9]{1,10}$/'],
            'department_id' => [$required, 'required', Rule::exists('departments', 'id')],
            'homeroom_teacher_id' => ['nullable', $teacher],
            'capacity' => [$required, 'required', 'integer', 'min:1', 'max:100'],
            'home_room' => ['nullable', 'string', 'max:40'],
        ];
    }

    public function messages(): array
    {
        return [
            'grade_level_id.required' => 'Choose the grade level for this class.',
            'grade_level_id.exists' => 'Choose a grade level from the list.',
            'letter.required' => 'Give the class a letter (A, B, …).',
            'letter.regex' => 'The letter is up to 10 letters or digits, with no spaces (A, B, C1, …).',
            'homeroom_teacher_id.exists' => 'The homeroom teacher must be a staff member with the Teacher role.',
            'academic_year_id.required' => 'There is no active academic year — choose one.',
            'academic_year_id.prohibited' => 'A class cannot be moved to another academic year.',
        ];
    }
}
