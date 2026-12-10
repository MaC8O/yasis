<?php

use App\Models\Section;
use App\Models\Term;
use App\Models\User;
use App\Services\GradebookTemplateService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

/*
 * Child process for ConcurrentGradebookOpensTest: opens gradebooks (GradebookTemplateService::adopt,
 * what every gradebook page does first) in a loop, starting at an agreed moment so several processes
 * open gradebooks at the same time.
 *   php concurrent-gradebook-opener.php <user id> <section ids, comma-separated> <subject id> <term id> <rounds> <start at (unix ms)> <label>
 * Runs only against the test database (it inherits the test run's environment).
 */
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[$self, $userId, $sectionIds, $subjectId, $termId, $rounds, $startAt, $label] = $argv;
$db = DB::connection()->getDatabaseName();
if ($db !== 'yasis_test') {
    fwrite(STDERR, "Refusing to write outside the test database ($db).\n");
    exit(2);
}
$user = User::findOrFail((int) $userId);
$term = Term::findOrFail((int) $termId);
$sections = Section::whereIn('id', explode(',', $sectionIds))->get()->keyBy('id');
$order = array_map('intval', explode(',', $sectionIds));
$templates = app(GradebookTemplateService::class);

while ((int) (microtime(true) * 1000) < (int) $startAt) {
    usleep(1000);
}
$opened = 0;
$errors = [];
for ($i = 0; $i < (int) $rounds; $i++) {
    foreach ($order as $sectionId) {
        try {
            $templates->adopt($sections[$sectionId], (int) $subjectId, $term, $user);
            $opened++;
        } catch (Throwable $e) {
            $errors[] = get_class($e).': '.substr($e->getMessage(), 0, 160);
        }
    }
}
echo json_encode(['label' => $label, 'opened' => $opened, 'errors' => $errors]);
