<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SystemSetting;
use App\Services\AuditIntegrityService;
use App\Services\AuditService;
use App\Services\SchoolLogo;
use App\Support\BackupStatus;
use App\Support\DeployRecord;
use App\Support\GitInfo;
use App\Support\MailSetup;
use App\Support\SchoolProfile;
use App\Support\SecurityPolicy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * System Settings (Admin only): the school profile and logo, the security limits, e-mail, system
 * information and backups. Academic rules are on the Principal's Setup & Controls, not here.
 *
 * Only settings the app really reads are on this page (owner's decision, 10 December): the earlier
 * localization, notification, SMTP and maintenance fields did nothing and were removed; their stored
 * values are left unused. Each section saves on its own, and every change is audited field by field.
 */
class SystemSettingsController extends Controller
{
    /** The fields each section saves. Security limits: SecurityPolicy reads these keys. */
    public function fields(): array
    {
        return [
            'profile' => [
                'institution_name' => ['label' => 'School name (English)', 'type' => 'text', 'rules' => ['required', 'string', 'max:150'],
                    'help' => 'Used everywhere: page titles, the sign-in page, every PDF (the report card cover in capitals) and e-mails.'],
                'institution_name_my' => ['label' => 'School name (Myanmar)', 'type' => 'text', 'rules' => ['nullable', 'string', 'max:150'], 'lang' => 'my',
                    'help' => 'Shown under the English name on the sign-in page and the application form. Not on PDFs: they can\'t lay out Myanmar script.'],
                'institution_address' => ['label' => 'Address', 'type' => 'text', 'rules' => ['nullable', 'string', 'max:300']],
                'institution_phone' => ['label' => 'Phone', 'type' => 'text', 'rules' => ['nullable', 'string', 'max:50']],
                'institution_email' => ['label' => 'E-mail', 'type' => 'email', 'rules' => ['nullable', 'email:rfc', 'max:150']],
            ],
            'security' => [
                'lockout_threshold' => ['label' => 'Failed logins before lockout', 'type' => 'number', 'min' => 3, 'max' => 10, 'default' => '5',
                    'help' => 'Wrong passwords in a row before the account is locked.'],
                'lockout_minutes' => ['label' => 'Lockout duration (minutes)', 'type' => 'number', 'min' => 5, 'max' => 60, 'default' => '15'],
                'login_throttle_ip_per_min' => ['label' => 'Failed logins per minute per IP', 'type' => 'number', 'min' => 5, 'max' => 100, 'default' => '20',
                    'help' => 'Blocks password-spraying across many accounts from one address. Counts failures only, so staff signing in from one school address are never held up.'],
                'session_timeout_minutes' => ['label' => 'Sign out after idle (minutes)', 'type' => 'number', 'min' => SecurityPolicy::IDLE_MIN, 'max' => SecurityPolicy::IDLE_MAX, 'default' => (string) SecurityPolicy::IDLE_DEFAULT,
                    'help' => 'Everyone is warned 2 minutes before.'],
                'password_min_length' => ['label' => 'Minimum password length', 'type' => 'number', 'min' => 8, 'max' => 64, 'default' => '8'],
                'password_require_mixed' => ['label' => 'Require upper and lower case and a number', 'type' => 'bool', 'default' => '1'],
                'force_reset_new_accounts' => ['label' => 'New accounts choose their own password at first sign-in', 'type' => 'bool', 'default' => '1'],
            ],
        ];
    }

    public function index()
    {
        $values = [];
        foreach ($this->fields() as $fields) {
            foreach ($fields as $key => $field) {
                $values[$key] = SystemSetting::get($key, $field['default'] ?? (SchoolProfile::DEFAULTS[$key] ?? ''));
            }
        }

        return view('admin.settings.index', [
            'fields' => $this->fields(),
            'values' => $values,
            'hasLogo' => SchoolLogo::hasUpload(),
            'mail' => MailSetup::summary(),
            'system' => $this->systemInformation(),
            'backup' => BackupStatus::latest(),
            'backupDir' => BackupStatus::dir(),
            'fixedLimits' => [
                ['Application form: submissions', '5 an hour from one address', 'Set in the code'],
                ['Application form: status look-ups', '10 a minute from one address', 'Set in the code'],
            ],
        ]);
    }

    /** Saves the fields of one section that were sent; each change is audited with its old and new value. */
    public function update(Request $request, AuditService $audit)
    {
        $all = array_merge(...array_values($this->fields()));
        $sent = array_intersect_key($all, $request->all());
        $rules = [];
        foreach ($sent as $key => $field) {
            $rules[$key] = $field['rules'] ?? match ($field['type']) {
                'number' => ['required', 'integer', 'min:'.$field['min'], 'max:'.$field['max']],
                'bool' => ['required', Rule::in(['0', '1'])],
            };
        }
        $data = $request->validate($rules, [], collect($sent)->map(fn ($f) => mb_strtolower($f['label']))->all());

        // The settings and their audit entry are saved together. Never add a secret to this page: its
        // old and new values go in the audit log.
        $changes = DB::transaction(function () use ($sent, $data, $request, $audit) {
            $changes = [];
            foreach ($sent as $key => $field) {
                $old = SystemSetting::get($key, $field['default'] ?? (SchoolProfile::DEFAULTS[$key] ?? ''));
                $new = trim((string) ($data[$key] ?? ''));
                if ($old !== $new) {
                    SystemSetting::set($key, $new);
                    $changes[$key] = ['from' => $old, 'to' => $new];
                }
            }
            if ($changes !== []) {
                $audit->log($request->user(), 'Updated system settings', 'SystemSetting', null, ['changes' => $changes]);
            }

            return $changes;
        });
        $tab = array_intersect_key($sent, $this->fields()['security']) ? 'security' : 'profile';
        if ($changes === []) {
            return back()->with(['status' => 'Nothing was changed.', 'settings_tab' => $tab]);
        }
        SchoolProfile::refresh();

        return back()->with(['status' => count($changes) === 1 ? 'Setting saved.' : count($changes).' settings saved.', 'settings_tab' => $tab]);
    }

    public function uploadLogo(Request $request, SchoolLogo $logo)
    {
        $request->validate(['logo' => ['required', 'file', 'max:'.(SchoolLogo::MAX_BYTES / 1024)]], [
            'logo.required' => 'Choose a PNG or JPG file.',
            'logo.max' => 'The logo may not be larger than 4 MB.',
        ]);
        $logo->store($request->file('logo'), $request->user());

        return back()->with('status', 'Logo uploaded. The browser tab, the menu, the sign-in page, the error pages and the PDFs now use it.');
    }

    public function removeLogo(Request $request, SchoolLogo $logo)
    {
        return back()->with('status', $logo->remove($request->user()) ? 'Logo removed: the default icon is used again.' : 'There was no uploaded logo.');
    }

    /** Checks the audit log's hash chain now (it can take a while on a long log, so not on every page view). */
    public function verifyChain(AuditIntegrityService $integrity)
    {
        $result = $integrity->verify();

        return back()->with('chain', $result);
    }

    private function systemInformation(): array
    {
        $deploy = DeployRecord::last();
        $connection = DB::connection();
        try {
            $dbVersion = (string) ($connection->selectOne('select version() as v')->v ?? '');
            $dbBytes = (int) ($connection->selectOne('select coalesce(sum(data_length + index_length), 0) as b from information_schema.tables where table_schema = ?', [$connection->getDatabaseName()])->b ?? 0);
        } catch (\Throwable) {
            [$dbVersion, $dbBytes] = ['unknown', null];
        }
        $folders = [];
        foreach (['applications' => 'Application documents', 'lesson-plans' => 'Lesson plans', 'student-photos' => 'Student photos', 'fee-imports' => 'Fee imports', 'dhsc-results' => 'DHSC results (MYUM documents)', 'branding' => 'Logo and icons'] as $dir => $label) {
            $folders[] = [$label, self::folderBytes(storage_path('app/private/'.$dir))];
        }

        return [
            'commit' => GitInfo::head(),
            'deploy' => $deploy,
            'php' => PHP_VERSION,
            'database' => $dbVersion,
            'databaseBytes' => $dbBytes,
            'folders' => $folders,
            'timezone' => config('app.timezone').' (UTC'.now(config('app.timezone'))->format('P').')',
        ];
    }

    private static function folderBytes(string $dir): int
    {
        if (! is_dir($dir)) {
            return 0;
        }
        $bytes = 0;
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)) as $file) {
            $bytes += $file->isFile() ? $file->getSize() : 0;
        }

        return $bytes;
    }
}
