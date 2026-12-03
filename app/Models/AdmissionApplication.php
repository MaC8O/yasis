<?php

namespace App\Models;

use App\Support\Admissions\ApplicationForm;
use Illuminate\Database\Eloquent\Model;

/**
 * One application sent through the public form (R1). It holds Part I, the typed signatures and a
 * copy of the agreement wording the applicant ticked; contacts, checklist ticks, documents and
 * status events are separate rows. The NRC number is encrypted at rest. Nothing is hard-deleted.
 */
class AdmissionApplication extends Model
{
    public const SUBMITTED = 'Submitted';

    public const UNDER_REVIEW = 'Under review';

    public const GRANTED = 'Granted';

    public const WITHHELD = 'Withheld';

    public const DENIED = 'Denied';

    public const STATUSES = [self::SUBMITTED, self::UNDER_REVIEW, self::GRANTED, self::WITHHELD, self::DENIED];

    protected $fillable = [
        'admission_period_id', 'reference', 'sequence', 'status', 'status_changed_at', 'grade_level_id',
        'student_name', 'student_name_my', 'date_of_birth', 'nationality', 'ethnicity', 'gender', 'applicant_type',
        'last_school', 'last_attended_yas', 'blood_type', 'religion', 'denomination', 'baptism_date', 'nrc_number',
        'student_signature_name', 'student_signed_at', 'parent_signature_name', 'parent_signed_at', 'agreement_texts',
        'submitted_at', 'ip_hash', 'converted_student_id', 'converted_at', 'archived_at',
    ];

    /** Never in arrays, JSON or logs. */
    protected $hidden = ['nrc_number', 'ip_hash'];

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
            'baptism_date' => 'date',
            'nrc_number' => 'encrypted',
            'agreement_texts' => 'array',
            'status_changed_at' => 'datetime',
            'student_signed_at' => 'datetime',
            'parent_signed_at' => 'datetime',
            'submitted_at' => 'datetime',
            'converted_at' => 'datetime',
            'archived_at' => 'datetime',
        ];
    }

    public function period()
    {
        return $this->belongsTo(AdmissionPeriod::class, 'admission_period_id');
    }

    public function gradeLevel()
    {
        return $this->belongsTo(GradeLevel::class);
    }

    public function contacts()
    {
        return $this->hasMany(AdmissionApplicationContact::class)->orderByRaw("FIELD(role, 'father', 'mother', 'other')");
    }

    public function checklist()
    {
        return $this->hasMany(AdmissionApplicationChecklistItem::class)->orderBy('id');
    }

    public function documents()
    {
        return $this->hasMany(AdmissionApplicationDocument::class)->whereNull('removed_at')->orderBy('item_code')->orderBy('id');
    }

    public function signoffs()
    {
        return $this->hasMany(AdmissionApplicationSignoff::class)->orderBy('id');
    }

    public function convertedStudent()
    {
        return $this->belongsTo(Student::class, 'converted_student_id');
    }

    public function isConverted(): bool
    {
        return $this->converted_student_id !== null;
    }

    public function events()
    {
        return $this->hasMany(AdmissionApplicationEvent::class)->orderBy('id');
    }

    public function mainContact(): ?AdmissionApplicationContact
    {
        return $this->contacts->firstWhere('is_main', true);
    }

    /** The NRC with all but the last three characters hidden, for screens that show it at all. */
    public function maskedNrc(): ?string
    {
        $nrc = $this->nrc_number;

        return $nrc ? str_repeat('•', max(0, mb_strlen($nrc) - 3)).mb_substr($nrc, -3) : null;
    }

    /** Lower case, single spaces: for the duplicate check. */
    public static function normalizedName(string $name): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $name)));
    }

    public static function isSensitiveField(string $field): bool
    {
        return in_array($field, ApplicationForm::SENSITIVE_FIELDS, true);
    }
}
