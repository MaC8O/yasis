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

## Load run on the gradebook fix (f362c39), same steps

| Active users | Requests | Median | p95 | Errors | Before the fix (47cce82): p95, errors |
|---:|---:|---:|---:|---:|---|
| 11 | 435 | 0.15 s | 0.49 s | 0% | 0.54 s, 0% |
| 26 | 973 | 0.18 s | 0.51 s | 0% | 0.63 s, 0% |
| 51 | 1,757 | 0.36 s | 1.5 s | 0% | 1.2 s, 0.1% |
| 100 | 1,585 | 2.4 s | 12.2 s | 0% | 9.7 s, 0.1% |
| 151 | 1,899 | 4.6 s | 40 s | 2.6% | 22.7 s, 0.7% |
| 200 | 2,528 | 4.4 s | 54 s | 4.4% | 45 s, 2.9% |
| **Whole run** | **13,234** | 1.6 s | 24.6 s | **1.35%** | 19.7 s, 0.79% |

- **No server errors:** 0 HTTP 500s and an empty app error log, against 17 deadlocks before. Up to 100 users not one request failed.
- **All 179 failures were 60-second timeouts at 150–200 users**, spread over every kind of page (parent and student pages as much as the gradebook). Those steps came out slower than in the first run for every page, not just the ones the fix touches, so this is run-to-run variance on the overloaded laptop (heat; a headless browser for SSL Labs also ran for a few minutes during this run). The overload steps are not a stable comparison on this machine.
- **The fix on its own**, one user, 7 runs each, 3 teachers' gradebooks (`raw/query-counts/fix5-*`):

  | Gradebook | Before (47cce82) | After (f362c39) |
  |---|---:|---:|
  | Class 3, subject 1 | 335 ms, 129 queries | 234 ms, 128 queries |
  | Class 3, subject 2 | 304 ms, 128 queries | 203 ms, 127 queries |
  | Class 3, subject 3 | 465 ms, 128 queries | 379 ms, 127 queries |

Raw: `raw/k6/load-fix-f362c39.*`.

## Load run on the final code (496fd76, 11 December), same steps

The same profile, data and laptop, on the code now on staging (#99 to #109). The table is per hold level: the 3 minutes at each level, ramps left out (`scripts/k6/holds.py`; the two earlier runs, counted the same way, are in `raw/k6/*-holds.md`, so their figures differ slightly from the tables above, which counted by the number of active users).

| Users (hold) | Requests/s | Median | p95 | Errors | 47cce82: p95, errors | f362c39: p95, errors |
|---:|---:|---:|---:|---:|---|---|
| 10 | 2.2 | 0.15 s | 0.9 s | 0% | 0.5 s, 0% | 0.4 s, 0% |
| 25 | 5.3 | 0.16 s | 0.8 s | 0% | 0.6 s, 0% | 0.5 s, 0% |
| 50 | 10.1 | 0.22 s | 1.2 s | 0% | 1.2 s, 0.11% | 1.6 s, 0% |
| 100 | 17.0 | 0.82 s | 3.8 s | 0% | 8.5 s, 0.12% | 12.0 s, 0% |
| 150 | 16.8 | 2.1 s | 15.4 s | 0.40% | 22.9 s, 0.72% | 40.3 s, 2.75% |
| 200 | 17.4 | 2.7 s | 29.3 s | 1.63% | 45.0 s, 2.90% | 52.3 s, 3.93% |
| **Whole run** | 10.9 | 0.97 s | 13.2 s | **0.45%** | 19.7 s, 0.79% | 24.6 s, 1.35% |

- **16,405 requests, no server error** (0 HTTP 500s, empty app log). The 74 failures were all 60-second timeouts at 150–200 users, spread over 21 kinds of page (teacher attendance 8, teacher and parent dashboards 7 each, …; `raw/k6/load-final-496fd76-timeouts.txt`): the laptop's limit, not one slow page.
- **Throughput** levels off at about **17 requests per second** (about 14 on 47cce82), and the 100-user p95 fell from 8.5 s to 3.8 s.
- **Marks and attendance saves** worked throughout: every "marks saved" and "attendance saved" check that got an answer passed.
- **Lockout under load:** 5 wrong passwords were answered as wrong and the 6th found the account locked; after 15 unknown names from one address, the per-IP limit answered the next 5 ("ip throttled").
- The slowest pages are still the whole-school summaries: Principal dashboard median 7.7 s and VP 6.0 s over the whole run (`performance-notes.md`).

Raw: `raw/k6/load-final-496fd76.*` (k6 summary, per-request CSV, analysis, holds, timeouts, the app's error log).

## Staging: 25 users, read only (496fd76, 11 December)

Five minutes against `isms.morgan-dev.site`: 1 minute ramping to 25 users, 3 minutes at 25, 1 minute down. Each user signs in once with a demo account from the password file (read by k6 at start, never written anywhere) and only opens pages, 5–10 s apart. The role weights are the local ones (teachers 40%, parents 35%, Registrar 10%, students 10%, Admin, Principal and VP 5%); each teacher user takes a different teacher account.

| Requests | Requests/s | Median | p95 | Max | Errors |
|---:|---:|---:|---:|---:|---:|
| 946 | 3.0 | 0.13 s | 0.43 s | 0.94 s | 16 (1.7%) |

- **Every page's p95 was under 0.7 s**; the slowest was the parent fee statement (PDF data, median 0.46 s). Every user signed in. The host's "Checking your browser" page never appeared and no session was lost.
- **The 16 errors were all one teacher account** with no teaching assignments: its Gradebook and Class Attendance pages answer 403 ("No subject assignments this school year." / "No classes assigned."), 8 times each. That refusal is in the code on purpose; the other 15 active teachers get 200 on both pages (checked on the server for all 16). See the summary for the decision it raises.
- **Afterwards:** `laravel.log` unchanged, the audit chain verified (605 entries). The run added 26 "Logged in", 25 "Viewed student record" and 30 "Downloaded guardian fee statement" entries, which the app records for every such view, and 13 "Moved gradebook onto the template": opening a gradebook that has no categories yet gives it the template's five empty categories (nothing renamed, moved or archived, no marks touched). A teacher opening those gradebooks would have done the same.

Raw: `raw/k6/staging-25-496fd76.*`.
