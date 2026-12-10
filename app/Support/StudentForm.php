<?php

namespace App\Support;

use App\Services\StudentParents;
use App\Support\Admissions\ApplicationForm;
use Closure;
use Illuminate\Validation\Rule;

/**
 * Register Student and Edit Student ask for what the school's student list (C8, #91) holds, with
 * the import's checks. Where the import keeps a doubtful value with a warning (it can't ask), the
 * form refuses it, because the Registrar can correct it on the spot: a phone number that isn't
 * one, an e-mail that isn't one, a date before 1900 or too far ahead, a gender other than Male or
 * Female, a blood type other than A, B, AB or O.
 *
 * Parents: a father and a mother block (name and occupation, one phone each with a Viber tick),
 * the family's address and contact e-mail, and any further phone numbers. They are saved as the
 * import saves them ({@see StudentParents}).
 */
final class StudentForm
{
    public const MAX_OTHER_PHONES = 6;

    public const PARENTS = ['father' => 'Father', 'mother' => 'Mother'];

    /** The student's own fields, the same on both forms. */
    public static function studentRules(): array
    {
        $latest = now()->addYears(2)->toDateString();

        return [
            'name' => ['required', 'string', 'max:255'],
            'admission_number' => ['nullable', 'string', 'max:20'],
            'admission_date' => ['required', 'date', 'after_or_equal:1900-01-01', 'before_or_equal:'.$latest],
            'date_of_birth' => ['nullable', 'date', 'after_or_equal:1900-01-01', 'before_or_equal:today'],
            'gender' => ['nullable', Rule::in(['Male', 'Female'])],
            'nationality' => ['nullable', 'string', 'max:60'],
            'ethnicity' => ['nullable', 'string', 'max:60'],
            'last_school' => ['nullable', 'string', 'max:255'],
            'blood_type' => ['nullable', Rule::in(ApplicationForm::BLOOD_TYPES)],
            'religious_background' => ['nullable', 'string', 'max:60'],
            'denomination' => ['nullable', 'string', 'max:60'],
            'church' => ['nullable', 'string', 'max:100'],
            'baptism_date' => ['nullable', 'date', 'after_or_equal:1900-01-01', 'before_or_equal:today'],
            'nrc_number' => ['nullable', 'string', 'max:40'],
        ];
    }

    /** The parents' fields. On Edit, $required lists the parents already on record, whose name can't be emptied. */
    public static function parentRules(array $required = []): array
    {
        $rules = [];
        foreach (array_keys(self::PARENTS) as $p) {
            $rules["{$p}.name"] = [in_array($p, $required, true) ? 'required' : 'nullable', 'string', 'max:255',
                "required_with:{$p}.occupation,{$p}.phone"];
            $rules["{$p}.occupation"] = ['nullable', 'string', 'max:100'];
            $rules["{$p}.phone"] = ['nullable', 'string', 'max:30', self::phone()];
            $rules["{$p}.viber"] = ['nullable', 'boolean'];
        }

        return $rules + [
            'address' => ['nullable', 'string', 'max:500'],
            'contact_email' => ['nullable', 'email:filter', 'max:255'],
            'other_phones' => ['nullable', 'array', 'max:'.self::MAX_OTHER_PHONES],
            'other_phones.*.number' => ['nullable', 'string', 'max:30', self::phone()],
            'other_phones.*.viber' => ['nullable', 'boolean'],
            'contact_checked' => ['nullable', 'boolean'],
        ];
    }

    /** The optional sign-in for one parent on Register Student (a reset code, as on the guardian's page). */
    public static function signInRules(): array
    {
        return [
            'login_for' => ['nullable', Rule::in(array_keys(self::PARENTS))],
            'login_phone' => ['nullable', 'string', 'max:30', self::phone()],
            'login_email' => ['nullable', 'email:filter', 'max:255'],
        ];
    }

    /** A phone number as the import accepts it: a leading 0 (or +95) and 8 to 12 digits in all. */
    public static function phone(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            if (filled($value) && ! PhoneNumber::isValidLogin((string) $value)) {
                $fail('The :attribute is not a phone number. Write it like 09 123 456 789 or +95 9 123 456 789.');
            }
        };
    }

    /** Names for the messages. */
    public static function attributes(): array
    {
        $names = [];
        foreach (self::PARENTS as $p => $label) {
            $lower = strtolower($label);
            $names += ["{$p}.name" => "{$lower}'s name", "{$p}.occupation" => "{$lower}'s occupation",
                "{$p}.phone" => "{$lower}'s phone", "{$p}.viber" => "{$lower}'s Viber tick"];
        }

        return $names + [
            'other_phones.*.number' => 'other phone number', 'contact_email' => 'contact e-mail',
            'admission_number' => 'admission number', 'admission_date' => 'admission date', 'date_of_birth' => 'birth date',
            'baptism_date' => 'baptism date', 'nrc_number' => 'NRC number', 'last_school' => 'last school attended',
            'religious_background' => 'religion', 'login_phone' => 'sign-in phone', 'login_email' => 'sign-in e-mail',
            'login_for' => 'sign-in',
        ];
    }

    public static function messages(): array
    {
        return [
            'father.name.required_with' => "Give the father's name, or leave his occupation and phone empty.",
            'mother.name.required_with' => "Give the mother's name, or leave her occupation and phone empty.",
            'father.name.required' => "The father is on record, so his name can't be emptied. To remove him, unlink him on his guardian page.",
            'mother.name.required' => "The mother is on record, so her name can't be emptied. To remove her, unlink her on her guardian page.",
            'admission_date.before_or_equal' => 'The admission date is more than two years ahead.',
            'other_phones.max' => 'Up to '.self::MAX_OTHER_PHONES.' other phone numbers.',
        ];
    }

    /**
     * Checks across fields, after the rules: contact details need a parent to go on (the import
     * drops them with a warning), and the sign-in needs its parent and a phone or e-mail.
     *
     * @return array<string, string> field => message
     */
    public static function crossChecks(array $data, bool $withSignIn): array
    {
        $errors = [];
        $parents = array_filter(array_keys(self::PARENTS), fn ($p) => filled($data[$p]['name'] ?? null));
        $others = array_filter(array_column($data['other_phones'] ?? [], 'number'), 'filled');
        if ($parents === [] && (filled($data['address'] ?? null) || filled($data['contact_email'] ?? null) || $others !== [])) {
            $errors['father.name'] = "The address, contact e-mail and other phones belong to a parent: give the father's or the mother's name.";
        }
        if ($withSignIn && filled($data['login_for'] ?? null)) {
            $p = $data['login_for'];
            if (! filled($data[$p]['name'] ?? null)) {
                $errors['login_for'] = 'A sign-in needs that parent: give the '.strtolower(self::PARENTS[$p])."'s name.";
            } elseif (! filled($data['login_phone'] ?? null) && ! filled($data['login_email'] ?? null)) {
                $errors['login_phone'] = 'Give a phone number or an e-mail to sign in with.';
            }
        }

        return $errors;
    }
}
