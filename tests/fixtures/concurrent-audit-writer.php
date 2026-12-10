<?php

/*
 * Child process for ConcurrentAuditWritesTest: appends audit entries through AuditService as fast
 * as it can, starting at an agreed moment so several processes write at the same time.
 *   php concurrent-audit-writer.php <user id> <count> <start at (unix ms)> <label>
 * Runs only against the test database (it inherits the test run's environment).
 */
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

[$self, $userId, $count, $startAt, $label] = $argv;
$db = Illuminate\Support\Facades\DB::connection()->getDatabaseName();
if ($db !== 'yasis_test') {
    fwrite(STDERR, "Refusing to write outside the test database ($db).\n");
    exit(2);
}
$user = App\Models\User::findOrFail((int) $userId);
$audit = app(App\Services\AuditService::class);

while ((int) (microtime(true) * 1000) < (int) $startAt) {
    usleep(1000);
}
$written = 0;
$errors = [];
for ($i = 1; $i <= (int) $count; $i++) {
    try {
        $audit->log($user, 'Concurrent audit test', 'User', $user->id, ['writer' => $label, 'n' => $i]);
        $written++;
    } catch (Throwable $e) {
        $errors[] = get_class($e).': '.substr($e->getMessage(), 0, 160);
    }
}
echo json_encode(['label' => $label, 'written' => $written, 'errors' => $errors]);
