<?php

namespace App\Http\Requests\Registrar;

use App\Models\Section;
use App\Services\TeachingAssignmentService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Add one subject-teacher assignment (or, on update, change only the teacher). The subject must be
 * in the class's grade level curriculum (checked again in TeachingAssignmentService).
 */
class TeachingAssignmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // route is already limited by role
    }

    public function rules(): array
    {
        $teacher = ['required', Rule::exists('staff_profiles', 'id')->where('role_type', 'Teacher')->whereIn('status', ['Active', 'Probation'])];

        if ($this->route('teachingAssignment')) {
            return ['teacher_id' => $teacher];
        }

        return [
            'section_id' => ['required', Rule::exists('sections', 'id')->whereNull('archived_at')],
            'subject_id' => ['required', Rule::exists('subjects', 'id')],
            'teacher_id' => $teacher,
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($this->route('teachingAssignment') || $validator->errors()->isNotEmpty()) {
                return;
            }
            $section = Section::with('gradeLevel')->find($this->input('section_id'));
            if ($section && ! in_array((int) $this->input('subject_id'), app(TeachingAssignmentService::class)->curriculumSubjectIds($section), true)) {
                $validator->errors()->add('subject_id', "That subject isn't in ".($section->gradeLevel?->name ?? 'the class\'s grade level')."'s curriculum, so it can't be assigned in {$section->name}.");
            }
        });
    }

    public function messages(): array
    {
        return [
            'teacher_id.exists' => 'Only active staff with the Teacher role can be assigned to teach a subject.',
            'section_id.exists' => 'That class does not exist or is archived.',
        ];
    }
}
