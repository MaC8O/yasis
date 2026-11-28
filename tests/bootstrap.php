<?php

/*
 * PHPUnit bootstrap: one test run at a time per test database.
 *
 * Every run starts with `migrate:fresh` on the shared test database (yasis_test). Two runs that
 * overlap drop and recreate each other's tables, so the first tests of each fail with random
 * QueryExceptions ("table already exists", "migrations doesn't exist", errno 150) and then the
 * rest pass: issue #33. A second run now stops at once with a clear message instead.
 *
 * The lock is a MySQL named lock held on its own connection for the whole run. MySQL releases it
 * when that connection closes, so a run that crashes or is killed never leaves a stale lock, and
 * two checkouts on this PC that share the database are covered too.
 */

require __DIR__.'/../vendor/autoload.php';

(function () {
    if (getenv('DB_CONNECTION') !== 'mysql') {
        return;
    }

    $database = (string) getenv('DB_DATABASE');
    $dsn = sprintf('mysql:host=%s;port=%s', getenv('DB_HOST') ?: '127.0.0.1', getenv('DB_PORT') ?: '3306');

    try {
        $pdo = new PDO($dsn, (string) getenv('DB_USERNAME'), (string) getenv('DB_PASSWORD'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    } catch (PDOException) {
        return; // MySQL is down: leave it to the tests to report the connection error as before.
    }

    $lock = substr('yasis-test-run:'.$database, 0, 64);
    if ((int) $pdo->query('SELECT GET_LOCK('.$pdo->quote($lock).', 0)')->fetchColumn() !== 1) {
        fwrite(STDERR, PHP_EOL."Another test run is using the `{$database}` database. Wait for it to finish (or stop it), then run the tests again.".PHP_EOL);
        exit(1);
    }

    // Keep the connection, and so the lock, until the process ends.
    $GLOBALS['__yasisTestRunLock'] = $pdo;
})();
