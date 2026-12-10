<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\DhscResult;
use App\Models\DhscResultDocument;
use App\Models\Section;
use App\Models\StaffProfile;
use App\Models\Student;
use App\Models\Subject;
use App\Services\Dhsc\DhscResultUpload;
use App\Services\Dhsc\IsmsTemplateReader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\Feature\Concerns\BuildsResults;
use Tests\Feature\Concerns\MakesPortalAccounts;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * PR B: the Registrar uploads the year's DHSC results from the template ISMS makes; a preview
 * lists what will be saved, what is refused, what changes an existing result (replaced only when
 * ticked) and who is missing; Save goes through DhscResultService in one transaction. MYUM's
 * official document can be attached. Invented names and numbers only.
 */
class DhscResultUploadTest extends TestCase
{
    use BuildsResults, MakesPortalAccounts, RefreshDatabase, SeedsCoreData;

    private StaffProfile $registrar;

    private Section $section;

    /** @var list<Student> */
    private array $pupils = [];

    private string $tmp;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(DhscResultUpload::DISK);
        $this->seedRoles();
        $this->seedYearWithTerms();
        $this->registrar = $this->makeStaff('registrar', 'Registrar', 'registrar@test.local');
        $this->section = $this->levelSection('Grade 10-A', '10');
        foreach (['Science Pupil' => 'science', 'Arts Pupil' => 'arts', 'Third Pupil' => 'science', 'Trackless Pupil' => null] as $name => $track) {
            $pupil = $this->pupil($name, $this->section);
            if ($track) {
                $this->setTrack($pupil, $track);
            }
            $this->pupils[$name] = $pupil;
        }
        $this->tmp = tempnam(sys_get_temp_dir(), 'dhsc').'.xlsx';
    }

    protected function tearDown(): void
    {
        @unlink($this->tmp);
        parent::tearDown();
    }

    private function subjectId(string $code): int
    {
        return Subject::whereNull('department_id')->where('code', $code)->value('id');
    }

    /** The template ISMS makes, downloaded as the Registrar. */
    private function template(): Spreadsheet
    {
        $response = $this->actingAs($this->registrar->user)->get('/dhsc-results/upload/template')->assertOk();
        file_put_contents($this->tmp, $response->streamedContent());

        return IOFactory::load($this->tmp);
    }

    /** The column letter of a key in the hidden key row. */
    private function col(Worksheet $sheet, string $key): string
    {
        foreach ($sheet->getRowIterator(IsmsTemplateReader::KEY_ROW, IsmsTemplateReader::KEY_ROW)->current()->getCellIterator() as $cell) {
            if ($cell->getValue() === $key) {
                return $cell->getColumn();
            }
        }
        $this->fail("No column {$key}");
    }

    private function rowOf(Worksheet $sheet, Student $student): int
    {
        for ($r = IsmsTemplateReader::FIRST_ROW; $r <= $sheet->getHighestDataRow(); $r++) {
            if ($sheet->getCell("A{$r}")->getValue() === $student->student_id_number) {
                return $r;
            }
        }
        $this->fail("No row for {$student->name}");
    }

    /** @param  array<string, int|string>  $marks  subject code => mark */
    private function fill(Worksheet $sheet, Student $student, array $marks, array $extra = []): void
    {
        $r = $this->rowOf($sheet, $student);
        foreach ($marks as $code => $mark) {
            $sheet->setCellValue($this->col($sheet, 'subject:'.$this->subjectId($code)).$r, $mark);
        }
        foreach ($extra as $key => $value) {
            $sheet->setCellValue($this->col($sheet, $key).$r, $value);
        }
    }

    private function upload(Spreadsheet $book, string $name = 'filled.xlsx')
    {
        (new Xlsx($book))->save($this->tmp);

        return $this->actingAs($this->registrar->user)->post('/dhsc-results/upload', ['file' => new UploadedFile($this->tmp, $name, null, null, true)]);
    }

    private function token($response): string
    {
        parse_str((string) parse_url($response->headers->get('Location'), PHP_URL_QUERY), $q);
        $this->assertNotEmpty($q['upload'] ?? null, 'The upload was refused: '.json_encode(session('errors')?->all()));

        return $q['upload'];
    }

    private const SCIENCE = ['MORAL' => 90, 'MYAN' => 80, 'ENG' => 70, 'MATH' => 60, 'BIO' => 50, 'CHEM' => 45, 'PHYS' => 85];

    private const ARTS = ['MORAL' => 70, 'MYAN' => 70, 'ENG' => 70, 'MATH' => 70, 'MUSIC' => 70, 'WHIST' => 70, 'WGEO' => 70];

    public function test_the_template_has_every_grade_10_student_and_a_column_per_subject_with_grey_cells_for_other_tracks(): void
    {
        $sheet = $this->template()->getSheet(0);
        $this->assertSame(IsmsTemplateReader::SUBJECT, IOFactory::load($this->tmp)->getProperties()->getSubject());
        $ids = [];
        for ($r = IsmsTemplateReader::FIRST_ROW; $r <= $sheet->getHighestDataRow(); $r++) {
            $ids[] = $sheet->getCell("A{$r}")->getValue();
        }
        sort($ids);
        $expected = collect($this->pupils)->pluck('student_id_number')->sort()->values()->all();
        $this->assertSame($expected, $ids);

        $science = $this->rowOf($sheet, $this->pupils['Science Pupil']);
        $this->assertSame('Science Pupil', $sheet->getCell("B{$science}")->getValue());
        $this->assertSame('D9D9D9', $sheet->getStyle($this->col($sheet, 'subject:'.$this->subjectId('WHIST')).$science)->getFill()->getStartColor()->getRGB());
        $this->assertNotSame('D9D9D9', $sheet->getStyle($this->col($sheet, 'subject:'.$this->subjectId('PHYS')).$science)->getFill()->getStartColor()->getRGB());
        $this->assertStringContainsString('Not set', (string) $sheet->getCell('D'.$this->rowOf($sheet, $this->pupils['Trackless Pupil']))->getValue());
        $this->assertFalse($sheet->getRowDimension(IsmsTemplateReader::KEY_ROW)->getVisible());
    }

    public function test_a_filled_template_is_previewed_then_saved_as_hand_entry_would_save_it(): void
    {
        $book = $this->template();
        $this->fill($book->getSheet(0), $this->pupils['Science Pupil'], self::SCIENCE);
        $this->fill($book->getSheet(0), $this->pupils['Arts Pupil'], self::ARTS);
        // The trackless pupil's row deleted from the file: missing. The third pupil's row left empty: blank.
        $book->getSheet(0)->removeRow($this->rowOf($book->getSheet(0), $this->pupils['Trackless Pupil']));
        $token = $this->token($this->upload($book));
        $this->assertSame(0, DhscResult::count(), 'Nothing is saved before Save.');

        $page = $this->get('/dhsc-results/upload?upload='.$token)->assertOk()
            ->assertSee('data-dhsc-new', false)->assertSee('55 points · Second, pass')
            ->assertSee('Left blank in the file (1):</span> Third Pupil.', false)
            ->assertSee('data-dhsc-missing', false)->assertSee('Grade 10 students not in the file (1):</span> Trackless Pupil', false);

        $this->post('/dhsc-results/upload/save', ['upload' => $token, 'do' => 'save'])->assertRedirect('/dhsc-results')
            ->assertSessionHas('status', 'DHSC results saved: 2 new.');

        $science = DhscResult::with('subjects')->where('student_id', $this->pupils['Science Pupil']->id)->sole();
        $this->assertSame(['55', 'Second', true], [$science->total(), $science->class_label, $science->passed]);
        $this->assertSame(['A', 'B', 'C+', 'C', 'C-', 'D', 'A'], $science->subjects->pluck('letter')->all());
        $this->assertSame(2, AuditLog::where('action', 'Entered DHSC result')->count());
        $log = AuditLog::where('action', 'Uploaded DHSC results')->sole();
        $this->assertSame(['ISMS template', 2, 0, 1, 1], [$log->details['format'], $log->details['saved_new'], $log->details['refused'], $log->details['blank'], $log->details['missing_from_file']]);
        $this->assertSame(64, strlen($log->details['file_sha256']));
        $this->assertSame([], Storage::disk(DhscResultUpload::DISK)->files('pending'), 'The staged file is gone after Save.');

        // The Grade 10 Final column reads it as before (DhscFinalColumnTest covers the card itself).
        $this->get('/dhsc-results')->assertOk()->assertSee('55 points · Second');
    }

    public function test_an_unknown_id_a_mark_over_100_and_other_bad_rows_are_refused_and_the_rest_saved(): void
    {
        $other = $this->pupil('Grade 9 Pupil', $this->levelSection('Grade 9-A', '9'));
        $book = $this->template();
        $sheet = $book->getSheet(0);
        $this->fill($sheet, $this->pupils['Science Pupil'], ['MATH' => 101] + self::SCIENCE);
        $this->fill($sheet, $this->pupils['Arts Pupil'], ['PHYS' => 50] + self::ARTS);
        $this->fill($sheet, $this->pupils['Third Pupil'], array_diff_key(self::SCIENCE, ['BIO' => 1]));
        $this->fill($sheet, $this->pupils['Trackless Pupil'], ['MORAL' => 60]);
        $next = $sheet->getHighestDataRow() + 1;
        $sheet->setCellValue("A{$next}", 'Z999')->setCellValue("B{$next}", 'Nobody');
        $sheet->setCellValue($this->col($sheet, 'subject:'.$this->subjectId('MATH')).$next, 50);
        $sheet->setCellValue('A'.($next + 1), $other->student_id_number)->setCellValue('B'.($next + 1), $other->name);
        $sheet->setCellValue($this->col($sheet, 'subject:'.$this->subjectId('MATH')).($next + 1), 50);

        $token = $this->token($this->upload($book));
        $plan = app(DhscResultUpload::class)->plan($token, $this->registrar->user);
        $problems = collect($plan['rows'])->where('status', 'refused')->mapWithKeys(fn ($r) => [$r['id'] => implode('; ', $r['problems'])]);
        $this->assertStringContainsString('MATHEMATICS: 101 is out of range (0 to 100)', $problems[$this->pupils['Science Pupil']->student_id_number]);
        $this->assertStringContainsString("a mark for PHYSICS, which Arts Pupil doesn't take", $problems[$this->pupils['Arts Pupil']->student_id_number]);
        $this->assertStringContainsString('no mark for BIOLOGY', $problems[$this->pupils['Third Pupil']->student_id_number]);
        $this->assertStringContainsString('has no track', $problems[$this->pupils['Trackless Pupil']->student_id_number]);
        $this->assertSame('Z999 is not a student ID in ISMS', $problems['Z999']);
        $this->assertStringContainsString('is not a Grade 10 student of', $problems[$other->student_id_number]);
        $this->assertSame(6, $plan['counts']['refused']);

        $this->get('/dhsc-results/upload?upload='.$token)->assertOk()->assertSee('data-dhsc-refused', false)->assertSee('is out of range');
        // Nothing left to save: Save refuses, and nothing is written.
        $this->post('/dhsc-results/upload/save', ['upload' => $token, 'do' => 'save'])->assertSessionHasErrors('file');
        $this->assertSame(0, DhscResult::count());

        // Corrected for one student: that one is saved, the refused rows aren't.
        $this->fill($sheet, $this->pupils['Science Pupil'], self::SCIENCE);
        $token = $this->token($this->upload($book));
        $this->post('/dhsc-results/upload/save', ['upload' => $token, 'do' => 'save'])->assertSessionHas('status', 'DHSC results saved: 1 new, 5 row(s) refused.');
        $this->assertSame([$this->pupils['Science Pupil']->id], DhscResult::pluck('student_id')->all());
    }

    public function test_an_existing_result_is_not_overwritten_without_the_tick(): void
    {
        $book = $this->template();
        $this->fill($book->getSheet(0), $this->pupils['Science Pupil'], self::SCIENCE);
        $this->fill($book->getSheet(0), $this->pupils['Arts Pupil'], self::ARTS);
        $this->post('/dhsc-results/upload/save', ['upload' => $this->token($this->upload($book)), 'do' => 'save'])->assertSessionHas('status');

        // The same file again: unchanged, nothing to save.
        $token = $this->token($this->upload($book));
        $plan = app(DhscResultUpload::class)->plan($token, $this->registrar->user);
        $this->assertSame([2, 0, 0], [$plan['counts']['unchanged'], $plan['counts']['change'], $plan['counts']['new']]);

        // A different mark for the science pupil: shown as a change, kept until ticked.
        $this->fill($book->getSheet(0), $this->pupils['Science Pupil'], ['MATH' => 95]);
        $this->fill($book->getSheet(0), $this->pupils['Third Pupil'], self::SCIENCE);
        $token = $this->token($this->upload($book));
        $this->get('/dhsc-results/upload?upload='.$token)->assertOk()->assertSee('data-dhsc-changes', false)
            ->assertSee('Now: 55 points · Second, pass')->assertSee('From the file: <span class="font-semibold">58 points · First, pass', false);

        $this->post('/dhsc-results/upload/save', ['upload' => $token, 'do' => 'save'])
            ->assertSessionHas('status', 'DHSC results saved: 1 new, 1 change(s) not ticked, left as they were.');
        $science = DhscResult::where('student_id', $this->pupils['Science Pupil']->id)->sole();
        $this->assertSame('55', $science->total(), 'Not overwritten without the tick.');
        $this->assertSame(0, AuditLog::where('action', 'Changed DHSC result')->count());

        // Ticked: replaced, audited from and to.
        $token = $this->token($this->upload($book));
        $this->post('/dhsc-results/upload/save', ['upload' => $token, 'do' => 'save', 'overwrite' => [$this->pupils['Science Pupil']->id]])
            ->assertSessionHas('status', 'DHSC results saved: 0 new, 1 changed.');
        $this->assertSame('58', $science->fresh()->total());
        $log = AuditLog::where('action', 'Changed DHSC result')->sole();
        $this->assertSame(['55', '58'], [$log->details['from']['total'], $log->details['to']['total']]);
    }

    public function test_only_the_registrar_uploads_and_a_wrong_or_old_file_is_refused(): void
    {
        foreach (['teacher' => 'Teacher', 'vp_academic' => 'VP_Academic', 'principal' => 'Principal'] as $role => $type) {
            $user = $this->makeStaff($role, $type, "{$role}@test.local")->user;
            $this->actingAs($user)->get('/dhsc-results/upload')->assertForbidden();
            $this->actingAs($user)->get('/dhsc-results/upload/template')->assertForbidden();
            $this->actingAs($user)->post('/dhsc-results/upload', [])->assertForbidden();
            $this->actingAs($user)->post('/dhsc-results/upload/save', ['upload' => (string) Str::uuid(), 'do' => 'save'])->assertForbidden();
        }
        $this->assertSame(0, DhscResult::count());

        // Not a workbook; a workbook that isn't the template; the template of another year.
        file_put_contents($this->tmp, 'Student ID,Mark');
        $this->actingAs($this->registrar->user)->post('/dhsc-results/upload', ['file' => new UploadedFile($this->tmp, 'marks.xlsx', null, null, true)])
            ->assertSessionHasErrors('file');
        $plain = new Spreadsheet;
        $this->upload($plain)->assertSessionHasErrors(['file' => "This isn't the DHSC results template from ISMS. Download the template on this page, fill it in and upload it."]);
        $book = $this->template();
        $old = AcademicYear::create(['year_label' => '2019-2020', 'is_active' => false]);
        $book->getProperties()->setKeywords("year:{$old->id}");
        $this->upload($book)->assertSessionHasErrors(['file' => "This template is for 2019-2020, not {$this->section->academicYear->year_label}. Download this year's template."]);
        $this->assertSame([], Storage::disk(DhscResultUpload::DISK)->files('pending'));

        // An upload belongs to the Registrar who made it, and expires.
        $book = $this->template();
        $this->fill($book->getSheet(0), $this->pupils['Science Pupil'], self::SCIENCE);
        $token = $this->token($this->upload($book));
        $other = $this->makeStaff('registrar', 'Registrar', 'registrar2@test.local')->user;
        $this->actingAs($other)->post('/dhsc-results/upload/save', ['upload' => $token, 'do' => 'save'])->assertSessionHasErrors('file');
        // An hour later (the file's age; the sign-in itself would have timed out by then).
        foreach (Storage::disk(DhscResultUpload::DISK)->files('pending') as $f) {
            touch(Storage::disk(DhscResultUpload::DISK)->path($f), time() - 61 * 60);
        }
        $this->actingAs($this->registrar->user)->post('/dhsc-results/upload/save', ['upload' => $token, 'do' => 'save'])->assertSessionHasErrors('file');
        $this->assertSame(0, DhscResult::count());
    }

    public function test_myums_document_is_attached_privately_and_only_a_pdf_or_picture_is_taken(): void
    {
        $pdf = UploadedFile::fake()->createWithContent('MYUM DHSC 2026.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");
        $this->actingAs($this->registrar->user)->post('/dhsc-results/documents', ['document' => $pdf])->assertRedirect('/dhsc-results');
        $doc = DhscResultDocument::sole();
        $this->assertSame(['MYUM DHSC 2026.pdf', 'application/pdf'], [$doc->original_name, $doc->mime]);
        $this->assertTrue(Storage::disk(DhscResultUpload::DISK)->exists($doc->path));
        $this->assertStringStartsWith('documents/', $doc->path);
        $this->assertSame($doc->sha256, AuditLog::where('action', 'Attached MYUM result document')->sole()->details['sha256']);

        // A text file named .pdf, and a GIF, are refused.
        $this->post('/dhsc-results/documents', ['document' => UploadedFile::fake()->createWithContent('fake.pdf', 'just text')])->assertSessionHasErrors('document');
        $gif = UploadedFile::fake()->createWithContent('scan.png', base64_decode('R0lGODlhAQABAIAAAAAAAP///ywAAAAAAQABAAACAUwAOw=='));
        $this->post('/dhsc-results/documents', ['document' => $gif])->assertSessionHasErrors('document');
        $this->assertSame(1, DhscResultDocument::count());

        // The VP and the Principal can open it; a teacher can't; only the Registrar attaches or removes.
        $vp = $this->makeStaff('vp_academic', 'VP_Academic', 'vp@test.local')->user;
        $this->actingAs($vp)->get('/dhsc-results')->assertOk()->assertSee('MYUM DHSC 2026.pdf')->assertDontSee('Attach MYUM');
        $download = $this->actingAs($vp)->get("/dhsc-results/documents/{$doc->id}")->assertOk();
        $this->assertStringContainsString('attachment', $download->headers->get('Content-Disposition'));
        $this->actingAs($vp)->delete("/dhsc-results/documents/{$doc->id}")->assertForbidden();
        $teacher = $this->makeStaff('teacher', 'Teacher', 'teacher@test.local')->user;
        $this->actingAs($teacher)->get("/dhsc-results/documents/{$doc->id}")->assertForbidden();

        $this->actingAs($this->registrar->user)->delete("/dhsc-results/documents/{$doc->id}")->assertRedirect('/dhsc-results');
        $this->assertSame(0, DhscResultDocument::count());
        $this->assertFalse(Storage::disk(DhscResultUpload::DISK)->exists($doc->path));
        $this->assertTrue(AuditLog::where('action', 'Removed MYUM result document')->exists());
    }
}
