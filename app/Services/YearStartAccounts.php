<?php

namespace App\Services;

use App\Exceptions\ActionRefused;
use App\Models\AcademicYear;
use App\Models\ArchivedAccount;
use App\Models\Enrollment;
use App\Models\Guardian;
use App\Models\Student;
use App\Models\SubjectStatus;
use App\Models\User;
use App\Support\LeaveYear;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Accounts at the start of a school year (portal walkthrough PR E, approved 10 December 2026).
 *
 * When the Admin makes a later school year the active one, after a preview:
 * - a student account whose student has no enrolment in the new year is deactivated;
 * - a guardian account none of whose children is enrolled in the new year is deactivated.
 * Each is listed in archived_accounts; nothing is deleted. One audit entry records it all.
 *
 * Left alone: any account with a staff role (a teacher who is also a parent), erased accounts,
 * accounts already Inactive; a student never enrolled in any year (admitted, waiting for a class)
 * and their guardians; a guardian with no linked child. Switching back to an earlier year changes
 * no account.
 *
 * Enrolment check: if the new year has fewer than half the year before's enrolments, the preview
 * warns ("Enrolment may not be finished") with both numbers, and nothing is deactivated without an
 * extra tick.
 *
 * An Active enrolment in that year or a later one, by any path, reactivates only the accounts the
 * switch archived ({@see reactivateFor()}), back to the status they had (Active or Pending).
 */
class YearStartAccounts
{
    public function __construct(private AuditService $audit, private UserProvisioningService $provisioning) {}

    /**
     * What activating $year would do. `archive` lists the accounts to deactivate.
     *
     * @return array{year: AcademicYear, from: ?AcademicYear, previous: ?AcademicYear, backwards: bool, enrolments: array{new: int, previous: int}, low: bool, archive: Collection, skipped: array<string, int>}
     */
    public function plan(AcademicYear $year): array
    {
        $from = AcademicYear::where('is_active', true)->whereKeyNot($year->id)->first();
        $starts = LeaveYear::schoolYearStarts()->keyBy('id');
        $order = $starts->keys()->values();
        $at = $order->search($year->id);
        $previousId = $at !== false && $at > 0 ? $order[$at - 1] : $from?->id;
        $previous = $previousId ? AcademicYear::find($previousId) : null;
        // Back to an earlier year (both have a start): no account changes.
        $backwards = $from && isset($starts[$from->id], $starts[$year->id]) && $starts[$year->id]['start']->lt($starts[$from->id]['start']);

        $new = $this->enrolledStudentIds($year->id);
        $enrolments = ['new' => $new->count(), 'previous' => $previous ? $this->enrolledStudentIds($previous->id)->count() : 0];
        $low = ! $backwards && $enrolments['previous'] > 0 && $enrolments['previous'] > $enrolments['new'] * 2;

        $skipped = ['staff_role' => 0, 'erased' => 0, 'already_inactive' => 0, 'waiting_for_a_class' => 0, 'no_linked_child' => 0];
        $archive = collect();
        if (! $backwards) {
            [$archive, $skipped] = $this->candidates($new);
        }

        // Only the active year's terms can be released, so the preview names those still waiting (a warning, not a block).
        $unreleased = $from ? $from->terms()->where('results_released', false)->orderBy('sequence')->pluck('name') : collect();

        // SUPW words can only be entered for the active year, so an Incomplete left behind stays Incomplete (a warning, not a block).
        $supw = $from && ! $backwards ? SubjectStatus::where('status', 'Incomplete')
            ->whereHas('term', fn ($q) => $q->where('academic_year_id', $from->id))
            ->whereHas('student', fn ($q) => $q->where('enrollment_status', 'Enrolled'))
            ->join('sections', 'sections.id', '=', 'subject_statuses.section_id')
            ->groupBy('sections.id', 'sections.name')->orderBy('sections.name')
            ->selectRaw('sections.name, count(distinct subject_statuses.student_id) as students')->pluck('students', 'name') : collect();

        return compact('year', 'from', 'previous', 'backwards', 'enrolments', 'low', 'archive', 'skipped', 'unreleased', 'supw');
    }

    /** Students with an enrolment in the year that isn't Withdrawn or Left. */
    private function enrolledStudentIds(int $yearId): Collection
    {
        return Enrollment::whereNotIn('status', ['Withdrawn', 'Left'])
            ->whereHas('section', fn ($q) => $q->where('academic_year_id', $yearId))
            ->distinct()->pluck('student_id');
    }

    /** @return array{0: Collection<int, array{user: User, kind: string, detail: string}>, 1: array<string, int>} */
    private function candidates(Collection $enrolledNew): array
    {
        $skipped = ['staff_role' => 0, 'erased' => 0, 'already_inactive' => 0, 'waiting_for_a_class' => 0, 'no_linked_child' => 0];
        $everEnrolled = Enrollment::distinct()->pluck('student_id')->flip();
        $enrolledNew = $enrolledNew->flip();
        $staffRoles = $this->provisioning->staffRoles();

        $users = User::role(['student', 'guardian'])->with('roles')->get();
        // Loaded once: each student account's student, each guardian account's children.
        $studentByUser = Student::whereNotNull('user_id')->get(['id', 'user_id', 'name', 'student_id_number'])->keyBy('user_id');
        $childIdsByUser = DB::table('student_guardian')->join('guardians', 'guardians.id', '=', 'student_guardian.guardian_id')
            ->whereNotNull('guardians.user_id')->get(['guardians.user_id', 'student_guardian.student_id'])
            ->groupBy('user_id')->map(fn ($rows) => $rows->pluck('student_id')->unique());
        $childNames = Student::whereIn('id', $childIdsByUser->flatten()->unique())->pluck('name', 'id');
        $keep = [];
        $archive = [];
        foreach ($users as $user) {
            if ($user->roles->pluck('name')->intersect($staffRoles)->isNotEmpty()) {
                $skipped['staff_role']++;

                continue;
            }
            if ($user->isErased()) {
                $skipped['erased']++;

                continue;
            }
            if ($user->status === 'Inactive') {
                $skipped['already_inactive']++;

                continue;
            }
            $verdicts = [];
            if ($user->hasRole('student')) {
                $student = $studentByUser->get($user->id);
                $verdicts[] = match (true) {
                    ! $student => 'keep',
                    isset($enrolledNew[$student->id]) => 'keep',
                    ! isset($everEnrolled[$student->id]) => 'waiting_for_a_class',
                    default => ['student', $student->name.' ('.$student->student_id_number.')'],
                };
            }
            if ($user->hasRole('guardian')) {
                $children = $childIdsByUser->get($user->id, collect());
                $verdicts[] = match (true) {
                    $children->isEmpty() => 'no_linked_child',
                    $children->contains(fn ($id) => isset($enrolledNew[$id])) => 'keep',
                    $children->contains(fn ($id) => ! isset($everEnrolled[$id])) => 'waiting_for_a_class',
                    default => ['guardian', 'Children: '.$children->map(fn ($id) => $childNames[$id] ?? '?')->join(', ')],
                };
            }
            $reasons = collect($verdicts);
            $archiveAs = $reasons->first(fn ($v) => is_array($v));
            // Kept if any of the account's roles keeps it.
            $keptBy = $reasons->first(fn ($v) => is_string($v));
            if ($keptBy !== null || ! $archiveAs) {
                if ($keptBy !== null && $keptBy !== 'keep') {
                    $skipped[$keptBy]++;
                }
                $keep[] = $user->id;

                continue;
            }
            $archive[] = ['user' => $user, 'kind' => $archiveAs[0], 'detail' => $archiveAs[1]];
        }

        $sorted = collect($archive)->sortBy(fn ($a) => [$a['kind'] === 'student' ? 0 : 1, $a['user']->name])->values();

        return [$sorted, $skipped];
    }

    /**
     * Make $year the active year and, going forward, deactivate the plan's accounts: all in one
     * transaction, with one audit entry. $expected is the number the preview showed: if it changed
     * since, nothing happens. With low enrolment, $confirmLow must be ticked.
     *
     * @return array{archived: int, plan: array}
     */
    public function activate(User $actor, AcademicYear $year, ?int $expected, bool $confirmLow): array
    {
        return DB::transaction(function () use ($actor, $year, $expected, $confirmLow) {
            AcademicYear::whereKey($year->id)->lockForUpdate()->first();
            $plan = $this->plan($year);
            if ($expected !== null && $expected !== $plan['archive']->count()) {
                throw new ActionRefused('The accounts to deactivate changed since the preview (now '.$plan['archive']->count().'). Check the preview again.');
            }
            if ($plan['low'] && $plan['archive']->isNotEmpty() && ! $confirmLow) {
                throw new ActionRefused("Enrolment may not be finished: {$plan['enrolments']['new']} in {$year->year_label}, {$plan['enrolments']['previous']} in {$plan['previous']?->year_label}. Tick the box to confirm before any account is deactivated.");
            }

            AcademicYear::where('is_active', true)->update(['is_active' => false]);
            $year->update(['is_active' => true]);

            $ids = ['student' => [], 'guardian' => []];
            foreach ($plan['archive'] as $row) {
                $user = User::whereKey($row['user']->id)->lockForUpdate()->first();
                if (! $user || $user->status === 'Inactive') {
                    continue;
                }
                ArchivedAccount::updateOrCreate(['user_id' => $user->id, 'academic_year_id' => $year->id], [
                    'kind' => $row['kind'], 'status_before' => $user->status, 'archived_by' => $actor->id, 'archived_at' => now(),
                    'reactivated_at' => null, 'reactivated_how' => null, 'reactivated_enrollment_id' => null,
                ]);
                // A new remember token voids any "remember me" cookie, as a deactivation by hand does.
                $user->forceFill(['status' => 'Inactive', 'remember_token' => Str::random(60)])->save();
                $ids[$row['kind']][] = $user->id;
            }

            $this->audit->log($actor, 'Activated academic year', 'AcademicYear', $year->id, [
                'from' => $plan['from']?->year_label,
                'direction' => $plan['backwards'] ? 'back to an earlier year: no account changes' : 'forward',
                'enrolments' => ['new_year' => $plan['enrolments']['new'], 'year_before' => $plan['enrolments']['previous'], 'year_before_label' => $plan['previous']?->year_label],
                'low_enrolment_warning' => $plan['low'],
                'low_enrolment_confirmed' => $plan['low'] && $confirmLow,
                'deactivated' => ['students' => count($ids['student']), 'guardians' => count($ids['guardian'])],
                'deactivated_user_ids' => $ids,
                'left_alone' => $plan['skipped'],
            ]);

            return ['archived' => count($ids['student']) + count($ids['guardian']), 'plan' => $plan];
        });
    }

    /**
     * An enrolment was saved (by any path): if it is Active, reactivate the student's and their
     * guardians' accounts that the year switch archived for this enrolment's year or an earlier one.
     * Only those: an account deactivated by hand stays as it is.
     */
    public function reactivateFor(Enrollment $enrollment): void
    {
        // Only a place in a class: a Completed or Withdrawn enrolment (promotions close last year's) brings nothing back.
        if ($enrollment->status !== 'Active') {
            return;
        }
        $student = Student::find($enrollment->student_id);
        $yearId = $enrollment->section()->value('academic_year_id');
        if (! $student || ! $yearId) {
            return;
        }
        $userIds = Guardian::whereIn('id', DB::table('student_guardian')->where('student_id', $student->id)->pluck('guardian_id'))
            ->whereNotNull('user_id')->pluck('user_id')->push($student->user_id)->filter()->unique();
        if ($userIds->isEmpty()) {
            return;
        }
        // Archived for this enrolment's year or an earlier one: a place in a later year counts too
        // (otherwise the next switch would skip the account as already inactive).
        $starts = LeaveYear::schoolYearStarts()->keyBy('id');
        $rows = ArchivedAccount::whereIn('user_id', $userIds)->whereNull('reactivated_at')->get()
            ->filter(fn (ArchivedAccount $row) => $row->academic_year_id === $yearId
                || (isset($starts[$row->academic_year_id], $starts[$yearId]) && $starts[$row->academic_year_id]['start']->lte($starts[$yearId]['start'])));

        foreach ($rows as $row) {
            DB::transaction(function () use ($row, $enrollment) {
                $user = User::whereKey($row->user_id)->lockForUpdate()->first();
                $restored = $user && $user->status === 'Inactive' && ! $user->isErased();
                if ($restored) {
                    $user->forceFill(['status' => $row->status_before])->save();
                }
                $row->update(['reactivated_at' => now(), 'reactivated_how' => 're-enrolment', 'reactivated_enrollment_id' => $enrollment->id]);
                if ($restored) {
                    // Whoever saved the enrolment; with nobody signed in (a console job), the Admin who switched the year.
                    $actor = auth()->user() ?? User::find($row->archived_by) ?? $user;
                    $this->audit->log($actor, 'Reactivated after re-enrolment', 'User', $user->id, [
                        'status' => ['from' => 'Inactive', 'to' => $row->status_before],
                        'archived_for' => $row->academicYear?->year_label, 'enrollment_id' => $enrollment->id, 'automatic' => true,
                    ]);
                }
            });
        }
    }

    /** An archived account reactivated by hand: its row is closed, so a later enrolment leaves it alone. */
    public static function closeByHand(User $user): void
    {
        ArchivedAccount::where('user_id', $user->id)->whereNull('reactivated_at')
            ->update(['reactivated_at' => now(), 'reactivated_how' => 'by hand']);
    }
}
