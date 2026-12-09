<?php

/**
 * A synthetic copy of the school's student list layout (C8), with made-up names, IDs and numbers:
 * one sheet per grade named like "G. 2", nothing in row 1, the headings in row 2 from column B,
 * students below with blank rows between, and a merged "Ad = Admission" note row.
 *
 * Used by StudentListImportTest and the browser check. From the command line:
 *   php tests/fixtures/StudentListWorkbook.php out.xlsx
 */

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class StudentListWorkbook
{
    public const HEADINGS = [
        'Ad. No', 'Ad. Date', '#', 'Name of Students', 'ID', 'DOB', 'Nationality/Ethnicity', 'Gender',
        'Last School Attanded', 'Blood Type', 'Grade', 'Religion', 'Date of Baptism/SDA', 'NRC No.',
        'Parent Name', 'Occupation', 'Address', 'Pho.no', 'Email:',
    ];

    /** One made-up student row, keyed by heading; $over replaces any of them. */
    public static function row(array $over = []): array
    {
        return array_merge([
            'Ad. No' => 101, 'Ad. Date' => '04.06.2026', '#' => 1, 'Name of Students' => 'Saw Invented Tester',
            'ID' => 'Q101', 'DOB' => '4.6.2018', 'Nationality/Ethnicity' => 'Myanmar/Karen', 'Gender' => 'M',
            'Last School Attanded' => 'ABC', 'Blood Type' => 'O', 'Grade' => 2, 'Religion' => 'SDA(XYZ)',
            'Date of Baptism/SDA' => '-', 'NRC No.' => '-', 'Parent Name' => 'U Invented Father/Daw Invented Mother',
            'Occupation' => 'Farmer/Teacher', 'Address' => 'No. 1, Example Road, Example Town',
            'Pho.no' => '09-400000101 (V), 09-400000102', 'Email:' => 'family101@example.com',
        ], $over);
    }

    /** The standard sample: grade 2 with four students, a note row and blank rows between. */
    public static function sample(): array
    {
        return ['G. 2' => [
            3 => self::row(),
            5 => self::row(['Ad. No' => 102, '#' => 2, 'Name of Students' => 'Naw Invented Second, Lily', 'ID' => 'q102', 'DOB' => '14.11.2018',
                'Gender' => 'F', 'Religion' => 'SDA (XYZ)', 'Parent Name' => 'Saw Invented Dad/ Naw Invented Mum',
                'Occupation' => 'Driver/ Nurse', 'Pho.no' => '09-400000201(V), 09-400000202', 'Email:' => null]),
            7 => 'note',
            9 => self::row(['Ad. No' => 103, '#' => 3, 'Name of Students' => 'Maung Invented Third', 'ID' => 'Q103', 'DOB' => '01.02.2019',
                'Religion' => 'Buddhist', 'Blood Type' => '-', 'Parent Name' => 'U Invented Three/Daw Invented Three',
                'Pho.no' => '09-40000301 (V, Tel)/09-4000302', 'Email:' => 'three@example.com']),
            12 => self::row(['Ad. No' => 104, '#' => 4, 'Name of Students' => 'Ma Invented Fourth', 'ID' => 'Q104', 'DOB' => '31.12.2018',
                'Gender' => 'F', 'Parent Name' => 'U Invented Four/Daw Invented Four', 'Pho.no' => '09-400000401 (V)', 'Email:' => '']),
        ]];
    }

    /**
     * Write a workbook. $sheets: title => [row number => row array | 'note' | ['_raw' => [col => value]]].
     * $headings replaces the heading list (for the unknown and missing heading tests).
     */
    public static function write(string $path, ?array $sheets = null, ?array $headings = null): string
    {
        $book = new Spreadsheet;
        $book->removeSheetByIndex(0);
        foreach ($sheets ?? self::sample() as $title => $rows) {
            $sheet = $book->createSheet();
            $sheet->setTitle($title);
            $heads = $headings ?? self::HEADINGS;
            foreach ($heads as $i => $heading) {
                $sheet->setCellValue([$i + 2, 2], $heading);
            }
            foreach ($rows as $r => $row) {
                if ($row === 'note') {
                    $sheet->setCellValue("A{$r}", 'Ad = Admission ');
                    $sheet->mergeCells("A{$r}:B{$r}");

                    continue;
                }
                foreach ($heads as $i => $heading) {
                    $value = $row[$heading] ?? null;
                    if ($value !== null && $value !== '') {
                        // Text cells, as the school types them (no Excel dates unless a test asks).
                        is_int($value) || is_float($value)
                            ? $sheet->setCellValue([$i + 2, $r], $value)
                            : $sheet->setCellValueExplicit([$i + 2, $r], $value, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                    }
                }
            }
        }
        (new Xlsx($book))->save($path);
        $book->disconnectWorksheets();

        return $path;
    }
}

if (PHP_SAPI === 'cli' && realpath($argv[0] ?? '') === __FILE__) {
    require __DIR__.'/../../vendor/autoload.php';
    echo StudentListWorkbook::write($argv[1] ?? 'student-list-sample.xlsx').PHP_EOL;
}
