<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Config;

class AuditLog extends Model
{
    public $timestamps = false;

    protected $fillable = ['user_id', 'role', 'ip_address', 'user_agent', 'device', 'action', 'entity_type', 'entity_id', 'details', 'created_at', 'prev_hash', 'hash'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime', 'details' => 'array'];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The keyed (HMAC) fingerprint of this row's full content, chained to $prevHash.
     * Keyed with the app secret so an insider with DB write access but not the key cannot
     * recompute a forged chain. Covers every non-derived column — who / what / when /
     * entity plus the captured IP, user-agent, and before→after details — so any post-hoc
     * edit to any of them breaks the chain.
     */
    public function computeHash(?string $prevHash): string
    {
        $canonical = implode("\x1f", [
            $this->user_id,
            $this->role,
            $this->ip_address ?? '',
            $this->user_agent ?? '',
            $this->action,
            $this->entity_type,
            $this->entity_id ?? '',
            $this->details !== null ? json_encode($this->details) : '',
            $this->created_at?->format('Y-m-d H:i:s') ?? '',
            $prevHash ?? '',
        ]);

        return hash_hmac('sha256', $canonical, Config::get('app.key'));
    }

    /**
     * The category buckets shown in the filter, in display order. Every log is
     * mapped into exactly one of these from its entity type + action.
     */
    public const CATEGORIES = [
        'Authentication',
        'User Management',
        'Academic Records',
        'Grades & Assessment',
        'Attendance & Leave',
        'Behavior',
        'Finance',
        'System',
    ];

    /** Entity type -> category. Authentication is decided by action, not entity. */
    protected const ENTITY_CATEGORY = [
        'User' => 'User Management',
        'StaffProfile' => 'User Management',
        'Student' => 'Academic Records',
        'Guardian' => 'Academic Records',
        'Enrollment' => 'Academic Records',
        'Section' => 'Academic Records',
        'TeachingAssignment' => 'Academic Records',
        'AcademicYear' => 'Academic Records',
        'Term' => 'Academic Records',
        'BellSchedule' => 'Academic Records',
        'Division' => 'Academic Records',
        'TimetableVersion' => 'Academic Records',
        'TimetableRule' => 'Academic Records',
        'PromotionBatch' => 'Academic Records',
        'DocumentRequest' => 'Academic Records',
        'AdmissionPeriod' => 'Academic Records',
        'AdmissionApplication' => 'Academic Records',
        'Grade' => 'Grades & Assessment',
        'GradeScaleBand' => 'Grades & Assessment',
        'GradingScheme' => 'Grades & Assessment',
        'GradebookTemplateCategory' => 'Grades & Assessment',
        'GradeChangeRequest' => 'Grades & Assessment',
        'Assessment' => 'Grades & Assessment',
        'AssessmentCategory' => 'Grades & Assessment',
        'ReportCardComment' => 'Grades & Assessment',
        'TermReopening' => 'Grades & Assessment',
        'AttendanceRecord' => 'Attendance & Leave',
        'StaffAttendance' => 'Attendance & Leave',
        'LeaveRequest' => 'Attendance & Leave',
        'AbsenceNotice' => 'Attendance & Leave',
        'ImportBatch' => 'Finance',
        'ImportedFeeRecord' => 'Finance',
        'BehaviorReport' => 'Behavior',
        'BehaviorLedgerEntry' => 'Behavior',
        'BehaviorFlag' => 'Behavior',
        'BehaviorCase' => 'Behavior',
        'BehaviorCategory' => 'Behavior',
        'BehaviorPolicy' => 'Behavior',
        'StudentExitRequest' => 'Behavior',
        'SystemSetting' => 'System',
        'CalendarEvent' => 'System',
        'Announcement' => 'System',
    ];

    /**
     * The "value changes" an audit row lists, one line each, for the audit log page. `details.changes`
     * comes in several shapes, written over time by different actions, and rows can never be rewritten
     * (hash chain), so every shape is read here:
     *
     * - a list of score changes (assessment, student, from, to), the original shape;
     * - a list of other changes (a student and a trait, a label, or a field), e.g. published ratings;
     * - a map of field => from/to, or field => value (settings, sections, fee rules);
     * - a number ("Report card revised" stores how many figures changed): no lines, see changeCount().
     *
     * A from/to that is itself a list or map is shown as JSON, never passed to the page as an array.
     *
     * @return list<array{label: string, from: ?string, to: ?string, value: ?string}>
     */
    public function changeLines(): array
    {
        $changes = $this->changeList();
        if (! is_array($changes)) {
            return [];
        }
        $text = fn ($v) => $v === null ? null : (is_scalar($v) ? (is_bool($v) ? ($v ? 'yes' : 'no') : (string) $v) : json_encode($v, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        $lines = [];
        foreach ($changes as $key => $change) {
            $field = is_string($key) ? str_replace('_', ' ', $key) : null;
            if (! is_array($change)) {
                $lines[] = ['label' => ucfirst($field ?? 'Change'), 'from' => null, 'to' => null, 'value' => $text($change) ?? '—'];

                continue;
            }
            $parts = array_values(array_filter([
                isset($change['assessment_id']) ? "Assessment #{$change['assessment_id']}" : null,
                isset($change['student_id']) ? "student #{$change['student_id']}" : null,
                isset($change['trait']) ? (PersonalityRating::TRAITS[$change['trait']] ?? (string) $change['trait']) : null,
                isset($change['label']) && is_scalar($change['label']) ? (string) $change['label'] : null,
                isset($change['field']) && is_scalar($change['field']) ? str_replace('_', ' ', (string) $change['field']) : null,
                $field,
            ]));
            $label = $parts ? ucfirst(implode(', ', $parts)) : 'Change';
            if (array_key_exists('from', $change) || array_key_exists('to', $change)) {
                $lines[] = ['label' => $label, 'from' => $text($change['from'] ?? null) ?? '—', 'to' => $text($change['to'] ?? null) ?? '—', 'value' => null];
            } else {
                $rest = array_diff_key($change, array_flip(['assessment_id', 'student_id', 'trait', 'label', 'field']));
                $lines[] = ['label' => $label, 'from' => null, 'to' => null, 'value' => $rest ? $text($rest) : '—'];
            }
        }

        return $lines;
    }

    /** The row's changes. A school year edited before December 2026 kept its two dates under 'dates'. */
    private function changeList(): mixed
    {
        return $this->details['changes'] ?? ($this->entity_type === 'AcademicYear' ? $this->details['dates'] ?? null : null);
    }

    /** How many values the row says changed: the list's length, or the number some actions store. */
    public function changeCount(): int
    {
        $changes = $this->changeList();

        return is_array($changes) ? count($changes) : (is_numeric($changes) ? (int) $changes : 0);
    }

    /** Login/logout/lockout/password actions are Authentication regardless of entity. */
    public function getCategoryAttribute(): string
    {
        $action = strtolower($this->action);
        foreach (['logged in', 'logged out', 'login', 'log out', 'password', 'unlock', 'locked', 'sign-in'] as $needle) {
            if (str_contains($action, $needle)) {
                return 'Authentication';
            }
        }

        return self::ENTITY_CATEGORY[$this->entity_type] ?? 'System';
    }

    /** SQL fragment that reproduces getCategoryAttribute() for filtering/aggregation. */
    public static function categoryScopeConstraints(string $category): array
    {
        $entities = array_keys(array_filter(self::ENTITY_CATEGORY, fn ($c) => $c === $category));
        $authNeedles = ['%logged in%', '%logged out%', '%login%', '%log out%', '%password%', '%unlock%', '%locked%', '%sign-in%'];

        return compact('entities', 'authNeedles');
    }
}
