<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Student extends Model
{
    protected $fillable = [
        'user_id', 'student_id_number', 'name', 'name_my', 'photo_path',
        'date_of_birth', 'gender', 'nationality', 'ethnicity', 'last_school', 'blood_type',
        'religious_background', 'denomination', 'church', 'baptism_date', 'nrc_number',
        'admission_date', 'admission_number', 'department_id', 'enrollment_status',
    ];

    /** Never in arrays, JSON or logs. */
    protected $hidden = ['nrc_number'];

    /** What pages outside the Registrar's need from a student: nothing private (religion, NRC, ...). */
    public const BASIC = ['id', 'user_id', 'student_id_number', 'name', 'photo_path', 'department_id', 'enrollment_status'];

    /** For eager loading: ->with(['student' => Student::basic()]), with extra columns if a page needs them. */
    public static function basic(string ...$extra): \Closure
    {
        return fn ($query) => $query->select(array_map(fn ($c) => 'students.'.$c, [...self::BASIC, ...$extra]));
    }

    /** Instead of route model binding, which reads every column. */
    public static function findBasic(string|int $id): self
    {
        return static::query()->select(self::BASIC)->whereKey($id)->firstOrFail();
    }

    /**
     * Seen only by the Registrar and the Principal (online registration, section 7). Religion is
     * religious_background, shown as before.
     */
    public const SENSITIVE_FIELDS = ['ethnicity', 'blood_type', 'denomination', 'baptism_date', 'nrc_number'];

    protected function casts(): array
    {
        return ['date_of_birth' => 'date', 'admission_date' => 'date', 'baptism_date' => 'date', 'nrc_number' => 'encrypted'];
    }

    /**
     * C5: every student ID goes through the issued-ID registry, however the student is added. An ID
     * is stored as written (surrounding spaces dropped), reserved for good under its normalised key;
     * changing an ID keeps the old one reserved too. Erasure's ERASED-<id> placeholder is the one
     * value not registered.
     */
    protected static function booted(): void
    {
        static::creating(function (Student $student) {
            $student->student_id_number = trim((string) $student->student_id_number);
            $student->claimedId = \App\Support\StudentId::claim($student->student_id_number);
        });
        static::created(function (Student $student) {
            $student->claimedId?->update(['student_id' => $student->id]);
            $student->claimedId = null;
        });
        static::updating(function (Student $student) {
            if (! $student->isDirty('student_id_number') || \App\Support\StudentId::isErased((string) $student->student_id_number)) {
                return;
            }
            $student->student_id_number = trim((string) $student->student_id_number);
            $key = \App\Support\StudentId::normalize($student->student_id_number);
            $mine = \App\Models\IssuedStudentId::where('key', $key)->where('student_id', $student->id)->exists();
            if (! $mine) {
                \App\Support\StudentId::claim($student->student_id_number, $student);
            }
        });
    }

    /** The registry row reserved while this student is being created. */
    public ?\App\Models\IssuedStudentId $claimedId = null;

    public function maskedNrc(): ?string
    {
        $nrc = $this->nrc_number;

        return $nrc ? str_repeat('•', max(0, mb_strlen($nrc) - 3)).mb_substr($nrc, -3) : null;
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function department()
    {
        return $this->belongsTo(Department::class);
    }

    public function guardians()
    {
        return $this->belongsToMany(Guardian::class, 'student_guardian')
            ->withPivot('is_primary')
            ->withTimestamps();
    }

    /**
     * Enrolled students who start in a planned school year (R4b): converted from an application for
     * next year and placed in one of its classes, with no class in the active year. They are left out
     * of current-year counts and lists until the Admin activates their year.
     */
    public function scopeStartingInPlannedYear($query)
    {
        $plannedYearIds = AcademicYear::query()->planned()->select('id');

        return $query->where('enrollment_status', 'Enrolled')
            ->whereHas('enrollments', fn ($e) => $e->where('status', 'Active')->whereHas('section', fn ($s) => $s->whereIn('academic_year_id', $plannedYearIds)))
            ->whereDoesntHave('enrollments', fn ($e) => $e->where('status', 'Active')->whereHas('section.academicYear', fn ($y) => $y->where('is_active', true)));
    }

    /**
     * Lock these students' rows, always in the same order, before giving, moving or ending a place in
     * a class. Every path does this first, so two people can't place one student in two classes.
     * Call it before any plain read in the transaction, or that read may show an older state.
     *
     * @return \Illuminate\Support\Collection<int, self> by id
     */
    public static function lockForPlacement(iterable $ids): \Illuminate\Support\Collection
    {
        return static::whereIn('id', collect($ids)->map(fn ($id) => (int) $id)->unique()->values())->orderBy('id')->lockForUpdate()->get()->keyBy('id');
    }

    /** Enrolled now: Enrolled, and not waiting for a planned year to begin (R4b). */
    public function scopeCurrentlyEnrolled($query)
    {
        return $query->where('enrollment_status', 'Enrolled')
            ->whereNotIn('students.id', static::query()->startingInPlannedYear()->select('students.id'));
    }

    public function enrollments()
    {
        return $this->hasMany(Enrollment::class);
    }

    public function leavings()
    {
        return $this->hasMany(StudentLeaving::class);
    }

    /** Transferred or Graduated: no longer at the school. */
    public function hasLeft(): bool
    {
        return $this->enrollment_status !== 'Enrolled';
    }

    /** The class to name beside the student: their current one, or for a student who left the last one, marked "(left)". */
    public function classLabel(): ?string
    {
        $place = $this->currentOrLeftPlace();

        return $place?->section ? $place->section->name.($place->status === 'Left' ? ' (left)' : '') : null;
    }

    public function currentOrLeftPlace(): ?Enrollment
    {
        return $this->enrollments->firstWhere('status', 'Active') ?? $this->enrollments->where('status', 'Left')->sortByDesc('id')->first();
    }

    /**
     * The sections of this student's classes in the active school year (advisor review, 4 December
     * 2026): family pages use only these, never last year's class or a planned year's.
     * $activeOnly: only enrolments still Active (schedule, notices), and none once the student left,
     * also when their last school day was never recorded; otherwise any but Withdrawn.
     *
     * @return \Illuminate\Support\Collection<int, int>
     */
    public function currentSectionIds(bool $activeOnly = true): \Illuminate\Support\Collection
    {
        $yearId = AcademicYear::where('is_active', true)->value('id');
        if (! $yearId || ($activeOnly && $this->hasLeft())) {
            return collect();
        }

        return $this->enrollments()
            ->when($activeOnly, fn ($q) => $q->where('status', 'Active'), fn ($q) => $q->where('status', '!=', 'Withdrawn'))
            ->whereHas('section', fn ($q) => $q->where('academic_year_id', $yearId))
            ->pluck('section_id')->unique()->values();
    }

    public function attendanceRecords()
    {
        return $this->hasMany(AttendanceRecord::class);
    }

    public function grades()
    {
        return $this->hasMany(Grade::class);
    }

    public function importedFeeRecords()
    {
        return $this->hasMany(ImportedFeeRecord::class);
    }

    public function absenceNotices()
    {
        return $this->hasMany(AbsenceNotice::class);
    }

    public function documentRequests()
    {
        return $this->hasMany(DocumentRequest::class);
    }

    public function behaviorReports()
    {
        return $this->hasMany(BehaviorReport::class);
    }

    public function behaviorLedgerEntries()
    {
        return $this->hasMany(BehaviorLedgerEntry::class);
    }

    public function behaviorFlags()
    {
        return $this->hasMany(BehaviorFlag::class);
    }

    public function behaviorCases()
    {
        return $this->hasMany(BehaviorCase::class);
    }

    public function exitRequests()
    {
        return $this->hasMany(StudentExitRequest::class);
    }

    public function guardiansList(): string
    {
        return $this->guardians->pluck('user.name')->filter()->implode(', ');
    }
}
