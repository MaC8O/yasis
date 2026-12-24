<?php

namespace App\Services;

use App\Exceptions\ActionRefused;
use App\Models\AcademicYear;
use App\Models\Enrollment;
use App\Models\PersonalityRating;
use App\Models\ReportAcknowledgement;
use App\Models\ReportRule;
use App\Models\ResultFreeze;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentResult;
use App\Models\Term;
use App\Models\User;
use App\Support\TimeAway;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What people do with report cards (§7.1, §8): the homeroom teacher's personality ratings and
 * confirmation, the guardian's acknowledgement, the Principal's release as sign-off, and the
 * attendance eligibility list. Every change is audited in the same transaction.
 */
class ReportCardActionsService
{
    public function __construct(private AuditService $audit, private AttendanceScoreService $attendance) {}

    /** The section's current roster (student ids). With $term, without those who missed all of it. */
    public function roster(Section $section, ?Term $term = null): Collection
    {
        $ids = Enrollment::where('section_id', $section->id)->where('status', 'Active')->pluck('student_id');

        return $term ? $ids->diff($this->missedAll(collect([$section->id]), $term))->values() : $ids;
    }

    /** Students back in the class who were away for the whole term and have no stored result in it: no card. @return Collection<int, int> */
    private function missedAll(Collection $sectionIds, Term $term): Collection
    {
        $away = TimeAway::forSections($sectionIds);
        $ids = collect($away->studentIds())->filter(fn ($id) => $away->throughout($id, $term->start_date, $term->end_date));

        return $ids->isEmpty() ? $ids : $ids->diff(StudentResult::whereIn('student_id', $ids)->current()
            ->whereIn('result_freeze_id', ResultFreeze::active()->where('term_id', $term->id)->select('id'))->pluck('student_id'))->values();
    }

    /**
     * Who has a report to confirm in a term, by class: the class's students, and those who left with a
     * stored result in the term. $lastYear: also places closed since (Completed).
     *
     * @return Collection<int, Collection<int, int>> section id => student ids
     */
    public function toConfirm(Collection $sectionIds, Term $term, bool $lastYear = false): Collection
    {
        $freeze = ResultFreeze::active()->where('term_id', $term->id)->latest('id')->value('id');
        $missed = $this->missedAll($sectionIds, $term);

        return Enrollment::whereNotIn('student_id', $missed)->whereIn('section_id', $sectionIds)->where(fn ($q) => $q->whereIn('status', $lastYear ? ['Active', 'Completed'] : ['Active'])
            ->orWhere(fn ($q) => $q->where('status', 'Left')->whereExists(fn ($r) => $r->selectRaw('1')->from('student_results')->where('result_freeze_id', $freeze)
                ->whereNull('superseded_at')->whereColumn('student_results.student_id', 'enrollments.student_id')->whereColumn('student_results.section_id', 'enrollments.section_id'))))
            ->toBase()->get(['section_id', 'student_id'])->groupBy('section_id')->map(fn ($rows) => $rows->pluck('student_id')->unique()->values());
    }

    /**
     * Students who left the class but were in it during the term, with `left_on`: their marks and card stay, read-only.
     *
     * @return Collection<int, Student>
     */
    public function leftIn(Section $section, Term $term): Collection
    {
        $places = $section->leftPlaces();
        $away = TimeAway::forStudents($places->pluck('student_id'));

        return $places->reject(fn ($e) => $away->throughout($e->student_id, $term->start_date, $term->end_date))
            ->map(fn ($e) => $e->student->setAttribute('left_on', $e->last_day))->values();
    }

    /**
     * Save the homeroom teacher's ratings for a term: student id => trait => A|B|C (blank leaves a
     * trait unrated). Editable until the term is locked.
     *
     * @param  array<int, array<string, ?string>>  $ratings
     */
    public function savePersonality(Section $section, Term $term, array $ratings, User $actor): int
    {
        // Q14: rated once a year, on the last term.
        $last = Term::where('academic_year_id', $term->academic_year_id)->orderByDesc('sequence')->first();
        if (ReportRule::personalityOncePerYear() && $last && $last->id !== $term->id) {
            throw new ActionRefused("Personality traits are rated once a year, on {$last->name}.");
        }

        return DB::transaction(function () use ($section, $term, $ratings, $actor) {
            // Held to the end, so the class can't be locked while the ratings are saved.
            $term = Term::sharedLock()->findOrFail($term->id);
            // PR B: while the class is reopened, ratings are saved as pending edits, published when it is frozen again.
            $reopening = $term->is_locked ? \App\Models\TermReopening::approvedFor($section->id, $term->id) : null;
            if ($term->is_locked && ! $reopening) {
                throw new ActionRefused("{$term->name} is locked, so its personality ratings can no longer change.");
            }
            $roster = $this->roster($section)->all();
            $changes = [];
            foreach ($ratings as $studentId => $traits) {
                if (! in_array((int) $studentId, $roster, true)) {
                    continue;
                }
                foreach ((array) $traits as $trait => $rating) {
                    if (! array_key_exists($trait, PersonalityRating::TRAITS) || $rating === null || $rating === '') {
                        continue;
                    }
                    $row = PersonalityRating::firstOrNew(['student_id' => $studentId, 'term_id' => $term->id, 'trait' => $trait]);
                    $shown = $reopening ? ($row->pending_rating ?? $row->rating) : $row->rating;
                    if ($shown === $rating) {
                        continue;
                    }
                    $changes[] = ['student_id' => (int) $studentId, 'trait' => $trait, 'from' => $shown, 'to' => $rating];
                    $row->fill([$reopening ? 'pending_rating' : 'rating' => $rating, 'rated_by' => $actor->id])->save();
                }
            }
            if ($changes) {
                $this->audit->log($actor, 'Rated personality traits', 'Section', $section->id, ['term' => $term->name, 'changes' => $changes]
                    + ($reopening ? ['reopening' => $reopening->id, 'pending' => true] : []));
            }

            return count($changes);
        });
    }

    /** The homeroom teacher confirms the term's reports for the section's students (once the term is locked). */
    public function confirm(Section $section, Term $term, User $actor): int
    {
        if (! $term->is_locked) {
            throw new ActionRefused("Reports can be confirmed once the Principal has locked {$term->name}, so you confirm the final figures.");
        }
        \App\Services\TermReopeningService::refuseIfOpen(\App\Models\TermReopening::openFor($section->id, $term->id), "Confirming {$section->name}'s reports");

        return DB::transaction(function () use ($section, $term, $actor) {
            $already = ReportAcknowledgement::current()->where('term_id', $term->id)->where('role', ReportAcknowledgement::CLASS_TEACHER)
                ->where('section_id', $section->id)->pluck('student_id');
            $toConfirm = $this->toConfirm(collect([$section->id]), $term)->get($section->id, collect())->diff($already)->values();
            foreach ($toConfirm as $studentId) {
                ReportAcknowledgement::create([
                    'term_id' => $term->id, 'student_id' => $studentId, 'section_id' => $section->id,
                    'role' => ReportAcknowledgement::CLASS_TEACHER, 'user_id' => $actor->id, 'acknowledged_at' => now(),
                ]);
            }
            if ($toConfirm->isEmpty()) {
                throw new ActionRefused("Every report in {$section->name} for {$term->name} is already confirmed.");
            }
            $this->audit->log($actor, 'Confirmed term reports', 'Section', $section->id, ['term' => $term->name, 'students' => $toConfirm->all()]);

            return $toConfirm->count();
        });
    }

    /** The guardian presses "I acknowledge this report" (released terms only, once per child and term). */
    public function guardianAcknowledge(Student $student, Term $term, User $guardian): void
    {
        DB::transaction(function () use ($student, $term, $guardian) {
            // Read again under a lock, so a signature can't land just after the release is withdrawn.
            if (! Term::sharedLock()->findOrFail($term->id)->results_released) {
                throw new ActionRefused("{$term->name}'s report has not been released yet.");
            }
            if (app(FamilyResults::class)->termsFor($student, collect([$term]))->isEmpty()) {
                throw new ActionRefused("{$student->name} has no report for {$term->name}: they weren't at the school then.");
            }
            $exists = ReportAcknowledgement::current()->where('term_id', $term->id)->where('student_id', $student->id)
                ->where('role', ReportAcknowledgement::GUARDIAN)->lockForUpdate()->exists();
            if ($exists) {
                throw new ActionRefused("{$student->name}'s {$term->name} report is already acknowledged.");
            }
            $sectionId = Enrollment::where('student_id', $student->id)->where('status', '!=', 'Withdrawn')
                ->whereHas('section', fn ($q) => $q->where('academic_year_id', $term->academic_year_id))->latest('id')->value('section_id');
            $row = ReportAcknowledgement::create([
                'term_id' => $term->id, 'student_id' => $student->id, 'section_id' => $sectionId,
                'role' => ReportAcknowledgement::GUARDIAN, 'user_id' => $guardian->id, 'acknowledged_at' => now(),
            ]);
            $this->audit->log($guardian, 'Acknowledged term report', 'Student', $student->id, ['term' => $term->name, 'acknowledgement' => $row->id]);
        });
    }

    /**
     * The Principal's release of a term's results is the Principal's sign-off on every card (one
     * row per term). Withdrawing the release withdraws it, with the Principal's reason in the audit log, and
     * the guardians' acknowledgements too: the marks may be corrected before the next release, and a
     * signature must never stand under figures the family didn't see.
     */
    public function setPrincipalRelease(Term $term, bool $released, User $actor, ?string $reason = null): void
    {
        $current = ReportAcknowledgement::current()->where('term_id', $term->id)->whereNull('student_id')
            ->where('role', ReportAcknowledgement::PRINCIPAL)->get();

        if ($released && $current->isEmpty()) {
            $row = ReportAcknowledgement::create([
                'term_id' => $term->id, 'role' => ReportAcknowledgement::PRINCIPAL, 'user_id' => $actor->id, 'acknowledged_at' => now(),
            ]);
            $this->audit->log($actor, 'Signed off term reports (results released)', 'Term', $term->id, ['term' => $term->name, 'acknowledgement' => $row->id]);
        } elseif (! $released && ($current->isNotEmpty() || $reason !== null)) {
            ReportAcknowledgement::whereIn('id', $current->pluck('id'))->update(['withdrawn_at' => now(), 'withdrawn_by' => $actor->id]);
            if ($current->isEmpty()) {
                // Released without a sign-off (older data): kept as withdrawn now, so the term still counts as once released.
                ReportAcknowledgement::create(['term_id' => $term->id, 'role' => ReportAcknowledgement::PRINCIPAL, 'user_id' => $actor->id, 'acknowledged_at' => now(),
                    'withdrawn_at' => now(), 'withdrawn_by' => $actor->id, 'note' => ReportAcknowledgement::NO_SIGN_OFF]);
            }
            $acknowledged = ReportAcknowledgement::current()->where('term_id', $term->id)->where('role', ReportAcknowledgement::GUARDIAN)
                ->update(['withdrawn_at' => now(), 'withdrawn_by' => $actor->id]);
            $this->audit->log($actor, 'Withdrew term report sign-off (results unreleased)', 'Term', $term->id,
                ['term' => $term->name, 'reason' => $reason, 'guardian_acknowledgements_withdrawn' => $acknowledged]);
        }
    }

    /**
     * Sections in the term's school year whose reports aren't all confirmed by the class teacher,
     * for the Principal's warning before releasing.
     *
     * @return list<array{section: string, unconfirmed: int, total: int}>
     */
    public function unconfirmedSections(Term $term): array
    {
        $list = [];
        $sections = Section::where('academic_year_id', $term->academic_year_id)->whereNull('archived_at')->orderByGradeLevel()->orderBy('name')->get();
        // Read once for every class: Setup & Controls asks this for each term waiting for its release.
        $rosters = $this->toConfirm($sections->pluck('id'), $term);
        $signed = ReportAcknowledgement::current()->where('term_id', $term->id)->where('role', ReportAcknowledgement::CLASS_TEACHER)->pluck('student_id')->unique();
        foreach ($sections as $section) {
            $roster = $rosters->get($section->id, collect());
            if ($roster->isEmpty()) {
                continue;
            }
            $confirmed = $roster->unique()->intersect($signed)->count();
            if ($confirmed < $roster->count()) {
                $list[] = ['section' => $section->name, 'unconfirmed' => $roster->count() - $confirmed, 'total' => $roster->count()];
            }
        }

        return $list;
    }

    /**
     * Last school year's classes with report cards the class teacher never confirmed (phase 11b).
     * After a rollover a homeroom teacher can't confirm last year's cards any more, so the
     * Principal is shown them rather than having them skipped silently. Last year's students are
     * usually Completed by then, so every enrolment that wasn't withdrawn counts; only locked
     * terms (the ones that could be confirmed) are listed.
     *
     * @return array{year: ?string, rows: list<array{section: string, term: string, unconfirmed: int, total: int}>}
     */
    public function unconfirmedLastYear(): array
    {
        $active = AcademicYear::where('is_active', true)->first();
        $last = $active ? AcademicYear::where('year_label', '<', $active->year_label)->orderByDesc('year_label')->first() : null;
        if (! $last) {
            return ['year' => null, 'rows' => []];
        }

        $rows = [];
        $terms = Term::where('academic_year_id', $last->id)->where('is_locked', true)->orderBy('sequence')->get();
        $sections = Section::where('academic_year_id', $last->id)->whereNull('archived_at')->orderByGradeLevel()->get();
        $rosters = $terms->mapWithKeys(fn (Term $term) => [$term->id => $this->toConfirm($sections->pluck('id'), $term, lastYear: true)]);
        foreach ($sections as $section) {
            foreach ($terms as $term) {
                $roster = $rosters[$term->id]->get($section->id, collect());
                $confirmed = ReportAcknowledgement::current()->where('term_id', $term->id)->where('role', ReportAcknowledgement::CLASS_TEACHER)
                    ->whereIn('student_id', $roster)->distinct()->count('student_id');
                if ($confirmed < $roster->count()) {
                    $rows[] = ['section' => $section->name, 'term' => $term->name, 'unconfirmed' => $roster->count() - $confirmed, 'total' => $roster->count()];
                }
            }
        }

        return ['year' => $last->year_label, 'rows' => $rows];
    }

    /** For the VP and Principal dashboards: how many students are below the minimum, and above the subject-absence limit, now. */
    public function flagSummary(): ?array
    {
        $term = \App\Http\Controllers\Principal\GovernanceController::currentTermFor();
        if (! $term) {
            return null;
        }

        return ['term' => $term, 'minimum' => ReportRule::minAttendancePct(), 'yearly' => self::checksYear(), 'whole_period' => self::wholePeriod(),
            'count' => count($this->belowMinimumAttendance($term)), 'subject_count' => count($this->aboveSubjectAbsence($term)),
            'subject_limit' => self::subjectAbsenceLimit()];
    }

    /** Q16: the 80% rule is checked over the school year to date (the default), or per term. */
    public static function checksYear(): bool
    {
        return ReportRule::value('attendance_check_period', 'year') === 'year';
    }

    public static function subjectAbsenceLimit(): int
    {
        return (int) ReportRule::value('max_subject_absence_pct', '10');
    }

    /**
     * `flag_basis`: whole_period (the default) flags a student only once the breach is certain for
     * the whole term or year; so_far flags on the days recorded so far.
     */
    public static function wholePeriod(): bool
    {
        return ReportRule::value('flag_basis', 'whole_period') === 'whole_period';
    }

    /**
     * Students below the minimum attendance (§8, Q16), on the section's daily records, over the
     * school year up to and including $term (late arrivals converted on the year's total), or over
     * $term alone when the rule says so. With the whole-period basis, a student is flagged once their
     * absences are more than (100 − minimum)% of the year's (or term's) school days, so the minimum
     * can no longer be reached; otherwise when the attendance so far is below the minimum. Flagged
     * only: nothing is blocked.
     *
     * @param  Collection<int, Section>|null  $sections  limit to these (default: every section of the term's year)
     * @return list<array{student_id: int, student: string, section: string, section_id: int, pct: string, absent_pct: string, attended: int, counted: int, late_absences: int, absences: int, period_days: ?int, limit: ?int}>
     */
    public function belowMinimumAttendance(Term $term, ?Collection $sections = null): array
    {
        $minimum = ReportRule::minAttendancePct();
        $yearly = self::checksYear();
        if (self::wholePeriod()) {
            $days = $yearly ? $this->schoolDays()->inYear($term->academic_year_id) : $this->schoolDays()->inTerm($term);

            return $this->flagged($term, $sections, $yearly, $days, 100 - $minimum);
        }
        $min = BigDecimal::of($minimum);

        return $this->flagged($term, $sections, $yearly, null, null,
            fn (array $row) => $row['pct'] !== null && BigDecimal::of($row['pct'])->isLessThan($min));
    }

    /**
     * Students with more than the subject-absence limit (default 10%) absent in a subject in the
     * term: with the whole-period basis, more than that share of the term's school days; otherwise
     * of the days recorded so far. ISMS has no subject attendance, so it is worked out from the
     * section's daily attendance (`subject_attendance_source` = daily, FQ2) and is the same for
     * every subject. Flagged only.
     */
    public function aboveSubjectAbsence(Term $term, ?Collection $sections = null): array
    {
        $limit = self::subjectAbsenceLimit();
        if (self::wholePeriod()) {
            return $this->flagged($term, $sections, false, $this->schoolDays()->inTerm($term), $limit);
        }
        $max = BigDecimal::of($limit);

        return $this->flagged($term, $sections, false, null, null,
            fn (array $row) => $row['pct'] !== null && BigDecimal::of(100)->minus($row['pct'])->isGreaterThan($max));
    }

    private function schoolDays(): SchoolDays
    {
        return app(SchoolDays::class);
    }

    /**
     * $periodDays and $absencePct (whole period): flagged when absences > $absencePct% of the
     * period's school days. Otherwise $matches decides on the row so far.
     */
    private function flagged(Term $term, ?Collection $sections, bool $yearToDate, ?int $periodDays, ?int $absencePct, ?callable $matches = null): array
    {
        $sections ??= Section::where('academic_year_id', $term->academic_year_id)->whereNull('archived_at')->orderByGradeLevel()->orderBy('name')->get();
        $names = Student::whereIn('id', Enrollment::whereIn('section_id', $sections->pluck('id'))->pluck('student_id'))->pluck('name', 'id');
        $allowed = $periodDays !== null ? BigDecimal::of($periodDays)->multipliedBy($absencePct)->dividedBy(100, 4, RoundingMode::HALF_UP) : null;
        $matches ??= fn (array $row) => BigDecimal::of($row['counted'] - $row['attended'])->isGreaterThan($allowed);

        // Every class's counts and class list in one query each, read by the per-class calls below.
        $this->attendance->preload($sections, $yearToDate ? AttendanceScoreService::yearToDateTermIds($term) : [$term->id]);
        $rosters = Enrollment::whereIn('section_id', $sections->pluck('id'))->where('status', 'Active')->toBase()
            ->get(['section_id', 'student_id'])->groupBy('section_id')->map(fn ($rows) => $rows->pluck('student_id'));

        try {
            return $this->flaggedRows($term, $sections, $yearToDate, $periodDays, $allowed, $matches, $names, $rosters);
        } finally {
            $this->attendance->forgetPreloaded();
        }
    }

    private function flaggedRows(Term $term, Collection $sections, bool $yearToDate, ?int $periodDays, ?BigDecimal $allowed, callable $matches, Collection $names, Collection $rosters): array
    {
        $list = [];
        foreach ($sections as $section) {
            $roster = $rosters->get($section->id, collect());
            $rows = $yearToDate ? $this->attendance->forSectionYearTo($section, $term) : $this->attendance->forSectionTerm($section, $term);
            foreach ($rows['students'] as $studentId => $row) {
                if ($roster->contains($studentId) && $row['counted'] > 0 && $matches($row)) {
                    $list[] = [
                        'student_id' => $studentId, 'student' => $names[$studentId] ?? '?', 'section' => $section->name, 'section_id' => $section->id,
                        'pct' => (string) BigDecimal::of($row['pct'])->toScale(1, RoundingMode::HALF_UP),
                        'absent_pct' => (string) BigDecimal::of(100)->minus($row['pct'])->toScale(1, RoundingMode::HALF_UP),
                        'attended' => $row['attended'], 'counted' => $row['counted'], 'late_absences' => $row['late_absences'],
                        'absences' => $row['counted'] - $row['attended'],
                        'period_days' => $periodDays,
                        // The most absences allowed without breaking the limit.
                        'limit' => $allowed?->toScale(0, RoundingMode::DOWN)->toInt(),
                    ];
                }
            }
        }

        return $list;
    }
}
