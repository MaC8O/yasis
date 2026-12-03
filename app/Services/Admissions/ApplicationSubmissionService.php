<?php

namespace App\Services\Admissions;

use App\Exceptions\ActionRefused;
use App\Models\AdmissionApplication;
use App\Models\AdmissionApplicationDocument;
use App\Models\AdmissionApplicationEvent;
use App\Models\AdmissionPeriod;
use App\Notifications\ApplicationReceivedNotice;
use App\Services\LeaveEntitlementService;
use App\Support\Admissions\ApplicationForm;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Stores one application from the public form, in one go: the application, its contacts,
 * checklist ticks, documents and the Submitted event. Files are written inside the transaction and
 * deleted again if anything fails, so a failed submit keeps nothing. The reference is the year the
 * school year ends plus a running number per school year: APP-2027-00042.
 */
class ApplicationSubmissionService
{
    public function __construct(private DocumentInspector $inspector) {}

    /**
     * @param  array  $data  validated form fields
     * @param  array<string, list<UploadedFile>>  $files  by checklist item code
     */
    public function submit(AdmissionPeriod $period, array $data, array $files, ?string $ip): AdmissionApplication
    {
        if (! $period->isOpen()) {
            throw new ActionRefused('Registration closed while you were filling in the form. Please contact the school.');
        }

        $checked = $this->inspectFiles($files);
        $email = $this->confirmationEmail($data['contacts'], $data['main_contact']);
        $mail = LeaveEntitlementService::mailConfigured();
        $stored = [];

        try {
            $application = DB::transaction(function () use ($period, $data, $checked, $email, $mail, $ip, &$stored) {
                $now = now();
                // Serialise reference numbers within the school year.
                AdmissionPeriod::where('academic_year_id', $period->academic_year_id)->lockForUpdate()->get();
                $sequence = 1 + (int) AdmissionApplication::whereHas('period', fn ($q) => $q->where('academic_year_id', $period->academic_year_id))->max('sequence');

                $application = AdmissionApplication::create([
                    'admission_period_id' => $period->id,
                    'reference' => sprintf('APP-%s-%05d', $period->referenceYear(), $sequence),
                    'sequence' => $sequence,
                    'status' => AdmissionApplication::SUBMITTED,
                    'status_changed_at' => $now,
                    'grade_level_id' => $data['grade_level_id'],
                    'student_name' => Str::squish($data['student_name']),
                    'student_name_my' => Str::squish($data['student_name_my']),
                    'date_of_birth' => $data['date_of_birth'],
                    'nationality' => $data['nationality'],
                    'ethnicity' => $data['ethnicity'] ?? null,
                    'gender' => $data['gender'],
                    'applicant_type' => $data['applicant_type'],
                    'last_school' => $data['last_school'] ?? null,
                    'last_attended_yas' => $data['applicant_type'] === 'returning' ? ($data['last_attended_yas'] ?? null) : null,
                    'blood_type' => $data['blood_type'] ?? null,
                    'religion' => $data['religion'] ?? null,
                    'denomination' => $data['denomination'] ?? null,
                    'baptism_date' => $data['baptism_date'] ?? null,
                    'nrc_number' => $data['nrc_number'] ?? null,
                    'student_signature_name' => Str::squish($data['student_signature_name']),
                    'student_signed_at' => $now,
                    'parent_signature_name' => Str::squish($data['parent_signature_name']),
                    'parent_signed_at' => $now,
                    'agreement_texts' => $period->agreement_texts,
                    'submitted_at' => $now,
                    'ip_hash' => $ip ? hash_hmac('sha256', $ip, (string) config('app.key')) : null,
                ]);

                foreach ($data['contacts'] as $role => $contact) {
                    $application->contacts()->create(['name' => Str::squish($contact['name'])] + $contact + ['role' => $role, 'is_main' => $role === $data['main_contact']]);
                }
                foreach (array_keys(ApplicationForm::CHECKLIST) as $code) {
                    $application->checklist()->create(['item_code' => $code, 'will_bring' => in_array($code, $data['checklist'] ?? [], true)]);
                }

                $disk = Storage::disk(AdmissionApplicationDocument::DISK);
                foreach ($checked as [$code, $file, $type]) {
                    $path = $disk->putFileAs((string) $application->id, $file, Str::random(40).'.'.$type['extension']);
                    $stored[] = $path;
                    $application->documents()->create([
                        'item_code' => $code,
                        'stored_path' => $path,
                        'original_name' => Str::limit($file->getClientOriginalName(), 250, ''),
                        'mime' => $type['mime'],
                        'size' => $file->getSize(),
                        'uploaded_at' => $now,
                    ]);
                }

                AdmissionApplicationEvent::create([
                    'admission_application_id' => $application->id,
                    'from_status' => null,
                    'to_status' => AdmissionApplication::SUBMITTED,
                    'note' => match (true) {
                        $email === null => 'No confirmation e-mail: no e-mail address was given.',
                        ! $mail => 'No confirmation e-mail: mail is not set up on this server.',
                        default => 'Confirmation e-mailed to the main contact.',
                    },
                ]);

                return $application;
            });
        } catch (\Throwable $e) {
            foreach ($stored as $path) {
                Storage::disk(AdmissionApplicationDocument::DISK)->delete($path);
            }
            throw $e;
        }

        if ($email && $mail) {
            Notification::route('mail', $email)->notify(new ApplicationReceivedNotice(
                $application->reference,
                (string) $period->academicYear?->year_label,
                route('apply.status'),
            ));
        }

        return $application;
    }

    /**
     * Every file checked by content before anything is stored.
     *
     * @return list<array{0: string, 1: UploadedFile, 2: array}>
     */
    private function inspectFiles(array $files): array
    {
        $all = collect($files)->flatMap(fn ($list, $code) => collect($list)->filter()->map(fn ($f) => [$code, $f]))->values();
        if ($all->count() > ApplicationForm::MAX_FILES) {
            throw ValidationException::withMessages(['documents' => 'Attach at most '.ApplicationForm::MAX_FILES.' files in all. You attached '.$all->count().'.']);
        }

        $errors = [];
        $checked = [];
        foreach ($all as [$code, $file]) {
            $type = $file instanceof UploadedFile ? $this->inspector->inspect($file) : 'A file could not be read.';
            if (is_string($type)) {
                $errors[] = "Item {$code}: {$type}";
            } else {
                $checked[] = [$code, $file, $type];
            }
        }
        if ($errors) {
            throw ValidationException::withMessages(['documents' => $errors]);
        }

        return $checked;
    }

    /** The main contact's e-mail, else the first one given. */
    private function confirmationEmail(array $contacts, string $mainRole): ?string
    {
        return ($contacts[$mainRole]['email'] ?? null) ?: collect($contacts)->pluck('email')->filter()->first();
    }
}
