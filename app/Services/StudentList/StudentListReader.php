<?php

namespace App\Services\StudentList;

use App\Models\GradeLevel;
use App\Support\Admissions\ApplicationForm;
use App\Support\PhoneNumber;
use App\Support\StudentId;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Throwable;

/**
 * Reads the school's student list (C8): one sheet per grade, named like "G. 2", the headings in
 * row 2 and one student per row below. Blank rows and note rows (no ID and no name, such as the
 * merged "Ad = Admission" cell) are skipped. It only reads: nothing is written anywhere, and no
 * value is logged. Problems name the row and the column, never a person's details.
 *
 * A sheet with a missing, unknown or repeated heading, or a name that doesn't give a grade, is
 * not read at all (no guessing). A row with a problem is refused on its own; a warning keeps the
 * row and says what was left out.
 */
class StudentListReader
{
    public const HEADING_ROW = 2;

    public const MAX_SHEETS = 30;

    public const MAX_ROWS = 3000;

    /** Normalised heading => field. Both spellings of "Last School Attended" are accepted. */
    public const HEADINGS = [
        'adno' => 'admission_number',
        'addate' => 'admission_date',
        '#' => 'number',
        'nameofstudents' => 'name',
        'id' => 'id',
        'dob' => 'date_of_birth',
        'nationalityethnicity' => 'nationality',
        'gender' => 'gender',
        'lastschoolattanded' => 'last_school',
        'lastschoolattended' => 'last_school',
        'bloodtype' => 'blood_type',
        'grade' => 'grade',
        'religion' => 'religion',
        'dateofbaptismsda' => 'baptism_date',
        'nrcno' => 'nrc_number',
        'parentname' => 'parents',
        'occupation' => 'occupations',
        'address' => 'address',
        'phono' => 'phones',
        'email' => 'email',
    ];

    /** How each field's heading is written in the school's list, for messages. */
    public const LABELS = [
        'admission_number' => 'Ad. No', 'admission_date' => 'Ad. Date', 'number' => '#', 'name' => 'Name of Students',
        'id' => 'ID', 'date_of_birth' => 'DOB', 'nationality' => 'Nationality/Ethnicity', 'gender' => 'Gender',
        'last_school' => 'Last School Attended', 'blood_type' => 'Blood Type', 'grade' => 'Grade', 'religion' => 'Religion',
        'baptism_date' => 'Date of Baptism/SDA', 'nrc_number' => 'NRC No.', 'parents' => 'Parent Name',
        'occupations' => 'Occupation', 'address' => 'Address', 'phones' => 'Pho.no', 'email' => 'Email',
    ];

    /**
     * @return array{problems: list<string>, sheets: list<array>}
     */
    public function read(string $path): array
    {
        try {
            $reader = IOFactory::createReader('Xlsx');
            $reader->setReadDataOnly(true);
            $book = $reader->load($path);
        } catch (Throwable) {
            return ['problems' => ['The file could not be read as an Excel workbook (.xlsx).'], 'sheets' => []];
        }
        if ($book->getSheetCount() > self::MAX_SHEETS) {
            return ['problems' => ['The workbook has more than '.self::MAX_SHEETS.' sheets.'], 'sheets' => []];
        }

        $sheets = [];
        foreach ($book->getWorksheetIterator() as $i => $sheet) {
            $sheets[] = $this->readSheet($sheet, $i);
        }
        $book->disconnectWorksheets();

        return ['problems' => $sheets === [] ? ['The workbook has no sheets.'] : [], 'sheets' => $sheets];
    }

    private function readSheet(Worksheet $sheet, int $index): array
    {
        $out = ['index' => $index, 'title' => $sheet->getTitle(), 'grade' => null, 'problems' => [], 'rows' => [], 'blank' => 0, 'notes' => 0];

        // The grade comes from the sheet's name: "G. 2", "G.2", "G 10", "G. KG1", "Grade 2".
        if (preg_match('/^\s*G(?:rade)?\s*\.?\s*([A-Za-z0-9]+)\s*$/i', $out['title'], $m)) {
            $out['grade'] = GradeLevel::where('code', strtoupper($m[1]))->first();
        }
        if (! $out['grade']) {
            $out['problems'][] = "The sheet name \"{$out['title']}\" doesn't name a grade (write it like \"G. 2\").";

            return $out;
        }

        $lastRow = $sheet->getHighestDataRow();
        if ($lastRow > self::MAX_ROWS) {
            $out['problems'][] = 'The sheet has more than '.self::MAX_ROWS.' rows.';

            return $out;
        }

        $columns = $this->headings($sheet, $out['problems']);
        if ($out['problems'] !== []) {
            return $out;
        }

        for ($r = self::HEADING_ROW + 1; $r <= $lastRow; $r++) {
            $raw = [];
            foreach ($columns as $column => $field) {
                $raw[$field] = $this->text($sheet->getCell($column.$r)->getValue());
            }
            $filled = array_filter($raw, fn ($v) => $v !== null);
            if ($filled === []) {
                // Empty (or only "-") under the headings: a note when something is written
                // elsewhere on the row (the merged "Ad = Admission" cell is in column A), else blank.
                $note = false;
                foreach ($sheet->getRowIterator($r, $r)->current()->getCellIterator('A', $sheet->getHighestDataColumn($r)) as $cell) {
                    if ($this->text($cell->getValue()) !== null) {
                        $note = true;
                        break;
                    }
                }
                $note ? $out['notes']++ : $out['blank']++;

                continue;
            }
            if ($raw['id'] === null && $raw['name'] === null) {
                // A note row, such as the merged "Ad = Admission" cell.
                $out['notes']++;

                continue;
            }
            $out['rows'][] = $this->readRow($r, $raw, $out['grade']);
        }

        return $out;
    }

    /** Column letter => field, from row 2. Any missing, unknown or repeated heading is a problem. */
    private function headings(Worksheet $sheet, array &$problems): array
    {
        $columns = [];
        $seen = [];
        $lastColumn = $sheet->getHighestDataColumn(self::HEADING_ROW);
        foreach ($sheet->getRowIterator(self::HEADING_ROW, self::HEADING_ROW)->current()->getCellIterator('A', $lastColumn) as $cell) {
            $heading = trim((string) $cell->getValue());
            if ($heading === '') {
                continue;
            }
            $key = $heading === '#' ? '#' : preg_replace('/[^a-z0-9]/', '', strtolower($heading));
            $field = self::HEADINGS[$key] ?? null;
            if ($field === null) {
                $problems[] = "Unknown heading \"{$heading}\" in column {$cell->getColumn()}, row ".self::HEADING_ROW.'.';

                continue;
            }
            if (isset($seen[$field])) {
                $problems[] = "The heading \"{$heading}\" appears twice (columns {$seen[$field]} and {$cell->getColumn()}).";

                continue;
            }
            $seen[$field] = $cell->getColumn();
            $columns[$cell->getColumn()] = $field;
        }

        $missing = array_diff(array_unique(array_values(self::HEADINGS)), array_keys($seen));
        if ($columns === []) {
            $problems[] = 'Row '.self::HEADING_ROW.' has no headings. The headings go in row '.self::HEADING_ROW.', the students below.';
        } elseif ($missing !== []) {
            $problems[] = 'Missing heading(s) in row '.self::HEADING_ROW.': '.implode(', ', array_map(fn ($f) => '"'.self::LABELS[$f].'"', $missing)).'.';
        }

        return $columns;
    }

    /** One student row: fields, parents, phones; problems refuse the row, warnings keep it. */
    private function readRow(int $r, array $raw, GradeLevel $grade): array
    {
        $problems = [];
        $warnings = [];
        $student = [];

        if ($raw['id'] === null) {
            $problems[] = 'no student ID';
        }
        if ($raw['name'] === null) {
            $problems[] = 'no name';
        }
        $id = $raw['id'] !== null ? StudentId::normalize($raw['id']) : null;
        if ($id !== null) {
            if (StudentId::isErased($id)) {
                $problems[] = 'the ID is an erased record\'s placeholder';
            } elseif ($warning = StudentId::formatWarning($raw['id'])) {
                $warnings[] = $warning;
            }
        }

        $student['name'] = $raw['name'];
        $student['admission_number'] = $raw['admission_number'];
        foreach (['date_of_birth', 'admission_date', 'baptism_date'] as $field) {
            $student[$field] = $this->date($raw[$field], self::LABELS[$field], $problems);
        }

        if ($raw['grade'] !== null && strcasecmp($raw['grade'], $grade->code) !== 0) {
            $problems[] = "the Grade column says {$raw['grade']}, but the sheet is grade {$grade->code}";
        }

        $student['gender'] = match (strtoupper((string) $raw['gender'])) {
            'M', 'MALE' => 'Male',
            'F', 'FEMALE' => 'Female',
            default => null,
        };
        if ($raw['gender'] !== null && $student['gender'] === null) {
            $warnings[] = 'Gender is not M or F: left empty';
        }

        [$student['nationality'], $student['ethnicity']] = $this->split($raw['nationality']);
        $student['last_school'] = $raw['last_school'];

        $student['blood_type'] = null;
        if ($raw['blood_type'] !== null) {
            $blood = strtoupper(preg_replace('/\s+/', '', $raw['blood_type']));
            if (preg_match('/^(AB|A|B|O)([+-]|POS|NEG)?$/', $blood, $m) && in_array($m[1], ApplicationForm::BLOOD_TYPES, true)) {
                $student['blood_type'] = $m[1];
                if (! empty($m[2])) {
                    $warnings[] = 'Blood Type: only the group is kept (A, B, AB or O)';
                }
            } else {
                $warnings[] = 'Blood Type is not A, B, AB or O: left empty';
            }
        }

        // Religion with the church in brackets: "SDA(YCC)", "SDA (YCC)".
        $student['religious_background'] = $student['denomination'] = $student['church'] = null;
        if ($raw['religion'] !== null) {
            preg_match('/^\s*([^()]*?)\s*(?:\((.*)\))?\s*$/u', $raw['religion'], $m);
            $religion = trim($m[1] ?? '') ?: null;
            $student['church'] = isset($m[2]) && trim($m[2]) !== '' ? trim($m[2]) : null;
            if ($religion !== null && preg_match('/^(sda|s\.d\.a\.?|seventh[- ]day adventists?)$/i', $religion)) {
                $student['religious_background'] = 'Christian';
                $student['denomination'] = ApplicationForm::SDA;
            } else {
                $student['religious_background'] = $religion;
            }
        }
        $student['nrc_number'] = $raw['nrc_number'];

        // "Father/Mother" in Parent Name and in Occupation.
        [$fatherName, $motherName] = $this->split($raw['parents']);
        if ($raw['parents'] !== null && ! str_contains($raw['parents'], '/')) {
            $warnings[] = 'Parent Name has no "/": taken as the father';
        }
        [$fatherJob, $motherJob] = $this->split($raw['occupations']);

        $phones = $this->phones($raw['phones'], $warnings);

        $email = null;
        if ($raw['email'] !== null) {
            if (filter_var($raw['email'], FILTER_VALIDATE_EMAIL)) {
                $email = strtolower($raw['email']);
            } else {
                $warnings[] = 'Email is not a valid address: left empty';
            }
        }
        if ($fatherName === null && $motherName === null && ($phones !== [] || $email !== null)) {
            $warnings[] = 'phones or e-mail without a parent name: not stored';
        }

        return [
            'row' => $r,
            'id' => $id,
            'id_written' => $raw['id'],
            'problems' => $problems,
            'warnings' => $warnings,
            'student' => $student,
            'father' => $fatherName === null ? null : ['name' => $fatherName, 'occupation' => $fatherJob],
            'mother' => $motherName === null ? null : ['name' => $motherName, 'occupation' => $motherJob],
            'address' => $raw['address'],
            'phones' => $phones,
            'email' => $email,
        ];
    }

    /**
     * Every phone number in the cell with its label: "09-123456789 (V), 09-987654321",
     * "09-1234567 (V, Tel)/09-7654321". (V) means Viber. Valid numbers are normalised the same way
     * as phone logins; anything else is kept as written, for other_phones.
     *
     * @return list<array{number: ?string, written: string, viber: bool, label: ?string}>
     */
    private function phones(?string $cell, array &$warnings): array
    {
        if ($cell === null) {
            return [];
        }
        preg_match_all('/(\+?\d[\d\s\-.]*\d)\s*(?:\(([^)]*)\))?/u', $cell, $matches, PREG_SET_ORDER);
        $phones = [];
        $seen = [];
        foreach ($matches as $m) {
            $written = trim($m[1]);
            $label = isset($m[2]) && trim($m[2]) !== '' ? trim($m[2]) : null;
            $number = PhoneNumber::isValidLogin($written) ? PhoneNumber::normalize($written) : null;
            if ($number === null) {
                $warnings[] = 'Pho.no: a number that is not a valid phone number is kept in other phones as written';
            } elseif (isset($seen[$number])) {
                continue;
            } else {
                $seen[$number] = true;
            }
            $phones[] = [
                'number' => $number,
                'written' => $written,
                'viber' => $label !== null && preg_match('/(^|[^a-z])v(iber)?([^a-z]|$)/i', $label) === 1,
                'label' => $label,
            ];
        }
        if ($phones === []) {
            $warnings[] = 'Pho.no has no phone number in it: left empty';
        }

        return $phones;
    }

    /** "a/b" => [a, b]; "a" => [a, null]; "-" or blank parts are null. */
    private function split(?string $value): array
    {
        if ($value === null) {
            return [null, null];
        }
        $parts = array_map(fn ($p) => $this->text($p), explode('/', $value, 2));

        return [$parts[0] ?? null, $parts[1] ?? null];
    }

    /**
     * d.m.yyyy text, with or without leading zeros (4.6.2026, 04.06.2026), or an Excel date.
     * An impossible date refuses the row.
     */
    private function date(?string $value, string $label, array &$problems): ?string
    {
        if ($value === null) {
            return null;
        }
        if (preg_match('/^\d+(\.0+)?$/', $value) && (int) $value > 0 && (int) $value < 2958466) {
            $date = ExcelDate::excelToDateTimeObject((int) $value);
            $result = $date->format('Y-m-d');
        } elseif (preg_match('/^(\d{1,2})[.\/-](\d{1,2})[.\/-](\d{4})$/', $value, $m) && checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
            $result = sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
        } else {
            $problems[] = "{$label} is not a real date (write it as day.month.year)";

            return null;
        }
        if ($result < '1900-01-01' || $result > now()->addYears(2)->toDateString()) {
            $problems[] = "{$label} is not a believable date";

            return null;
        }

        return $result;
    }

    /** A cell as text; blanks and "-" are empty. Whole numbers lose their ".0". */
    private function text(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        if (is_float($value) && floor($value) === $value) {
            $value = (string) (int) $value;
        }
        if ($value instanceof \PhpOffice\PhpSpreadsheet\RichText\RichText) {
            $value = $value->getPlainText();
        }
        // Trimmed only: names stay exactly as written, comma included.
        $text = trim((string) $value);

        return $text === '' || $text === '-' || $text === '–' ? null : $text;
    }
}
