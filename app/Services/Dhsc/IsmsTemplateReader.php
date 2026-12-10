<?php

namespace App\Services\Dhsc;

use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use Throwable;

/**
 * Reads the DHSC results template that ISMS makes ({@see DhscTemplate}): the workbook's subject
 * says it is the template and its keywords name the school year; row 3 (hidden) holds a key per
 * column (student_id, name, class, track, subject:{id}, class_label, reason), so the columns are
 * found by key, not by position or heading. Students from row 4 down.
 */
class IsmsTemplateReader implements DhscResultReader
{
    public const SUBJECT = 'isms-dhsc-template:1';

    public const KEY_ROW = 3;

    public const FIRST_ROW = 4;

    public const MAX_ROWS = 2000;

    public function name(): string
    {
        return 'ISMS template';
    }

    public function recognises(string $path): bool
    {
        try {
            $reader = IOFactory::createReader('Xlsx');
            $reader->setReadDataOnly(true);

            return $reader->load($path)->getProperties()->getSubject() === self::SUBJECT;
        } catch (Throwable) {
            return false;
        }
    }

    public function read(string $path): array
    {
        $out = ['problems' => [], 'year_id' => null, 'rows' => []];
        try {
            $reader = IOFactory::createReader('Xlsx');
            $reader->setReadDataOnly(true);
            $book = $reader->load($path);
        } catch (Throwable) {
            $out['problems'][] = 'The file could not be read as an Excel workbook (.xlsx).';

            return $out;
        }

        $properties = $book->getProperties();
        if ($properties->getSubject() !== self::SUBJECT) {
            $out['problems'][] = "This isn't the DHSC results template from ISMS. Download the template on this page, fill it in and upload it.";

            return $out;
        }
        if (preg_match('/\byear:(\d+)\b/', (string) $properties->getKeywords(), $m)) {
            $out['year_id'] = (int) $m[1];
        }

        $sheet = $book->getSheet(0);
        $lastRow = $sheet->getHighestDataRow();
        if ($lastRow > self::MAX_ROWS) {
            $out['problems'][] = 'The sheet has more than '.self::MAX_ROWS.' rows.';

            return $out;
        }

        $columns = [];
        $lastColumn = $sheet->getHighestDataColumn(self::KEY_ROW);
        foreach ($sheet->getRowIterator(self::KEY_ROW, self::KEY_ROW)->current()->getCellIterator('A', $lastColumn) as $cell) {
            $key = $this->text($cell->getValue());
            if ($key !== null) {
                $columns[$cell->getColumn()] = $key;
            }
        }
        foreach (['student_id', 'name'] as $needed) {
            if (! in_array($needed, $columns, true)) {
                $out['problems'][] = 'Row '.self::KEY_ROW." of the template was changed (the \"{$needed}\" column is missing). Download the template again.";
            }
        }
        foreach ($columns as $column => $key) {
            if (! in_array($key, ['student_id', 'name', 'class', 'track', 'class_label', 'reason'], true) && ! preg_match('/^subject:\d+$/', $key)) {
                $out['problems'][] = 'Row '.self::KEY_ROW." of the template was changed (column {$column}). Download the template again.";
            }
        }
        if ($out['problems'] !== []) {
            return $out;
        }

        for ($r = self::FIRST_ROW; $r <= $lastRow; $r++) {
            $row = ['row' => $r, 'id' => null, 'name' => null, 'marks' => [], 'class_label' => null, 'reason' => null];
            $filled = false;
            foreach ($columns as $column => $key) {
                $value = $this->text($sheet->getCell($column.$r)->getValue());
                $filled = $filled || ($value !== null && ! in_array($key, ['class', 'track'], true));
                match (true) {
                    $key === 'student_id' => $row['id'] = $value,
                    $key === 'name' => $row['name'] = $value,
                    $key === 'class_label' => $row['class_label'] = $value,
                    $key === 'reason' => $row['reason'] = $value,
                    str_starts_with($key, 'subject:') => $row['marks'][(int) substr($key, 8)] = $value,
                    default => null,
                };
            }
            if ($filled) {
                $out['rows'][] = $row;
            }
        }
        $book->disconnectWorksheets();

        return $out;
    }

    /** A cell as text; blank is null. Whole numbers lose their ".0". */
    private function text(mixed $value): ?string
    {
        if ($value instanceof RichText) {
            $value = $value->getPlainText();
        }
        if (is_float($value) && floor($value) === $value && abs($value) < 1e9) {
            $value = (string) (int) $value;
        }
        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }
}
