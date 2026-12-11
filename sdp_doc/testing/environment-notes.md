# Testing notes: the local test environment

Findings about the local test setup, **not app bugs**. They are recorded so the results can be read correctly.

## Local set-up

- **Copy:** a separate git worktree (`D:\SDP\yasis-load`) with production settings:
  - `APP_ENV=production`, `APP_DEBUG=false`;
  - config, route, view and event caches built;
  - sessions and cache in the database, and `SESSION_ENCRYPT=true`, as on staging.
- **Database:** its own, `yasis_load`, on the local MariaDB 10.4.24 (XAMPP). Staging runs MariaDB 12.3.4.
- **Web server:** Laragon's Apache 2.4.54 with mod_fcgid and PHP 8.3.13 (NTS), on port 8081.
  - OPcache is on, with JIT tracing, as on staging.
  - Up to 16 PHP processes.
  - XAMPP's own Apache on port 80 was left alone.
- **Hardware:** one laptop, an Intel i7-1165G7 (4 cores, 8 threads) with 16 GB of RAM. The load generator (k6) runs on the same machine as the server, so the local numbers are a lower bound for what a dedicated server would manage.
- **Data:** the demo seed, scaled up with invented records (`scripts/scale-up.php`):
  - 1,100 students, 40 classes and 60 teachers;
  - 900 new guardian accounts and 538 student sign-ins;
  - 153,756 attendance records and 76,699 Term 3 marks;
  - 1,026 fee ledgers.

  A snapshot of this data is restored before each run.

## Environment finding 1: MariaDB 10.4 returns wrong results for long IN lists

**What happened:** on the local MariaDB 10.4.24, a query with `IN (…)` of 1,000 values or more could miss rows that exist. With 1,027 ids, it missed one.

**Why:** MariaDB converts an `IN` list of `in_predicate_conversion_threshold` (default 1,000) or more values into a table. In 10.4 that conversion gave wrong results here.

**Effect locally:** the scale-up's 1,026-account fee import failed with a duplicate key. A balance row that exists wasn't found, so the importer tried to insert it again.

**Staging:** the same read-only check on staging's MariaDB 12.3.4 is correct at 999, 1,027 and 5,000 values.

**What was done:** for the test period, the local server runs with `SET GLOBAL in_predicate_conversion_threshold = 0`, which turns the conversion off. This has to be set again after a MariaDB restart.

**Conclusion:** not an app bug, because production runs MariaDB 12. Any server on MariaDB 10.3 or 10.4 would need the same setting.

## Environment finding 2: Windows file-lock race when compiling a view

**What happened:** now and then, two PHP processes compiled the same Blade view at the same moment. One failed with `rename(…\storage\framework\views\….tmp, ….php): Access is denied`, and that request returned a 500. This happened twice in the 10-user smoke test after fix 1.

**Why:** on Windows a file can't be replaced while another process has it open. Linux (staging) replaces it atomically.

**Why the views were compiled at runtime at all:** the views compiled by `view:cache` from the command line weren't reused by the web server, so each page compiled again the first time it was opened.

**What was done:** every run now starts with a single warm-up pass, one request at a time, so each view is compiled before the load starts.

**Conclusion:** not an app bug, and it can't happen on staging.

## Smoke runs kept as evidence

| Run | When | Result |
|---|---|---|
| `raw/k6/smoke-before-fix1.*` | 10 users, 1 minute, before fix 1 (#95) | 2 of 23 sign-in requests failed with a 500 (audit deadlock); the app log had 3 deadlock errors |
| `raw/k6/smoke-after-fix1.*` | the same, on the fix, starting cold right after a database restore | 22 of 22 sign-ins succeeded, no deadlock; 2 view-compile errors (finding 2). Timings not comparable (cold start). |
