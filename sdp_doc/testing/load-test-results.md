# Load test results

All runs are against the local production-mode copy (`environment-notes.md`) with the scaled-up invented data: 1,100 students, 153,756 attendance records and 76,699 marks. The user mix and the steps are in `scripts/k6/mix.js`; the raw output is in `raw/k6/`.

**The test machine.** The web server, PHP, the database and the load generator (k6) all ran on one laptop: Intel Core i7-1165G7, 4 cores (8 threads), 16 GB. Above about 100 users the numbers show the laptop's limit as much as the app's: k6 itself competes with the server for the same 4 cores. Staging (shared hosting) only ever gets the light 25-user read-only run.

## Load run on 47cce82 (after #95–#98), recorded as found

Stepped from 10 to 200 simulated users over about 28 minutes. Each user signs in and works through their role's usual pages (parents, students, teachers, the Registrar, the Principal, the VP and the Admin), with think time between pages. Teachers also save attendance and marks.

| Active users (hold level) | Requests | Requests/s | Median | p95 | Errors |
|---:|---:|---:|---:|---:|---:|
| 11 | 426 | 2.5 | 0.16 s | 0.54 s | 0% |
| 26 | 984 | 5.3 | 0.18 s | 0.63 s | 0% |
| 51 | 1,778 | 9.7 | 0.29 s | 1.2 s | 0.1% |
| 100 | 2,005 | 13.3 | 1.7 s | 9.7 s | 0.1% |
| 151 | 2,575 | 14.1 | 2.9 s | 22.7 s | 0.7% |
| 200 | 2,525 | 13.7 | 3.9 s | 45 s | 2.9% |
| **Whole run** | **14,616** | 9.6 | 1.4 s | 19.7 s | **0.79%** |

- **Up to about 50 users** the pages stay well under the 2 s target (p95 1.2 s), with one error in 1,778 requests.
- **Throughput levels off at about 13–14 requests per second** from 100 users on: past that, extra users only wait longer. This is where the shared laptop runs out of CPU.
- **The 116 failed requests** were:
  - 99 timeouts (k6 gives up after 60 s), all at 150–200 users: the laptop's limit;
  - 17 server errors (HTTP 500), all the same database deadlock when teachers opened gradebooks at the same time. This was a real bug: see below.
- **Sign-ins:** 6 of 409 failed, all at 150–200 users: 5 timeouts, and 1 where the sign-in page redirected because the session was still active. None was a correct password refused.
- **The lockout check worked:** 5 wrong passwords were answered as wrong, and the 6th found the account locked. Wrong names are answered the same way as wrong passwords.
- The Principal and VP dashboards are the slowest pages under load (median 11–12 s at the higher levels): they are the whole-school summaries described in `performance-notes.md`.

Raw: `raw/k6/load-final-47cce82.*` (k6 summary, per-request CSV, the app's error log).

## Bug found: opening a gradebook deadlocked

Every gradebook open in an open term ran `GradebookTemplateService::adopt()`, which locked the gradebook's categories (`SELECT … FOR UPDATE`) even when nothing needed converting: 0 of the 1,870 categories in the test data did. The lookup merged three single-column indexes, so the lock also reached other gradebooks' rows, and two teachers opening different gradebooks at the same moment could deadlock. The database's deadlock report showed the same statement on both sides.

The code dates from before #95–#98; it showed only now because this was the first run with many teachers at once.

Fixed in its own PR: an open checks without a lock first and returns when the gradebook is already on the template, plus an index on `(section_id, subject_id, term_id)` and up to 3 tries. The load run is repeated after that fix is deployed.
