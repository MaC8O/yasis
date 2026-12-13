# ISMS IT484 report: new and revised sections
 
These sections continue the IT483 report (version 1.4, 3 July 2026). Together with the IT483 sections they make the IT484 final report, following the IT484 structure in the Senior Project Guidelines (page 8).
 
## Changes since the IT483 report
 
The design in the IT483 report was followed, but several things changed during implementation. Most changes came from the school's answers to questions sent during the build (3 December 2026 was the last round) or from what testing showed.
 
| Area | IT483 report (v1.4) | Delivered system |
|---|---|---|
| Hosting | DigitalOcean VPS with Nginx | Hostinger shared hosting at isms.morgan-dev.site, behind a site password while it is a test site |
| Database | MySQL 8.0 | MySQL-compatible MariaDB (10.4 locally, 12.3 on the host) |
| Testing tools | PHPUnit or Pest | PHPUnit, k6 for load, OWASP ZAP and SSL Labs for security, a script that tests every route against every role |
| Payroll | Out of scope, planned as a later HR iteration | Still out of scope. The school asked for salary records during the build, and after discussing it with the adviser it was moved to future works (section 5.1). |
| Online admissions | Future enhancement | Built (application form, review with signatures, registration periods), but switched off. The school is not ready to use it, so the Principal has a switch to turn it on later. |
| Student intake | Registrar registers each student | The Registrar imports the school's own student list (one Excel sheet per grade), and photos are uploaded later, one at a time or as a zip |
| Student IDs and sign-in | Not specified | Each student keeps one ID for life (never reused) and signs in with it. Parents can sign in with a phone number. |
| Password resets | E-mail link | Most students and parents have no e-mail, so the office issues one-time reset codes after an identity checklist. The e-mail form comes back automatically once mail is set up. |
| Finance import | Excel or CSV upload from the accounting system | The Treasurer uploads the account listing printed from Sun Accounts. Each student has one Sun account code for life. |
| Classes | Fixed sections | The Registrar creates classes (for example 10-A and 10-B) and moves selected students between them |
| Leave year | Calendar year | The school year (June to March), as the school confirmed |
| DHSC (Grade 10 exam) | Marks entered by hand | Entered by hand or uploaded from a template. The eligibility rule is at least 40% in every subject's term average. |
| Languages | English | English for signed-in pages. The public pages (sign-in, password reset, online application) are also in Myanmar. |
| Schedule | IT484 submission in September, defence in October 2026 | Implementation ran into December 2026 because of the scope added above and the school's later answers |
| AI coding assistant | Not mentioned | Claude Code, used for implementation under my review. Every change went through a pull request that I reviewed, tested and merged. |
 
## 4.4 Testing
 
### 4.4.1 Testing plan
 
Testing ran alongside development rather than only at the end. Every change went through a pull request on GitHub, and the automated tests had to pass before it was merged. The system tests were done once the features were complete, on a copy of the system set up like the live one.
 
| Test | Tool | When | Done by | Where |
|---|---|---|---|---|
| Unit tests | PHPUnit | With each pull request, June to December 2026 | Developer | Local machine |
| Integration tests | PHPUnit (HTTP requests through routes, middleware and database) | With each pull request, June to December 2026 | Developer | Local machine |
| Browser checks | Playwright (headless), at desktop and phone widths | With each pull request that changed a page | Developer | Local machine |
| Access control test | Script that sends every route as every role | 11 December 2026 | Developer | Local production-mode copy |
| Load and stress tests | k6 | 9 to 11 December 2026 | Developer | Local copy with school-sized data, and a light run on the host |
| Security tests | OWASP ZAP, SSL Labs, composer audit, npm audit | 10 and 11 December 2026 | Developer | Host (passive checks only) and local copy |
| Acceptance test | Acceptance test form (tables 4 and 5) | 11 to 13 December 2026 | Four test users | Test site |
| Acceptance test with the committee | Tables 4, 5 and 6 | At the IT484 defence | Evaluation committee | Test site |
 
For the load and access tests, a separate copy ran in production mode (caches built, debugging off, encrypted sessions, as on the host). Its database was filled with invented data at the school's size: 1,100 students, 40 classes, 60 teachers, 153,756 attendance records and 76,699 marks. No real student data was used in any test.
 
### 4.4.2 Unit tests
 
The unit tests check single classes without going through a web page: the result calculations (averages, positions with ties, pass and fail), the attendance rules (three late arrivals count as one absence, the 80% rule), the formats for money and dates, and what happens when two people write to the audit log or open the same gradebook at the same moment. About 50 tests in 12 files work this way.
 
Bugs were tracked through GitHub pull requests. Each fix has its own pull request that names what was wrong, how it was found and the test that now guards it. 114 pull requests were merged by 12 December 2026. The bugs found by testing in December are listed below, with the pull request that fixed each.
 
| Pull request | Found by | Bug | Result after the fix |
|---|---|---|---|
| #95 | 10-user load test | Two audit log writes at the same moment deadlocked, and 2 of 23 sign-ins failed | No errors on the rerun |
| #96 | Load test timings | Attendance was worked out once per student instead of once per class | Family pages from 2 to 4 s down to 0.2 to 0.4 s |
| #97, #98 | Load test timings | The Principal and VP dashboards read every record in the school | Principal 5.8 s to 1.5 s, VP 4.7 s to 1.3 s (one user) |
| #99 | Full load test | Many teachers opening gradebooks at once caused 17 server errors (a database deadlock) | No server errors in the later runs |
| #100 | ZAP scan | One page had no security headers, and the PHP version was visible | Confirmed fixed on the host |
| #111 | composer audit | 7 published advisories in Laravel and guzzle | Updated, no advisories left |
| #113 | Test user | Two sign-in links led to the same form | One link while mail is off |
| #115 | Acceptance test | A report card link gave "page not found" for a child with no class, "0 Ks Ks" on fee pages, and smaller text problems | See 4.4.4.3 |
 
### 4.4.3 Integration tests
 
Most of the automated tests are integration tests. They sign in as a role, send real requests through the routes, middleware, controllers and database, and check both the page and what was saved. About 930 tests in 117 files work this way. They cover every module: accounts and roles, the gradebook and report cards, attendance and its rules, promotion with two approvals, the Sun fee import, HR leave and staff attendance, the online application, reset codes, the audit log and the security headers. When the last pull request was merged (#113), 1,008 tests passed.
 
Because the whole suite needs more memory than the laptop had free at times, it was run in four parts, and the totals were added up.
 
### 4.4.4 System test
 
#### 4.4.4.1 Load and stress tests
 
The load test used k6. Each simulated user signed in and worked through their role's usual pages, with a pause between pages, in a mix like a school day: parents, students, teachers, the Registrar, the leadership and the Admin. Teachers also saved attendance and marks. The number of users went up in steps from 10 to 200 over 28 minutes. Steps up to 100 users are the load test, since 100 users at the same moment is the figure in the IT483 performance requirements. The steps at 150 and 200 users are the stress test, beyond what the school needs, to see how the system behaves past its limit.
 
The final run, on the code now on the test site:
 
| Users | Requests per second | Median | 95th percentile | Failed |
|---:|---:|---:|---:|---:|
| 10 | 2.2 | 0.15 s | 0.9 s | 0% |
| 25 | 5.3 | 0.16 s | 0.8 s | 0% |
| 50 | 10.1 | 0.22 s | 1.2 s | 0% |
| 100 | 17.0 | 0.82 s | 3.8 s | 0% |
| 150 | 16.8 | 2.1 s | 15.4 s | 0.40% |
| 200 | 17.4 | 2.7 s | 29.3 s | 1.63% |
 
Over the whole run, 16,405 requests were sent and none gave a server error. 0.45% failed, and every one of those was a 60-second timeout at 150 or 200 users, when the laptop running both the server and k6 was at full load. Up to 100 users, no request failed. Throughput levelled off at about 17 requests per second, which is the laptop's limit more than the system's.
 
Under stress the system slowed down but did not break: pages took longer, nothing was lost, and the sign-in lockout still worked (the sixth wrong password found the account locked).
 
A lighter run on the host itself (shared hosting, 25 users, reading only, 5 minutes, 946 requests) gave a median of 0.13 s and a 95th percentile of 0.43 s. The slowest request took 0.94 s.
 
The load tests found the four bugs fixed in #95 to #99. Before those fixes, the same run had 17 server errors and a 95th percentile of 8.5 s at 100 users.
 
#### 4.4.4.2 Security and performance tests
 
| Test | Result |
|---|---|
| Access control: 534 routes, each sent by all 9 roles and by a signed-out visitor (4,430 requests) | No role reached a page or action meant for another role. Every request for a real record by a role without access was refused (3,073 refusals). No server errors. |
| SSL Labs | Grade A on all four addresses. Only TLS 1.2 and 1.3. Plain HTTP is redirected to HTTPS. |
| OWASP ZAP passive scans (signed out, signed in, and from the application form) | No high-confidence issue in the system after #100. The remaining alerts are explained: Alpine.js needs `unsafe-eval` in the content security policy, and the CSRF cookie is readable by design. |
| Dependency audits | composer audit and npm audit report no known vulnerabilities (after #111). |
| Audit log | The hash chain verified after every deploy and test. A forged `X-Forwarded-For` header did not change the address that was logged. |
| Sign-in protection | Accounts lock after 5 wrong passwords, and the sign-in page limits requests per address. |
| Response times with one user | Every page under 0.5 s, except the Principal (1.5 s) and VP (1.3 s) dashboards, which summarise the whole school each time they open |
 
The security tests found two real gaps, both fixed in #100: one page was answered before the security headers were added, and the server told visitors its PHP version. Two planned runs were not done: a separate stepped stress run (the 150 and 200 user steps above served instead) and an active ZAP scan of the local copy (an earlier run was used as the evidence).
 
#### 4.4.4.3 Acceptance test
 
The guidelines ask for the acceptance test to be carried out with the stakeholders and the evaluation committee, using tables 4, 5 and 6. Because of the time left, the school's staff could not do the test before submission. Instead, a preliminary acceptance test was done by four test users between 11 and 13 December 2026, using tables 4 and 5 on the test site with the test accounts for each role. The full test with tables 4, 5 and 6 will be done with the evaluation committee at the IT484 defence, and the school's staff still have the test accounts and the user manual.
 
Table 4 was adapted to the system (the examples in criteria 1 and 9 name ISMS's own management options and reports). Table 5 lists 42 functions grouped by role.
 
Table 4 results (criteria 1 to 9; scores from 1 to 4):
 
| Criterion | Tester 1 | Tester 2 | Tester 3 | Tester 4 | Mean |
|---|---:|---:|---:|---:|---:|
| 1. Access to management options | 3 | 4 | 4 | 3 | 3.50 |
| 2. Application functionality | 3 | 3 | 4 | 4 | 3.50 |
| 3. Clarity of content, information and help | 3 | 4 | 4 | 4 | 3.75 |
| 4. GUI design quality | 3 | 3 | 3 | 4 | 3.25 |
| 5. GUI accessibility and usability | 4 | 4 | 4 | 4 | 4.00 |
| 6. Company brand design | 4 | 4 | 4 | 4 | 4.00 |
| 7. GUI simplicity | 4 | 3 | 4 | 3 | 3.50 |
| 8. Application navigability | 3 | 4 | 4 | 4 | 3.75 |
| 9. Report design quality | 4 | 3 | 4 | 3 | 3.50 |
| Total out of 36 | 31 | 32 | 35 | 33 | 32.75 |
| Relative score | 86.1% | 88.9% | 97.2% | 91.7% | 91.0% |
 
Criterion 10 (overall score) was filled in differently by each tester (left empty, a total of the other nine, or a score of 4), so the relative score uses criteria 1 to 9, out of 36 points, for everyone.
 
Table 5 results:
 
| Tester | Functions checked | Relative score |
|---|---:|---:|
| Tester 1 | 36 of 42 | 85.7% |
| Tester 2 | 37 of 42 | 88.1% |
| Tester 3 | 37 of 42 | 88.1% |
| Tester 4 | 38 of 42 | 90.5% |
| All four | 148 of 168 | 88.1% |
 
Most unchecked functions depend on where the test data was in the school year rather than on missing features. Preparing a promotion batch and a Statement of Marks needs all four terms locked, and the test year was in Term 3. Locking a term and activating a new school year affect the whole test site, so some testers did not try them.
 
Table 6 (completion of the eight specific objectives in section 1.1.2) was not filled in by the test users, because the importance of each objective is for the stakeholders and the committee to decide. Without table 6 the grand total from table 7 cannot be calculated yet. Tables 4 and 5 alone give a = 91.0% and b = 88.1%, so the grand total will pass the 80% requirement if the objectives are rated at about 90% complete or more (c × 89.5% ≥ 80%).
 
The testers reported one failed function and some smaller defects. All were fixed in one pull request after the test (#115):
 
| Defect | Fix |
|---|---|
| A guardian's "Term 1 report card" button opened "page not found" for a child with no class | The button shows only when the child has a class, with a short message otherwise. The student portal had the same code and got the same fix. |
| The fee balance showed "0 Ks Ks" | The currency was added twice; removed from the page |
| Two different absence figures on one attendance page | Rules unchanged; each figure now says whether it counts this term or this school year |
| A transcript shown as both "Approved" and "Awaiting approval" | One status label used everywhere, for example "Awaiting Principal approval" |
| Raw validation text on staff attendance | Plain messages that name the person |
| An absence notice said "date has passed" on its first day | Message changed to "Locked: the absence has started." The lock rule was kept. |
| A double full stop in an import warning, and a parent's phone listed twice | Fixed |
| The manual in the system still had an older date | Updated |
 
## 4.5 Implementation details
 
The source code is in the institutional GitHub repository: https://github.com/Faculty-of-IT/20252026s2-MaC8O
 
ISMS is a Laravel 12 application on PHP 8.3, with Blade pages, Tailwind CSS and Alpine.js on the front end, Spatie Laravel Permission for the nine roles, dompdf for PDFs and Laravel Excel for spreadsheets. The database has 102 tables, 1,062 columns and 213 foreign keys, built by 149 migrations. Business rules live in service classes (for example `ResultService`, `AttendanceScoreService`, `ResetCodeService`, `SunLedgerImporter`), so controllers stay small and the rules can be tested on their own.
 
The parts below took the most thought.
 
### Tamper-evident audit log
 
Every change is recorded with who made it, their role, the time, the IP address and a short device description. Each audit row stores an HMAC hash of its own content together with the previous row's hash, so the rows form a chain. If anyone edits a row in the database later, or deletes one from the middle, the hash no longer matches and the `audit:verify` command reports the first broken row. The chain verified after every deploy and test run.
 
The first version locked the newest audit row while adding a new one. Under load, two writes at the same moment deadlocked, because MySQL also locked the gap after that row. The fix keeps the chain's head in a one-row table that is locked by its primary key, which is a plain row lock, and retries up to three times on a deadlock.
 
### Results that do not change after release
 
When the Principal locks a term, the system freezes that term's results: the marks, averages and positions, together with a copy of the rules used to work them out (grading bands, attendance rules, the SUPW and DHSC rules). Report cards are drawn from the frozen copy. If a rule changes later, released results stay as they were. A mark can only change through a grade change request approved by both the VP Academic and the Principal, and the class is then frozen again with the reason recorded.
 
Positions follow the school's rules: students with the same average share a place, and a student who fails is shown "Fail" instead of a position.
 
### Attendance rules
 
Three late arrivals count as one absence, and an excused absence still counts as an absence. A student is flagged when absences pass 10% of the term's school days or 20% of the year's (the 80% rule). Working this out once per student made family pages take 2 to 4 seconds with school-sized data. It is now worked out once per class and the result reused, which brought those pages down to 0.2 to 0.4 seconds.
 
### Importing from Sun Accounts
 
The school's accounting system, Sun Accounts, has no export the school could use, but it can print an account listing to a file. The importer reads that printed report: fixed-width columns, page headers repeated on every page, and an account's lines sometimes split across pages. Before anything is saved it checks that every account's lines add up to its printed closing balance and that the total matches the report's balance. Each ledger line is sorted into a fee category by keyword rules the Treasurer sets. Error messages give only line numbers and counts, never a name or an amount, so nothing private reaches a log.
 
### Reset codes instead of e-mail
 
Students sign in with their student ID and many parents with a phone number, so an e-mail reset link would not reach them. A staff member ticks an identity checklist before a code appears, and the server refuses a code if any item is missing. The code has 8 characters without look-alike letters, is shown once, is stored only as a hash, expires after 24 hours and is cancelled after 5 wrong tries. Attempts are limited per account and per IP address, and every wrong detail gets the same answer, so the page does not reveal which accounts exist.
 
### Rules the school had not confirmed yet
 
Many rules (pass marks, attendance limits, the leave year, DHSC eligibility) were not known when the code was written. Each one was built as a setting with a default, and staff pages show a small question number next to it (for example L6) until the school answers. When the answers arrived on 3 December 2026, they were applied by changing settings rather than code.
 
## 5. Conclusions
 
ISMS was delivered as a working system for all nine roles and is running on the test site. The test results above show it handles the school's size, keeps each role to its own pages and data, and was accepted by the four test users with scores of 91.0% (table 4) and 88.1% (table 5). The problems below were the hardest ones, and how each was solved.
 
Deadlocks only showed up under load. With one user, every write to the audit log worked. With ten users signing in at once, two requests failed. The database's own deadlock report showed a gap lock on the newest audit row, which is not obvious from the code. Moving the chain's head into its own one-row table solved it without giving up the hash chain. The same kind of deadlock appeared later when many teachers opened gradebooks at once (#99), and the fix followed the same idea.
 
The test data gave wrong answers on one database version. During the load test setup, a fee import of 1,026 accounts failed with a duplicate key. The cause was not in ISMS: MariaDB 10.4 can miss rows when a query has an `IN` list of 1,000 values or more. The same query was correct on the host's MariaDB 12.3. The local server was set to turn that conversion off, and the finding is recorded in the operations documentation for anyone installing on an older MariaDB.
 
Most users have no e-mail. Password resets by e-mail would not have worked for students or for many parents. The answer came from how the school already works: people call or visit the office. Reset codes with an identity checklist fit that habit and stay secure.
 
The accounting data was only available as a printed report. Rather than ask the school to change how it exports, the importer reads the print file and checks it against its own totals before saving.
 
Requirements kept arriving during the build. The school answered questions in several rounds, the last on 3 December 2026. Building unknown rules as settings with visible question numbers meant the answers could be applied quickly and safely, and staff could see which rules were still waiting.
 
A few ideas used for troubleshooting were my own. The access control test reads each route's own role middleware to decide who should get in, then sends the request as every other role, so it tests the real routes rather than a list written by hand. Before each load run, a single warm-up pass compiled every page once, because on Windows two processes compiling the same page at once could fail, which is a problem of the test machine and not of the host. And the load tests were repeated after every fix on the same data, so each fix could be measured before and after.
 
What I learned: problems with locking and speed do not show up with one user, so load testing has to happen before the users arrive, not after. I also learned to ask the school early and in writing, and to keep their answers in the repository, because every later decision went back to them.
 
### 5.1 Future works
 
- Payroll and salary records for the HR Office, which the school asked for during the build. Salaries would be visible only to HR, the Treasurer and the staff member.
- A weekly class timetable with periods and rooms. The student's schedule page currently lists subjects and teachers.
- Attendance per subject period, not only per day.
- Class moves during the school year with a start date, so a student's record shows which class they were in on each day.
- Reset codes and notices sent by SMS or Viber.
- Myanmar for the signed-in pages. Only the public pages are in Myanmar now.
- Importing DHSC results directly from the file MYUM sends, once the school confirms its format.
- A data retention page where the Admin sets how long records are kept.
- Turning on online admissions when the school is ready. It is built and switched off.
- Connecting e-mail: adding the school's mailbox to the server's settings and testing it in System Settings, which brings back the e-mail reset form and e-mail notices.
 
## 6. Appendix
 
### 6.1 Software cost estimation
 
Time. The IT483 estimate was about 319 use case points. At 20 hours per point that is about 6,376 hours, which the IT483 report noted overstates a framework-based system and used as a measure of size rather than a calendar. Implementation ran from June to December 2026, two months longer than the IT483 plan (submission in September, defence in October), because the HR module, online admissions, the Sun print import and the school's later answers were added.
 
Human cost. One developer, unpaid, as an academic project. The school's staff gave their time to answer questions and provide forms and the student list.
 
Financial cost.
 
| Item | IT483 estimate | Actual |
|---|---|---|
| Developer time | USD 0 (academic project) | USD 0 |
| Software licences | USD 0 (open source) | USD 0 |
| Hosting | DigitalOcean VPS, about USD 144 a year | Hostinger shared hosting the developer already pays for (it also hosts another project), so no extra cost for the test site |
| Domain | About USD 10 to 15 a year | morgan-dev.site, already owned by the developer, no extra cost |
| SSL certificate | USD 0 (Let's Encrypt) | USD 0 (included with the hosting) |
 
The test site runs on hosting the developer already had. For live use the school would need its own hosting and domain, at about the cost estimated in the IT483 report.
 
### 6.2 Documentation
 
#### 6.2.1 Program documentation
 
The program documentation is in the repository:
 
- `docs/program-documentation.md`: the architecture, the modules and their main classes, how routes and permissions are organised, and the parts that need explaining (the audit chain, reset codes, the Sun import, result freezing, the school-year change).
- `sdp_doc/testing/data-dictionary.md`: every table and column (102 tables, 1,062 columns, 213 foreign keys).
- `database/schema.sql`: the database structure, with no data.
- The analysis and design models (use cases, ERD, class, sequence, swimlane and component diagrams) and the screen wireframes are in section 4 of the IT483 report.
 
#### 6.2.2 Operations documentation
 
`docs/operations-manual.md` covers installing and running the system, deploying to shared hosting, backups and restore, starting a new school year, reset codes, setting up mail, reading the logs and checking the audit chain.
 
Users' roles:
 
| Role | Main tasks |
|---|---|
| Admin | Staff accounts, school years and terms, curriculum and rules, System Settings, data retention, audit log |
| Principal | Locks terms and releases results, approves promotion, transcripts and Statements of Marks, announcements, online registration switch |
| VP Academic | Approves grade changes and promotion, behaviour, attendance flags, lesson plans |
| Registrar | Students, guardians, classes and placement, teacher assignment, results review, DHSC, documents, reset codes |
| Teacher | Attendance, gradebook, report-card comments, lesson plans, leave requests |
| Treasurer | Fee schedule, Sun import, student fee accounts and reports |
| HR Office | Staff records, staff attendance, leave decisions and balances |
| Guardian | Child's results, attendance, fees and notices; reports absences |
| Student | Own results, attendance, fees, behaviour and subjects |
 
Input and output files:
 
| File | Direction | Origin | Destination |
|---|---|---|---|
| Student list (.xlsx, one sheet per grade) | In | The Registrar's Excel list | Students, guardians and classes |
| Student photos (.jpg or .png, or a zip named by student ID) | In | The Registrar | Student records |
| Sun account listing (print file) | In | Sun Accounts, printed by the Treasurer | Student fee ledgers |
| DHSC results template (.xlsx) | Out, then in | ISMS, filled in by the Registrar from MYUM's results | DHSC results |
| Gradebook scores (.csv or .xlsx, from a downloaded template) | Out, then in | ISMS, filled in by the teacher | The gradebook |
| Staff accounts (.csv) | In | The Admin | User accounts |
| Report cards (PDF) | Out | ISMS, each term after release | Families |
| Fee statements (PDF) | Out | ISMS, on demand | Families and the Treasurer |
| Statement of Marks and transcripts (PDF) | Out | ISMS, at the end of the year or on request | Students leaving or moving on |
| Fee reports and leave balances (.csv) | Out | ISMS, on demand | The Treasurer and HR |
| Audit log export (.csv) | Out | ISMS, on demand | The Admin |
 
Printed outputs follow the school year: report cards after the Principal releases each term, DHSC results in May, promotion and Statements of Marks at the end of the year, and fee statements whenever a family asks.
 
E-mail lists: none. Mail is not set up on the test site, so notices appear inside the system. When the school's mailbox is added to the server's settings (and tested in System Settings), notices are also sent by e-mail.
 
Security requirements: HTTPS only, nine roles with access checked on every route, passwords of at least 8 characters with upper and lower case letters and a number, a forced password change at the first sign-in, account lockout after 5 wrong passwords, encrypted sessions, security headers on every page, reset codes only after an identity check, the tamper-evident audit log, and a database backup before every update, kept outside the web folder, as well as the host's own backups.
 
#### 6.2.3 User documentation
 
- `docs/user-manual.md`, also opened inside the system from Help at the section for each role, and given to the school as a Word file (ISMS_User_Manual.docx).
- Help screens: each page explains its rules in plain words, and rules waiting for the school's answer show their question number.
- Frequently asked questions: the "Common questions and problems" section at the end of the user manual.
 