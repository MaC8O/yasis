<?php

namespace App\Services\Admissions;

use App\Exceptions\ActionRefused;
use App\Models\AdmissionApplication;
use App\Models\AdmissionApplicationContact;
use App\Models\AdmissionApplicationEvent;
use App\Models\Enrollment;
use App\Models\Guardian;
use App\Models\Section;
use App\Models\Student;
use App\Models\User;
use App\Services\AuditService;
use App\Services\StudentLeavingService;
use App\Services\UserProvisioningService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Turns a granted application into a student (R2), in one transaction:
 *
 * - a new student record, or a returning former student's own record re-enrolled (found by name
 *   and date of birth, confirmed by the Registrar; history kept, empty fields filled);
 * - each contact linked to an existing guardian (found by phone or login e-mail) or created as a
 *   new one. A new guardian gets a Pending login with the setup invite when their e-mail is free;
 *   with no e-mail, or one already used by another account (parents often share one), the
 *   guardian is created without a login, which R3's sign-in by phone will enable. Shared phones
 *   are fine. Nothing here fails because two guardians share a phone or e-mail.
 *
 * The application keeps a link to the student and can no longer change.
 */
class ApplicationConversionService
{
    public function __construct(private AuditService $audit, private UserProvisioningService $provisioning, private StudentLeavingService $leavings) {}

    /** Student records with the same name (case and spacing ignored) and date of birth, any status. */
    public function returningMatches(AdmissionApplication $application): Collection
    {
        $name = AdmissionApplication::normalizedName($application->student_name);

        return Student::with(['enrollments.section.academicYear'])->whereDate('date_of_birth', $application->date_of_birth)->get()
            ->filter(fn (Student $s) => AdmissionApplication::normalizedName($s->name) === $name)->values();
    }

    /** Guardians with the same phone (digits compared) or the same login e-mail as the contact. */
    public function guardianMatches(AdmissionApplicationContact $contact): Collection
    {
        $phones = array_filter([Guardian::normalizePhone($contact->phone), Guardian::normalizePhone($contact->viber)]);
        $email = $contact->email ? mb_strtolower(trim($contact->email)) : null;

        $byPhone = $phones ? Guardian::with(['user', 'students'])->whereNotNull('phone')->get()
            ->filter(fn (Guardian $g) => in_array(Guardian::normalizePhone($g->phone), $phones, true) || in_array(Guardian::normalizePhone($g->viber), $phones, true)) : collect();
        $byEmail = $email ? Guardian::with(['user', 'students'])->whereHas('user', fn ($q) => $q->whereRaw('LOWER(email) = ?', [$email]))->get() : collect();

        return $byPhone->merge($byEmail)->unique('id')->values();
    }

    /**
     * @param  array{mode: string, student_id?: ?int, student_id_number?: ?string, department_id: int, section_id?: ?int, admission_date: string, guardians: array<string, array{action: string, guardian_id?: ?int}>}  $input
     * @return array{student: Student, notes: list<string>}
     */
    public function convert(AdmissionApplication $application, array $input, User $actor): array
    {
        return DB::transaction(function () use ($application, $input, $actor) {
            // Locks before any plain read: the application (a second click waits and then sees it is done),
            // the student, so a placement made at the same moment is seen, then the class.
            $application = AdmissionApplication::lockForUpdate()->findOrFail($application->id);
            if ($input['mode'] === 'reenrol') {
                Student::lockForPlacement([(int) ($input['student_id'] ?? 0)]);
            }
            $section = empty($input['section_id']) ? null : Section::lockForUpdate()->find($input['section_id']);
            $application->load(['contacts', 'period.academicYear', 'gradeLevel']);
            if ($application->isConverted()) {
                throw new ActionRefused('This application is already a student record.');
            }
            if ($application->status !== AdmissionApplication::GRANTED) {
                throw new ActionRefused('Only a granted application can become a student.');
            }
            if (! empty($input['section_id'])) {
                $this->checkClass($application, $section, $input['mode'] === 'reenrol' ? (int) ($input['student_id'] ?? 0) : null);
            }

            $notes = [];
            if ($input['mode'] === 'reenrol') {
                $student = $this->returningMatches($application)->firstWhere('id', (int) ($input['student_id'] ?? 0));
                if (! $student) {
                    throw new ActionRefused('Choose one of the matching student records to re-enrol, or create a new student.');
                }
                if ($student->enrollment_status === 'Enrolled' && $student->enrollments->where('status', 'Active')->isNotEmpty()) {
                    throw new ActionRefused("{$student->name} ({$student->student_id_number}) is already enrolled.");
                }
                if ($problem = $this->leavings->returnProblem($student, $application->period->academic_year_id)) {
                    throw new ActionRefused("{$student->name} ({$student->student_id_number}) can't be re-enrolled: {$problem}.");
                }
                // One class a year: a student who left keeps their place in the records of that year.
                $place = $section ? $student->enrollments->first(fn ($e) => $e->status === 'Active' && $e->section->academic_year_id === $section->academic_year_id) : null;
                if ($place && $place->section_id !== $section->id) {
                    throw new ActionRefused("{$student->name} ({$student->student_id_number}) still has a place in {$place->section->name} ({$place->section->academicYear?->year_label}). Choose that class, or none and then move the student on Class Placement.");
                }
                // Also without a class: back to Enrolled, that place would count again with nothing recorded about the leaving.
                if ($elsewhere = $this->leavings->placeElsewhere($student->enrollments, $application->period->academic_year_id)) {
                    throw new ActionRefused("{$student->name} ({$student->student_id_number}) still has a place in {$elsewhere->section->name} ({$elsewhere->section->academicYear?->year_label}). Record the last school day on the student's page first.");
                }
                $before = $student->enrollment_status;
                // Back to Enrolled, in the department chosen on the form (a returning child may change school level).
                $student->fill(['enrollment_status' => 'Enrolled', 'department_id' => $input['department_id']]);
                foreach ($this->studentFields($application) as $field => $value) {
                    if (blank($student->{$field}) && filled($value)) {
                        $student->{$field} = $value;
                    }
                }
                $student->save();
                $this->leavings->returned($actor, $student, $application->period->academic_year_id);
                $notes[] = "Re-enrolled {$student->name} ({$student->student_id_number}), {$before} before.";
            } else {
                // C5: an ID is issued once; the same rule as every other way a student is added.
                $number = trim((string) ($input['student_id_number'] ?? ''));
                if ($reason = \App\Support\StudentId::refusal($number)) {
                    throw new ActionRefused($reason);
                }
                $student = Student::create($this->studentFields($application) + [
                    'student_id_number' => $number,
                    'admission_date' => $input['admission_date'],
                    'department_id' => $input['department_id'],
                    'enrollment_status' => 'Enrolled',
                ]);
                $notes[] = "Created {$student->name} ({$number}).";
                if ($warning = \App\Support\StudentId::formatWarning($number)) {
                    $notes[] = $warning;
                }
            }

            if ($section) {
                Enrollment::updateOrCreate(['student_id' => $student->id, 'section_id' => $section->id], ['status' => 'Active']);
                $notes[] = "Enrolled in {$section->name}.";
            }

            $guardianLog = $this->guardians($application, $student, $input['guardians'] ?? [], $actor, $notes);

            $application->update(['converted_student_id' => $student->id, 'converted_at' => now()]);
            AdmissionApplicationEvent::create([
                'admission_application_id' => $application->id,
                'from_status' => $application->status,
                'to_status' => $application->status,
                'actor_user_id' => $actor->id,
                'actor_role' => $actor->getRoleNames()->first(),
                'note' => ($input['mode'] === 'reenrol' ? 'Re-enrolled' : 'Created').' student '.$student->student_id_number.'.',
            ]);
            $this->audit->log($actor, $input['mode'] === 'reenrol' ? 'Re-enrolled student from application' : 'Created student from application', 'Student', $student->id,
                ['application' => $application->reference, 'section' => $section?->name, 'guardians' => $guardianLog]);

            return ['student' => $student, 'notes' => $notes];
        }, AuditService::ATTEMPTS);
    }

    /** The class chosen, read under its lock: the right grade and year, in use, and with a seat. */
    private function checkClass(AdmissionApplication $application, ?Section $section, ?int $returningId): void
    {
        if (! $section || $section->grade_level_id !== $application->grade_level_id || $section->academic_year_id !== $application->period->academic_year_id) {
            throw new ActionRefused("Choose a {$application->gradeLevel->name} class of {$application->period->academicYear?->year_label}, or none.");
        }
        if ($section->isArchived()) {
            throw new ActionRefused("{$section->name} is archived. Choose another class, or none. Nothing was saved.");
        }
        // A returning student who still holds a place there takes no new seat.
        $taken = Enrollment::where('section_id', $section->id)->where('status', 'Active')->sharedLock()->pluck('student_id');
        if (! $taken->contains($returningId) && $taken->count() >= $section->capacity) {
            throw new ActionRefused("{$section->name} has no open seat ({$taken->count()} of {$section->capacity} taken). Choose another class or none, or raise its seats on Classes first. Nothing was saved.");
        }
    }

    private function studentFields(AdmissionApplication $a): array
    {
        return [
            'name' => $a->student_name,
            'name_my' => $a->student_name_my,
            'date_of_birth' => $a->date_of_birth,
            'gender' => $a->gender,
            'nationality' => $a->nationality,
            'ethnicity' => $a->ethnicity,
            'last_school' => $a->last_school,
            'blood_type' => $a->blood_type,
            'religious_background' => $a->religion,
            'denomination' => $a->denomination,
            'baptism_date' => $a->baptism_date,
            'nrc_number' => $a->nrc_number,
        ];
    }

    /** @return list<array<string, mixed>> what was done per contact, for the audit entry */
    private function guardians(AdmissionApplication $application, Student $student, array $choices, User $actor, array &$notes): array
    {
        $log = [];
        $linked = [];
        $primaryId = null;

        foreach ($application->contacts as $contact) {
            $choice = $choices[$contact->role] ?? ['action' => 'new'];
            if (($choice['action'] ?? 'new') === 'link') {
                $guardian = $this->guardianMatches($contact)->firstWhere('id', (int) ($choice['guardian_id'] ?? 0));
                if (! $guardian) {
                    throw new ActionRefused("Choose one of the matching guardians for the {$contact->roleLabel()}, or create a new one.");
                }
                $how = 'linked';
                $notes[] = "{$contact->roleLabel()}: linked to {$guardian->displayName()}.";
            } else {
                [$guardian, $how] = $this->createGuardian($contact, $actor);
                $notes[] = "{$contact->roleLabel()}: ".match ($how) {
                    'created_with_login' => \App\Support\MailSetup::configured()
                        ? "{$guardian->displayName()} added with a login (setup invite e-mailed)."
                        : "{$guardian->displayName()} added with a login; email isn't set up yet, so no invite was sent: issue a reset code on their page.",
                    'created_email_taken' => "{$guardian->displayName()} added without a login: the e-mail is already used by another account.",
                    default => "{$guardian->displayName()} added without a login (no e-mail; sign-in by phone comes later).",
                };
            }

            if (in_array($guardian->id, $linked, true)) {
                throw new ActionRefused("{$guardian->displayName()} is chosen for two contacts. Choose a different guardian or create a new one.");
            }
            $linked[] = $guardian->id;
            $student->guardians()->syncWithoutDetaching([$guardian->id => ['is_primary' => false]]);
            if ($contact->is_main) {
                $primaryId = $guardian->id;
            }
            $log[] = ['role' => $contact->role, 'action' => $how, 'guardian_id' => $guardian->id];
        }

        if ($primaryId) {
            DB::table('student_guardian')->where('student_id', $student->id)->update(['is_primary' => false]);
            DB::table('student_guardian')->where('student_id', $student->id)->where('guardian_id', $primaryId)->update(['is_primary' => true]);
        }

        return $log;
    }

    /** @return array{0: Guardian, 1: string} */
    private function createGuardian(AdmissionApplicationContact $contact, User $actor): array
    {
        $email = $contact->email ? trim($contact->email) : null;
        $user = null;
        $how = 'created_no_email';
        if ($email) {
            if (User::whereRaw('LOWER(email) = ?', [mb_strtolower($email)])->exists()) {
                $how = 'created_email_taken';
            } else {
                $user = $this->provisioning->provisionAccount(['name' => $contact->name, 'email' => $email, 'phone' => $contact->phone], 'guardian', $actor, auditAction: null);
                $how = 'created_with_login';
            }
        }

        $guardian = Guardian::create([
            'user_id' => $user?->id,
            'name' => $contact->name,
            'relationship' => $contact->role === 'other' ? $contact->relationship : ucfirst($contact->role),
            'phone' => $contact->phone,
            'occupation' => $contact->occupation,
            'viber' => $contact->viber,
            'address' => $contact->address,
        ]);

        return [$guardian, $how];
    }
}
