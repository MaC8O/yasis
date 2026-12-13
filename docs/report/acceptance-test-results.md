# Acceptance test results
 
Four testers filled in the acceptance test form (ISMS_Acceptance_Test.docx) between 11 and 13 December 2026, using the test site isms.morgan-dev.site and the test accounts for each role. The site holds invented data only. Each completed sheet is kept as the tester returned it.
 
## Testers
 
| Tester | Roles tested | Date on the sheet |
|---|---|---|
| Tester 1 | All nine roles | 13 Dec 2026 |
| Tester 2 | All roles | 13 Dec 2026 |
| Tester 3 | Not stated on the sheet | 12 Dec 2026 |
| Tester 4 | Not stated on the sheet | 11 Dec 2026 |
 
## Criteria scores
 
Each criterion is scored from 1 (unacceptable) to 4 (very good). Criterion 10 (overall application score) was filled in differently on each sheet: one tester left it empty, two wrote the total of the other nine, and one gave a score of 4. To compare the sheets the same way, the scores below use criteria 1 to 9, out of 36 points.
 
| Criterion | Tester 1 | Tester 2 | Tester 3 | Tester 4 | Mean |
|---|---|---|---|---|---|
| 1. Access to management options | 3 | 4 | 4 | 3 | 3.50 |
| 2. Application functionality | 3 | 3 | 4 | 4 | 3.50 |
| 3. Clarity of content, information and help | 3 | 4 | 4 | 4 | 3.75 |
| 4. GUI design quality | 3 | 3 | 3 | 4 | 3.25 |
| 5. GUI accessibility and usability | 4 | 4 | 4 | 4 | 4.00 |
| 6. Company brand design | 4 | 4 | 4 | 4 | 4.00 |
| 7. GUI simplicity | 4 | 3 | 4 | 3 | 3.50 |
| 8. Application navigability | 3 | 4 | 4 | 4 | 3.75 |
| 9. Report design quality | 4 | 3 | 4 | 3 | 3.50 |
| Total (out of 36) | 31 | 32 | 35 | 33 | 32.75 |
| Average score | 3.44 | 3.56 | 3.89 | 3.67 | 3.64 |
| Relative score | 86.1% | 88.9% | 97.2% | 91.7% | 91.0% |
 
## User functions
 
The form lists 42 functions, grouped by role, and asks the tester to check each one that is available in the system.
 
| Tester | Checked | Not checked | Score |
|---|---|---|---|
| Tester 1 | 36 | 6 (1 failed, 5 could not be tried) | 85.7% |
| Tester 2 | 37 | 5 (marked pending) | 88.1% |
| Tester 3 | 37 | 5 (left empty) | 88.1% |
| Tester 4 | 38 | 4 (left empty) | 90.5% |
| All four | 148 of 168 | 20 | 88.1% |
 
Both results are above the 80% the senior project guidelines require.
 
## Functions that were not checked
 
Most unchecked functions depend on where the test data was in the school year, not on missing features:
 
- Preparing a promotion batch and a Statement of Marks needs all four terms of the year locked. On the test site the year was still in Term 3, so these could not be completed (Testers 1, 2 and 4).
- Locking a term, approving promotion batches and creating and activating a school year change the whole test site, so some testers did not try them (Testers 1 and 2).
- DHSC results need a Grade 10 class in the right state (Testers 1 and 4).
- First sign-in and reset codes need a new account or a code from the Registrar (Testers 2 and 3).
 
## Defects reported
 
Tester 1 reported one failed function and several smaller problems. They are listed here with what was done about each. The fixes are in PR #115, on the test site since 13 December 2026.
 
| Defect | Status |
|---|---|
| A guardian's "Term 1 report card" link opens a 404 page for a child who has no class yet | Fixed (PR #115): the report card button shows only when the child has a class; otherwise a short message says there is no report card yet |
| The fee balance shows "0 Ks Ks" | Fixed (PR #115): "Ks" is shown once |
| Two different absence figures on the same attendance page (per term and per year), confusing for families | Fixed (PR #115): each figure says whether it counts "this term" or "this school year"; the attendance rules are unchanged |
| A transcript shown as both "Approved" and "Awaiting approval" | Fixed (PR #115): one status everywhere, "Awaiting VP approval" or "Awaiting Principal approval" |
| Raw validation text on staff attendance ("The statuses.0.status field is required.") | Fixed (PR #115): plain messages that name the staff member; class attendance now names the student the same way |
| Absence notices for the current week shown as locked before the period ended | Checked: locking a notice from the first day of the absence is as designed. The message was wrong and now says "Locked: the absence has started." (PR #115) |
| Demo fee ledger charges do not match the published Grade 9 instalments | Demo data, to fix with the new demo data |
| Double full stop in an import warning; father's phone listed twice on a student profile | Fixed (PR #115): one full stop; a parent who signs in with their phone number has it listed once |
| The in-app manual says "As of 4 December 2026"; the Word manual is dated 11 December | Fixed (PR #115): the in-app manual now says "As of 13 December 2026" |
| The school e-mail in System Settings is a personal address, printed on report cards | Cleared on the test site (13 December 2026); report cards now show the address and phone only |
 