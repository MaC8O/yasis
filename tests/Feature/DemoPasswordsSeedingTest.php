<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\Concerns\DemoPasswords;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * DEMO_PASSWORDS_FILE (optional, local): a CSV of passwords for seeded accounts. Without it, seeding
 * is exactly as it was: the demo password "password", random ones for accounts that never sign in.
 */
class DemoPasswordsSeedingTest extends TestCase
{
    use RefreshDatabase, SeedsCoreData;

    private ?string $csv = null;

    protected function setUp(): void
    {
        parent::setUp();
        DemoPasswords::reset();
    }

    protected function tearDown(): void
    {
        if ($this->csv !== null && is_file($this->csv)) {
            unlink($this->csv);
        }
        DemoPasswords::reset();
        parent::tearDown();
    }

    private function csv(string $contents): string
    {
        $this->csv = sys_get_temp_dir().DIRECTORY_SEPARATOR.'invented-demo-passwords-'.bin2hex(random_bytes(4)).'.csv';
        file_put_contents($this->csv, $contents);

        return $this->csv;
    }

    public function test_seeding_without_the_setting_behaves_as_before(): void
    {
        $this->assertSame('', (string) config('seeding.demo_passwords_file'));
        $this->seedRoles();
        $this->seed(DatabaseSeeder::class);

        foreach (['admin@yasis.edu', 'principal@yasis.edu', 'teacher@yasis.edu', 'hr@yasis.edu', 'guardian@yasis.edu', 'student@yasis.edu', 'hr.treasurer@yasis.edu'] as $email) {
            $this->assertTrue(Hash::check('password', User::where('email', $email)->firstOrFail()->password), "{$email} should have the demo password");
        }
        // Accounts that never sign in keep their random passwords.
        $random = User::where('email', 'like', '%@internal.yasis.edu')->first();
        $this->assertNotNull($random);
        $this->assertFalse(Hash::check('password', $random->password));
        $family = User::where('email', 'like', '%@family.yasis.edu')->first();
        $this->assertNotNull($family);
        $this->assertFalse(Hash::check('password', $family->password));
    }

    public function test_a_listed_account_gets_its_csv_password_and_the_rest_are_unchanged(): void
    {
        config(['seeding.demo_passwords_file' => $this->csv("email,status,roles,password\nteacher@yasis.edu,Active,teacher,Invented-Teacher-1\nSTUDENT@yasis.edu,Active,student,Invented-Student-2\nhr.treasurer@yasis.edu,Pending,treasurer,Invented-Pending-3\n")]);
        $this->seedRoles();
        $this->seed(DatabaseSeeder::class);

        $this->assertTrue(Hash::check('Invented-Teacher-1', User::where('email', 'teacher@yasis.edu')->firstOrFail()->password));
        $this->assertTrue(Hash::check('Invented-Student-2', User::where('email', 'student@yasis.edu')->firstOrFail()->password));
        $this->assertTrue(Hash::check('Invented-Pending-3', User::where('email', 'hr.treasurer@yasis.edu')->firstOrFail()->password));
        $this->assertFalse(Hash::check('password', User::where('email', 'teacher@yasis.edu')->firstOrFail()->password));
        // Not listed: as before.
        $this->assertTrue(Hash::check('password', User::where('email', 'admin@yasis.edu')->firstOrFail()->password));
        $this->assertTrue(Hash::check('password', User::where('email', 'guardian@yasis.edu')->firstOrFail()->password));
        // Status and password_set_at come from the seeders and the User model, not from the CSV.
        $this->assertSame('Pending', User::where('email', 'hr.treasurer@yasis.edu')->firstOrFail()->status);
    }

    public function test_a_missing_empty_or_odd_file_changes_nothing(): void
    {
        $check = fn (string $email, ?string $default) => Hash::check('password', DemoPasswords::hashFor($email, $default));

        config(['seeding.demo_passwords_file' => '']);
        $this->assertTrue($check('teacher@yasis.edu', 'password'));

        DemoPasswords::reset();
        config(['seeding.demo_passwords_file' => sys_get_temp_dir().DIRECTORY_SEPARATOR.'no-such-invented-file.csv']);
        $this->assertTrue($check('teacher@yasis.edu', 'password'));

        // No email column, or an empty file: ignored.
        DemoPasswords::reset();
        config(['seeding.demo_passwords_file' => $this->csv("name,password\nTeacher,Invented-1\n")]);
        $this->assertTrue($check('teacher@yasis.edu', 'password'));
        DemoPasswords::reset();
        config(['seeding.demo_passwords_file' => $this->csv('')]);
        $this->assertTrue($check('teacher@yasis.edu', 'password'));
    }

    public function test_the_csv_is_read_with_a_bom_any_case_and_a_last_column_password(): void
    {
        // A byte order mark, "Email" in capitals, and no column called password: the last column is it.
        config(['seeding.demo_passwords_file' => $this->csv("\xEF\xBB\xBFEmail,Status,Roles,Secret\r\nTeacher@YASIS.edu,Active,teacher,Invented-Last-1\r\n")]);

        $this->assertTrue(Hash::check('Invented-Last-1', DemoPasswords::hashFor('teacher@yasis.edu', 'password')));
        // An unlisted account without a default gets a random password, never "password".
        $this->assertFalse(Hash::check('password', DemoPasswords::hashFor('someone.else@yasis.edu')));
    }
}
