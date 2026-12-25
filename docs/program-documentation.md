# ISMS program documentation

This document is for a developer taking over the Integrated School Management System (ISMS) of Yangon Adventist Seminary (YASIS). It explains how the code is organised and the parts that are not obvious from reading it. For installing and running the system, see the [operations manual](operations-manual.md). For using it, see the [user manual](user-manual.md).

## Architecture

ISMS is a server-rendered web application:

| Layer | What is used |
|---|---|
| Language and framework | PHP 8.3, Laravel 12 |
| Database | MariaDB (10.4 on the development PC, 12.3 on the test host), through Laravel's MySQL driver |
| Pages | Blade templates with Blade components (`resources/views/components`) |
| Styling and behaviour | Tailwind CSS 4 and Alpine.js 3, built with Vite |
| Roles and permissions | Spatie Laravel Permission |
| PDFs and spreadsheets | barryvdh/laravel-dompdf (report cards, statements, transcripts), Maatwebsite Laravel Excel (imports and exports) |
| Tests | PHPUnit |

There is no separate front-end application and no public API. Every page is a Laravel route that returns a Blade view. Alpine.js adds small interactive parts (tabs, filters, confirm dialogs) to those pages.

The system has nine roles:

| Role (code name) | Who |
|---|---|
| Admin (`admin`) | IT and Media Head: accounts, school years, rules, settings |
| Principal (`principal`) | Locks terms, releases results, second approver |
| VP Academic (`vp_academic`) | First approver for grade changes, promotion and transcripts; behaviour |
| Registrar (`registrar`) | Students, guardians, classes, documents |
| Teacher (`teacher`) | Attendance, gradebook, lesson plans |
| Treasurer (`treasurer`) | Fee schedule, Sun Accounts import |
| HR Office (`hr_office`) | Staff records, staff attendance, leave |
| Guardian (`guardian`) | A parent's view of their children |
| Student (`student`) | A student's own records |

Most users have one role. A user can hold more than one (a teacher who is also a parent has `teacher` and `guardian`), and `YearStartAccounts` leaves such accounts alone at the start of a year. Staff details are in `staff_profiles` (one row per staff user), guardians in `guardians`, students in `students`.

## Folder layout

| Folder | Contents |
|---|---|
| `app/Http/Controllers` | One folder per role (`Admin`, `Principal`, `VpAcademic`, `Registrar`, `Teacher`, `Treasurer`, `Hr`, `Guardian`, `Student`), plus `Admissions`, `Auth`, `Behavior`, `Leadership`, `LessonPlans` and shared controllers at the top level |
| `app/Http/Middleware` | Session timeout, active-account and first-password checks, security headers, the online registration switch, the public-page language |
| `app/Services` | Business rules. Controllers stay thin and call these. Subfolders group larger areas: `Sun`, `Results`, `Dhsc`, `Admissions`, `Behavior`, `LessonPlans`, `StudentList`, `StudentPhotos` |
| `app/Support` | Small helpers: formats (`Money`, `LedgerFormat`, `PhoneNumber`), settings readers (`SchoolProfile`, `SecurityPolicy`, `OnlineRegistration`, `MailSetup`), wording (`AttendanceWording`, `RoleName`) |
| `app/Models` | 85 Eloquent models, one per table that the code works with |
| `app/Console/Commands` | The artisan commands listed in the operations manual |
| `app/Mail`, `app/Notifications` | E-mail messages and in-app notices |
| `database/migrations` | 149 migrations. Some also insert reference data (subjects, grade levels, default settings) |
| `database/seeders` | Invented demo data for development and the test site only |
| `database/schema.sql` | The database structure with no data, generated from the migrations |
| `resources/views` | Blade pages, mostly one folder per role or area, plus `components`, `layouts` and the PDF templates (for example `documents/pdf`) |
| `routes/web.php` | Every route. `routes/console.php` holds one small command and the scheduler |
| `lang/en`, `lang/my` | English and Myanmar text for the public pages (sign-in, password reset, online application) |
| `tests/Unit`, `tests/Feature` | PHPUnit tests (see "Running the tests") |
| `docs` | The manuals, the report and the presentation |
| `sdp_doc` | Project notes: the school's answers, the deploy checklist, test evidence |

## Modules by role

The main controllers and services for each role. Controller names are under `app/Http/Controllers`, services under `app/Services`.

| Role | Main areas | Controllers | Services |
|---|---|---|---|
| Admin | Users and sign-ins, school years and terms, curriculum, grading schemes and report rules, System Settings, data retention, audit log | `Admin/*`, `CurriculumController`, `GradingSchemeController`, `ReportRulesController` | `UserProvisioningService`, `UserAccountService`, `CurriculumService`, `GradingSchemeService`, `ReportRuleService`, `RetentionService`, `YearStartAccounts`, `AuditService` |
| Principal | Locking terms and releasing results, second approval, announcements, setup and controls | `Principal/*`, `Leadership/*` | `ResultFreezeService`, `ResultRelease`, `ResultService`, `AnnouncementService` |
| VP Academic | First approval of grade changes, promotion and transcripts, attendance flags, behaviour, lesson plan review | `VpAcademic/*`, `Behavior/*`, `LessonPlans/*` | `Behavior/*`, `LessonPlans/*` |
| Registrar | Students and guardians, the student list import, photos, classes and placement, teacher assignments, results review, DHSC, documents, reset codes | `Registrar/*`, `ClassesController`, `DhscResultController`, `DhscUploadController`, `ResultsReviewController` | `StudentList/*`, `ClassPlacementService`, `SectionService`, `TeachingAssignmentService`, `RegistrarReviewService`, `DhscResultService`, `StatementOfMarksService`, `ResetCodeService`, `SchoolYearPlanningService` |
| Teacher | Daily attendance, gradebook, report card comments, lesson plans, leave requests | `Teacher/*`, `ReportCardController` | `GradeService`, `AttendanceScoreService`, `GradebookTemplateService`, `ReportCardService`, `TeacherScope` |
| Treasurer | Fee schedule, Sun Accounts import, student fee accounts | `Treasurer/*`, `FeeScheduleController` | `Sun/*`, `FeeScheduleService` |
| HR Office | Staff records, staff attendance, leave decisions and balances | `Hr/*`, `LeaveSettingsController` | `LeaveEntitlementService`, `StaffAttendanceSummary`, `LeaveYearSwitch` |
| Guardian | Children's results, report cards, attendance, fees, notices, absence notices | `Guardian/*` | `FamilyResults` (what a term may show before and after release), `ReportCardService`, `FamilyAttendanceService`, `Sun/SunFamilyStatements` |
| Student | Own results, attendance, fees, behaviour, subjects | `Student/*` | the same as Guardian |
| Public | Sign-in, password reset, reset codes, online application | `Auth/*`, `Admissions/*` | `ResetCodeService`, `Admissions/*`, `GuardianLoginService` |

## Routes and permissions

All routes are in `routes/web.php` (about 530 routes). They are grouped by role. Each group has a URL prefix, a route-name prefix and the `role:` middleware from Spatie:

```php
Route::middleware(['auth', 'role:registrar'])->prefix('registrar')->name('registrar.')->group(function () {
    // only the Registrar reaches these
});
```

Pages shared by several roles (report cards, behaviour, lesson plans, results review) have their own groups with a list of roles, for example `role:teacher|registrar|vp_academic|principal`.

The role middleware decides who can open a page. The controller or service then decides which records that person may see: a teacher only their own classes (`TeacherScope`), a guardian only their own children, a student only their own record. A request for another person's record is refused with 403 or 404, never shown.

`ClassCheck` guards every teacher action on a student. It asks `TeacherScope` whether the class is the teacher's, checks that each student is on the list, and records a refused attempt in the audit log ("Refused: ...") with ids, never names. Call it before `DB::transaction()`, or the refusal would undo its own audit entry. When a student is no longer on the list it throws `NotOnList`: nothing is saved, the page is filled in again from `old()`, and the warning names the student. A student who was never in the class is counted, not named.

Every signed-in route also passes these middleware:

- `EnsureAccountIsActive` signs out an account that was deactivated.
- `EnsurePasswordIsSet` sends a user with a temporary password to choose their own.
- `KeepSessionsForLongestIdleLimit` runs before the session opens and keeps stored sessions for the longest idle time System Settings allows (120 minutes), also when `SESSION_LIFETIME` is lower.
- `EnforceSessionTimeout` signs out after the idle time set in System Settings, counted from sign-in or the last activity.
- `SecurityHeaders` adds the security headers to every response.

The access control test sent every route as every role and as a signed-out visitor. The results are in [sdp_doc/testing/access-matrix-results.md](../sdp_doc/testing/access-matrix-results.md).

## Database

The database has 102 tables, 1,062 columns and 213 foreign keys. Every table and column is described in [sdp_doc/testing/data-dictionary.md](../sdp_doc/testing/data-dictionary.md), and the structure is in [database/schema.sql](../database/schema.sql).

The main tables and how they connect:

```mermaid
erDiagram
    users ||--o| staff_profiles : "is staff"
    users ||--o| students : "signs in as"
    users ||--o| guardians : "signs in as"
    guardians }o--o{ students : "student_guardian"
    departments ||--o{ staff_profiles : employs
    departments ||--o{ students : "belongs to"
    academic_years ||--o{ terms : "has 4"
    academic_years ||--o{ sections : "has classes"
    grade_levels ||--o{ sections : "level of"
    staff_profiles ||--o{ sections : "homeroom teacher"
    sections ||--o{ enrollments : contains
    students ||--o{ enrollments : "placed by"
    students ||--o{ student_leavings : "away from school"
    sections ||--o{ teaching_assignments : "taught in"
    subjects ||--o{ teaching_assignments : "subject of"
    staff_profiles ||--o{ teaching_assignments : teaches
    sections ||--o{ assessment_categories : "gradebook of"
    terms ||--o{ assessment_categories : "for term"
    assessment_categories ||--o{ assessments : groups
    assessments ||--o{ grades : "scored in"
    students ||--o{ grades : receives
    students ||--o{ attendance_records : "marked in"
    absence_notices |o--o{ attendance_records : excuses
    terms ||--o{ result_freezes : "frozen as"
    result_freezes ||--o{ student_results : stores
    students ||--o{ grade_change_requests : "subject of"
    sections ||--o{ promotion_batches : "promoted from"
    students ||--o{ document_requests : "requests"
    sun_accounts ||--o{ sun_ledger_lines : lines
    sun_accounts ||--o{ sun_account_links : "linked by"
    students ||--o{ sun_account_links : "owns"
    staff_profiles ||--o{ leave_requests : requests
    staff_profiles ||--o{ staff_attendance : "marked in"
    users ||--o{ audit_logs : "acts in"
```

Most reference data (subjects per grade, grade levels, fee categories, grading schemes, default settings and rules, behaviour categories) is inserted by migrations. Three things are not: the nine roles, the departments and the leave types. `DatabaseSeeder` creates them together with the invented demo data, and there is no page for departments or leave types. For an empty system without demo data, the operations manual gives the two commands that create them, then `yasis:create-admin`.

Settings that staff can change (rules, thresholds, the school profile) are rows in `system_settings`, read through `SystemSetting::get()` and helpers such as `SchoolProfile` and `SecurityPolicy`. Rules the school had not confirmed when the code was written are settings with a default, and the pages show their question number (for example "L6") until the school answers.

## Parts that need explaining

### The audit log and its hash chain

`AuditService::log()` records every change: who, their role, the time, the IP address, a short device description, and the old and new values. Each row of `audit_logs` stores an HMAC of its own content and the previous row's hash, so the rows form a chain. `AuditIntegrityService` walks the chain. The `audit:verify` command, and "Check now" in System Settings, report the first row whose hash no longer matches. That shows a row edited or deleted after the fact.

Adding a row needs the previous row's hash, so two writers must not both read the same "previous". The first version locked the newest audit row, which under load caused deadlocks because the database also locked the gap after it. The chain's head now lives in a one-row table, `audit_chain_head`. A writer locks that row by its primary key (`lockForUpdate()`), reads the previous hash, inserts the new audit row and moves the head, all in one transaction, and retries on a deadlock (`AuditService::ATTEMPTS`) when it runs on its own. The audit row is written in the same transaction as the change it records, so either both are saved or neither is.

Never edit or delete audit rows by hand: the chain will report it.

### Reset codes

Most students and many parents have no e-mail, so the office issues one-time reset codes (`ResetCodeService`, table `password_reset_codes`).

- The Registrar issues codes for students and guardians, and the Admin for any account except their own.
- Before a code appears, the staff member ticks an identity checklist. The server refuses a code if any item is missing, and the audit entry names the issuer and the items ticked.
- A code has 8 characters with no look-alike letters, shown once as `XXXX-XXXX`. Only its hash is stored. It expires after 24 hours, a new code cancels the old one, and wrong tries are limited per person and per IP address.
- The person enters it on "I have a reset code" and chooses a new password.

While mail is not set up (`MailSetup::configured()` is false), the sign-in page shows only the reset code link. Once mail works, the e-mail reset form appears as well.

### The Sun Accounts import

The school's accounting system, Sun Accounts, can only print an account listing to a file. `Sun/AccountListingParser` reads that print file: fixed-width columns, Latin-1 text, page headers on every page, and an account's lines sometimes split across pages. Before anything is saved, it checks that each account's lines add up to its printed closing balance.

`Sun/SunLedgerImporter` works in two steps. `stage()` keeps the upload on the private disk and shows the Treasurer a summary. `import()` parses the file again and writes everything in one transaction. A pending upload that is not imported is deleted after an hour (`sun:purge-pending`, run hourly and on every upload). On a re-import, existing lines are updated and missing ones are marked, never deleted. Every change gets a version row, so an import can be reverted exactly. Nothing from the file is written to the log: errors carry line numbers and counts only.

Each student is linked to one Sun account code for life (`sun_account_links`). Family statements (`SunFamilyStatements`) are built from the ledger lines.

### Result freezing and two-key approvals

When the Principal locks a term, `ResultFreezeService` calculates that term's results once and stores them (`result_freezes`, `student_results`, `student_subject_results`) together with a copy of the grading rules used. Report cards read the frozen copy, so a later change to bands or rules does not change a released term. Unlocking lifts the freeze and keeps it as history. When all four terms are locked, the year is frozen too. `results:freeze-locked-terms` freezes any locked term that has no frozen results yet.

`ResultRelease` releases a term's results to families, or withdraws the release with a reason. It works for any term of the active year. Every release needs a locked term, and is refused while a reopen of the term is waiting or open. A term that was ever released (`Term::everReleased()`) is never unlocked, so its marks change only with the VP's approval. Corrections made while a release is withdrawn, a late SUPW Complete included, wait as `report_card_revisions` rows without a freeze, which no page shows. The next release adds them up per student, marks the cards that differ "Revised" and tells their families (`ResultRevisionService::publish`). `byCard()` decides which cards a change marks, by what each card prints: the term's own, the later ones with its column, and the year's last card for its Final column. A change on a card families never had marks nothing. A late SUPW Complete on a released term marks its cards and tells the family at once (`recordLateComplete()`), with no VP approval and without withdrawing the class teacher's confirmation.

A mark in a locked term changes only through a grade change request that the VP Academic and then the Principal approve (`grade_change_requests`). A promotion goes only into a class in use of a later school year (`PromotionBatch::targetSections()`), checked when the batch is prepared and again when the Principal approves it, which applies the batch in one transaction or nothing. `PromotionService` takes both decisions: it locks the batch and reads its status again, so the first decision wins. On approval it locks the students and checks each one (`plan()`): someone who left or isn't in the class any more is skipped, someone with a class in a later year keeps it, and `promotion_batch_items.outcome` records which. Read decisions through `standing()`, which leaves out skipped and undone ones. `undoGraduation()` takes back one student graduated by mistake, until the next school year is active: it locks the batch, the student, the class, the school year and the places, makes the student Enrolled and the place Active again, and marks the item `Undone`. Who, when and why are in the audit log (`Undid graduation`). `waiting()` works out who still needs a decision. Every path that gives a student a class (promotion, Class Placement, student list import, online registration) and every transfer or graduation locks the student's row first (`Student::lockForPlacement()`), so nobody ends up with two classes in a year. Promotion batches (`promotion_batches`) and transcripts (`document_requests`) use the same two keys: the VP approves first, then the Principal. `TwoKeyApprovalService` takes every step of a grade change and a transcript, the teacher's cancel and the Registrar's submit included: like `PromotionService`, it locks the request and reads its status again, and `decidedText()` tells the second person what already happened. When a batch is prepared, `PromotionService::overSeats()` warns if a class would go over its capacity; nothing is blocked. The status shown to staff comes from one place, for example `DocumentRequest::statusLabel()`.

### A student who leaves

`StudentLeavingService` handles Transfer / Drop, Mark Graduated, Undo leaving and coming back in the same school year (`comeBack()`, not for a student marked Graduated). `returnProblem()` refuses the same school year to Student List Import and to a returning application, also for a student whose place in that year has ended (`Completed`, for example after a promotion, or `Left`). `placeElsewhere()` stops both from giving a second active place while the student has one in another year. `ClassPlacementService::place()` follows both rules too. A place left active in a year before the active one doesn't count. Leaving sets the student's class place (`enrollments.status`) to `Left`, or to `Withdrawn` for a place in a later year, and adds a `student_leavings` row with the last school day. The row also lists the places and documents the leaving changed, so an undo knows what to put back. An undo and `comeBack()` never give back two current places: with a place this year, one in a later year is dropped (`laterPlacesToDrop()`) and its unused row deleted, so the promotion can still choose that class. Both refuse when the student already has another current place. A `student_leavings` row is never deleted: an undo fills `undone_at`, and coming back, in the same school year or a later one, fills `return_date`. Students marked as left before these rows existed get theirs from `recordLastDay()`, used by the Registrar's page and by `students:record-last-days`.

Family pages load only the columns in `Student::BASIC`, never religion, NRC or another private field: a guardian's through `ResolvesChild`, a student's own through `ResolvesOwnStudent`. `FamilyPageFieldsTest` opens every family page and fails if one loads more columns of `students`, or if a new page isn't on its list. `BehaviorPageFieldsTest` does the same for the staff behaviour pages, per role. In both, reading a field that wasn't loaded is an error instead of a blank (`WatchesStudentFields`).

What a family keeps after a student leaves is decided per child. `Student::hasLeft()` says whether the student is still at the school. `FamilyAccess::children()` is the list every guardian page uses: children at the school first, without a child who left in an earlier school year (they stay only on an account the Registrar reactivated by hand). `FamilyResults` shows a student who left released results only, and only the terms they were in (`termsFor()`). Class and department notices stop for that child only. Family pages show the `<x-left-school>` box. The accounts themselves are closed by the school-year change below.

`TimeAway` is the only place that decides whether a day counts for a student. The last school day counts. Attendance, lesson figures and results all ask it. Read a class's list for a day with `Section::rosterOn($date)`, and never count attendance rows without `TimeAway::exclude()`.

A student away on a term's last day keeps their marks but has no position and isn't in `SectionResults::classTotal()`. A locked term uses the leavings as they were known when it was locked (`TimeAway::forFreeze`), so a later leaving, undo, grade change or reopen moves nobody else. The one exception is "Count this student again" (`TermReopeningService::countable()`), for a student whose leaving was undone after the lock. The Principal ticks it with a reopen, `countAgainPreview()` shows the VP what it changes, and `term_reopening_sections.counted_students` keeps the leavings that no longer count. `TimeAway::forFreeze` leaves those out once the reopen is closed, never before. The year's results follow the year's last term. The total number in class is part of the comparison (`ResultRevisionService::snapshot`), so every released card of the class is marked "Revised". While a class is reopened, `TermReopeningService::correctable()` says whose marks can be saved: the students with a stored result, those who left included, and those counted again. Every save of marks, SUPW words, comments and ratings holds the term and checks the lock and the reopen inside its transaction (`holdScoresOpen` for marks). The year takes SUPW's word from the last term's stored results, never from a word still being corrected. Freezing a class again (`ResultFreezeService::recalculate()`) lists the students in its stored results, not the class as it is now: someone who joined after the lock gets no row and doesn't change "out of" or any position. The freeze also keeps the term's own dates (`counted_from` and `counted_to` in `result_rules`), so editing them later changes nothing. It compares with the freeze's `created_at`, because MariaDB 10.4 used to change `frozen_at` whenever the row was updated, and older rows can still have a wrong one (see [the operations manual](operations-manual.md#mariadb-103-and-104)).

### The school-year change

Only one school year is active (`academic_years.is_active`). The Registrar or Admin can create the next year early as a planned year with no terms (`SchoolYearPlanningService`). The Admin adds its four terms and activates it.

Activating a later year first shows a preview (`YearStartAccounts`). Student accounts with no enrolment in the new year, and guardian accounts with no child enrolled in it, are deactivated and listed in `archived_accounts`. Nothing is deleted. Staff accounts are never touched. If the new year has fewer than half the previous year's enrolments, the preview warns and asks for confirmation. Leave balances follow the school year (`LeaveYear`, `LeaveEntitlementService`).

### The online registration switch

Online registration (the public application form and the admissions pages) is built but switched off until the school wants it. `OnlineRegistration` reads the switch, which the Principal sets in Setup and Controls. The `RequireOnlineRegistration` middleware guards every admissions route:

- for staff routes, the pages answer 404 while the switch is off;
- for the public `/apply` pages, the visitor sees "Online registration is not available", and nothing is saved or looked up.

Periods, applications and their files are kept either way. Adding a student by hand does not depend on the switch.

## Running the tests

The tests use PHPUnit and a separate database, `yasis_test` (set in `phpunit.xml`). Create it once, empty, on the local MariaDB. Each test class migrates it as needed.

```bash
php artisan test                                   # everything
php artisan test tests/Feature/ReportCardTest.php  # one file
php artisan test --filter=test_name                # one test
```

The full suite is large (about 1,000 tests). On a PC with little free memory, run it in parts and add up the totals:

```bash
php artisan test tests/Unit tests/Feature/Behavior
ls tests/Feature/*.php | sort | sed -n 1,40p  | xargs php artisan test
ls tests/Feature/*.php | sort | sed -n 41,80p | xargs php artisan test
ls tests/Feature/*.php | sort | sed -n '81,$p' | xargs php artisan test
```

Two runs at the same time would share `yasis_test`, so `tests/bootstrap.php` takes a database lock and a second run waits for the first.

Code style is checked with Laravel Pint: `vendor/bin/pint --test`.
