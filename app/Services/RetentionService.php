<?php

namespace App\Services;

use App\Models\BehaviorCase;
use App\Models\BehaviorCaseDecision;
use App\Models\BehaviorLedgerEntry;
use App\Models\BehaviorReport;
use App\Models\BehaviorReportVersion;
use App\Models\Guardian;
use App\Models\Student;
use App\Models\StudentExitRequest;
use App\Models\SunAccount;
use App\Models\SunAccountBalance;
use App\Models\SunAccountLink;
use App\Models\SunAccountReview;
use App\Models\SunLedgerLine;
use App\Models\SunLedgerVersion;
use App\Models\User;
use App\Services\Sun\SunFamilyStatements;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * §6.2 / §15.8: retention & erasure actions. Records are never hard-deleted —
 * erasure scrubs personally identifiable fields and revokes portal access,
 * leaving academic/financial history keyed to an anonymized record so the
 * audit trail and aggregates stay intact.
 */
class RetentionService
{
    public function __construct(protected AuditService $audit) {}

    public function eraseStudent(Student $student, string $reason, User $actor): void
    {
        // C9: the photo goes too; its file is deleted once the erasure has committed.
        $photo = $student->photo_path;
        DB::transaction(function () use ($student, $reason, $actor) {
            $student->update([
                'student_id_number' => 'ERASED-'.$student->id,
                'name' => 'Erased Record '.$student->id,
                'photo_path' => null,
                'date_of_birth' => null,
                'gender' => null,
                'religious_background' => null,
                'name_my' => null,
                'nationality' => null,
                'ethnicity' => null,
                'last_school' => null,
                'blood_type' => null,
                'denomination' => null,
                'baptism_date' => null,
                'nrc_number' => null,
                'enrollment_status' => $student->enrollment_status === 'Enrolled' ? 'Dropped' : $student->enrollment_status,
            ]);

            if ($student->user) {
                $this->anonymizeUser($student->user, 'student', $student->id);
                $this->scrubNotices($student->user);
            }

            // Staff notices that name several students (promotions): the whole text goes, it can't be cut by name.
            DB::table('notifications')->whereJsonContains('data->student_ids', $student->id)
                ->update(['data' => json_encode(['title' => 'Notice erased', 'body' => '[erased under a retention request]', 'url' => null])]);
            $student->leavings()->whereNotNull('undo_reason')->update(['undo_reason' => '[erased under a retention request]']);
            $behavior = $this->eraseBehaviorText($student);
            $ledger = $this->eraseLedgerText($student);

            $this->audit->log($actor, Str::limit("Retention erasure of student record: {$reason}", 255), 'Student', $student->id,
                array_filter(['behavior_rows_scrubbed' => $behavior, 'ledger_lines_scrubbed' => $ledger]) ?: null);
        });
        app(\App\Services\StudentPhotos\StudentPhotoService::class)->deleteFile($photo);
    }

    public function eraseGuardian(Guardian $guardian, string $reason, User $actor): void
    {
        $orphaned = $guardian->students()
            ->where('enrollment_status', 'Enrolled')
            ->get()
            ->filter(fn ($student) => $student->guardians()->count() <= 1);

        if ($orphaned->isNotEmpty()) {
            throw ValidationException::withMessages([
                'identifier' => 'Cannot erase: this guardian is the only guardian of an enrolled student ('
                    .$orphaned->map(fn ($s) => "{$s->name}")->join(', ')
                    .'). Link another guardian first.',
            ]);
        }

        DB::transaction(function () use ($guardian, $reason, $actor) {
            $guardian->students()->detach();
            $guardian->update(['name' => 'Erased Guardian '.$guardian->id, 'relationship' => null, 'phone' => null, 'occupation' => null, 'viber' => null, 'address' => null]);
            // A guardian added from an application without an e-mail has no login to anonymise.
            if ($guardian->user) {
                $this->anonymizeUser($guardian->user, 'guardian', $guardian->id);
                $this->scrubNotices($guardian->user);
            }

            $this->audit->log($actor, Str::limit("Retention erasure of guardian record: {$reason}", 255), 'Guardian', $guardian->id);
        });
    }

    /**
     * The student's Sun ledger accounts, every code ever linked to them (T3: a code can pass to
     * another student): the printed names, the names on "possible reused code" reviews and links,
     * every line's memo and the memos inside the family statements are cleared. Amounts and
     * balances stay, as financial records.
     */
    protected function eraseLedgerText(Student $student): int
    {
        $accountIds = SunAccountLink::where('student_id', $student->id)->pluck('sun_account_id')->unique()->values();
        if ($accountIds->isEmpty()) {
            return 0;
        }
        $erased = 'Erased Record '.$student->id;
        SunAccount::whereIn('id', $accountIds)->update(['name_as_printed' => $erased]);
        SunAccountBalance::whereIn('sun_account_id', $accountIds)->update(['account_name_as_printed' => $erased]);
        SunAccountReview::whereIn('sun_account_id', $accountIds)->update(['previous_name' => $erased, 'printed_name' => $erased]);
        SunAccountLink::whereIn('sun_account_id', $accountIds)->update(['accepted_name' => $erased]);
        app(SunFamilyStatements::class)->scrub($accountIds);
        $this->scrubLedgerVersions($accountIds, $erased);

        return SunLedgerLine::whereIn('sun_account_id', $accountIds)->update(['memo' => '']);
    }

    /**
     * The values each import replaced (sun_ledger_versions.previous, shown on the Treasurer's
     * Changes tab) hold the same memos and printed names: clear them too. Amounts stay.
     */
    protected function scrubLedgerVersions($accountIds, string $erased): void
    {
        $lineIds = SunLedgerLine::whereIn('sun_account_id', $accountIds)->pluck('id');
        $balanceIds = SunAccountBalance::whereIn('sun_account_id', $accountIds)->pluck('id');
        $versions = SunLedgerVersion::whereNotNull('previous')
            ->where(fn ($q) => $q->where(fn ($w) => $w->where('record_type', 'line')->whereIn('record_id', $lineIds))
                ->orWhere(fn ($w) => $w->where('record_type', 'balance')->whereIn('record_id', $balanceIds)))
            ->get();
        foreach ($versions as $version) {
            $previous = $version->previous;
            if ($version->record_type === 'line') {
                $previous['memo'] = '';
            } else {
                $previous['account_name_as_printed'] = $erased;
            }
            $version->update(['previous' => $previous]);
        }
    }

    /**
     * Behavior records: blank every free-text field (descriptions and reasons can name people)
     * but keep dates, categories, points, scores and statuses, so counts and the ledger stay
     * intact. Every notice about this student, whoever received it, is blanked too.
     *
     * @return int number of behavior rows scrubbed
     */
    protected function eraseBehaviorText(Student $student): int
    {
        $erased = '[erased under a retention request]';
        $reportIds = BehaviorReport::where('student_id', $student->id)->pluck('id');
        $caseIds = BehaviorCase::where('student_id', $student->id)->pluck('id');

        $rows = BehaviorReport::whereIn('id', $reportIds)->update([
            'description' => $erased,
            'dismiss_reason' => DB::raw("CASE WHEN dismiss_reason IS NULL THEN NULL ELSE '{$erased}' END"),
            'void_reason' => DB::raw("CASE WHEN void_reason IS NULL THEN NULL ELSE '{$erased}' END"),
        ]);
        $rows += BehaviorReportVersion::whereIn('behavior_report_id', $reportIds)->update(['description' => $erased]);
        $rows += BehaviorLedgerEntry::where('student_id', $student->id)->update(['reason' => $erased]);
        $rows += BehaviorCaseDecision::whereIn('behavior_case_id', $caseIds)->update(['reason' => $erased]);
        $rows += StudentExitRequest::where('student_id', $student->id)->update([
            'reason' => $erased,
            'withdraw_reason' => DB::raw("CASE WHEN withdraw_reason IS NULL THEN NULL ELSE '{$erased}' END"),
        ]);

        DB::table('notifications')->where('data->student_id', $student->id)
            ->update(['data' => json_encode(['title' => 'Notice erased', 'body' => $erased, 'url' => null, 'student_id' => $student->id])]);

        return $rows;
    }

    /** Blank the in-app notices a person received (they can name children and incidents). */
    protected function scrubNotices(User $user): void
    {
        $user->notifications()->update(['data' => json_encode(['title' => 'Notice erased', 'body' => '[erased under a retention request]', 'url' => null])]);
    }

    protected function anonymizeUser(User $user, string $kind, int $subjectId): void
    {
        $user->update([
            'name' => 'Erased '.ucfirst($kind).' '.$subjectId,
            'email' => "erased-{$kind}-{$subjectId}@retention.invalid",
            'login_phone' => null,
            'phone' => null,
            'password' => Hash::make(Str::password(32)),
            'status' => 'Inactive',
        ]);
        // No reset code may outlive the erasure (R3).
        \App\Models\PasswordResetCode::where('user_id', $user->id)->whereNull('used_at')->whereNull('cancelled_at')->update(['cancelled_at' => now()]);
    }
}
