<?php

namespace App\Services\StudentList;

use App\Models\AcademicYear;
use App\Models\Enrollment;
use App\Models\Guardian;
use App\Models\IssuedStudentId;
use App\Models\Section;
use App\Models\Student;
use App\Models\User;
use App\Services\AuditService;
use App\Services\ClassPlacementService;
use App\Services\SectionService;
use App\Services\StudentLeavingService;
use App\Support\PhoneNumber;
use App\Support\StudentId;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The school's student list import (C8). Upload, preview, then Import or Cancel; nothing is
 * written before Import, and Import is one transaction (a failure saves nothing).
 *
 * - **Matching by ID** (the C5 register): an ID never issued is a new student. An issued ID whose
 *   student has the same name and date of birth is that student: "updated" while enrolled,
 *   "returning" otherwise (the old record comes back as Enrolled). One of the two matching is
 *   "please check": the Registrar ticks the row to include it. Neither matching, or an ID whose
 *   record was erased, refuses the row. Existing records are only filled where empty; every
 *   difference is listed, nothing is overwritten.
 * - **Class per sheet:** an existing class of the sheet's grade in the active year (or the planned
 *   next year), or a new one created there. Placement follows Class Placement (#89): a student
 *   already in another class of the grade that year moves only with nothing recorded there; the
 *   class must have the seats.
 * - **Parents:** father first, mother second ("Father/Mother"). The first phone number goes to the
 *   father (primary contact), the second to the mother, the rest to other_phones; the e-mail to
 *   the father. Their contact details are flagged "check which parent". Records only: no sign-in.
 * - **Siblings:** rows sharing a phone number (or sharing one with a guardian already in the
 *   system) are suggested; only a ticked suggestion links them to the same guardians.
 */
class StudentListImport
{
    public const DISK = 'student_imports';

    public const PENDING_MINUTES = 60;

    public const MAX_BYTES = 10 * 1024 * 1024;

    public const MAX_CAPACITY = 60;

    /** Student fields filled from the sheet, with their labels for the differences list. */
    public const FIELDS = [
        'name' => 'Name', 'date_of_birth' => 'DOB', 'gender' => 'Gender', 'admission_date' => 'Ad. Date',
        'admission_number' => 'Ad. No', 'nationality' => 'Nationality', 'ethnicity' => 'Ethnicity',
        'last_school' => 'Last School', 'blood_type' => 'Blood Type', 'religious_background' => 'Religion',
        'denomination' => 'Denomination', 'church' => 'Church', 'baptism_date' => 'Date of Baptism',
        'nrc_number' => 'NRC No.',
    ];

    /** Fields shown as "(hidden)" in the differences list. */
    private const SECRET = ['nrc_number'];

    public function __construct(
        private StudentListReader $reader,
        private ClassPlacementService $placement,
        private SectionService $sections,
        private AuditService $audit,
        private StudentLeavingService $leavings,
    ) {}

    // ── Pending file ──────────────────────────────────────────────────────────────────────

    public function stage(UploadedFile $file, User $user): string
    {
        $this->purgeExpired();
        $token = (string) Str::uuid();
        $path = $this->path($token, $user);
        Storage::disk(self::DISK)->put($path, file_get_contents($file->getRealPath()));

        $read = $this->reader->read(Storage::disk(self::DISK)->path($path));
        if ($read['problems'] !== []) {
            Storage::disk(self::DISK)->delete($path);
            throw ValidationException::withMessages(['file' => $read['problems']]);
        }
        // The file's own name, for the "waiting to be checked" bar (usability review REG-4).
        Storage::disk(self::DISK)->put($this->namePath($token, $user), self::displayName($file->getClientOriginalName()));

        return $token;
    }

    public function cancel(string $token, User $user): void
    {
        if (Str::isUuid($token)) {
            Storage::disk(self::DISK)->delete([$this->path($token, $user), $this->namePath($token, $user)]);
        }
    }

    /**
     * The user's latest checked list that is neither imported nor cancelled and hasn't expired
     * (usability review REG-4, owner's decision 11 December 2026): the upload page offers
     * "Continue checking" or "Discard" instead of losing it silently.
     *
     * @return array{token: string, name: string, uploaded_at: Carbon, expires_at: Carbon}|null
     */
    public function pendingFor(User $user): ?array
    {
        $disk = Storage::disk(self::DISK);
        $oldest = now()->subMinutes(self::PENDING_MINUTES)->getTimestamp();
        $latest = collect($disk->files('pending'))
            ->filter(fn (string $f) => preg_match('#^pending/'.$user->id.'-([0-9a-f-]{36})\.xlsx$#', $f) === 1)
            ->map(fn (string $f) => ['file' => $f, 'at' => $disk->lastModified($f)])
            ->filter(fn (array $f) => $f['at'] >= $oldest)
            ->sortByDesc('at')->first();
        if (! $latest) {
            return null;
        }
        preg_match('#-([0-9a-f-]{36})\.xlsx$#', $latest['file'], $m);
        $name = $disk->exists($this->namePath($m[1], $user)) ? trim((string) $disk->get($this->namePath($m[1], $user))) : '';
        $uploaded = Carbon::createFromTimestamp($latest['at'])->setTimezone(config('app.timezone'));

        return ['token' => $m[1], 'name' => $name !== '' ? $name : 'the student list', 'uploaded_at' => $uploaded,
            'expires_at' => $uploaded->copy()->addMinutes(self::PENDING_MINUTES)];
    }

    /** A file name safe to show: no folders, no control characters, at most 120 characters. */
    private static function displayName(string $name): string
    {
        $name = preg_replace('/[\x00-\x1F\x7F]/u', '', basename(str_replace('\\', '/', $name))) ?? '';

        return Str::limit($name, 120, '…');
    }

    public function purgeExpired(): int
    {
        $disk = Storage::disk(self::DISK);
        $gone = 0;
        foreach ($disk->files('pending') as $file) {
            if ($disk->lastModified($file) < now()->subMinutes(self::PENDING_MINUTES)->getTimestamp()) {
                $disk->delete($file);
                $gone++;
            }
        }

        return $gone;
    }

    private function path(string $token, User $user): string
    {
        return "pending/{$user->id}-{$token}.xlsx";
    }

    private function namePath(string $token, User $user): string
    {
        return "pending/{$user->id}-{$token}.name";
    }

    private function file(string $token, User $user): string
    {
        $disk = Storage::disk(self::DISK);
        $path = $this->path($token, $user);
        if (! Str::isUuid($token) || ! $disk->exists($path)
            || $disk->lastModified($path) < now()->subMinutes(self::PENDING_MINUTES)->getTimestamp()) {
            throw ValidationException::withMessages(['file' => 'That upload has expired or was already used. Upload the file again.']);
        }

        return $disk->path($path);
    }

    // ── The plan (preview and import share it) ────────────────────────────────────────────

    /** The years a target class may be in: the active one, and planned ones. */
    public function years(): \Illuminate\Support\Collection
    {
        return AcademicYear::query()->where('is_active', true)->get()
            ->concat(AcademicYear::query()->planned()->orderBy('year_label')->get())
            ->unique('id')->values();
    }

    /**
     * Everything the import would do, without writing.
     *
     * @param  array  $choices  ['sheets' => [index => ['target' => 'section:ID'|'new:YEARID', 'letter', 'capacity']],
     *                          'confirm' => list of row keys, 'families' => list of suggestion ids]
     */
    public function plan(string $token, User $user, array $choices = []): array
    {
        return $this->planFile($this->file($token, $user), $choices);
    }

    /** The plan for a workbook at a path: what the import would do, without writing anything. */
    public function planFile(string $path, array $choices = []): array
    {
        $read = $this->reader->read($path);
        $years = $this->years();
        $confirmed = array_flip((array) ($choices['confirm'] ?? []));

        // An ID written more than once in the file refuses every row that has it.
        $byId = [];
        foreach ($read['sheets'] as $s => $sheet) {
            foreach ($sheet['rows'] as $i => $row) {
                if ($row['id'] !== null) {
                    $byId[$row['id']][] = "{$sheet['title']} row {$row['row']}";
                }
            }
        }

        $sheets = [];
        foreach ($read['sheets'] as $s => $sheet) {
            $sheet['options'] = $sheet['grade'] ? $this->classOptions($sheet['grade']->id, $years) : collect();
            $sheet['target'] = $sheet['grade'] ? $this->target($sheet, $choices['sheets'][$sheet['index']] ?? null, $years) : null;
            foreach ($sheet['rows'] as $i => &$row) {
                $row['key'] = "{$sheet['index']}:{$row['row']}";
                if ($row['id'] !== null && count($byId[$row['id']]) > 1) {
                    $row['problems'][] = 'the ID appears '.count($byId[$row['id']]).' times in the file ('.implode(', ', $byId[$row['id']]).')';
                }
                $this->match($row);
                $row['included'] = $row['problems'] === [] && ($row['status'] !== 'check' || isset($confirmed[$row['key']]));
            }
            unset($row);
            $sheets[] = $sheet;
        }

        foreach ($sheets as &$sheet) {
            $this->placeRows($sheet, $years);
        }
        unset($sheet);
        $this->checkSeats($sheets);

        $families = $this->families($sheets, array_flip((array) ($choices['families'] ?? [])));

        $count = fn (callable $f) => array_sum(array_map(fn ($s) => count(array_filter($s['rows'], $f)), $sheets));
        $totals = [
            'new' => $count(fn ($r) => $r['included'] && $r['status'] === 'new'),
            'returning' => $count(fn ($r) => $r['included'] && $r['status'] === 'returning'),
            'updated' => $count(fn ($r) => $r['included'] && $r['status'] === 'updated'),
            'check' => $count(fn ($r) => $r['problems'] === [] && $r['status'] === 'check'),
            'check_ticked' => $count(fn ($r) => $r['included'] && $r['status'] === 'check'),
            'refused' => $count(fn ($r) => $r['problems'] !== []),
            'skipped' => array_sum(array_map(fn ($s) => $s['blank'] + $s['notes'], $sheets)),
            'notes' => array_sum(array_map(fn ($s) => $s['notes'], $sheets)),
            'moves' => $count(fn ($r) => $r['included'] && $r['placement'] === 'move'),
        ];
        $blocking = array_merge($read['problems'], ...array_map(fn ($s) => array_map(fn ($p) => "{$s['title']}: {$p}", $s['problems']), $sheets));

        return [
            'sheets' => $sheets,
            'families' => $families,
            'totals' => $totals,
            'blocking' => $blocking,
            'years' => $years,
            'can_import' => $blocking === [] && $count(fn ($r) => $r['included']) > 0,
        ];
    }

    /** Existing classes of this grade in the allowed years, with their open seats. */
    private function classOptions(int $gradeLevelId, $years): \Illuminate\Support\Collection
    {
        return Section::active()->where('grade_level_id', $gradeLevelId)->whereIn('academic_year_id', $years->pluck('id'))
            ->withCount(['enrollments as active_count' => fn ($q) => $q->where('status', 'Active')])
            ->orderBy('academic_year_id')->orderBy('name')->get();
    }

    /** The chosen target for a sheet, checked; problems go on the sheet. */
    private function target(array &$sheet, ?array $choice, $years): ?array
    {
        $active = $years->firstWhere('is_active', true);
        $value = (string) ($choice['target'] ?? '');
        if ($value === '') {
            // Only one class of the grade in the active year: that one, until changed.
            $inActive = $sheet['options']->where('academic_year_id', $active?->id);
            if ($inActive->count() === 1) {
                $value = 'section:'.$inActive->first()->id;
            }
        }

        if (preg_match('/^section:(\d+)$/', $value, $m)) {
            $section = $sheet['options']->firstWhere('id', (int) $m[1]);
            if (! $section) {
                $sheet['problems'][] = 'the chosen class is not a class of grade '.$sheet['grade']->code.' in the years offered';

                return null;
            }

            return ['kind' => 'existing', 'section' => $section, 'year_id' => $section->academic_year_id,
                'label' => $section->name.' ('.$years->firstWhere('id', $section->academic_year_id)?->year_label.')',
                'open' => $section->capacity - $section->active_count];
        }
        if (preg_match('/^new:(\d+)$/', $value, $m)) {
            $year = $years->firstWhere('id', (int) $m[1]);
            $letter = strtoupper(trim((string) ($choice['letter'] ?? '')));
            $capacity = (int) ($choice['capacity'] ?? 0);
            $departmentId = $this->sections->departmentsByLevel()[$sheet['grade']->id] ?? null;
            $problems = [];
            if (! $year) {
                $problems[] = 'the new class\'s school year is not one offered';
            }
            if (! preg_match('/^[A-Z]{1,2}$/', $letter)) {
                $problems[] = 'give the new class a letter (A, B, …)';
            } elseif ($year && Section::where('academic_year_id', $year->id)->where('grade_level_id', $sheet['grade']->id)->where('letter', $letter)->exists()) {
                $problems[] = Section::buildName($sheet['grade']->name, $letter)." already exists in {$year->year_label}: choose it from the list";
            }
            if ($capacity < 1 || $capacity > self::MAX_CAPACITY) {
                $problems[] = 'give the new class a capacity from 1 to '.self::MAX_CAPACITY;
            }
            if (! $departmentId) {
                $problems[] = 'no class of this grade exists yet to take the department from: create the first one from Sections';
            }
            if ($problems !== []) {
                array_push($sheet['problems'], ...$problems);

                return null;
            }

            return ['kind' => 'new', 'section' => null, 'year_id' => $year->id, 'letter' => $letter, 'capacity' => $capacity,
                'department_id' => $departmentId, 'label' => Section::buildName($sheet['grade']->name, $letter)." (new, {$year->year_label})",
                'open' => $capacity];
        }

        $sheet['problems'][] = 'choose the class these students go into';

        return null;
    }

    /** New, updated, returning, please check or refused; with the differences to list. */
    private function match(array &$row): void
    {
        $row['status'] = 'new';
        $row['student_model'] = null;
        $row['differences'] = [];
        $row['fills'] = [];
        $row['match_note'] = null;
        if ($row['problems'] !== []) {
            $row['status'] = 'refused';

            return;
        }

        $issued = IssuedStudentId::where('key', $row['id'])->first();
        $student = $issued?->student ?? Student::whereRaw('UPPER(student_id_number) = ?', [$row['id']])->first();
        if (! $issued && ! $student) {
            return;
        }
        if (! $student || StudentId::isErased($student->student_id_number) || StudentId::normalize($student->student_id_number) !== $row['id']) {
            $row['problems'][] = 'the ID was issued before and its record was erased or given another ID; an ID is never given again';
            $row['status'] = 'refused';

            return;
        }

        $sameName = self::sameName($row['student']['name'], $student->name);
        $sameBirth = $row['student']['date_of_birth'] !== null && $student->date_of_birth?->toDateString() === $row['student']['date_of_birth'];
        if (! $sameName && ! $sameBirth) {
            $row['problems'][] = 'the ID belongs to another student (the name and date of birth both differ)';
            $row['status'] = 'refused';

            return;
        }

        $row['student_model'] = $student;
        $row['status'] = $sameName && $sameBirth ? ($student->enrollment_status === 'Enrolled' ? 'updated' : 'returning') : 'check';
        if ($row['status'] === 'check') {
            $row['match_note'] = ($sameName ? 'The name matches, the date of birth doesn\'t' : 'The date of birth matches, the name doesn\'t')
                .'. Tick to confirm it is the same student.';
            $row['check_as'] = $student->enrollment_status === 'Enrolled' ? 'updated' : 'returning';
        }
        if ($student->enrollment_status !== 'Enrolled') {
            $row['match_note'] = trim(($row['match_note'] ?? '').' Returning: '.$student->enrollment_status.' now, comes back as Enrolled.');
        }

        foreach (self::FIELDS as $field => $label) {
            $new = $row['student'][$field] ?? null;
            if ($new === null) {
                continue;
            }
            $old = $student->{$field};
            $old = $old instanceof \DateTimeInterface ? $old->format('Y-m-d') : $old;
            if ($old === null || $old === '') {
                $row['fills'][$field] = $new;
            } elseif (! self::same($field, $old, $new)) {
                $secret = in_array($field, self::SECRET, true);
                $row['differences'][] = "{$label}: record \"".($secret ? 'hidden' : $old).'", list "'.($secret ? 'hidden' : $new).'"';
            }
        }
        if (($row['father'] || $row['mother']) && $student->guardians()->exists()) {
            $row['differences'][] = 'The student already has guardians: the parents in the list are not added';
            $row['father'] = $row['mother'] = null;
            $row['phones'] = [];
            $row['email'] = null;
        }
    }

    public static function sameName(?string $a, ?string $b): bool
    {
        $n = fn ($s) => mb_strtolower(preg_replace('/\s+/u', ' ', trim((string) $s)));

        return $n($a) === $n($b);
    }

    private static function same(string $field, $old, $new): bool
    {
        return mb_strtolower(trim((string) $old)) === mb_strtolower(trim((string) $new));
    }

    /** How each included row gets into the target class: enrol, move, stay, or a problem. */
    private function placeRows(array &$sheet, $years): void
    {
        $target = $sheet['target'];
        $ids = collect($sheet['rows'])->filter(fn ($r) => $r['student_model'])->map(fn ($r) => $r['student_model']->id)->values();
        $places = $target && $ids->isNotEmpty() ? Enrollment::with('section')->whereIn('student_id', $ids)->get() : collect();
        $current = $places->filter(fn ($e) => $e->status === 'Active' && (int) $e->section->academic_year_id === (int) $target['year_id'])->keyBy('student_id');
        $blockers = [];
        foreach ($current->groupBy('section_id') as $rows) {
            $blockers += $this->placement->blockersIn($rows->first()->section, $rows->pluck('student_id'));
        }

        foreach ($sheet['rows'] as &$row) {
            $row['placement'] = null;
            $row['from'] = null;
            $row['from_id'] = null;
            if (! $target || $row['problems'] !== []) {
                continue;
            }
            $enrolment = $row['student_model'] ? $current->get($row['student_model']->id) : null;
            $row['from_id'] = $enrolment ? (int) $enrolment->section_id : null;
            if (! $enrolment && $row['student_model'] && ($problem = $this->leavings->returnProblem($row['student_model'], $target['year_id']))) {
                $row['problems'][] = $problem;
            } elseif (! $enrolment && $row['student_model'] && ($place = $this->otherPlace($places->where('student_id', $row['student_model']->id), $target['year_id'], $years))) {
                $row['problems'][] = "the student already has a place in {$place->section->name} ({$years->firstWhere('id', $place->section->academic_year_id)->year_label}), and a student has one place at a time"
                    .((int) $place->section->academic_year_id === (int) $years->firstWhere('is_active', true)?->id ? '. Import this list again after their promotion is applied, or after the new school year starts' : '');
            } elseif (! $enrolment) {
                $row['placement'] = 'enrol';
            } elseif ($target['section'] && (int) $enrolment->section_id === (int) $target['section']->id) {
                $row['placement'] = 'stay';
            } elseif ((int) $enrolment->section->grade_level_id !== (int) $sheet['grade']->id) {
                $row['problems'][] = "the student is in {$enrolment->section->name} this year, another grade";
            } elseif ($kinds = $blockers[$row['student_model']->id] ?? []) {
                $row['problems'][] = "the student has ".ClassPlacementService::describe($kinds)." in {$enrolment->section->name} this year, so can't be moved (the Class Placement rule)";
            } elseif ($earlier = $target['section'] ? $places->where('student_id', $row['student_model']->id)->firstWhere('section_id', $target['section']->id) : null) {
                $row['problems'][] = "the student has an earlier {$earlier->status} place in {$target['section']->name}, so can't be moved there from {$enrolment->section->name}";
            } else {
                $row['placement'] = 'move';
                $row['from'] = $enrolment->section->name;
            }
            if ($row['problems'] !== []) {
                $row['status'] = 'refused';
                $row['included'] = false;
                $row['placement'] = null;
            }
        }
        unset($row);
    }

    /**
     * The student's active place in another school year that is running or planned, or null. A place
     * left active in a year that is over (a student held or never promoted) doesn't count.
     */
    private function otherPlace($places, int $yearId, $years): ?Enrollment
    {
        return $places->first(fn ($e) => $e->status === 'Active' && (int) $e->section->academic_year_id !== $yearId
            && $years->contains('id', $e->section->academic_year_id));
    }

    /** Each target class must have the seats for every student this import adds to it. */
    private function checkSeats(array &$sheets): void
    {
        $needed = [];
        foreach ($sheets as $s => $sheet) {
            if (! $sheet['target']) {
                continue;
            }
            $key = $sheet['target']['section'] ? 'section:'.$sheet['target']['section']->id : "new:{$s}";
            $needed[$key]['open'] = $sheet['target']['open'];
            $needed[$key]['label'] = $sheet['target']['label'];
            $needed[$key]['sheets'][] = $s;
            $needed[$key]['count'] = ($needed[$key]['count'] ?? 0)
                + count(array_filter($sheet['rows'], fn ($r) => $r['included'] && in_array($r['placement'], ['enrol', 'move'], true)));
        }
        foreach ($needed as $n) {
            if ($n['count'] > $n['open']) {
                foreach ($n['sheets'] as $s) {
                    $sheets[$s]['problems'][] = "{$n['label']} has {$n['open']} open seat(s); this list places {$n['count']}. Choose another class or a new one";
                }
            }
        }
    }

    /**
     * Sibling suggestions: rows that share a phone number, and rows sharing one with a guardian
     * already in the system. Never applied unless ticked.
     *
     * @return list<array{id: string, kind: string, rows: list<string>, guardians: list<int>, phone_count: int, ticked: bool}>
     */
    private function families(array &$sheets, array $ticked): array
    {
        $rows = [];
        foreach ($sheets as $s => $sheet) {
            foreach ($sheet['rows'] as $i => $row) {
                if ($row['problems'] === [] && ($row['father'] || $row['mother'])) {
                    $rows[$row['key']] = ['s' => $s, 'i' => $i, 'numbers' => array_values(array_filter(array_column($row['phones'], 'number')))];
                }
            }
        }

        // In the file: rows joined through any shared number.
        $parent = array_combine(array_keys($rows), array_keys($rows));
        $find = function ($k) use (&$parent, &$find) {
            return $parent[$k] === $k ? $k : ($parent[$k] = $find($parent[$k]));
        };
        $byNumber = [];
        foreach ($rows as $key => $r) {
            foreach ($r['numbers'] as $n) {
                $byNumber[$n][] = $key;
            }
        }
        foreach ($byNumber as $keys) {
            foreach (array_slice($keys, 1) as $k) {
                $parent[$find($k)] = $find($keys[0]);
            }
        }
        $groups = [];
        foreach (array_keys($rows) as $key) {
            $groups[$find($key)][] = $key;
        }

        $out = [];
        foreach ($groups as $keys) {
            if (count($keys) < 2) {
                continue;
            }
            $id = 'f'.substr(sha1(implode('|', $keys)), 0, 12);
            $out[] = ['id' => $id, 'kind' => 'file', 'rows' => $keys, 'guardians' => [], 'ticked' => isset($ticked[$id])];
        }

        // With guardians already in the system (their phone or Viber number).
        $numbers = array_keys($byNumber);
        if ($numbers !== []) {
            $known = [];
            Guardian::query()->where(fn ($q) => $q->whereNotNull('phone')->orWhereNotNull('viber'))->select(['id', 'phone', 'viber'])
                ->chunk(500, function ($guardians) use (&$known) {
                    foreach ($guardians as $g) {
                        foreach ([$g->phone, $g->viber] as $p) {
                            if ($n = PhoneNumber::normalize($p)) {
                                $known[$n][$g->id] = true;
                            }
                        }
                    }
                });
            foreach ($rows as $key => $r) {
                $sheetRow = $sheets[$r['s']]['rows'][$r['i']];
                if ($sheetRow['student_model']) {
                    continue; // an existing student keeps their own guardians
                }
                $ids = [];
                foreach ($r['numbers'] as $n) {
                    $ids += $known[$n] ?? [];
                }
                if ($ids !== []) {
                    $ids = array_keys($ids);
                    sort($ids);
                    $id = 'g'.substr(sha1($key.'|'.implode(',', $ids)), 0, 12);
                    $out[] = ['id' => $id, 'kind' => 'existing', 'rows' => [$key], 'guardians' => $ids, 'ticked' => isset($ticked[$id])];
                }
            }
        }

        return $out;
    }

    // ── Import ────────────────────────────────────────────────────────────────────────────

    /** @return array<string, int> the counts */
    public function import(string $token, User $user, array $choices): array
    {
        $plan = $this->plan($token, $user, $choices);
        if ($plan['blocking'] !== []) {
            throw ValidationException::withMessages(['file' => $plan['blocking']]);
        }
        if (! $plan['can_import']) {
            throw ValidationException::withMessages(['file' => 'Nothing to import: every row was refused or is waiting for a tick.']);
        }

        $counts = DB::transaction(function () use ($plan, $user) {
            $this->refuseIfChanged($plan);
            $counts = ['new' => 0, 'returning' => 0, 'updated' => 0, 'moved' => 0, 'classes_created' => 0, 'guardians_created' => 0, 'families_linked' => 0];
            $sharedGuardians = []; // row key => guardian ids (ticked families)
            $familyOf = [];
            foreach ($plan['families'] as $family) {
                if ($family['ticked']) {
                    $counts['families_linked']++;
                    foreach ($family['rows'] as $key) {
                        $familyOf[$key] = $family;
                    }
                }
            }

            foreach ($plan['sheets'] as $sheet) {
                $target = $sheet['target'];
                $section = $target['section'] ? Section::whereKey($target['section']->id)->lockForUpdate()->first() : null;
                if (! $section && collect($sheet['rows'])->contains(fn ($r) => $r['included'])) {
                    $section = Section::create([
                        'academic_year_id' => $target['year_id'], 'grade_level_id' => $sheet['grade']->id, 'letter' => $target['letter'],
                        'name' => Section::buildName($sheet['grade']->name, $target['letter']),
                        'department_id' => $target['department_id'], 'capacity' => $target['capacity'],
                    ]);
                    $counts['classes_created']++;
                }
                if ($section && $section->capacity - $section->enrollments()->where('status', 'Active')->count()
                    < count(array_filter($sheet['rows'], fn ($r) => $r['included'] && in_array($r['placement'], ['enrol', 'move'], true)))) {
                    throw ValidationException::withMessages(['file' => "{$section->name} no longer has the seats. Check again."]);
                }

                foreach ($sheet['rows'] as $row) {
                    if (! $row['included']) {
                        continue;
                    }
                    $student = $this->saveStudent($row, $section, $user);
                    $status = $row['status'] === 'check' ? $row['check_as'] : $row['status'];
                    $counts[$status]++;

                    if (! $row['student_model'] || ! $student->guardians()->exists()) {
                        $family = $familyOf[$row['key']] ?? null;
                        if ($family && $family['kind'] === 'existing') {
                            $student->guardians()->syncWithoutDetaching(array_fill_keys($family['guardians'], ['is_primary' => false]));
                        } elseif ($family && isset($sharedGuardians[$family['id']])) {
                            $student->guardians()->syncWithoutDetaching($sharedGuardians[$family['id']]);
                        } else {
                            $links = $this->createParents($row, $counts);
                            $student->guardians()->syncWithoutDetaching($links);
                            if ($family && $links !== []) {
                                $sharedGuardians[$family['id']] = $links;
                            }
                        }
                    }

                    if ($row['placement'] === 'enrol') {
                        Enrollment::updateOrCreate(['student_id' => $student->id, 'section_id' => $section->id], ['status' => 'Active']);
                    } elseif ($row['placement'] === 'move') {
                        Enrollment::where('student_id', $student->id)->where('status', 'Active')
                            ->whereHas('section', fn ($q) => $q->where('academic_year_id', $section->academic_year_id))
                            ->update(['section_id' => $section->id]);
                        $counts['moved']++;
                    }
                }
            }

            $this->audit->log($user, 'Imported student list', 'Student', null, [
                'role' => $user->getRoleNames()->first(),
                'new' => $counts['new'], 'returning' => $counts['returning'], 'updated' => $counts['updated'],
                'moved' => $counts['moved'], 'refused_rows' => $plan['totals']['refused'],
                'unconfirmed_rows' => $plan['totals']['check'] - $plan['totals']['check_ticked'],
                'skipped_rows' => $plan['totals']['skipped'], 'classes_created' => $counts['classes_created'],
                'guardians_created' => $counts['guardians_created'], 'families_linked' => $counts['families_linked'],
            ]);

            return $counts;
        }, AuditService::ATTEMPTS);

        $this->cancel($token, $user);

        return $counts;
    }

    /**
     * The preview's facts, read again with the students locked: status, class that year, nothing
     * recorded for a student who moves, and no finished or other place for one who gets a place. If
     * someone changed one meanwhile, nothing is imported.
     */
    private function refuseIfChanged(array $plan): void
    {
        $rows = collect($plan['sheets'])->flatMap(fn ($sheet) => collect($sheet['rows'])
            ->filter(fn ($r) => $r['included'] && $r['student_model'])->map(fn ($r) => $r + ['year_id' => $sheet['target']['year_id']]));
        $students = Student::lockForPlacement($rows->map(fn ($r) => $r['student_model']->id));
        $places = Enrollment::with('section')->whereIn('student_id', $students->keys())->whereIn('status', ['Active', 'Completed'])->orderBy('id')->lockForUpdate()->get()
            ->groupBy('student_id');
        $years = $this->years();

        $moved = $rows->filter(function ($r) use ($students, $places, $years) {
            $id = $r['student_model']->id;
            $own = $places->get($id, collect());
            $thatYear = $own->filter(fn ($e) => (int) $e->section->academic_year_id === (int) $r['year_id']);
            $place = $thatYear->where('status', 'Active')->last();

            return $students->get($id)?->enrollment_status !== $r['student_model']->enrollment_status
                || ($place ? (int) $place->section_id : null) !== $r['from_id']
                || ($r['placement'] === 'enrol' && ($thatYear->contains('status', 'Completed') || $this->otherPlace($own, (int) $r['year_id'], $years)))
                || ($r['placement'] === 'move' && $this->placement->blockersIn($place->section, [$id])[$id] !== []);
        });
        if ($moved->isNotEmpty()) {
            throw ValidationException::withMessages(['file' => 'Nothing was imported: '.$moved->map(fn ($r) => $r['student_model']->name)->implode(', ')
                .' changed while the list was being imported. Check the list again.']);
        }
    }

    private function saveStudent(array $row, Section $section, User $user): Student
    {
        $fields = array_intersect_key($row['student'], self::FIELDS);
        if (! $row['student_model']) {
            return Student::create(array_filter($fields, fn ($v) => $v !== null) + [
                'student_id_number' => $row['id'],
                'admission_date' => $fields['admission_date'] ?? now()->toDateString(),
                'department_id' => $section->department_id,
                'enrollment_status' => 'Enrolled',
            ]);
        }

        $student = $row['student_model']->fresh();
        foreach ($row['fills'] as $field => $value) {
            if (blank($student->{$field})) {
                $student->{$field} = $value;
            }
        }
        if ($student->enrollment_status !== 'Enrolled') {
            $student->enrollment_status = 'Enrolled';
            $student->department_id = $section->department_id;
            $this->leavings->returned($user, $student, $section->academic_year_id);
        }
        $student->save();

        return $student;
    }

    /**
     * Father (first, primary contact) and mother from the row. First number to the father, second
     * to the mother, the rest in other_phones; the e-mail to the father. Each is flagged "check
     * which parent". With one parent only, they get the first number and the rest go to
     * other_phones.
     *
     * @return array<int, array{is_primary: bool}>
     */
    private function createParents(array $row, array &$counts): array
    {
        $parents = array_values(array_filter([
            $row['father'] ? $row['father'] + ['relationship' => 'Father'] : null,
            $row['mother'] ? $row['mother'] + ['relationship' => 'Mother'] : null,
        ]));
        if ($parents === []) {
            return [];
        }

        $valid = array_values(array_filter($row['phones'], fn ($p) => $p['number'] !== null));
        $invalid = array_values(array_filter($row['phones'], fn ($p) => $p['number'] === null));
        $own = array_slice($valid, 0, count($parents));
        $rest = array_merge(array_slice($valid, count($parents)), $invalid);
        $restText = implode(', ', array_map(fn ($p) => ($p['number'] ?? $p['written']).($p['label'] ? " ({$p['label']})" : ''), $rest)) ?: null;

        $links = [];
        foreach ($parents as $n => $parent) {
            $phone = $own[$n] ?? null;
            $isPrimary = $n === 0;
            $guardian = Guardian::create([
                'name' => $parent['name'],
                'relationship' => $parent['relationship'],
                'occupation' => $parent['occupation'],
                'address' => $row['address'],
                'phone' => $phone['number'] ?? null,
                'viber' => ($phone['viber'] ?? false) ? $phone['number'] : null,
                'contact_email' => $isPrimary ? $row['email'] : null,
                'other_phones' => $isPrimary ? $restText : null,
                'contact_to_check' => $phone !== null || ($isPrimary && ($row['email'] || $restText)),
            ]);
            $counts['guardians_created']++;
            $links[$guardian->id] = ['is_primary' => $isPrimary];
        }

        return $links;
    }
}
