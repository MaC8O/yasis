<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Enrollment;
use App\Models\Guardian;
use App\Models\Section;
use App\Models\Student;
use App\Models\Subject;
use App\Models\TeachingAssignment;
use App\Models\User;
use App\Services\RetentionService;
use App\Services\StudentPhotos\BulkPhotoUpload;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\MakesPortalAccounts;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;
use ZipArchive;

/**
 * C9 student photos: one per student on the private disk, JPEG or PNG by content, scaled to fit
 * 600 × 600; served only to people who may see the student; bulk upload from a zip with a preview
 * and the zip's limits; the move from the public disk; erasure. All names and IDs are invented.
 */
class StudentPhotoTest extends TestCase
{
    use MakesPortalAccounts;
    use RefreshDatabase;
    use SeedsCoreData;

    private User $registrar;

    private Section $section;

    private Student $student;

    private int $departmentId;

    private array $tempFiles = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('student_photos');
        Storage::fake('public');
        $this->seedRoles();
        $this->departmentId = $this->seedDepartment()->id;
        $term = $this->seedAcademicCalendar();
        $this->registrar = $this->makeStaff('registrar', 'Registrar')->user;
        $this->section = Section::create(['academic_year_id' => $term->academic_year_id, 'department_id' => $this->departmentId, 'name' => 'Grade 9-A', 'capacity' => 35]);
        $this->student = $this->student('A050', 'Ma Invented Photo');
    }

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $f) {
            @unlink($f);
        }
        parent::tearDown();
    }

    private function student(string $id, string $name): Student
    {
        $student = Student::create(['student_id_number' => $id, 'name' => $name, 'date_of_birth' => now()->subYears(14), 'gender' => 'F',
            'department_id' => $this->departmentId, 'enrollment_status' => 'Enrolled', 'admission_date' => now()->subYear()]);
        Enrollment::create(['student_id' => $student->id, 'section_id' => $this->section->id, 'status' => 'Active']);

        return $student;
    }

    private static function png(int $w = 40, int $h = 30): string
    {
        $img = imagecreatetruecolor($w, $h);
        imagefill($img, 0, 0, imagecolorallocate($img, 30, 120, 60));
        ob_start();
        imagepng($img);

        return ob_get_clean();
    }

    private static function jpeg(int $w = 40, int $h = 30): string
    {
        $img = imagecreatetruecolor($w, $h);
        ob_start();
        imagejpeg($img);

        return ob_get_clean();
    }

    private function upload(string $bytes, string $name = 'photo.jpg'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $bytes);
    }

    /** A zip built entry by entry; asserts each name was stored exactly as given. */
    private function zip(array $entries, ?callable $tweak = null): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'zip');
        $this->tempFiles[] = $path;
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        foreach ($entries as $name => $bytes) {
            $bytes === null ? $zip->addEmptyDir($name) : $zip->addFromString($name, $bytes);
        }
        $tweak && $tweak($zip);
        $zip->close();

        $check = new ZipArchive;
        $check->open($path);
        $names = [];
        for ($i = 0; $i < $check->count(); $i++) {
            $names[] = $check->statIndex($i, ZipArchive::FL_UNCHANGED)['name'];
        }
        $check->close();
        $this->assertSame(array_map(fn ($n) => is_null($entries[$n]) ? rtrim($n, '/').'/' : $n, array_keys($entries)), $names, 'the zip holds the names as given');

        return new UploadedFile($path, 'photos.zip', 'application/zip', null, true);
    }

    private function stage(UploadedFile $zip)
    {
        return $this->actingAs($this->registrar)->from('/registrar/student-photos')->post('/registrar/student-photos/upload', ['zip' => $zip]);
    }

    private function storedFiles(): array
    {
        return array_values(array_filter(Storage::disk('student_photos')->allFiles(), fn ($f) => ! str_starts_with($f, 'pending/')));
    }

    // ── One photo on the profile ─────────────────────────────────────────────────────────────

    public function test_the_registrar_uploads_a_photo_kept_private_and_scaled_down(): void
    {
        $this->actingAs($this->registrar)->post("/registrar/students/{$this->student->id}/photo", ['photo' => $this->upload(self::png(1200, 800), 'big.png')])
            ->assertSessionHasNoErrors()->assertSessionHas('status', 'Photo added for Ma Invented Photo.');

        $path = $this->student->fresh()->photo_path;
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{40}\.jpg$/', $path);
        $this->assertSame([$path], $this->storedFiles());
        $this->assertSame([], Storage::disk('public')->allFiles());
        $info = getimagesizefromstring(Storage::disk('student_photos')->get($path));
        $this->assertSame([600, 400, 'image/jpeg'], [$info[0], $info[1], $info['mime']]);
        $this->assertSame(1, AuditLog::where('action', 'Uploaded student photo')->where('entity_id', $this->student->id)->count());
    }

    public function test_a_small_photo_is_not_enlarged_and_replacing_deletes_the_old_file(): void
    {
        $this->actingAs($this->registrar)->post("/registrar/students/{$this->student->id}/photo", ['photo' => $this->upload(self::jpeg(100, 120))]);
        $first = $this->student->fresh()->photo_path;
        $this->assertSame([100, 120], array_slice(getimagesizefromstring(Storage::disk('student_photos')->get($first)), 0, 2));

        $this->post("/registrar/students/{$this->student->id}/photo", ['photo' => $this->upload(self::png())])->assertSessionHas('status', 'Photo replaced for Ma Invented Photo.');
        $second = $this->student->fresh()->photo_path;
        $this->assertNotSame($first, $second);
        $this->assertSame([$second], $this->storedFiles());
        $this->assertSame(1, AuditLog::where('action', 'Replaced student photo')->count());

        $this->delete("/registrar/students/{$this->student->id}/photo")->assertSessionHas('status');
        $this->assertNull($this->student->fresh()->photo_path);
        $this->assertSame([], $this->storedFiles());
    }

    public function test_only_a_jpeg_or_png_by_content_is_accepted(): void
    {
        $gif = base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7');
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><script>alert(1)</script></svg>';
        $hugePng = "\x89PNG\r\n\x1a\n".pack('N', 13).'IHDR'.pack('NN', 10000, 10000)."\x08\x02\x00\x00\x00".pack('N', 0);
        $cases = ['notes.jpg' => 'just some text', 'logo.jpg' => $svg, 'anim.png' => $gif, 'huge.png' => $hugePng];
        foreach ($cases as $name => $bytes) {
            $this->actingAs($this->registrar)->from("/registrar/students/{$this->student->id}")
                ->post("/registrar/students/{$this->student->id}/photo", ['photo' => $this->upload($bytes, $name)])
                ->assertSessionHasErrors('photo');
        }
        $this->assertStringContainsString('megapixels', session('errors')->first('photo'));
        $this->assertNull($this->student->fresh()->photo_path);
        $this->assertSame([], $this->storedFiles());
    }

    public function test_register_and_edit_use_the_private_disk(): void
    {
        $this->actingAs($this->registrar)->put("/registrar/students/{$this->student->id}", [
            'name' => 'Ma Invented Photo', 'department_id' => $this->departmentId, 'photo' => $this->upload(self::png()),
        ])->assertSessionHasNoErrors();
        $this->assertNotNull($path = $this->student->fresh()->photo_path);
        $this->assertTrue(Storage::disk('student_photos')->exists($path));
        $this->assertSame([], Storage::disk('public')->allFiles());

        $this->put("/registrar/students/{$this->student->id}", ['name' => 'Ma Invented Photo', 'department_id' => $this->departmentId, 'photo' => $this->upload('text', 'x.jpg')])
            ->assertSessionHasErrors('photo');
    }

    public function test_only_the_registrar_uploads(): void
    {
        $teacher = $this->makeStaff('teacher', 'Teacher', 'teacher@test.local')->user;
        $this->actingAs($teacher)->post("/registrar/students/{$this->student->id}/photo", ['photo' => $this->upload(self::png())])->assertForbidden();
        $this->actingAs($teacher)->post('/registrar/student-photos/upload', ['zip' => $this->zip(['A050.jpg' => self::jpeg()])])->assertForbidden();
        $this->assertSame([], $this->storedFiles());
    }

    // ── Who sees it ─────────────────────────────────────────────────────────────────────────

    private function givePhoto(Student $student): void
    {
        $name = str_pad((string) $student->id, 40, 'x').'.jpg';
        Storage::disk('student_photos')->put($name, self::jpeg());
        $student->forceFill(['photo_path' => $name])->save();
    }

    public function test_the_photo_is_served_to_staff_who_see_the_student_the_student_and_their_guardians(): void
    {
        $this->givePhoto($this->student);
        $studentUser = $this->makeAccount('student', 'invented.student@example.com');
        $this->student->update(['user_id' => $studentUser->id]);
        $guardian = $this->makeGuardian('invented.mother@example.com');
        $guardian->students()->attach($this->student->id, ['is_primary' => true]);

        $teacher = $this->makeStaff('teacher', 'Teacher', 'teacher@test.local')->user;
        $subject = Subject::create(['code' => 'ENG9', 'name' => 'English 9', 'department_id' => $this->departmentId]);
        TeachingAssignment::create(['section_id' => $this->section->id, 'subject_id' => $subject->id, 'teacher_id' => $teacher->id]);
        $url = route('students.photo', $this->student);

        foreach ([$this->registrar, $this->makeAccount('principal', 'p@test.local'), $this->makeAccount('vp_academic', 'vp@test.local'), $this->makeAccount('admin', 'a@test.local'), $teacher, $studentUser, $guardian->user] as $user) {
            $response = $this->actingAs($user)->get($url)->assertOk();
            $this->assertSame('image/jpeg', $response->headers->get('Content-Type'));
            $this->assertStringContainsString('private', $response->headers->get('Cache-Control'));
            $this->assertStringNotContainsString('public', $response->headers->get('Cache-Control'));
        }
    }

    public function test_a_guardian_is_refused_another_familys_photo(): void
    {
        $other = $this->student('A051', 'Maung Invented Other');
        $this->givePhoto($other);
        $guardian = $this->makeGuardian('invented.parent@example.com');
        $guardian->students()->attach($this->student->id, ['is_primary' => true]);

        $this->actingAs($guardian->user)->get(route('students.photo', $other))->assertForbidden();
        // Their own child has no photo: 404, after the access check passed.
        $this->actingAs($guardian->user)->get(route('students.photo', $this->student))->assertNotFound();
    }

    public function test_other_staff_another_student_and_guests_are_refused(): void
    {
        $this->givePhoto($this->student);
        $url = route('students.photo', $this->student);
        $otherTeacher = $this->makeStaff('teacher', 'Teacher', 'other.teacher@test.local')->user;
        $otherStudent = $this->makeAccount('student', 'other.student@example.com');
        $this->student('A052', 'Ko Invented Classmate')->update(['user_id' => $otherStudent->id]);

        foreach ([$otherTeacher, $otherStudent, $this->makeAccount('treasurer', 't@test.local'), $this->makeAccount('hr_office', 'hr@test.local')] as $user) {
            $this->actingAs($user)->get($url)->assertForbidden();
        }
        auth()->logout();
        $this->get($url)->assertRedirect('/login');
        // And no public URL exists for the file.
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_pages_show_the_photo_or_initials(): void
    {
        $guardian = $this->makeGuardian('invented.family@example.com');
        $guardian->students()->attach($this->student->id, ['is_primary' => true]);
        $this->actingAs($guardian->user)->get('/guardian/dashboard')->assertOk()
            ->assertSee('data-student-initials', false)->assertSee('MI')->assertDontSee('data-student-photo', false);

        $this->givePhoto($this->student);
        $this->actingAs($guardian->user)->get('/guardian/dashboard')->assertOk()
            ->assertSee(route('students.photo', $this->student), false);
        $this->actingAs($this->registrar)->get("/registrar/students/{$this->student->id}")->assertOk()
            ->assertSee(route('students.photo', $this->student), false)->assertSee('Replace photo');
    }

    // ── Bulk zip ────────────────────────────────────────────────────────────────────────────

    public function test_a_zip_is_previewed_then_saved_matching_ids_case_insensitively(): void
    {
        $a051 = $this->student('A051', 'Maung Invented Second');
        $a052 = $this->student('A052', 'Ma Invented Twice');
        $this->givePhoto($a051);
        $zip = $this->zip([
            'a050.JPG' => self::jpeg(),
            'A051.png' => self::png(),
            'Z999.jpg' => self::jpeg(),
            'A052.jpg' => self::jpeg(),
            'a052.png' => self::png(),
            'notes.txt' => 'hello',
            'fake.jpg' => 'not really a photo',
        ]);

        $staged = $this->stage($zip)->assertSessionHasNoErrors();
        $location = $staged->headers->get('Location');
        $this->assertStringContainsString('/registrar/student-photos?upload=', $location);
        $page = $this->get($location)->assertOk()
            ->assertSee('7 file(s) in the zip:')
            ->assertSee('2 will be saved')->assertSee('(1 replacing a photo)', false)
            ->assertSee('2 duplicate(s) · 1 unmatched · 2 not used', false)
            ->assertSee('no student has the ID Z999')
            ->assertSee('not a .jpg or .png file')->assertSee('not a JPEG or PNG image');
        // Nothing saved before Save.
        $this->assertNull($this->student->fresh()->photo_path);
        $this->assertCount(1, $this->storedFiles());

        parse_str(parse_url($location, PHP_URL_QUERY), $q);
        $this->post('/registrar/student-photos/save', ['upload' => $q['upload']])->assertRedirect('/registrar/student-photos')->assertSessionHas('status', '2 photo(s) saved.');
        $this->assertNotNull($this->student->fresh()->photo_path);
        $this->assertNotNull($a051->fresh()->photo_path);
        $this->assertNull($a052->fresh()->photo_path);
        $this->assertCount(2, $this->storedFiles());
        $this->assertSame([], Storage::disk('student_photos')->files('pending'));
        $summary = AuditLog::where('action', 'Uploaded student photos from a zip')->sole();
        $this->assertSame(['saved' => 2, 'unmatched' => 1, 'duplicates' => 2, 'not_used' => 2], $summary->details);

        // Saving again: the upload is gone.
        $this->from($location)->post('/registrar/student-photos/save', ['upload' => $q['upload']])->assertSessionHasErrors('zip');
    }

    public function test_a_zip_with_a_path_outside_the_folder_is_refused(): void
    {
        foreach (['../x.jpg', '..\\x.jpg', '/x.jpg', 'C:x.jpg', 'A050..jpg'] as $name) {
            $this->stage($this->zip([$name => self::jpeg(), 'A050.jpg' => self::jpeg()]))
                ->assertRedirect('/registrar/student-photos')->assertSessionHasErrors('zip');
        }
        $this->assertNull($this->student->fresh()->photo_path);
        $this->assertSame([], Storage::disk('student_photos')->allFiles());
    }

    public function test_folders_nested_zips_and_too_many_or_too_large_are_refused_whole(): void
    {
        $inner = $this->zip(['A050.jpg' => self::jpeg()]);
        $innerBytes = file_get_contents($inner->getRealPath());
        $cases = [
            'folder' => [['photos/A050.jpg' => self::jpeg()], 'Zip the photo files themselves'],
            'empty folder' => [['photos/' => null, 'A050.jpg' => self::jpeg()], 'Zip the photo files themselves'],
            'mac folder' => [['A050.jpg' => self::jpeg(), '__MACOSX/._A050.jpg' => 'x'], 'Zip the photo files themselves'],
            'nested zip' => [['more.zip' => $innerBytes, 'A050.jpg' => self::jpeg()], 'another archive'],
            'zip named as a photo' => [['A051.jpg' => $innerBytes, 'A050.jpg' => self::jpeg()], 'another zip'],
        ];
        foreach ($cases as $label => [$entries, $message]) {
            $this->stage($this->zip($entries))->assertSessionHasErrors('zip');
            $this->assertStringContainsString($message, session('errors')->first('zip'), $label);
        }

        config(['student_photos.zip_max_files' => 2]);
        $this->stage($this->zip(['A050.jpg' => self::jpeg(), 'A051.jpg' => self::jpeg(), 'A052.jpg' => self::jpeg()]))->assertSessionHasErrors('zip');
        $this->assertStringContainsString('at most 2', session('errors')->first('zip'));

        config(['student_photos.zip_max_files' => 500, 'student_photos.zip_max_bytes' => 100]);
        $this->stage($this->zip(['A050.png' => self::png(300, 300)]))->assertSessionHasErrors('zip');
        $this->assertStringContainsString('add up to more than', session('errors')->first('zip'));

        $this->stage(UploadedFile::fake()->createWithContent('photos.zip', 'not a zip'))->assertSessionHasErrors('zip');
        $this->assertNull($this->student->fresh()->photo_path);
        $this->assertSame([], Storage::disk('student_photos')->allFiles());
    }

    public function test_a_password_protected_zip_is_refused(): void
    {
        $zip = $this->zip(['A050.jpg' => self::jpeg()], function (ZipArchive $z) {
            $z->setPassword('secret');
            $z->setEncryptionName('A050.jpg', ZipArchive::EM_AES_256);
        });
        $this->stage($zip)->assertSessionHasErrors('zip');
        $this->assertStringContainsString('password-protected', session('errors')->first('zip'));
    }

    public function test_an_upload_is_tied_to_its_registrar_and_can_be_cancelled_or_expire(): void
    {
        $location = $this->stage($this->zip(['A050.jpg' => self::jpeg()]))->headers->get('Location');
        parse_str(parse_url($location, PHP_URL_QUERY), $q);

        $otherRegistrar = $this->makeAccount('registrar', 'second.registrar@test.local');
        $this->actingAs($otherRegistrar)->get($location)->assertRedirect('/registrar/student-photos')->assertSessionHasErrors('zip');
        $this->actingAs($otherRegistrar)->from($location)->post('/registrar/student-photos/save', ['upload' => $q['upload']])->assertSessionHasErrors('zip');
        $this->assertNull($this->student->fresh()->photo_path);

        $this->actingAs($this->registrar)->post('/registrar/student-photos/cancel', ['upload' => $q['upload']])->assertSessionHas('status');
        $this->assertSame([], Storage::disk('student_photos')->allFiles());

        // Expired after an hour.
        $location = $this->stage($this->zip(['A050.jpg' => self::jpeg()]))->headers->get('Location');
        foreach (Storage::disk('student_photos')->files('pending') as $f) {
            touch(Storage::disk('student_photos')->path($f), now()->subMinutes(61)->getTimestamp());
        }
        $this->assertSame(1, app(BulkPhotoUpload::class)->purgeExpired());
        $this->actingAs($this->registrar)->get($location)->assertRedirect('/registrar/student-photos')->assertSessionHasErrors('zip');
    }

    // ── Account pictures of student accounts ────────────────────────────────────────────────

    public function test_the_admin_cannot_upload_an_account_picture_for_a_student_account(): void
    {
        $admin = $this->makeAccount('admin', 'a@test.local');
        $studentUser = $this->makeAccount('student', 'invented.student@example.com');
        $this->student->update(['user_id' => $studentUser->id]);

        $this->actingAs($admin)->from("/admin/users/{$studentUser->id}/edit")
            ->post("/admin/users/{$studentUser->id}/photo", ['photo' => UploadedFile::fake()->image('me.jpg', 300, 300)])
            ->assertRedirect("/admin/users/{$studentUser->id}/edit")->assertSessionHasErrors('photo');
        $this->assertNull($studentUser->fresh()->photo_path);
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertSame(0, AuditLog::where('action', 'Uploaded user photo')->count());

        // The edit page offers no upload for a student account, only the pointer.
        $this->get("/admin/users/{$studentUser->id}/edit")->assertOk()
            ->assertSee('data-student-account-photo', false)
            ->assertDontSee(route('admin.users.photo.upload', $studentUser), false);

        // A staff account still can.
        $staff = $this->makeStaff('teacher', 'Teacher', 'teacher@test.local')->user;
        $this->post("/admin/users/{$staff->id}/photo", ['photo' => UploadedFile::fake()->image('me.jpg', 300, 300)])->assertSessionHasNoErrors();
        $this->assertNotNull($staff->fresh()->photo_path);
        $this->assertTrue(Storage::disk('public')->exists($staff->fresh()->photo_path));
    }

    public function test_a_student_account_shows_the_students_private_photo(): void
    {
        $admin = $this->makeAccount('admin', 'a@test.local');
        $studentUser = $this->makeAccount('student', 'invented.student@example.com');
        $this->student->update(['user_id' => $studentUser->id]);
        // An old public account picture is ignored, not shown.
        Storage::disk('public')->put('avatars/old.jpg', self::jpeg());
        $studentUser->forceFill(['photo_path' => 'avatars/old.jpg'])->save();
        $this->givePhoto($this->student);
        $photoUrl = route('students.photo', ['student' => $this->student, 'v' => substr(sha1($this->student->fresh()->photo_path), 0, 12)]);

        $this->assertSame($photoUrl, $studentUser->fresh()->avatarUrl());
        $this->actingAs($studentUser)->get('/student/dashboard')->assertOk()
            ->assertSee($photoUrl, false)->assertDontSee('avatars/old.jpg');
        foreach (['/admin/users', "/admin/users/{$studentUser->id}/panel", "/admin/users/{$studentUser->id}/edit"] as $page) {
            $this->actingAs($admin)->get($page)->assertOk()->assertSee($photoUrl, false)->assertDontSee('avatars/old.jpg');
        }
        // The Admin can still remove the old public picture.
        $this->delete("/admin/users/{$studentUser->id}/photo");
        $this->assertNull($studentUser->fresh()->photo_path);
        $this->assertFalse(Storage::disk('public')->exists('avatars/old.jpg'));
    }

    public function test_the_migration_takes_student_account_pictures_off_the_public_disk(): void
    {
        $withNone = $this->makeAccount('student', 'none@example.com');
        $this->student->update(['user_id' => $withNone->id]);
        $other = $this->student('A051', 'Maung Invented Has Photo');
        $withPhoto = $this->makeAccount('student', 'has@example.com');
        $other->update(['user_id' => $withPhoto->id]);
        $this->givePhoto($other);
        $kept = $other->fresh()->photo_path;
        $teacher = $this->makeStaff('teacher', 'Teacher', 'teacher@test.local')->user;
        foreach ([[$withNone, 'avatars/a.jpg'], [$withPhoto, 'avatars/b.jpg'], [$teacher, 'avatars/t.jpg']] as [$user, $path]) {
            Storage::disk('public')->put($path, self::jpeg());
            $user->forceFill(['photo_path' => $path])->save();
        }
        $migration = require database_path('migrations/2027_04_10_090000_move_student_photos_to_private_disk.php');

        ob_start();
        $migration->up();
        $out = ob_get_clean();
        $this->assertStringContainsString("1 kept as the student's photo, 1 removed", $out);
        $this->assertNull($withNone->fresh()->photo_path);
        $this->assertNull($withPhoto->fresh()->photo_path);
        $adopted = $this->student->fresh()->photo_path;
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{40}\.jpg$/', $adopted);
        $this->assertTrue(Storage::disk('student_photos')->exists($adopted));
        $this->assertSame($kept, $other->fresh()->photo_path);
        // Only the staff picture is left on the public disk.
        $this->assertSame(['avatars/t.jpg'], Storage::disk('public')->allFiles());
        $this->assertSame('avatars/t.jpg', $teacher->fresh()->photo_path);
    }

    // ── Moving the old photos, erasure ──────────────────────────────────────────────────────

    public function test_the_migration_moves_public_photos_to_private_storage_and_back(): void
    {
        Storage::disk('public')->put('student-photos/old.jpg', self::jpeg());
        $this->student->forceFill(['photo_path' => 'student-photos/old.jpg'])->save();
        $missing = $this->student('A051', 'Maung Invented Missing');
        $missing->forceFill(['photo_path' => 'student-photos/gone.jpg'])->save();
        $migration = require database_path('migrations/2027_04_10_090000_move_student_photos_to_private_disk.php');

        ob_start();
        $migration->up();
        $out = ob_get_clean();
        $this->assertStringContainsString('1 moved to private storage, 1 cleared', $out);
        $new = $this->student->fresh()->photo_path;
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{40}\.jpg$/', $new);
        $this->assertTrue(Storage::disk('student_photos')->exists($new));
        $this->assertFalse(Storage::disk('public')->exists('student-photos/old.jpg'));
        $this->assertNull($missing->fresh()->photo_path);

        ob_start();
        $migration->down();
        ob_end_clean();
        $back = $this->student->fresh()->photo_path;
        $this->assertStringStartsWith('student-photos/', $back);
        $this->assertTrue(Storage::disk('public')->exists($back));
        $this->assertSame([], Storage::disk('student_photos')->allFiles());
    }

    public function test_erasing_a_student_deletes_the_photo(): void
    {
        $this->givePhoto($this->student);
        $path = $this->student->photo_path;
        app(RetentionService::class)->eraseStudent($this->student, 'Invented request', $this->makeAccount('admin', 'a@test.local'));

        $this->assertNull($this->student->fresh()->photo_path);
        $this->assertFalse(Storage::disk('student_photos')->exists($path));
    }
}
