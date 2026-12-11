# Access matrix: 9 roles and a signed-out visitor (496fd76)

Run on 11 December against the local production-mode copy (`yasis_load`, migrated to 496fd76, 149 migrations), with real HTTP requests (`scripts/access-matrix.php`). One invented account per role. The full table, route by route, is in `raw/access/access-matrix.md` and `.json`.

**How it works.** For every route (method and path) the script reads who should get in from the route's own middleware (`role:…`, `permission:…`, or any signed-in user). Every role that should **not** get in sends the request anyway (with a CSRF token on POST, PUT and DELETE) and must be refused: 403 for a signed-in role, a redirect to the sign-in page for a visitor. The role check runs before the controller, so a refused request changes nothing. Allowed GET pages are opened and their status recorded. Allowed POST, PUT and DELETE requests are not sent, so the run changes no data; the feature tests cover them.

## Result

**No role reached a page or an action it should not.** No request answered with a server error.

| | Count |
|---|---:|
| Routes (method and path) | 534 |
| Requests sent (9 roles and signed out) | 4,430 |
| Requests from a role that should not get in | 3,926 |
| … refused (403, or a redirect to sign in for a visitor) | 3,512 |
| … answered 404 before the role check (explained below) | 414 |
| Allowed pages opened: 200 / redirect / no such record | 256 / 146 / 96 |
| Server errors (5xx) | 0 |

**Where a real record could be put in the address, every role that should not get in was refused**: 3,073 refusals, 0 exceptions (36 cells were skipped by design, such as signing out).

## The 414 answered 404

None of them is access. They come in two groups:

- **179 on `/admissions/…`.** Online registration is switched off on this copy, as on staging. The registration switch answers 404 for everyone, including the Registrar and Admin, before the sign-in and role checks.
- **235 on 31 routes that take a record in the address** (a behaviour report, a lesson plan, a DHSC document, a grade change request, …) where the test data had no such record. Laravel looks the record up before the role check runs, so a missing record is a 404 for every role. On the same routes with a record, the role check refuses as expected.

A side effect worth knowing: a signed-in user can tell from 404 or 403 whether a record number exists on a route they are not allowed to use. Record numbers are sequential, so this gives away little. It is recorded here and not treated as a defect.
