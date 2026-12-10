<?php

namespace App\Services;

use App\Models\Guardian;
use App\Models\Student;
use App\Models\User;
use App\Support\PhoneNumber;
use App\Support\StudentForm;
use Illuminate\Support\Collection;

/**
 * The father and mother of a student from Register Student and Edit Student, saved as the student
 * list import saves them (StudentListImport::createParents): guardian records without a sign-in,
 * father first and primary contact. Each parent keeps their own phone (the Viber tick puts the
 * same number in `viber`); the family's address goes on both, the contact e-mail and the other
 * numbers ("09… (V), 09…") on the primary parent. Entered by hand, the numbers are known to be
 * the right parent's, so nothing is flagged "check which parent".
 */
class StudentParents
{
    public function __construct(private AuditService $audit) {}

    /** The student's father and mother records (relationship Father or Mother), if linked. */
    public function linked(Student $student): array
    {
        $guardians = $student->guardians()->with('user', 'students')->get();
        $found = [];
        foreach (StudentForm::PARENTS as $key => $label) {
            $found[$key] = $guardians->first(fn (Guardian $g) => strcasecmp(trim((string) $g->relationship), $label) === 0);
        }

        return $found;
    }

    /** Linked guardians who are neither the father nor the mother record (shown with a link only). */
    public function others(Student $student, array $linked): Collection
    {
        $ids = collect($linked)->filter()->pluck('id');

        return $student->guardians()->with('user')->whereNotIn('guardians.id', $ids)->get();
    }

    /** What the Edit form starts with. */
    public function formValues(Student $student, array $linked): array
    {
        $primary = $this->primary($student, $linked);
        $values = ['address' => $primary?->address, 'contact_email' => $primary?->contact_email,
            'other_phones' => self::parseOtherPhones($primary?->other_phones), 'contact_to_check' => false];
        foreach ($linked as $key => $g) {
            $values[$key] = $g ? ['name' => $g->displayName(), 'occupation' => $g->occupation, 'phone' => $g->phone,
                'viber' => $g->phone !== null && $g->viber === $g->phone] : ['name' => null, 'occupation' => null, 'phone' => null, 'viber' => false];
            $values['contact_to_check'] = $values['contact_to_check'] || (bool) $g?->contact_to_check;
        }

        return $values;
    }

    /**
     * Register Student: create the parents given and link them, the father as primary contact.
     *
     * @return array<string, Guardian> parent key => the record created
     */
    public function create(Student $student, array $data): array
    {
        $created = [];
        $primarySet = false;
        foreach (array_keys(StudentForm::PARENTS) as $key) {
            if (! filled($data[$key]['name'] ?? null)) {
                continue;
            }
            $isPrimary = ! $primarySet;
            $guardian = Guardian::create($this->fields($key, $data, $isPrimary));
            $student->guardians()->attach($guardian->id, ['is_primary' => $isPrimary]);
            $primarySet = true;
            $created[$key] = $guardian;
        }

        return $created;
    }

    /**
     * Edit Student: change the father and mother on record, or add a missing one. A parent shared
     * with a brother or sister changes for both (the page says so). Each change is audited as on
     * the guardian's page.
     */
    public function update(Student $student, array $data, User $actor): void
    {
        $linked = $this->linked($student);
        $primary = $this->primary($student, $linked);
        $primaryKey = $primary ? array_search($primary, $linked, true) : null;
        if ($primaryKey === null || $primaryKey === false) {
            $primaryKey = filled($data['father']['name'] ?? null) ? 'father' : (filled($data['mother']['name'] ?? null) ? 'mother' : null);
        }

        foreach (array_keys(StudentForm::PARENTS) as $key) {
            $guardian = $linked[$key];
            if (! filled($data[$key]['name'] ?? null)) {
                continue; // Only possible when that parent isn't on record (the rules require it otherwise).
            }
            $fields = $this->fields($key, $data, $key === $primaryKey);
            if (! empty($data['contact_checked'])) {
                $fields['contact_to_check'] = false;
            } else {
                unset($fields['contact_to_check']);
            }

            if ($guardian === null) {
                $guardian = Guardian::create($fields + ['contact_to_check' => false]);
                $isPrimary = $key === $primaryKey && ! $student->guardians()->wherePivot('is_primary', true)->exists();
                $student->guardians()->attach($guardian->id, ['is_primary' => $isPrimary]);
                $this->audit->log($actor, 'Added parent', 'Guardian', $guardian->id, ['student_id' => $student->id, 'relationship' => $fields['relationship']]);

                continue;
            }

            $guardian->fill($fields);
            $nameChanged = $guardian->user && $guardian->user->name !== $fields['name'];
            if ($guardian->isDirty() || $nameChanged) {
                $changed = array_keys($guardian->getDirty());
                $guardian->save();
                if ($nameChanged) {
                    $guardian->user->update(['name' => $fields['name']]);
                    $changed[] = 'account name';
                }
                $this->audit->log($actor, 'Updated guardian contact', 'Guardian', $guardian->id, ['fields' => array_values(array_unique($changed)), 'from' => 'student']);
            }
        }
    }

    /** The guardian columns for one parent. */
    private function fields(string $key, array $data, bool $isPrimary): array
    {
        $parent = $data[$key];
        $phone = PhoneNumber::normalize($parent['phone'] ?? null);

        return [
            'name' => trim($parent['name']),
            'relationship' => StudentForm::PARENTS[$key],
            'occupation' => filled($parent['occupation'] ?? null) ? trim($parent['occupation']) : null,
            'address' => filled($data['address'] ?? null) ? trim($data['address']) : null,
            'phone' => $phone,
            'viber' => $phone !== null && ! empty($parent['viber']) ? $phone : null,
            'contact_email' => $isPrimary && filled($data['contact_email'] ?? null) ? mb_strtolower(trim($data['contact_email'])) : null,
            'other_phones' => $isPrimary ? self::otherPhonesText($data['other_phones'] ?? []) : null,
            'contact_to_check' => false,
        ];
    }

    /** The student's primary-contact record among the father and mother, else the father, else the mother. */
    private function primary(Student $student, array $linked): ?Guardian
    {
        $primaryId = $student->guardians()->wherePivot('is_primary', true)->value('guardians.id');
        foreach ($linked as $g) {
            if ($g && $g->id === $primaryId) {
                return $g;
            }
        }

        return $linked['father'] ?? $linked['mother'] ?? null;
    }

    /** Rows of the form => "09123456789 (V), 09987654321", as the import writes other_phones. */
    public static function otherPhonesText(array $rows): ?string
    {
        $parts = [];
        foreach ($rows as $row) {
            $number = PhoneNumber::normalize($row['number'] ?? null);
            if ($number === null) {
                continue;
            }
            $parts[$number] = $number.(! empty($row['viber']) ? ' (V)' : '');
        }

        return $parts === [] ? null : mb_substr(implode(', ', $parts), 0, 255);
    }

    /**
     * other_phones as rows for the form: each number with its Viber tick. A number the import kept
     * as written (not a valid phone) comes back as written, so the form asks for it to be corrected.
     *
     * @return list<array{number: string, viber: bool}>
     */
    public static function parseOtherPhones(?string $text): array
    {
        if (! filled($text)) {
            return [];
        }
        preg_match_all('/(\+?\d[\d\s\-.]*\d)\s*(?:\(([^)]*)\))?/u', $text, $matches, PREG_SET_ORDER);

        return array_map(fn ($m) => [
            'number' => trim($m[1]),
            'viber' => isset($m[2]) && preg_match('/(^|[^a-z])v(iber)?([^a-z]|$)/i', $m[2]) === 1,
        ], $matches);
    }
}
