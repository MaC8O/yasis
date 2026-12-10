<?php

namespace App\Services\Dhsc;

use App\Exceptions\ActionRefused;
use App\Models\AcademicYear;
use App\Models\DhscResult;
use App\Models\Enrollment;
use App\Models\Section;
use App\Models\Student;
use App\Models\StudentTrack;
use App\Models\SubjectOffering;
use App\Models\User;
use App\Services\AuditService;
use App\Services\DhscResultService;
use App\Services\ResultService;
use App\Services\StudentList\StudentListImport;
use App\Support\StudentId;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;

/**
 * DHSC results from a file (PR B), for the Registrar: the template ISMS makes for the active
 * year's Grade 10 students, the filled file read by a {@see DhscResultReader}, a preview, then
 * Save. Nothing is saved before Save; Save goes through DhscResultService::save() for each
 * student (its checks, its calculation and its per-student audit entry), all in one transaction,
 * with one summary audit entry for the upload.
 *
 * The preview lists the students matched, rows refused (unknown ID, a student not in Grade 10
 * this year, a mark that isn't 0 to 100, a missing mark, a mark for a subject the student doesn't
 * take, no track), rows left blank, Grade 10 students missing from the file, and results already
 * entered: a different one is shown as a change and replaced only when ticked.
 */
class DhscResultUpload
{
    public const DISK = 'dhsc_results';

    public const PENDING_MINUTES = 60;

    public const MAX_BYTES = 5 * 1024 * 1024;

    public function __construct(
        private DhscResultService $dhsc,
        private ResultService $results,
        private AuditService $audit,
        private IsmsTemplateReader $templateReader,
    ) {}

    /** The readers tried in turn. MYUM's own format goes here when it is known. */
    private function readers(): array
    {
        return [$this->templateReader];
    }

    public function year(): ?AcademicYear
    {
        return AcademicYear::where('is_active', true)->first();
    }

    /**
     * The year's Grade 10 students (classes with a point-total scheme), by student ID: their
     * class, their track and the subjects MYUM marks for them (empty without a track).
     *
     * @return Collection<string, array{student: Student, section: Section, track: ?string, subjects: Collection<int, SubjectOffering>}>
     */
    public function roster(AcademicYear $year): Collection
    {
        $roster = collect();
        foreach ($this->dhsc->sections($year) as $section) {
            $ids = Enrollment::where('section_id', $section->id)->where('status', '!=', 'Withdrawn')->pluck('student_id');
            $tracks = StudentTrack::where('academic_year_id', $year->id)->whereIn('student_id', $ids)->pluck('track', 'student_id');
            foreach (Student::whereIn('id', $ids)->orderBy('name')->get() as $student) {
                $roster->put(StudentId::normalize($student->student_id_number), [
                    'student' => $student, 'section' => $section, 'track' => $tracks[$student->id] ?? null,
                    'subjects' => $this->dhsc->subjectsFor($section, $student),
                ]);
            }
        }

        return $roster;
    }

    /** Every subject MYUM marks in the year's Grade 10 classes (compulsory and both tracks), in report order. */
    public function subjectColumns(AcademicYear $year): Collection
    {
        return $this->dhsc->sections($year)->pluck('grade_level_id')->unique()
            ->flatMap(fn ($levelId) => $this->results->curriculum($levelId)->filter(fn (SubjectOffering $o) => $o->counts_in_result
                && $o->grading_mode !== 'completion' && ($o->track !== null || $o->is_compulsory)))
            ->unique('subject_id')->sortBy('sort_order')->values();
    }

    // ── The template ─────────────────────────────────────────────────────────────────────────

    /** The template for the year: one row per Grade 10 student, ID and name filled in, a column per DHSC subject. */
    public function template(AcademicYear $year): Spreadsheet
    {
        $roster = $this->roster($year)->sortBy([fn ($a, $b) => strnatcmp($a['section']->name, $b['section']->name), fn ($a, $b) => strcmp($a['student']->name, $b['student']->name)]);
        $subjects = $this->subjectColumns($year);

        $book = new Spreadsheet;
        $book->getProperties()->setCreator('ISMS')->setTitle("DHSC results {$year->year_label}")
            ->setSubject(IsmsTemplateReader::SUBJECT)->setKeywords("year:{$year->id}");
        $sheet = $book->getActiveSheet();
        $sheet->setTitle('DHSC results');

        $keys = array_merge(['student_id', 'name', 'class', 'track'], $subjects->map(fn ($o) => 'subject:'.$o->subject_id)->all(), ['class_label', 'reason']);
        $headings = array_merge(['Student ID', 'Name', 'Class', 'Track'], $subjects->pluck('report_label')->all(), ['Class printed by MYUM (only if different)', 'Reason for that class']);
        $last = $this->column(count($keys));

        $sheet->setCellValue('A1', "DHSC results, {$year->year_label}. Enter MYUM's mark (0 to 100) for each subject. Grey cells are subjects the student doesn't take: leave them empty. Don't change the Student ID column. Made by ISMS on ".now()->format('j M Y').'.');
        $sheet->mergeCells("A1:{$last}1");
        $sheet->getStyle('A1')->getAlignment()->setWrapText(true);
        $sheet->getRowDimension(1)->setRowHeight(45);
        foreach ($headings as $i => $heading) {
            $sheet->setCellValue($this->column($i + 1).'2', $heading);
            $sheet->setCellValue($this->column($i + 1).IsmsTemplateReader::KEY_ROW, $keys[$i]);
        }
        $sheet->getStyle("A2:{$last}2")->getFont()->setBold(true);
        $sheet->getStyle("A2:{$last}2")->getAlignment()->setWrapText(true);
        $sheet->getRowDimension(IsmsTemplateReader::KEY_ROW)->setVisible(false);
        $sheet->freezePane('C'.IsmsTemplateReader::FIRST_ROW);

        $r = IsmsTemplateReader::FIRST_ROW;
        foreach ($roster as $entry) {
            $sheet->setCellValueExplicit("A{$r}", $entry['student']->student_id_number, DataType::TYPE_STRING);
            $sheet->setCellValue("B{$r}", $entry['student']->name);
            $sheet->setCellValue("C{$r}", $entry['section']->name);
            $sheet->setCellValue("D{$r}", $entry['track'] ? ucfirst($entry['track']) : 'Not set: set it on Tracks first');
            $taken = $entry['subjects']->pluck('subject_id')->all();
            foreach ($subjects as $i => $o) {
                $cell = $this->column($i + 5).$r;
                if (in_array($o->subject_id, $taken, true)) {
                    $v = $sheet->getCell($cell)->getDataValidation();
                    $v->setType(DataValidation::TYPE_DECIMAL)->setOperator(DataValidation::OPERATOR_BETWEEN)
                        ->setFormula1('0')->setFormula2('100')->setAllowBlank(true)->setShowErrorMessage(true)
                        ->setErrorTitle('Mark')->setError('A mark from 0 to 100.');
                } else {
                    $sheet->getStyle($cell)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('D9D9D9');
                }
            }
            $r++;
        }

        $sheet->getColumnDimension('A')->setWidth(16);
        $sheet->getColumnDimension('B')->setWidth(28);
        $sheet->getColumnDimension('C')->setWidth(14);
        $sheet->getColumnDimension('D')->setWidth(12);
        foreach ($subjects as $i => $o) {
            $sheet->getColumnDimension($this->column($i + 5))->setWidth(12);
        }
        $sheet->getColumnDimension($this->column(count($keys) - 1))->setWidth(22);
        $sheet->getColumnDimension($last)->setWidth(30);

        return $book;
    }

    private function column(int $n): string
    {
        return Coordinate::stringFromColumnIndex($n);
    }

    // ── The pending file ─────────────────────────────────────────────────────────────────────

    /** Keep the upload for the preview; a file no reader recognises, or with problems, is refused here. */
    public function stage(UploadedFile $file, User $user): string
    {
        $this->purgeExpired();
        $token = (string) Str::uuid();
        $path = $this->path($token, $user);
        Storage::disk(self::DISK)->put($path, file_get_contents($file->getRealPath()));

        try {
            $this->read(Storage::disk(self::DISK)->path($path));
        } catch (ValidationException $e) {
            Storage::disk(self::DISK)->delete($path);
            throw $e;
        }

        return $token;
    }

    public function cancel(string $token, User $user): void
    {
        if (Str::isUuid($token)) {
            Storage::disk(self::DISK)->delete($this->path($token, $user));
        }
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

    /** @return array{reader: DhscResultReader, read: array} */
    private function read(string $path): array
    {
        foreach ($this->readers() as $reader) {
            if ($reader->recognises($path)) {
                $read = $reader->read($path);
                if ($read['problems'] !== []) {
                    throw ValidationException::withMessages(['file' => $read['problems']]);
                }
                $year = $this->year();
                if (! $year || ($read['year_id'] !== null && $read['year_id'] !== $year->id)) {
                    $label = AcademicYear::whereKey($read['year_id'])->value('year_label') ?? 'another year';
                    throw ValidationException::withMessages(['file' => "This template is for {$label}, not {$year?->year_label}. Download this year's template."]);
                }

                return ['reader' => $reader, 'read' => $read];
            }
        }

        throw ValidationException::withMessages(['file' => "This isn't the DHSC results template from ISMS. Download the template on this page, fill it in and upload it."]);
    }

    // ── The preview (Save works it out again) ────────────────────────────────────────────────

    /**
     * @param  list<int>  $overwrite  student ids whose existing result may be replaced
     * @return array{token: string, reader: string, year: AcademicYear, rows: list<array>, missing: Collection, counts: array<string, int>, sha256: string}
     */
    public function plan(string $token, User $user, array $overwrite = []): array
    {
        $path = $this->file($token, $user);
        ['reader' => $reader, 'read' => $read] = $this->read($path);
        $year = $this->year();
        $roster = $this->roster($year);
        $labels = $this->subjectColumns($year)->pluck('report_label', 'subject_id');
        $existing = DhscResult::with('subjects')->where('academic_year_id', $year->id)->get()->keyBy('student_id');

        $rows = [];
        $seen = [];
        foreach ($read['rows'] as $raw) {
            $row = ['row' => $raw['row'], 'id' => $raw['id'], 'name' => $raw['name'], 'status' => 'refused', 'problems' => [], 'warnings' => [],
                'student' => null, 'section' => null, 'marks' => [], 'class_label' => $raw['class_label'], 'reason' => $raw['reason'],
                'before' => null, 'after' => null, 'summary' => null, 'ticked' => false];
            $id = $raw['id'] !== null ? StudentId::normalize($raw['id']) : null;
            $entry = $id !== null ? $roster->get($id) : null;

            if ($id === null) {
                $row['problems'][] = 'no student ID';
            } elseif (isset($seen[$id])) {
                $row['problems'][] = "the same student ID as row {$seen[$id]}";
            } elseif (! $entry) {
                $row['problems'][] = Student::where('student_id_number', $id)->exists()
                    ? "{$id} is not a Grade 10 student of {$year->year_label}"
                    : "{$id} is not a student ID in ISMS";
            }
            if ($id !== null && ! isset($seen[$id])) {
                $seen[$id] = $raw['row'];
            }
            if ($row['problems'] !== []) {
                $rows[] = $row;

                continue;
            }

            $student = $entry['student'];
            $row['student'] = $student;
            $row['section'] = $entry['section'];
            if ($raw['name'] !== null && ! StudentListImport::sameName($raw['name'], $student->name)) {
                $row['warnings'][] = "the name in the file is \"{$raw['name']}\"; ISMS has {$student->name} for this ID";
            }

            $taken = $entry['subjects']->pluck('subject_id')->all();
            // Blank: nothing entered for the student at all (a mark in a grey cell is a problem, below).
            $filled = array_filter($raw['marks'], fn ($v) => $v !== null);
            if ($filled === [] && $raw['class_label'] === null && $raw['reason'] === null) {
                $row['status'] = 'blank';
                $rows[] = $row;

                continue;
            }
            if ($taken === []) {
                $row['problems'][] = "{$student->name} has no track (science or arts), so it isn't known which subjects MYUM marked. Set it on Tracks, then download the template again";
            }
            foreach ($raw['marks'] as $subjectId => $value) {
                $label = $labels[$subjectId] ?? 'a subject column';
                if (! in_array($subjectId, $taken, true)) {
                    if ($value !== null && $taken !== []) {
                        $row['problems'][] = "a mark for {$label}, which {$student->name} doesn't take";
                    }

                    continue;
                }
                if ($value === null) {
                    $row['problems'][] = "no mark for {$label}";
                } elseif (! is_numeric($value)) {
                    $row['problems'][] = "{$label}: \"{$value}\" is not a mark";
                } elseif ((float) $value < 0 || (float) $value > 100) {
                    $row['problems'][] = "{$label}: {$value} is out of range (0 to 100)";
                } else {
                    $row['marks'][$subjectId] = $value;
                }
            }
            foreach ($taken as $subjectId) {
                if (! array_key_exists($subjectId, $raw['marks'])) {
                    $row['problems'][] = 'no column for '.($labels[$subjectId] ?? 'one of the subjects').': download the template again';
                }
            }
            if ($row['problems'] === []) {
                try {
                    $computed = $this->dhsc->compute($entry['section'], $student, $row['marks'], $raw['class_label'], $raw['reason']);
                    $row['after'] = $this->dhsc->describeComputed($computed);
                    $row['summary'] = $row['after']['total'].' points · '.$row['after']['class'].($row['after']['passed'] ? ', pass' : ', fail');
                } catch (ActionRefused $e) {
                    $row['problems'][] = rtrim($e->getMessage(), '.');
                }
            }
            if ($row['problems'] !== []) {
                $rows[] = $row;

                continue;
            }

            $saved = $existing->get($student->id);
            if (! $saved) {
                $row['status'] = 'new';
            } else {
                $row['before'] = $this->dhsc->describeSaved($saved);
                $row['status'] = $row['before'] == $row['after'] ? 'unchanged' : 'change';
                $row['ticked'] = $row['status'] === 'change' && in_array($student->id, $overwrite, true);
            }
            $rows[] = $row;
        }

        $inFile = collect($rows)->pluck('id')->filter()->map(fn ($id) => StudentId::normalize($id))->flip();
        $missing = $roster->reject(fn ($entry, $id) => $inFile->has($id))->values();
        $statuses = collect($rows)->countBy('status');

        return [
            'token' => $token, 'reader' => $reader->name(), 'year' => $year, 'rows' => $rows, 'missing' => $missing,
            'sha256' => hash_file('sha256', $path),
            'counts' => [
                'new' => $statuses['new'] ?? 0, 'change' => $statuses['change'] ?? 0, 'unchanged' => $statuses['unchanged'] ?? 0,
                'blank' => $statuses['blank'] ?? 0, 'refused' => $statuses['refused'] ?? 0, 'missing' => $missing->count(),
                'ticked' => collect($rows)->where('ticked', true)->count(),
            ],
        ];
    }

    /**
     * Save the new results and the ticked changes, in one transaction. Refused, blank, unchanged
     * and unticked rows are left as they are.
     *
     * @param  list<int>  $overwrite
     * @return array<string, int> the counts
     */
    public function save(string $token, User $user, array $overwrite): array
    {
        $plan = $this->plan($token, $user, $overwrite);
        $toSave = collect($plan['rows'])->filter(fn ($row) => $row['status'] === 'new' || ($row['status'] === 'change' && $row['ticked']));
        if ($toSave->isEmpty()) {
            throw ValidationException::withMessages(['file' => 'Nothing to save: no new results, and no change ticked.']);
        }

        DB::transaction(function () use ($toSave, $plan, $user) {
            foreach ($toSave as $row) {
                $this->dhsc->save($row['section'], $row['student'], $row['marks'], $row['class_label'], $row['reason'], $user);
            }
            $c = $plan['counts'];
            $this->audit->log($user, 'Uploaded DHSC results', 'AcademicYear', $plan['year']->id, [
                'format' => $plan['reader'], 'file_sha256' => $plan['sha256'],
                'saved_new' => $c['new'], 'changed' => $c['ticked'], 'changes_not_ticked' => $c['change'] - $c['ticked'],
                'unchanged' => $c['unchanged'], 'refused' => $c['refused'], 'blank' => $c['blank'], 'missing_from_file' => $c['missing'],
            ]);
        });
        $this->cancel($token, $user);

        return $plan['counts'];
    }
}
