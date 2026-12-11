# Testing summary for report section 4.4 (headline numbers)

Code tested: **496fd76** (main after #109), on staging since 11 December 2026. The local runs used a production-mode copy with invented, school-sized data: **1,100 students, 60 teachers, 153,756 attendance records and 76,699 marks**, on one laptop (i7-1165G7, 4 cores, 16 GB) that ran the server and the load generator together. Details are in the files named in brackets.

## Performance and load (`load-test-results.md`, `performance-notes.md`)

- **Final load run, 10 → 200 simulated users over 28 minutes: 16,405 requests, 0 server errors, 0.45% failed.** Every failure was a 60-second timeout at 150–200 users, when the laptop was saturated.
- **Up to 100 users at once, not one request failed.** p95 response time: 0.8 s at 25 users, 1.2 s at 50, 3.8 s at 100.
- **Throughput levels off at about 17 requests per second** on the laptop (about 14 on 47cce82, before the last fixes).
- **Staging (shared hosting), 25 users, read only, 5 minutes: median 0.13 s, p95 0.43 s, slowest request 0.94 s**, 946 requests. Its only errors were 16 refusals for one teacher account that has no classes (intended behaviour).
- Teachers saved marks and attendance throughout the load run. The sign-in lockout held under load: the 6th wrong password found the account locked, and the per-IP limit answered after 15 unknown names.

## What the testing found and fixed

| Run | What it found | Fix | Result |
|---|---|---|---|
| 10-user smoke | Two audit writes at the same moment deadlocked (2 of 23 sign-ins failed) | #95 | 0 errors on rerun |
| Smoke timings | Attendance worked out once per student instead of once per class | #96 | Family pages 2–4 s → **0.2–0.4 s** |
| Smoke timings | Whole-school dashboards read every record | #97, #98 | Principal 5.8 → **1.5 s**, VP 4.7 → **1.3 s** (one user) |
| Load run on 47cce82 (10 Dec) | **17 server errors**: opening a gradebook deadlocked when many teachers opened one at once | #99 | **0 server errors** in both later runs |
| ZAP scan of staging | `/apply` had no security headers; `X-Powered-By` gave away the PHP version; unused axios in the shipped script | #100 | Confirmed on staging on 496fd76 |

Load runs before and after (same data and steps; errors over the whole run): 47cce82 **0.79%** (17 server errors) → f362c39 1.35% (0 server errors; only laptop timeouts) → 496fd76 **0.45%** (0 server errors). p95 at 100 users: 8.5 s → 12.0 s → **3.8 s**.

## Security (`security-results.md`, `access-matrix-results.md`)

- **Access matrix: 534 routes × 9 roles and signed out, 4,430 requests. No role reached a page or action it should not; 0 server errors.** Wherever a real record was in the address, all 3,073 requests from roles without access were refused.
- **SSL Labs grade A** on all 4 addresses; TLS 1.2 and 1.3 only; plain HTTP redirects to HTTPS.
- **OWASP ZAP passive scans** (signed out, signed in, and from `/apply`): no high-confidence issue in the app; the remaining alerts are explained (Alpine.js needs `unsafe-eval` in the CSP; the CSRF cookie is readable by design).
- **Audit trail:** the hash chain verified after every deploy and test (511 entries after the deploy, 605 after the staging load); a forged `X-Forwarded-For` did not change the logged address.
- **Dependencies:** `npm audit` 0. **`composer audit`: 7 advisories published 7–9 December** (Laravel 12.75.0, guzzle 7.17.2). One may have been reachable through the public `/apply` form. Fixed by patch-level updates (Laravel 12.77.0, guzzle 7.17.5): `composer audit` now reports none.

## Deployment and data model

- Deploy of 496fd76 to staging: backups first, 4 additive migrations (149 in all), **all 9 roles signed in and saw their dashboards**, audit chain intact, `.env` and `.htaccess` unchanged.
- **Data dictionary: 102 tables, 1,062 columns, 213 foreign keys** from 149 migrations (`data-dictionary.md`).

## Not run, by decision

The stepped stress run and the ZAP active scan on the local copy. The two full load runs and the per-fix timings are the evidence for performance.
