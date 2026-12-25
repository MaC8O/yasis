# Academic and fee rules: progress

Source of truth: [YASIS_Academic_and_Fee_Rules.md](YASIS_Academic_and_Fee_Rules.md). The build order is in its section 11: one branch and one PR per phase. Each phase needs the owner's approval of its plan and migrations before any code is written, and the owner's go-ahead before the next phase starts. Nothing is merged, pushed to yasis01 or deployed by Claude.

| Phase | Status | Branch / PR |
|---|---|---|
| 1. Grade levels on sections | Merged | `grade-levels`, PR #40 |
| 2. Curriculum (`subject_offerings`, Grade 11-12 electives) | Merged | `curriculum`, PR #41 |
| 3. Grading schemes per grade level | Merged | `grading-schemes`, PR #42 |
| 4a. Calculation service, frozen results, promotion recommendation | Merged (with the follow-up: a batch needs a frozen year) | `results-service`, PR #43; `promotion-needs-frozen-year`, PR #44 |
| 4b. Switch the pages to the new results, retire the department grade scale, Q20 ranking setting | Merged, deployed to staging (fresh reset 2026-11-27) | `results-pages`, PR #45 |
| 5. KG1 to Grade 10 gradebook template and calculated attendance | Merged (with the follow-up: archive instead of delete) | `gradebook-template`, PR #46; `archive-gradebook-items`, PR #47 |
| 6. Report cards | Merged | `report-cards`, PR #48 |
| 7. Statement of Marks | Merged | `statement-of-marks`, PR #49 |
| 8a. Fee schedule (reference data only) | Merged | `fee-schedule`, PR #50 |
| 8b-1. Sun Accounts ledger import: parser, import, validation, matching, overrides, re-import, revert, Treasurer screens | Merged | `sun-ledger-import`, PR #51 |
| 8b-2. Family statements, reused codes (T3), guardian and student Fees pages, reports and dashboards, retiring the CSV upload, demo seeder | Merged | `sun-family-view`, PR #52 |
| 9a. The school's answers: curriculum and results (KG-4 counting, SUPW words, Grade 10 and 11-12 tracks, Final column, dense ranking, Grade 10 G.P.A row, personality once a year, Statement of Marks) | Merged | `school-answers-results`, PR #53 |
| 9b. The school's answers: the Grades 11-12 gradebook template and the attendance rules | Merged | `attendance-rules`, PR #54 |
| 9c. Attendance follow-ups: flags against the whole period, frozen figures on the homeroom list, realistic seed attendance | Merged | `attendance-flags`, PR #55 |
| 10. The school's fee documents: instalments with due months (FQ6), KG1 tuition (FQ5), the family fee card's notes, the Statement of Marks fees warning (FQ8) | Merged | `fee-documents`, PR #56 |
| 11a. Classes and teacher assignments: a class is a grade level and a letter, the Registrar manages classes and assignments (curriculum only, one teacher per class and subject, a teacher change ends one assignment and opens another), copy last year's classes, read-only Classes & Teachers for Admin, Principal and VP | Merged | `class-management`, PR #57 |
| 11b. Teacher scope: one place decides a teacher's classes (TeacherScope); every teacher save refused outside this year's assignments and homeroom classes (QA #4, announcements); current-year lists (the phase 7 homeroom bug); read-only gradebook after a teacher change; last year's unconfirmed cards shown to the Principal | Merged | `teacher-scope`, PR #58 |
| 10a. Clearer fee views: families get Charged, Paid / credited and a running Balance from the lines they see (Fees page and PDF); the Treasurer gets Debit, Credit and Sun's Balance on the ledger lines and a read-only Changes tab per account | Merged | `fee-views`, PR #60 |
| 10b. Registrar review and top three: a "Registrar reviewed" step per class and term between the lock and the release (audited, stops counting after a relock or re-freeze); the release warns about classes not reviewed, or is refused (`registrar_review`, L9); a Top three page per class (dense ties, L10; provisional while open) | Merged | `registrar-review`, PR #61 |
| 10c. Leave entitlements and reminders: default yearly entitlement per type and the leave year (L18), HR adjusts one allocation with a reason, an all-staff Leave Balances page with CSV, a low-balance notice on approval (once, in-app; none for staff without a login, L19) and reminders by hand | Merged | `leave-balances`, PR #62 |
| A. School answers, round 2 (settings and data): flags cleared (L1, L10, L11, L13, L14, L19), Registrar review required (L9), no Grade 10 Computer (L4), PE checked on the 5-9 statement (L8), the school's instalments (L12), Personal 5 / Sick 5 (L18), name changes warn and the grade tag is ignored (L15), no default control account, the Statement of Account layout (L16) | Merged | `school-answers-2`, PR #63 |
| B. School answers, round 2 (results): SUPW Incomplete holds promotion (L3), students who fail read "Fail" and aren't ranked (L7), Grade 10 term results are the average only, DHSC eligibility (L6 default) and MYUM's DHSC result entered by the Registrar (L5) | Merged | `results-answers-2`, PR #64 |
| R1. Online registration: registration periods, the public application form (`/apply`) with optional documents, the status page and the Registrar's applications list ([YASIS_Online_Registration.md](YASIS_Online_Registration.md)) | Merged | `online-registration-r1`, PR #65 |
| R2. Online registration: office review (Start review, the six Part V boxes, the Principal's decision) and turning a granted application into a student (new or re-enrolled record, guardians linked or added, guardians without a login), the new student and guardian fields | Merged | `online-registration-r2`, PR #66 |
| R3. Online registration: sign-in by e-mail or phone (guardians), one-time reset codes, giving a guardian without a login one, no invite or reset link until mail is really set up, erasing a guardian without a login, mail settings from `.env` and the Admin's mail test | Merged | `online-registration-r3`, PR #67 |
| C1. School answers, round 3 (docs): L6, L18 and T12 closed, double periods allowed, the 9 December decisions and the build order ([YASIS_School_Answers_3.md](YASIS_School_Answers_3.md)) | Merged | `school-answers-3-docs`, PR #82 |
| C2. Online registration switch (Setup & Controls, off by default) | Merged, on staging (9 December) | `registration-switch`, PR #83 |
| C4. Grade 10 Final column = MYUM's DHSC result (L6) | Merged, on staging (10 December) | `dhsc-final-column`, PR #84 |
| C5. Student IDs never reused; students sign in with their ID | Merged, on staging (10 December) | `student-ids`, PR #85 |
| C3. Leave year = school year (L18), with a recount of existing balances | Merged, on staging (10 December; switch run, school-year dates to be set by the owner); refusal message follow-up merged (#87), to staging with the next deploy | `leave-year`, PR #86; `leave-guard-message`, PR #87 |
| C6. Class placement page (moves within a grade, only before any records) | Merged, to staging with the next deploy | `class-placement`, PR #89 |
| C8. The school's student list import | PR open, awaiting review | `student-list-import` |
| C9. Student photos (private, bulk upload by ID) | PR open, awaiting review | `student-photos` |

## Phase 1: grade levels (merged)

**Built:**
- **`grade_levels` table:** `code` (fixed key), `name`, unique `sort_order`, `archived_at`. It holds 14 levels in this order: KG1, KG2, then 1 to 12.
- **`sections.grade_level_id`:** a nullable foreign key. A level that sections use can't be deleted.
- **Backfill from section names:**
  - "Grade N" (N from 1 to 12) gets level N.
  - "Kindergarten 1" / "KG1" / "KG-1" gets KG1, and the same pattern gives KG2.
  - Anything else stays empty. On staging that is only **Nursery**.
- **Registrar's section form:**
  - The grade level is required for a new section.
  - On edit, a level that has been set can't be cleared.
  - A section with no level can still be saved.
  - Changing the level is audited by code, for example 9 → 10.
- **Sorting:** sections are listed by grade level, with sections that have no level last.
- **Admin page (Grade Levels):**
  - Add a level (it goes at the end), rename, move up or down, retire and restore.
  - Retiring is refused while any section, including an archived one, uses the level.
  - Codes can't be changed after a level is created.
  - Every change is audited with role `admin`.
- **Principal:** a read-only "Grade levels" card on Setup & Controls.

**Decisions (owner, 2026-11-25):**
- KG1 and KG2 are separate levels, not one shared KG. Promotion from KG1 to KG2 needs a target, the report card's "Assigned to Grade" line needs to be able to say KG2, and class position must not rank two years together. Both levels still belong to the KG-4 grading and report card group and the KG-6 fee band.
- Nursery stays unset until the school answers Q2.
- Department and grade level stay independent: no check that the pair matches.
- The rules file is committed. `YASIS_Sun_Finance_Import.md` and any `.docx` in `sdp_doc/` are gitignored, because the repository is public.

## Phase 2: curriculum (merged)

**Built:**
- **School-wide subjects:** 18 of them, with no department, created by a migration. `subjects.department_id` is now nullable.
  - The codes are MORAL, MYAN, ENG, MATH, SCI, MAPE, CHAR, SOCST, COMP, PE, MUSIC, SUPW, BIO, CHEM, PHYS, WHIST, WGEO and ACCT.
  - Grade-level differences live on the curriculum rows, not on the subject.
- **`subject_offerings` table:** one row per subject per grade level, 139 in all, seeded by migration. Each row holds:
  - the report label and its position (unique per level)
  - compulsory or optional, and the elective slot
  - credit hours, DECIMAL(3,1)
  - the grading mode (`score` or `pass_fail`) and whether it counts in the result
  - `pending_question`, a flag such as "Q6" that stays until the Admin ticks "Confirmed by the school"
  - `archived_at`: rows are retired, never deleted
- **`student_electives` table:** one subject per slot per student per academic year. A choice can be changed but not cleared.
- **Admin page (Curriculum):**
  - Pick a grade level, then edit a row, add a catalogue subject, move a row up or down, and retire or restore it.
  - Retiring is refused while a student has chosen that row this year.
  - Every change is audited with role `admin`.
- **Principal:** the same page, read-only.
- **Registrar page (Electives):**
  - It lists the active year's sections whose grade level has slots, with the number of missing choices.
  - The page for a section has one dropdown per student per slot, saved together. Each new or changed choice is audited.
- **Expected subjects:** a section expects its grade level's active curriculum, and a section without a grade level expects none. The code-suffix rule (ENG10 meaning Grade 10) is deleted.
- **VP subject catalogue:** shows "School-wide" for these subjects, and refuses to remove a subject that is in a curriculum.
- **Seeders:** both use the curriculum subjects, and the invented demo catalogue is dropped. Every class gets its grade level's curriculum (Nursery gets none). Some Grade 11-12 electives are seeded.

**Decisions (owner, 2026-11-26):**
- The school's subjects are shared and school-wide; they are not per department.
- **Grade 10 placeholder:** none of the 13 subjects is counted, and all are flagged Q6. **Phase 4 must refuse to calculate a Grade 10 point total until the Admin has confirmed the counted subjects**, that is, until no Grade 10 row is still flagged Q6.
- The Q4, Q5 and Q7 rows are flagged as well as Q6.
- The Principal gets the read-only Curriculum page in this phase.
- **Staging's existing demo data is not migrated.** Its teaching assignments and grades stay on the old demo subjects, which are kept for their history. Staging will show those as "not in this grade's curriculum" until it is reset.

## Phase 3: grading schemes (merged)

**Built:**
- **`grading_schemes` table:** one row per scheme, three in all, created by a migration.
  - `code` (`KG_9`, `G10`, `G11_12`) and `result_basis` (`average`, `point_total`, `gpa`) are fixed: the calculation branches on them.
  - `result_max`: the top of the class-of-pass range (100, 70, 4.00). It is editable for the point total and the GPA.
  - The rounding rule: `mark_decimals`, `result_decimals` and `rounding_mode` (`half_up` or `down`). In every scheme, marks are rounded to whole numbers, half up, before the band lookup; the average and the point total are rounded to whole numbers, and the GPA to two decimals.
  - `subject_fail_rule`: `any_counted` (KG-9 and Grade 10), `any_compulsory` (11-12) or `none`.
  - `pending_question`: Q10 on every scheme (rounding), plus Q19 on Grade 10 (the subject-fail rule).
- **`grading_scheme_bands` table:** two sets per scheme, `mark` (mark to letter, with points for Grade 10 and the grade value for 11-12) and `result` (class of pass). Each band has a label, an inclusive `min` and `max`, an optional `value`, `is_fail` and `pending_question`.
  - KG-9 has a mark set too: PASS 40-100, FAIL 0-39, so every scheme finds the 40% pass mark the same way (the lowest band that is not a fail band).
  - The Grade 10 Fail mark band (0 points) and the Grade 10 Fail class band (below 40 points) are flagged Q19.
- **`grade_levels.grading_scheme_id`:** KG1, KG2 and 1-9 use `KG_9`, 10 uses `G10`, and 11-12 use `G11_12`. A level added later has none until the Admin picks one.
- **Admin page (Grading Schemes):**
  - Pick a scheme. Edit its name, rounding mode and subject-fail rule, and tick "Confirmed by the school" to clear its flag.
  - Edit each band set as a whole: the bands, the decimal places values are rounded to before the lookup and, for the class-of-pass set of the point total and GPA, the top of the range.
  - The set must cover 0 to the top with no gaps and no overlaps at the rounding step (1, 0.1 or 0.01). The fail bands must be the lowest, labels must be unique, and points or grade values can't go up as the mark goes down.
  - Choose the scheme each grade level uses. The page asks for confirmation, and the audit row records the scheme before and after.
  - Every change is audited with role `admin`.
- **Principal:** the same page, read-only, and a summary card on Setup & Controls (each scheme, its grade levels and class-of-pass bands). This replaces the department grade-scale card, which listed Canteen and Finance too.
- **The department grade scale is untouched:** the old Admin page is renamed "Grade Scale (current, until phase 4)" and points to Grading Schemes. `GradeService` and the report cards still use it.

**Change from the approved plan:** the decimal places (and the point total's and GPA's range top) are edited with each band set, not in the scheme's settings. A separate setting would deadlock: the current bands are invalid on the new step, and bands for the new step are invalid on the old one.

**Decisions (owner, 2026-11-26):**
- Grade 10 below 40 marks or 40 points: both seeded as Fail and flagged with the new **Q19** in the rules file, which gives the 35-point example.
- Grade 10 subject-fail rule: `any_counted`, flagged Q19.
- The old Admin Grade Scale page keeps working until phase 4.

**Band history:** saving a set archives the old rows (`archived_at`) and inserts the new rows with `created_at` at the same moment, so nothing is deleted. `GradingSchemeBand::inForceAt($time)` returns the set in force at a given moment: rows with `created_at` <= T and (`archived_at` null or > T).

## Phase 4a: result calculation and frozen results (merged)

Phase 4 is split in two (owner, 2026-11-26). 4a adds the calculation, the frozen results and the promotion recommendation, while every page families and teachers see keeps the old calculation. 4b switches the pages over and retires the department grade scale.

**Built:**
- **`ResultService`:** for a section and a term, or the year, it gives each student:
  - each subject's mark (two decimals), the mark as printed, and its letter and points or grade value from the scheme's mark bands
  - the average (KG1-9), point total (Grade 10) or GPA (11-12)
  - the class of pass, pass or fail with the scheme's subject-fail rule, and the position in the section
  - for the year, the section 9 recommendation
  - Every rule comes from the grading scheme of the section's grade level and from the curriculum. Arithmetic uses `Brick\Math\BigDecimal`, never floats.
- **How a subject mark is made:** `GradeService::sectionMarks()` uses the same formula as today's gradebook, in exact decimals. Each category is the mean of its item percentages, and the mark is the weighted mean of the graded categories. The fixed categories are phase 5.
- **Status of a result:**
  - `complete`
  - `incomplete`: a counted subject has no mark, or an 11-12 student has no elective in a slot. For a year, a counted subject is missing a mark in some term.
  - `blocked`: no grade level, no scheme, or the level waits on a blocking question (`ResultService::BLOCKING_QUESTIONS`: Q6 on the curriculum, Q19 on the scheme).
  - Only a complete result has a value, class, pass/fail and position. Each subject's own mark always shows.
- **Frozen results:**
  - **Tables:** `result_freezes` (term, or null for the year; `rules` and `reason`; frozen and lifted, by whom), `result_freeze_schemes` (a copy of every scheme's settings and both band sets), `student_results`, `student_subject_results` (with a copy of each curriculum row).
  - **Lock:** the Principal's grade lock calls `ResultFreezeService::lock()`, which freezes every section of the term in one transaction.
  - **Year:** when every term of the year is locked, the year is frozen too, from the frozen term marks and the last term's rules.
  - **Unlock:** sets `lifted_at` on the term's freeze and the year's, and keeps their rows.
  - **Relock:** by default reuses the rules of the term's previous freeze (its first, unless it was recalculated since). The Principal can choose "Recalculate with the current rules" instead; this needs a written reason and is audited with the rules before and after.
  - **Grade change on a locked term:** an applied change re-freezes that section with the freeze's own rules. The old rows are kept with `superseded_at` and the reason "Grade change #id applied", and positions are recalculated.
  - **Readers:** a locked term with a freeze is read from it and never recalculated. An unlocked term is calculated live. A term locked before this release, with no freeze, is calculated live and flagged until `results:freeze-locked-terms` freezes it.
- **Promotion recommendation (section 9):**
  - The Registrar's "Prepare promotion batch" page shows each student's recommendation and what it is based on (for example "Average 80 · Second · provisional"), and pre-selects it.
  - A different decision needs a reason. The item keeps `recommended_action`, `recommendation_basis` and `override_reason`, and the audit row lists every override.
  - The VP's and Principal's approval pages show each overridden decision and its reason.
  - A recommendation is "provisional" until the year is frozen.
  - Grade 10 gets no recommendation (Q11), and nor does an incomplete or blocked result.
- **Commands:**
  - `php artisan results:freeze-locked-terms --actor=<principal or admin email>` freezes locked terms that have no freeze, and is safe to run again.
  - `php artisan results:compare "<section>" "<term>"` prints, read-only, the old figures (department scale) beside the new ones, per subject and per student.
- **Seeder:** after the gradebook is seeded, it freezes the locked Term 1 as the Principal.

**Decisions (owner, 2026-11-26):**
- **Relock:** reuse the rules of the earlier freeze by default, plus an explicit "Recalculate with the current rules" option with a written reason, audited with the rules before and after. It lets the school correct a locked term once Q10 is answered.
  - Built as "the term's previous freeze" rather than literally the first: they are the same unless the Principal recalculated. This way a later unlock and relock doesn't quietly undo a correction. **Approved by the owner (2026-11-26).**
- The average, point total and GPA are built from the rounded subject marks (Q10).
- Students are ranked by the printed figure (Q13).
- There is no overall result, class or position until every counted subject has a mark. Subject marks still show.

**Follow-up (PR #44, owner, 2026-11-26): a promotion batch needs a frozen year.**
- The batch page still shows the recommendations while the year isn't frozen, marked provisional.
  - A banner explains why the batch can't be submitted and names the terms not locked yet.
  - The "Prepare batch" button is disabled and points to that explanation.
- The server refuses a submit too, before any other check, with the same explanation (`PreparePromotionBatchRequest::authorize()`, `ResultService::promotionBlocker()`). A closed promotion window is still a 403.
- The year freezes when the Principal has locked every term.

**Deploy (staging) for 4a:**
1. `php artisan migrate`: 5 migrations, all new tables except three nullable columns on `promotion_batch_items`.
2. `php artisan results:freeze-locked-terms --actor=<principal email>`, because staging's Term 1 is locked.
3. Run `php artisan results:compare "<section>" "<term>"` on a few sections and compare before going ahead with 4b.

No asset build is needed beyond the usual: the new classes are on the Registrar and Principal pages.

## Phase 4b: pages switched to the new results (merged)

**Built:**
- **Every page that shows grades reads `ResultService`:**
  - the teacher gradebook and its live preview
  - the student and guardian dashboards and grade pages
  - the report-card PDF
- **`ResultService::studentTerm()`:** gives a `StudentTermReport`, which every family page and the PDF read. So the student, the guardian and the report card show the same numbers for the same student and term; a test compares all three.
- **Final and Provisional:** a locked term shows its frozen figures, marked "Final". An unlocked term is calculated live and marked "Provisional".
- **Labels (Q12):** the result is labelled Term average (shown as a percentage), Term point total or Term GPA. The dashboard tiles say "Term …" for the student and "Latest …" for the guardian.
- **Subjects:** each shows its mark as printed and its letter: "B · 3.00" for 11-12, "A · 10 points" for Grade 10, PASS or FAIL for KG-9 and pass/fail subjects. Electives the student doesn't take aren't listed. A subject taught outside the curriculum shows its mark with no letter.
- **Grade 10:** each subject shows its mark and letter with points. The blocked reason (Q6, Q19) replaces the point total and class.
- **Gradebook:**
  - The live column previews the printed mark and the letter with the section's scheme: its bands, decimals and rounding mode.
  - A locked term shows the frozen mark and letter, labelled "Final (frozen …)".
- **Retired:** the Admin Grade Scale page with its hard-delete code (fixing the known bug), its routes, nav item and dashboard tile; `GradeService::computeStudentResult()` and `bandFor()`; and the 4a `results:compare` command, which depended on them.
  - The seeders and the test helper no longer write department bands.
  - The `grade_scale_bands` table, its rows and the `GradeScaleBand` model are kept for past records.
- **Q20 (new):** each grading scheme has a "Position in class" setting:
  - `together` (the default, today's behaviour) ranks everyone by their result.
  - `failed_last` ranks every student who failed after all who passed.
  - It is flagged Q20 on every scheme, copied into each freeze (older freezes read as `together`), and editable on Grading Schemes.
  - Migration `2026_11_28_090000_add_failed_ranking_to_grading_schemes` adds the column and the flag, and widens `pending_question` to 20 characters for "Q10,Q19,Q20".

**Out of scope:** the Principal and VP dashboards average raw `Grade` scores without any scale. They are unchanged.

## Phase 5: fixed gradebook template and calculated attendance (merged)

**Built:**
- **`gradebook_template_categories`:** the school's five categories, all editable by the Admin (name and weight, which must total 100) and read-only for the Principal:
  - Class tests / quizzes 10%
  - Attendance 10% (no items, calculated; flagged Q8)
  - Assignments 10%
  - Participation / obedience / Code of Conduct 10%
  - Examinations 60%
  - Every change is audited and applied to the open terms' gradebooks in the same transaction. Locked terms keep theirs.
- **`grading_schemes.uses_gradebook_template`:** KG_9 and G10 use the template; G11_12 doesn't. Q9 is flagged on G10 and G11_12. It is set by migration and shown read-only.
- **`assessment_categories`:** two new columns:
  - `template_key`: which template category this is (null for a teacher's own category).
  - `archived_at`: a category taken out of use, kept with its items and grades but not counted.
- **Scoring (`GradeService`):**
  - A template category scores marks earned / marks possible over the items the student has a mark for.
  - Attendance comes from `AttendanceScoreService`.
  - A teacher's own category (Grades 11-12) keeps the mean of its item percentages.
  - Categories with nothing graded are left out of the weighting while the term is open.
  - A subject has no mark until one of its items is graded: Attendance alone, being the same for every subject, doesn't make one.
- **Locking (owner's decision 4):**
  - The Principal sees every KG1 to Grade 10 section and subject with an empty items category, and must tick "Lock anyway".
  - In the frozen result, a subject whose Examinations category has no items has no final mark ("No examination was set in …"), so the student's overall result is incomplete.
  - Attendance with no records stays left out.
- **Teacher gradebook (KG1 to Grade 10):**
  - Opening it puts the gradebook on the template.
  - The categories can't be added, renamed, reweighted or deleted (refused on the server too).
  - Items are added inside them, except Attendance, which shows read-only per student with its days.
  - Items can be moved between categories with their grades, audited.
  - Archived categories are listed with their items and a "Move to…" action.
- **Missing attendance records (owner's decision 1):** each student with section school days that have no record for them is listed, with the count, in the gradebook and on the teacher's Attendance page.
- **Existing gradebooks:** `php artisan gradebook:adopt-template --actor=<admin or principal>` moves open-term KG1 to Grade 10 gradebooks onto the template. It is safe to run again and never touches a locked term; the same happens when a teacher opens a gradebook.
  1. A category whose name matches becomes the template category.
  2. A second match is merged into the first.
  3. Items in a category that matches nothing move by their name (exam, mid-term, final → Examinations), then their type (quiz or test → Class tests / quizzes, anything else → Assignments).
  4. A hand-entered Attendance category with items is archived.
  5. Missing categories are created.
  - No grade is deleted.
  - Each change is audited, and each affected teacher gets a one-time notice listing every moved item (shown the next time they open the gradebook, and kept under My notifications).
- **Seeder (`Term1ResultsSeeder`):** complete Term 1 marks and attendance (every weekday) for three sections; Term 1 is then frozen.
  - Grade 9-A (template): 7 complete results, averages 73-81.
  - Grade 10-A (template): blocked by Q6/Q19.
  - Grade 12-A (own categories): 4 GPAs; the fifth student has no elective chosen.
  - The old Quiz/Test demo gradebook is replaced.

**Decisions (owner, 2026-11-27):**
1. Only the days on which the student has their own attendance record count. Section school days with no record for a student are flagged, with the count.
2. Unmatched items move by name and type, and each affected teacher gets a one-time notice.
3. The Admin can rename and reweight only. Use per scheme stays set by migration.
4. While a term is open, empty categories are left out of the weighting. At lock, there is a warning listing empty items categories, and an empty Examinations category means no final mark (incomplete).

**Pages whose numbers change (open terms, KG1 to Grade 10):**
- the teacher gradebook (subtotals, the Attendance column, result and preview)
- the student and guardian grade pages (marks, breakdown, term average) and dashboards
- the provisional report card
- the Registrar's promotion recommendations

Frozen terms and Grades 11-12 don't change.

**Deploy (staging):**
1. `php artisan migrate` (3 migrations).
2. An asset build.
3. `php artisan gradebook:adopt-template --actor=<admin email>`.

A fresh reset with the seeder is the alternative, as last time.

## Phase 6: report cards (merged)

**Built:**
- **Four cards, chosen by `grade_levels.report_card_layout`:** KG1-4 blue, 5-9 green, Grade 10 yellow, 11-12 yellow. They replace the single report card from 4b.
  - **On screen:** one responsive column. Staff open it from Report Cards, students and guardians from Grades.
  - **PDF:** the school's booklet, A4 landscape, two columns per page, two pages, for double-sided printing and folding. Page 1: personality record and class placement | cover. Page 2: acknowledgements | scholarship record.
- **Figures from `ResultService` (`ReportCardService`):** frozen for a locked term, live and marked "Provisional" for an open one.
  - Subjects in curriculum order, with HRS for 11-12, "-" for an option not taken, and PASS/FAIL for a pass/fail subject.
  - First, Second, Third and Final columns. **Final is Term 4's own result** (owner, option B).
  - The G.P.A, Position, Total number in class and Days absent rows. The footnote is printed word for word.
- **Total number in class:** the frozen roster for a locked term, the current roster for an open term.
- **Days absent** is frozen with the term (`student_results.days_absent`, `attendance_pct`), so later attendance edits don't change a locked card.
- **Personality record (`personality_ratings`):**
  - The homeroom teacher rates five traits A, B or C per student per term.
  - Editable until the term is locked, and audited.
  - The card shows the latest rated term.
- **Acknowledgements (`report_acknowledgements`):** the name and date print where each signature goes.
  - **Class teacher:** "Confirm reports" works only once the Principal has locked the term. Before that the button is disabled with the reason, and the server refuses it.
  - **Principal:** turning on "Release term results" is the Principal's sign-off: one row per term, printed on every card. Turning it off withdraws the row (kept, with `withdrawn_at`). Releasing with unconfirmed cards shows a warning listing the classes, and doesn't block.
  - **Guardian:** "I acknowledge this report", on released terms only, once per student and term.
- **Class placement:** on the Final report only, from the applied promotion batch's Promote item (grade, school year, first day of that year's first term).
- **Attendance eligibility (section 8):** `report_rules.min_attendance_pct` (default 80). Students below it are flagged on the homeroom teacher's Report Cards page, on the VP and Principal dashboards, and on the Attendance Check list. Nobody is blocked.
- **Report Card Rules page (`report_rules`):** edited by the Admin and read-only for the Principal, with a "Confirmed by the school" tick to clear each flag. Changes are audited with before and after values.
  - Minimum attendance (Q16)
  - What Days absent counts (Q8)
  - Which term's personality ratings print (Q14)
- **Seeder:** Term 1 of Grade 9-A, 10-A and 12-A has personality ratings, the class teacher's confirmation, the Principal's sign-off and the first guardian's acknowledgement, so those cards print complete.

**Access:**
- **Teacher:** own homeroom classes only; rates and confirms.
- **Registrar, VP and Principal:** every class, read-only.
- **Attendance Check:** VP and Principal.
- **Students and guardians:** released terms only.

**Tests:** `ReportCardTest` (13) and the updated `FamilyResultsTest`. The full suite passes (548).

**Checked in the browser (fresh seed, 1280 px and 390 px):**
- **Homeroom teacher:** ratings, confirm disabled on an open term, the locked term read-only.
- **Guardian:** acknowledge, then the name prints.
- **Student:** same card, no acknowledge button.
- **Registrar:** read-only.
- **VP:** dashboard flag and list.
- **Principal:** release warning, read-only rules.
- **Admin:** rules edit.
- **PDF:** A4 landscape, 2 pages.

**Deploy (staging), when asked:**
1. `php artisan migrate` (5 migrations; the layouts and the three rules are filled in by the migrations).
2. An asset build.

Terms that are already locked have no frozen days absent: their cards fall back to the live count until a re-freeze. A fresh reset with the seeder avoids this.

## Phase 7: Statement of Marks (merged)

**Built:**
- **A new document type, "Statement of Marks",** in the Registrar's Transcripts & Certificates page.
  - The Registrar enters the student ID, the school year, the date of examination (free text, printed as typed in capitals) and the date of issue. This creates a Draft (`document_requests` + `statements_of_marks`), and it is audited.
  - While it is a Draft, its two dates can be changed (audited), and "Preview draft" gives the PDF with a "DRAFT – NOT ISSUED" watermark.
  - "Print (issue)" works only while the Principal's "Transcript & certificate issuance" control is on. Until then the button is disabled with the reason, and the server refuses it. There is no VP/Principal two-key approval: the control is the Principal's go-ahead (owner, 2026-11-27).
  - The first print issues it. The checks run again, the content is saved with the year freeze it came from (`statements_of_marks.content`, `result_freeze_id`), and it is audited. Every reprint is that saved copy and is audited too.
  - If the year is re-frozen after issue (an approved grade change), the record says so and a new statement should be prepared.
- **Made from the frozen year result only:** the year freeze exists once the Principal has locked all four terms.
- **Refusals, each with its reason shown to the Registrar:**
  - The year isn't frozen (the terms not locked yet are listed).
  - Grade 10 (Q11).
  - A level without a layout.
  - An incomplete or blocked year result (the result's own reasons).
  - A student who withdrew that year, or wasn't enrolled.
  - A second draft for the same student and year.
- **Two layouts (`grade_levels.statement_layout`), A4 portrait, one page, laid out like the school's samples:**
  - **KG1 to Grade 9 (`kg9`):** every counted subject with its year score, the first four (Moral, Myanmar, English, Mathematics) in the left column and the rest on the right. Then the accumulative score, RESULT and CLASS OF PASS, and the footer word for word. KG-4's Character Building and Social Study aren't counted (Q4), so they aren't listed, as on the sample.
  - **Grades 11 and 12 (`g11_12`):**
    - Compulsory subjects with letter and HRS. SUPW prints PASS or FAIL with HRS "-".
    - Optional subjects with letter and HRS, "-" for the ones not taken.
    - The GPA, RESULT and CLASS OF PASS.
    - The footer, described next.
- **The 11-12 footer:**
  - The heading "How are the accumulated GPA calculated and CP grouped?".
  - A conversion table generated from the grading scheme's bands, as saved with the year freeze: letter, grade value, and points for 3 and 2 hours, with D+ and F included.
  - The class-of-pass GPA ranges, from the scheme's result bands.
  - The Note paragraph word for word.
  - **Corrected from the sample:** the sample's table placed D in Third and left out D+ (owner, 2026-11-27).
- **Printed text:**
  - The header word for word, the name in capitals, the grade as the level code ("2", "12"), the date of birth as "JAN 25, 2016" and the date of issue as "MARCH 26, 2027".
  - The subject labels are the curriculum's report labels (owner).
  - A student who failed gets a statement with RESULT FAIL and CLASS OF PASS "—" (owner).
  - The Registrar and Principal signature lines are blank: the seal and the signatures stay manual, so no names or dates are printed.
- **Examination centre:** a text rule on the Admin's Report Card Rules page, read-only for the Principal, flagged Q15. The rule values now hold up to 120 characters.
- **Seeder (`PastYearResultsSeeder`):** creates 2025-2026 (inactive) with four terms.
  - **Grade 8-A (KG-9 layout):** the students now in Grade 9-A.
  - **Grade 11-A (11-12 layout):** those now in Grade 12-A, with their option choices.
  - Their enrollments are Completed, every term has a full gradebook and attendance, and the Principal locks all four terms through `ResultFreezeService`, so the year freeze is real.
  - One Grade 11-A student has no option choices (as in this year's seed), so their statement is refused with the reason, which shows the refusal on staging.
  - The sections have no homeroom teacher and no teaching assignments, so this year's teacher and student pages don't change (see "Out of phase" below).
  - The Term 1 seeder now shares its gradebook and attendance code with it (`Database\Seeders\Concerns\SeedsTermResults`); Term 1's marks and attendance are unchanged (marks in a subject with no teaching assignment are now recorded as entered by the homeroom teacher).

**Migrations (4):**
1. Add "Statement of Marks" to `document_requests.type`.
2. Create `statements_of_marks`.
3. Add `grade_levels.statement_layout` (kg9 for KG1-9, g11_12 for 11-12, null for Grade 10).
4. Widen `report_rules.value` to 120 and add the `examination_centre` rule (Q15).

Each rollback is refused while any statement exists, so none is lost.

**Tests:** `StatementOfMarksTest` (11):
- Both rules-file worked examples: Grade 2 = 90, PASS, FIRST; Grade 12 GPA 3.04, PASS, SECOND, with "-" options, SUPW PASS and the generated table.
- A failed student.
- Each refusal.
- The issuance control and the draft preview.
- The issued copy never changing after a re-freeze, with the outdated notice.
- Draft dates and their audit.
- The Q15 rule.
- Access.

The phase 6 rules test now sends the new rule. The full suite passes (559).

**Checked in the browser (fresh seed, 1280 px and 390 px):**
- **Registrar:** every refusal with its reason, preparing both layouts, changing a draft's dates, the preview PDFs (A4 portrait, one page), Print disabled while the control is off, then issued and Re-print only.
- **Principal:** turned the control on in Setup & Controls; the examination centre rule shows read-only.
- **Admin:** the examination centre text rule.
- **Student, guardian and teacher pages:** nothing from last year shows.

**Deploy (staging), when asked:**
1. `php artisan migrate` (4 migrations).
2. An asset build.

To have statements to generate, a fresh reset with the seeder creates the frozen 2025-2026 year. On existing data, a year must have all four terms locked.

## Phase 8a: fee schedule (merged)

Reference data only: the ISMS never records payments.

**Built:**
- **`fee_schedules`** (one per school year, unpublished until the Treasurer publishes it) and **`fee_schedule_items`**: one row per grade level and fee type.
  - **Yearly fee:** one-time.
  - **Tuition:** the year's amount and its number of instalments.
  - **Refundable deposit:** one-time, new students only.
  - Amounts are DECIMAL in MMK, entered as whole kyats.
  - Rows are never deleted; a fee that isn't charged is 0.
  - Nursery has no grade level, so it has no fees, as on the sheet.
- **The 2026-2027 sheet (`App\Support\FeeSheet2026`):**
  - The data migration loads it unpublished when the 2026-2027 year exists (staging), and the Treasurer checks it and publishes.
  - On a fresh seed the year is created after the migrations, so the seeder loads it and publishes it, so the guardian card shows after a reset.
  - Rolling back the data migration removes only that schedule.
- **Instalments:** whole kyats (BigDecimal). Each is the year's tuition divided by the count, rounded down; the last takes the remainder (2,550,001 in 4 is 637,500 × 3 and 637,501). The 2026-2027 amounts divide exactly: 600,000, 637,500, 625,000 and 650,000 Ks.
- **Treasurer, Fee Schedule page:**
  - A year picker.
  - A summary grouped like the school's sheet ("Kindergarten 1 to Grade 6: 250,000 Ks").
  - A grid by grade with the per-instalment amounts.
  - Publish and Unpublish.
  - Saving:
    - Every changed cell is audited with its before and after values, in one transaction.
    - Once the schedule is published, a short reason is required and goes into the audit entry (owner, 2026-11-27). There is no approval step.
    - One "Confirmed by the school" tick per question (Q17, Q18) clears that question from every row and leaves the others.
- **"Start the schedule for <year>":**
  - Copies the latest earlier year's amounts, unpublished and with no question flags (Q17 and Q18 are about 2026-2027 only; owner, 2026-11-27).
  - With no earlier schedule, every grade starts at 0.
  - Audited.
- **Read-only copies:** the same page for the Principal, VP and Registrar (`<role>.fee-schedule.index`), with the flags and no save.
- **Guardian Fees page:** a "2026-2027 fees for Grade 9" card for the child's grade this year.
  - Published schedules only.
  - The yearly fee and the deposit as one-time lines, tuition "in 4 instalments of 650,000 Ks", and the sheet's two payment notes.
  - No question flags.
  - The card is a shared partial (`fee-schedule.partials.family-card`) for the 8b student Fees page.
- **For 8b:** `FeeScheduleService::forLevel(level, year)` gives the expected amounts by fee type, for the import check.

**Not in 8a:**
- **The import check** (an imported annual charge that doesn't match the schedule) is built in 8b on the Sun ledger's categorised lines. The current CSV import has free-text descriptions with no fee type. With no schedule for the ledger's year (2019-2020 and 2020-2021 have none), the check reports "no schedule for this year" and flags nothing.
- **The student Fees page** with the schedule card is in 8b (owner, 2026-11-27).

**Migrations (3):**
1. `fee_schedules`.
2. `fee_schedule_items`.
3. Load the 2026-2027 sheet.

They roll back and reapply cleanly on a fresh seed. Re-migrating with the year present loads the sheet unpublished, as on staging.

**Tests:** `FeeScheduleTest` (8):
- The sheet: every grade, instalments and flags; loaded once.
- Whole-kyat instalments with the remainder.
- Saves audited with before and after.
- Validation.
- The reason required on a published schedule.
- Confirming Q18 leaves Grade 9's Q17.
- A started year copied unpublished and unflagged.
- Families see only a published schedule, without flags.
- Read-only for the Principal, VP and Registrar; teachers and guardians refused.

The full suite passes (567).

**Checked in the browser (fresh seed, 1280 px and 390 px):**
- **Treasurer:** summary, grid, a save while unpublished showing a remainder, publish, a save refused without a reason, then saved with one.
- **Guardian:** the Grade 9 card.
- **Principal:** read-only.
- **VP and Registrar:** read-only, and the Treasurer's routes refused.

**Deploy (staging), when asked:**
1. `php artisan migrate` (3 migrations; the sheet loads unpublished).
2. An asset build.
3. The Treasurer checks the amounts and publishes.

## Phase 8b-1: Sun Accounts ledger import (merged)

The spec is `sdp_doc/YASIS_Sun_Finance_Import.md`, gitignored, so read it locally. Section 8 of it was updated locally for the `sun_accounts` table (owner, 2026-11-27).

**Built:**
- **New tables beside the CSV import, which is untouched (owner, 2026-11-27):**
  - `sun_import_batches`
  - `sun_accounts`: every code, its linked student (unique), `is_control`, `not_isms_student`, the name as printed
  - `sun_ledger_lines`: signed DECIMAL(14,2), §9 unique key
  - `sun_account_balances`
  - `sun_ledger_versions`: what each import created or changed
  - `fee_categories` and `fee_category_rules`
  - three settings
- **Nothing is hard-deleted.** A reverted import's lines are marked `removed_at`. `imported_fee_records` and `import_batches` aren't changed; once 8b-2 is in, no screen reads them, and dropping them can be a later clean-up PR.
- **Parser (`App\Services\Sun\AccountListingParser`):**
  - Follows the §2 patterns, reads Latin-1, skips page headers (including a page break between a line and its memo), and uses BigDecimal, with debit positive and credit negative.
  - Every §3 rejection refuses the whole file, and nothing is saved.
  - Errors carry line numbers and counts only, never names, amounts or memos.
- **Upload flow:**
  - Upload, then a summary page before anything is saved (counts, matched and unmatched, new codes, "Unallocated in Student Control", the §3 warnings), then Import or Cancel.
  - The upload waits on the private disk (`storage/app/private/fee-imports/pending`). Import or Cancel deletes it, and it expires after an hour (`sun:purge-pending`, scheduled hourly, and also run on every upload and page load).
  - Import parses the same file again, rather than keeping a parsed copy, and writes in one transaction. The file is kept at `fee-imports/<year>/<sha256>.prn`, downloadable only by the Treasurer and the Admin.
- **Dates (§4):** the month comes from the accounting period. Period 01 = April is a setting (T2). The typed date is kept, and `date_suspect` is set when it's before the start of the month before the period or after the end of the month after it.
- **Categories (§5):**
  - Rules are data (`fee_categories`, `fee_category_rules`), edited by the Treasurer on Fee Categories: keywords switched off, never deleted, plus a new keyword and "Re-apply to imported lines".
  - The billed month is read from memos such as "for Jan 2020".
  - **One change to §5's order:** the "any credit in a CR journal" rule is checked right after Brought forward, not at Payment's place. §5's own example "Payment monthly fee for Jan 2020" is a cash receipt that the literal order would call tuition (because of "monthly"). The payment keywords ("payment", "paid", "on a/c") stay last, so a charge mentioning "unpaid" isn't taken for a payment.
  - Per-line category and visibility overrides survive re-imports and re-applying the rules, and are audited.
- **Matching (§8):**
  - By code only; names only suggest candidates.
  - A student has at most one code, and a code stays with its student in later years (T3).
  - The control account (a setting, default 1000285005, T7) is never linked.
  - "Not an ISMS student" takes an account out of the unmatched list.
  - Unlinking is refused while the account has lines in a published import.
  - All audited.
- **Re-import (§10):**
  - An existing line (by unique key) is updated, keeping the overrides, and a changed amount is listed.
  - New lines are inserted.
  - Lines in the ISMS that the new file doesn't have are marked `missing_from_latest`, not deleted.
- **Revert:**
  - Restores exactly what an import created or changed.
  - Refused when a newer import has since changed any of the same lines or balances; the message names the newer import (owner, 2026-11-27).
  - A re-import after a revert brings the lines back.
- **Publishing:** per import, audited. Families see nothing until 8b-2.
- **Fee schedule check (§10 of the rules file):**
  - Per student and year, tuition, yearly fee and deposit charges (debits) are compared with the schedule for the student's grade that year. Flagged on Ledger Review, never refused.
  - Tuition matches the year's amount or a whole number of instalments, so a student who joined mid-year isn't flagged. No monthly or instalment pattern is assumed (T10).
  - A year with no schedule shows "No fee schedule for <year>" and flags nothing (owner).
- **Treasurer screens:**
  - Ledger Import (upload, summary, imports with publish, revert and download; cards on phones).
  - Ledger Review (accounts to match with suggestions, the schedule check, unclassified lines, suspect dates, lines missing from the latest file, amounts changed by the latest import, renamed accounts, opening balances that differ from last year).
  - Ledger Accounts and the account page (lines with category and visibility, link, unlink, not an ISMS student).
  - Fee Categories.
- **Privacy (§0):**
  - Files stay on the private disk.
  - The Admin's Data & Backup page lists and downloads them.
  - Nothing from a file reaches `laravel.log` (tested).
  - Erasing a student clears their ledger account name and line memos; amounts stay.

**Migrations (3):**
1. The ledger tables.
2. The category tables, seeded with §5 and T4.
3. The settings: T2, T7, and T5 for 8b-2.

They roll back and reapply cleanly on a fresh seed, and the old CSV tables are untouched.

**Tests:** `SunLedgerImportTest` (20 cases, synthetic fixtures from `Tests\Support\SunListingBuilder` with invented names), covering:
- Every line type across page breaks.
- Each of the seven §3 rejections, with nothing saved and the upload deleted.
- The summary, then import.
- Cancel and expiry.
- Categories, including the misspellings.
- Overrides surviving a re-import.
- Re-import: no duplicates, a changed amount, a missing line, a new line.
- Revert, including the newer-import refusal.
- The opening balance and rename warnings.
- Matching by code only; the control account never linked.
- The schedule check, with and without a schedule.
- Access: the Treasurer imports; the Treasurer and Admin download; everyone else refused.
- Nothing in the log.
- Retention.

The full suite passes (587).

**The real files, read-only, parsed locally (counts only, never imported or copied):**

| | 2019-2020 | 2020-2021 |
|---|---|---|
| Accounts | 887 | 1,021 |
| Lines | 14,702 | 7,270 |
| Failed checks | 0 | 0 |
| Closing balances | sum 0.00, equal to Report Balance | sum 0.00, equal to Report Balance |
| Suspect dates | 447 | 21 |
| Not allocated | 0 | 15 |
| Unclassified student lines | 18 | 31 |
| CR credits counted as payments | 4,754 of 4,754 | 2,367 of 2,367 |
| Parse time | 0.23 s | 0.16 s |
| Parse memory | 28 MB | 19 MB |

Between the two years: 887 accounts carried over, 134 new, 16 opening balances differ from the previous closing, and 9 accounts were renamed. All match the owner's figures and the Sun file.

**Import time:** a synthetic listing the size of the 2019-2020 file (887 accounts, about 15,900 lines) imports in about 4.5 s and re-imports in about 6 s on this PC. The whole process peaks at about 90 MB (the import itself adds about 66 MB), well inside a 30-second request limit. Staging's PHP memory limit hasn't been checked yet.

**Checked in the browser (fresh seed, 1280 px and 390 px), with a synthetic 2026-2027 listing using seeded invented names:**
- Upload, the summary with warnings, then import.
- Matching from a suggestion. Two seeded students share a name, which shows why names only suggest.
- Not an ISMS student.
- The schedule check flagging a 350,000 yearly fee against 300,000.
- A category set by hand, and a line hidden from families by hand.
- A new keyword.
- Publishing.
- The Admin's ledger files list.

**Deploy (staging), when asked:**
1. `php artisan migrate` (3 migrations).
2. An asset build.
3. A cron entry for `php artisan schedule:run` (pending uploads also expire on every upload, without it).
4. Back up `storage/app/private/fee-imports` with the database.

The upload limit must allow 10 MB.

## Phase 8b-2: family statements, reused codes, reports, retiring the CSV upload (merged)

Built on the Treasurer's answers (owner, 2026-11-28; the answers are in [YASIS_School_Answers.md](YASIS_School_Answers.md)). Section 6, 7 and 8 of the local Sun file were updated to match.

**What families see (T4, T5):**
- Families see every line, allowances included. The allowance category is no longer hidden by default, and there is no netting: the T5 setting is gone.
- The Treasurer can still hide a single line by hand. A family sees the year's hand-hidden lines as one "Adjustments" line, so the statement still adds up to the ledger (tested for every fixture account).
- The leadership switch on Visibility Rules still works for hand-hidden lines: with it on, leadership sees them marked "hidden from families"; with it off, the Adjustments line.
- **Statements are built when an import is published** (`sun_family_statements`, one per account, year and import). Families read the latest published, non-reverted import for each year. An unpublished import changes nothing for them; unpublishing or reverting the newer import falls back to the older one. Publishing an older import while a newer one exists for the same year is refused, naming the newer one.
- Hiding or showing a line, changing its category and linking or relinking an account update the saved statements in place.

**Reused codes (T3):**
- `sun_account_links` gives each link a year range (`from_fiscal_year`, `to_fiscal_year`). The database allows at most one open link per code and per student (stored generated columns with unique indexes). Lines are matched to the link covering their year.
- When a linked code is printed under a different name, its lines for that year are held: matched to nobody, shown to no family, listed as a "possible reused code" on Ledger Review and the Treasurer dashboard. Names are compared after trimming, collapsing spaces and ignoring case.
- The Treasurer either confirms **same student** (the new name is recorded as accepted, so a re-import of the same year doesn't ask again) or links the **new student**, which ends the old link at the previous year (or voids it if it started that year) and links the new student from this year. Both are audited.
- This replaces the 8b-1 "renamed accounts" warning. Unlinking now voids the link (kept, not deleted) and is still refused while published lines exist in its years.
- The 8b-1 links moved into `sun_account_links` from each account's first year; `sun_accounts.student_id` was dropped (restored on rollback).

**Student Control (T7):** labelled "Student Control balance" everywhere, since it carries charges as well as receipts. Still never matched and never shown to families. Fee Reports lists its balance at each import.

**Pages:**
- Guardian and student Fees pages: a statement per year (opening, lines by month, Adjustments, charged, paid and credited, closing with Owing, Settled or In credit), the fee schedule card, and a statement PDF. Opening the PDF is audited. The guardian dashboard tile reads the latest statement.
- Leadership Fee Records (Principal, VPs, Registrar) and the Principal dashboard's donut read the published statements, the same figures families see.
- The Treasurer's dashboard and Fee Reports read the live ledger, published or not: by grade, department, month and category, a CSV of students owing, and a family-copy PDF from the account page.
- The Treasurer's account page shows the links history and a held notice. Opening it is logged as "Viewed student financial record" (it replaces the retired Student Accounts page).
- **The CSV upload is retired.** Import Records, Validate & Match, Student Accounts and History are gone from the menu; their addresses redirect to the ledger pages; the CSV POST routes, the template and `FeeSummaryService` are removed. `imported_fee_records` and `import_batches` keep their rows; nothing reads them now, and dropping them can be a later clean-up PR.
- Fixed the `Data retention &amp; erasure` heading on the Admin's Data & Backup page (found in 8b-1).

**Erasure:** covers every code ever linked to the student: the printed name on the account, balances, reviews (previous and printed names) and links, the line memos, and the names and memos inside saved statements.

**Demo data:** `SunLedgerDemoSeeder` writes a synthetic 2026-2027 listing (invented codes 1000290010 onwards, Grade 9-A and 12-A, one unmatched code), imports it through the importer, links it and publishes it: 88 lines, 12 links, 13 statements. The CSV fee seeding is removed. The listing writer moved from the tests to `App\Support\Sun\ListingWriter`.

**Migrations (4):**
1. `sun_account_links` (moves the 8b-1 links, drops `sun_accounts.student_id`).
2. `sun_account_reviews`.
3. Allowances shown to families (T4) and the T5 setting removed.
4. `sun_family_statements`.

On a fresh seed they roll back and reapply cleanly; the rollback puts the links back in `sun_accounts.student_id`, hides allowances again and restores the T5 setting.

**Tests:**
- `SunAccountLinksTest` (6): held from every family with only the Treasurer seeing it; same student recorded so a re-import doesn't ask again; spacing and case don't open a review; a different student ends the old link; one open link per code and per student enforced by the database; unlinking voids the link.
- `SunFamilyStatementsTest` (6): totals equal the ledger; allowances shown and a hand-hidden line only as Adjustments; the leadership switch; unpublished, unpublish and revert; an older import refused; the student page, PDF and guardian tile; leadership pages and the Principal dashboard.
- `SunFeePagesTest` (4): Treasurer dashboard, reports and the owing CSV; the old CSV addresses redirecting; Visibility Rules and the backup heading; the listing writer round trip through the parser.
- `SunLedgerImportTest` (20) updated, including erasure of review names.
- Five tests of the retired CSV pages removed. The full suite passes (561).

**Checked in the browser (fresh seed, 1280 px and 390 px):**
- Guardian: the statement with the Adjustments line, a child with no records, the PDF.
- Student: Fees and the PDF.
- Principal, VP and Registrar: Fee Records and a student's statement; the Principal's donut.
- Treasurer: dashboard and Fee Reports; a synthetic 2027-2028 listing with one renamed code. Its lines were held after publishing (neither of the guardian's children saw them), then linked to a different student: the old link ended at 2026-2027, the 2027-2028 statement moved to the new student, and the audit row was written.

**The real files:** not run again. Under these rules the 9 accounts found renamed between the two years in 8b-1 would each open a possible reused code review.

**Deploy (staging), when asked:** `php artisan migrate` (4 migrations) and an asset build. The demo ledger comes only with a fresh seed.

## Phase 9a: the school's answers, curriculum and results (merged)

Built on the school's answers (owner, 2026-11-28; `YASIS_School_Answers.md`, "Answers that change built code"). The rules file is updated to match: every answered question is marked, sections 2, 3, 4.2, 5, 6, 7 and 9 follow the answers, and the open list is follow-up questions FQ1-FQ9 plus Q19-Q21 (Q2 and Q10 are also still open).

**Owner's decisions (2026-11-28):**
1. The Final column's result rows hold the year result as already built (from the subjects' year marks), so the card, the statement and the recommendation agree.
2. The year's SUPW word is the last term's. Incomplete can become Complete on a locked term, in that direction only: the SUPW teacher enters it, it is audited, and the frozen word and the issued statements change in place. Nothing else is recalculated; the recommendation changes only if the FQ3 rule is on.
3. Grade 10 keeps the card's WORLD HISTORY and WORLD GEOGRAPHY, and its printed row label "G.P.A" with the average in it.
4. Grade 10's point total and class aren't held back for everyone while Q19 is open (see below).
5. KG-4's locked Term 1 keeps excluding Character Building while the later terms include it: accepted, since there is no real school data yet and the Principal can recalculate a locked term with the current rules.

**Built:**
- **Curriculum (Q4-Q7):**
  - KG-4 counts Character Building, not Social Study (seven subjects).
  - SUPW, Grades 5-12, uses the new `completion` grading mode: no mark, in no average or GPA. Grades 5-9 average nine subjects.
  - Grade 10 counts Moral, Myanmar, English, Mathematics and one track of three: Science (Biology, Chemistry, Physics) or Arts (World History, World Geography, Music). Computer isn't counted, flagged **FQ4**. PE and SUPW are extras.
  - Grades 11-12 have one track per student: Science (Biology, Chemistry, Physics) or Arts (World History, World Geography, Accounting).
  - `subject_offerings.track` replaces the elective slot, and the Admin's Curriculum page edits it. A level's tracks are the tracks on its rows.
- **Tracks (`student_tracks`):**
  - One per student per year, set by the Registrar on **Tracks** (replaces Electives; `/registrar/electives` redirects). Grade 10 uses the same record.
  - Each change is audited. A track can be changed but not cleared.
  - No track means an incomplete result, with the reason. The other track's subjects print "-".
- **SUPW words (`subject_statuses`):**
  - The SUPW teacher's gradebook for SUPW shows one Pass / Incomplete / Complete per student, with no categories; the template is never applied to it.
  - On a locked term only Incomplete → Complete is accepted. The term's frozen word changes in place; for the last term, so do the year's frozen word and the issued Statements of Marks.
  - Audited as "Recorded SUPW words" or "Completed SUPW after the term was locked".
- **Results:**
  - Ties are dense: 1, 2, 2, 3 (`grading_schemes.tie_ranking`; freezes made before read as the old 1, 2, 2, 4).
  - Grade 10 ranks by the average of its seven counted subjects (`rank_basis`), stored as `student_results.average_value`.
- **Q19 no longer blocks Grade 10.** The point total is shown for everyone. The class is decided unless a counted subject or the total falls in a band flagged Q19 (a subject below 40, or 35-39 points); then it shows "class pending school answer (Q19)" (`student_results.class_pending`, `ResultService::CLASS_QUESTIONS`). Q6 stays a blocking question in the code for frozen results that waited on it.
- **Frozen results keep their curriculum:** each freeze stores the curriculum it used (`result_freezes.curriculum`; existing freezes got theirs from their frozen subject rows). A re-freeze after a grade change, or a relock with the previous rules, uses it. Only "Recalculate with the current rules" picks up a changed curriculum. Before 9a, both used the live curriculum.
- **Report cards:**
  - Final is the whole year: the subjects' year marks, the year's G.P.A, position and class size, and Days absent as the four terms added up. It's provisional until the year is frozen.
  - The Grade 10 G.P.A row holds its average, under the label "G.P.A".
  - SUPW prints its word.
- **Personality traits:** rated once a year by the homeroom teacher, on the last term, and printed on the final report only (`report_rules.personality_shown` = `final_report`, Q14 cleared). Earlier terms show where to rate, and their cards leave the block blank. Ratings already given for earlier terms are kept, not printed.
- **Statement of Marks:** KG-4 lists Character Building. Grades 5-9 list SUPW's word after the counted subjects. Grades 11-12 split compulsory and optional by track. Q15 is cleared.
- **Promotion:** "SUPW Incomplete" is shown next to the recommendation. The new report rule `supw_incomplete_blocks_promotion` (default no, flagged **FQ3**) makes it Retain when set.
- **Seeders:** tracks instead of elective choices; SUPW words (about one in seven Incomplete) instead of marks; last year's Term 4 personality ratings; no Term 1 ratings this year.

**Migrations (7):**
1. `subject_offerings.track`, the `completion` grading mode, `student_subject_results.track`.
2. `student_tracks`.
3. The curriculum answers, moving one-track elective choices into tracks (mixed ones get none) and clearing Q4-Q7. Rollback restores the seeded rows.
4. `subject_statuses`.
5. `grading_schemes.tie_ranking` and `rank_basis`, and `student_results.average_value` and `class_pending`.
6. `result_freezes.curriculum`, filled for existing freezes.
7. The report rules: the FQ3 rule, `personality_shown` = `final_report`, and the Q14 and Q15 flags cleared.

Rolling back 2-4 is refused once the Registrar has set a track or a SUPW word has been entered. On a fresh seed the refusal works; with the seeded words and tracks cleared, all seven roll back and reapply.

**Tests:**
- `SchoolAnswersResultsTest` (6):
  - SUPW words and access.
  - Incomplete → Complete after the year is locked, with the frozen words, the issued statement and the card.
  - The FQ3 rule.
  - A re-freeze keeping the frozen curriculum.
  - The migration moving elective choices into tracks.
  - The Grade 10 card.
- `StudentTrackTest` (7) replaces `StudentElectiveTest`.
- `ResultServiceTest`:
  - The six-subject KG worked example kept as an arithmetic test, and a seven-subject example (Character Building 83 → 89).
  - Arts and science tracks.
  - SUPW words.
  - Grade 10 with seven subjects, and the Q19 pending cases.
  - Dense ties.
- Also updated: `CurriculumTest`, `ReportCardTest` (the Final column as the year), `FamilyResultsTest`, `StatementOfMarksTest`, `ResultFreezeTest`, `PromotionRecommendationTest`.
- The full suite passes (567).
- **Test-run fix (out of phase, tests only):** `SunLedgerImporter` (8b-1) calls `set_time_limit(120)` for web requests. In a test run that limit stayed on for the rest of the PHPUnit process, and one full run died with "Maximum execution time of 120 seconds exceeded" once the remaining tests took longer than that. `tests/TestCase.php` now resets the limit before each test; the app code is unchanged.

**Checked in the browser (fresh seed, 1280 px and 390 px):**
- **SUPW teacher (Grade 12-A, locked Term 1):** Pass rows read-only, Incomplete → Complete saved, and the frozen card then showed COMPLETE.
- **Homeroom teacher:** Term 3 shows "rated once a year, on Term 4"; ratings saved on Term 4 and printed on the Term 4 card.
- **Registrar:**
  - Tracks list and section page; set a missing track.
  - Read-only cards.
  - A Statement of Marks prepared for last year's Grade 8-A: nine scores, then SUPW's word.
- **Admin:** Curriculum for Grade 10 (tracks, FQ4) and Grade 11; the Report Card Rules options.
- **Principal and VP:** Grade 10-A cards read-only, with averages in the G.P.A row and dense positions.
- **Student and guardian:** last year's final card (year marks in Final, SUPW's word, days absent summed, personality printed); the SUPW word on the grade page.
- **Screenshots:** they stopped working partway through (Chrome's capture timed out). The Admin rules page, the Principal, VP, student and guardian were checked by reading the rendered pages and measuring the 390 px frame, not visually.

**Not in 9a:**
- The Grades 11-12 gradebook template and the attendance rules (9b).
- The fee documents (instalment amounts, KG1 tuition).
- The teacher-scope fix.

**Deploy (staging), when asked:** `php artisan migrate` (7 migrations) and an asset build. Existing elective choices become tracks where they are all one track, and the Registrar sets the rest on Tracks. A fresh reset with the seeder is the alternative.

## Phase 9b: the school's answers, gradebook and attendance (merged)

Built on the school's answers to Q8, Q9 and Q16 (`YASIS_School_Answers.md`). Sections 4.1 and 8 of the rules file are rewritten to match.

**Owner's decisions (2026-11-28):**
1. One rule, `excused_absences`, covers the 10% mark, Days absent and the 80% check, so they can't disagree. The old "Days absent counts" rule is merged into it.
2. Late arrivals are converted per term for term figures, and on the year's total for the 80% check.
3. Absences from late arrivals count in Days absent on the card, per term, with the term's own lates. The Final column's Days absent adds up the four terms' figures.
4. Moving existing Grade 11-12 items by name and type is fine for now. The teacher's notice lists each moved item with its old and new category.

**Built:**
- **Grades 11-12 on the template (Q9):**
  - The Grade 11-12 scheme uses the five-category template, and Q9 is cleared from the Grade 10 and Grade 11-12 schemes.
  - Open-term 11-12 gradebooks move onto it when opened, or by `gradebook:adopt-template`.
    - A matching category becomes the template category at the template's weight.
    - Items of other categories move by name, then type, and the emptied category is archived (kept).
    - No grade is deleted, and locked terms keep their weights.
  - Teachers can no longer add or reweight categories.
  - **The teacher's one-time notice:** every item that changes category, now including the items of a category renamed into a template one ("Quiz" → "Class tests / quizzes"), with its old and new category, plus every weight that changed ("Exams 40% → Examinations 60%").
- **Attendance rules (report rules the Admin edits, the Principal reads):**
  - `excused_absences` = count as absent (FQ1) or leave out.
  - `lates_per_absence` = 3. Whole multiples only; 0 turns it off.
  - `attendance_check_period` = year (or term).
  - `max_subject_absence_pct` = 10.
  - `subject_attendance_source` = daily (FQ2): the only option until ISMS has attendance per subject.
  - Q16 is cleared from the minimum. The template's Attendance row now waits on FQ1 and FQ2 instead of Q8.
- **`AttendanceScoreService`** works out attended, counted, days absent, late absences and the percentage from the rules, per term or for the year to date.
- **Where the rules apply:**
  - The gradebook Attendance category and its read-only text ("41 of 45 days · 2 excused counted as absent · 6 late = 2 absences").
  - Days absent on the report card, on the homeroom list and in frozen results.
  - The 80% check, over the year so far.
  - The new "more than 10% absent in a term" flag, shown on:
    - the homeroom Report Cards page
    - the Attendance Check page, now two lists, with the rules in force described
    - the VP and Principal dashboards
  - Nothing blocks a student.
- **Frozen results keep their attendance rules:** each freeze stores them (`result_freezes.attendance_rules`). Existing freezes got the rules from before: Excused left out of the mark, no late conversion, and Days absent counting Excused as the old setting said. A re-freeze after a grade change, or a relock with the previous rules, uses them; "Recalculate with the current rules" picks up new ones.

**Migrations (3):**
1. Grades 11-12 use the template; Q9 is cleared.
2. `result_freezes.attendance_rules`, filled for existing freezes.
3. The attendance rules: `days_absent_counts` becomes `excused_absences` (`absent_and_excused` → count as absent, `absent_only` → leave out), the four new rules, and the Q16 and Q8 flags.

On a fresh seed all three roll back (restoring the old rule, flags and scheme) and reapply cleanly.

**Tests:**
- `AttendanceRulesTest` (6):
  - the one excused rule
  - lates at 2, 3, 5 and 6, then 4 and 0
  - the year check with lates converted on the year's total, against the term check
  - the 10% flag, with exactly 10% not flagged
  - frozen rules kept on a re-freeze
  - the Admin rules page and the rules migration's rollback
- `ReportCardTest`: Days absent with late arrivals per term and the Final column adding up the terms (new); the excused rule; the two attendance lists.
- `AdoptTemplateTest`:
  - the notice lists every moved item and weight change
  - Grades 11-12 move onto the template, and a locked term keeps its weights (replaces "Grades 11 and 12 are left alone")
- `GradebookTemplateTest`: Grade 11 uses the template; the excused rule in the Attendance mark.
- `GradebookArchiveTest` runs on a scheme set off the template, since no scheme has its own categories any more.
- `GradingSchemeTest`: the flags.
- The full suite passes (574).

**Checked in the browser (fresh seed, 1280 px and 390 px):**
- **Grade 12-A maths teacher:** an open Term 2 gradebook with the teacher's own categories (Coursework 40, Tests 20, Exams 40) moved onto the template on opening. The notice listed each item with its old and new category, and "Weight changed: Exams 40% → Examinations 60%". The Attendance column shows the rule.
- **Homeroom teacher (Grade 9-A):** with one student's Term 1 set to 8 absent, 6 late and 2 excused out of 45 days, both flags showed: 73.3% (33 of 45, 2 absences from lates) and 26.7% absent. Days absent showed 12.
- **Admin:** the rules page, and the template page describing the rules in force.
- **VP and Principal:** dashboard flags, Attendance Check (both lists, the rules described), the read-only rules page.
- **Student and guardian:** the Attendance line ("41 of 45 days · 2 excused counted as absent"), and frozen Days absent on the card.

**Notes:**
- **The seed's current term has only 8 days of attendance**, so any absent or excused day is over 10%, and the dashboards flag 73 students for the subject rule. That is the rule working on very little data; real terms have about 45 days.
- **Out of phase:** the homeroom Report Cards list shows Days absent and attendance % worked out live, even for a locked term, while the card shows the frozen figures. They differ only if attendance is edited after the lock. Not changed.

**Deploy (staging), when asked:**
1. `php artisan migrate` (3 migrations).
2. `php artisan gradebook:adopt-template --actor=<admin email>`, or let teachers' first visits move their 11-12 gradebooks.
3. An asset build.

## Phase 9c: attendance follow-ups (merged)

Two follow-ups from 9b, before the fee PR (owner, 2026-11-28).

**Built:**
- **Flags measured against the whole period** (`report_rules.flag_basis` = whole_period, default; `so_far` keeps 9b's behaviour). A flag fires only once the breach is certain:
  - **10% rule:** the term's absences (after the excused and late rules) are more than 10% of the term's school days.
  - **80% rule:** the year's absences so far are more than 20% of the year's school days, or the term's with the check set to each term.
  - The attendance so far stays beside each flagged student as information, for example "37 absences of 180 school days in the year (limit 36) · 17.8% attended so far".
  - The homeroom page, the Attendance Check page and the dashboards all use it.
- **School days (`SchoolDays`):**
  - Each term from its start to its end date, on the days the school meets: `report_rules.school_week`, Monday to Friday by default, or Monday to Saturday, or Sunday to Thursday.
  - Minus the published Academic Calendar events of type **Holiday** or **Term Break** inside it. Exams, meetings and activities count as school days. There's no new holiday table.
  - The year is the terms added up.
  - A holiday added later lowers an open term's school days. Locked terms keep their frozen figures (tested).
- **Homeroom Report Cards list, locked term:** Days absent and attendance % come from the term's freeze, as the card's do. A term locked before freezes existed still shows the live figures.
- **Seed attendance:**
  - `K12StructureSeeder` writes a record for every school day of the active year so far, with every term from its start up to today, in bulk inserts of 1,000 rows (`insertOrIgnore`).
  - Ordinary students get a fixed, spread-out 0-2 absences, 0-2 late arrivals and at most one excused day per term, always under both limits.
  - Named students go over:
    - Grade 7-A's 2nd and Grade 3-A's 3rd over the term limit
    - Grade 4-A's 2nd over the year limit, and so the term limit too
  - On a fresh seed (today 2026-11-28, Term 3) that is exactly those three students.
  - The Term 1 seeder now fills nothing for Grade 9-A, 10-A and 12-A, because their days already have a record.

**Seed size and time (this PC):**
- 10,010 attendance rows for the active year (12,170 with last year's).
- The attendance step alone takes 0.86 s, at a peak memory of 68 MB.
- The whole fresh seed (`migrate:fresh --seed`) takes about 128 s:
  - migrations 23 s
  - `K12StructureSeeder` 18 s
  - `Term1ResultsSeeder` 11 s
  - `PastYearResultsSeeder` 31 s
  - `SunLedgerDemoSeeder` 3 s
  - the rest is the base seeder
- The attendance step is not the slow part. Each seeder runs in its own call, so any per-request limit applies to the seeder, not the whole run, but staging's PHP time and memory limits for CLI haven't been checked.

**Migration (1):** `add_attendance_flag_rules` adds `flag_basis` = whole_period and `school_week` = mon_fri. Rollback deletes both; it was rolled back and reapplied on a fresh seed. With the rules removed, this code's built-in defaults are still whole_period and Monday to Friday, so going back to 9b's behaviour needs 9b's code too.

**Tests:**
- `AttendanceFlagsTest` (6):
  - school days with a holiday, a term break, an exam, a pending holiday and a weekend holiday, under each school week
  - the term flag at 4 and 5 absences, and `so_far`
  - the year flag at 36 and 37 absences, and the page text
  - a holiday added to an open term against a locked term
  - the locked term's homeroom list against the card
  - the seed's attendance flagging only the named students
- `AttendanceRulesTest`, `ReportCardTest` and `StatementOfMarksTest` set `flag_basis` = so_far where they test the so-far measure, and send the two new rules on the rules form.
- The full suite passes (580).

**Checked in the browser (fresh seed, 1280 px and 390 px):**
- **Grade 4-A homeroom teacher, Term 3:**
  - the year flag ("46 absences of 174 school days in the year (limit 34) · 64.6% attended so far")
  - the term flag ("14 absences of 45 school days in the term (limit 4)")
  - locked Term 1's list showing exactly the frozen attendance % and Days absent
- **VP:** the dashboard and Attendance Check show exactly the three seeded cases (3 term flags, 1 year flag; it was 73 before).
- **Principal:** the same flags, and the two new rules read-only.
- **Screenshots:** they timed out this time (Chrome's capture), so these were checked by reading the rendered pages and measuring the 390 px frame, not visually.

## Phase 10: the school's fee documents (merged)

From "The fee documents" in `YASIS_School_Answers.md`. FQ5, FQ6 and FQ8 stay open with the VP (below).

**Owner's decisions:**
- The instalment list on the guardian and student card is the schedule only: no paid, unpaid or overdue status, and no different colour for past months. The Sun ledger doesn't record which instalment a payment was for; the family's position is the balance on their fee statement, on the same page.
- The Statement of Marks warning gives the fee statement's year with the balance. No linked account or no published statement: no warning.

**Built:**
- **Instalments as amounts with due months** (`fee_schedule_instalments`: number, amount, due month), replacing the equal split everywhere:
  - The 2026-2027 default is four instalments due June 2026, August 2026, October 2026 and January 2027, with each grade's tuition split equally in whole kyats, flagged **FQ6**.
  - The Treasurer edits each amount. A save is refused unless each grade's instalments add up to its tuition; the message names the grade and the difference, and a hint on the page shows it while typing.
  - The yearly fee has a due month (June, with the first instalment, `fee_schedule_items.due_month`); the deposit is "at registration, new students only".
  - Starting the next year's schedule copies the instalments and notes with every due month a year later.
  - The number of instalments and their months aren't edited on the page.
- **KG1 tuition** stays 2,400,000 Ks, flagged **FQ5**. The flags show on the staff schedule pages (the Treasurer's, and the read-only Principal, VP and Registrar pages, as in 8a), never to families.
- **Flags moved:**
  - Q17 cleared (confirmed).
  - Q18 answered in part: tuition now waits on FQ6, and the yearly fee and the deposit on nothing.
  - The "Confirmed by the school" tick takes FQ numbers.
- **Family fee card** (guardian and student): each instalment with its amount and due month, the payment note ("Fees are payable between the 1st and the 15th of the month") and the discount notes as plain text. Both notes are editable text on the schedule (`fee_schedules.payment_note`, `discount_notes`); saves treat browser line endings (CRLF) as no change.
- **Statement of Marks, fees owing (FQ8):**
  - When the Registrar prepares a statement for a student whose latest published fee statement is Owing, the confirmation carries a warning with the balance and its year, and the draft row shows a "Fees owing" badge.
  - Nothing is blocked.
  - The report rule `outstanding_fees_check` is warn (default) or off.
- **Ledger schedule check:** tuition matches the year, or its first or last instalments (a student who left or joined mid-year). Unequal instalments made "the first k" and "the last k" differ.
- **`FeeSheet2026`** writes the new data for a fresh seed, and still writes 8a's form when the 8a migration runs before the new table exists, so that migration stays replayable.

**Migrations (3):**
1. `fee_schedule_instalments` and `fee_schedule_items.due_month`: existing schedules get the four equal instalments and June, and the flags are moved. Rollback restores 8a's flags and drops the table and column; it is refused once an instalment differs from the equal split.
2. `fee_schedules.payment_note` and `discount_notes`, filled for existing schedules.
3. The report rule `outstanding_fees_check` = warn, flagged FQ8.

On a fresh seed all three roll back (8a's flags back exactly) and reapply cleanly.

**Tests:**
- `FeeScheduleTest` (9, rewritten for the instalments):
  - the defaults, due months and flags
  - the split
  - unequal instalments and the refused save
  - tuition and instalments changed together
  - the CRLF notes
  - a confirmed FQ6
  - the next year a year later
  - the family card with the notes and no status
  - edited notes
  - leadership seeing FQ6
- `FeeDocumentsTest` (4):
  - the Owing warning with its year, none in credit or unlinked, and the rule off
  - no warning from an unpublished import
  - the rollback refusal (only the refusal: the full rollback drops a table, which can't run inside a test's transaction)
  - the ledger check with unequal instalments
- The full suite passes.

**Checked in the browser (fresh seed, 1280 px and 390 px):**
- **Treasurer:**
  - a Grade 12 save that didn't add up was refused, with the hint showing the gap
  - 250,000 + 783,334 + 783,333 + 783,333 saved
  - the instalment grid and flags at phone width
- **Registrar:** preparing Naw Paw Eh's 2025-2026 statement showed "latest published fee statement (2026-2027) shows 650,000.00 Ks owing" and the draft's "Fees owing" badge; Saw Htoo Aung (settled) got none.
- **Guardian and student:** the Grade 9 card with the four instalments and due months, the payment note and the five discount notes, and no status.
- Screenshots worked this time.

**Deploy (staging), when asked:** `php artisan migrate` (3 migrations) and an asset build.

## Phase 11a: classes and teacher assignments (merged)

The owner's request: classes on the teacher assignment page looked fixed (as seeded). Classes and assignments should be fully manageable and follow the K-12 structure.

**What existed before (from PR #26 and phase 1):**
- The Registrar could already create, edit, archive, restore and delete (guarded) classes, place students, and set every subject's teacher on a class page.
- The "fixed" feeling came from three places:
  - The Admin's "Teacher Class Assignment" page: no create, edit or remove. Its subject list was keyed by department, but every subject is school-wide since phase 2, so every class showed no subjects.
  - The seed: a hard-coded name list, Nursery with no grade level, "Kindergarten 1/2" with no letter, written without the services or audit.
  - The VP's "Subjects & Teaching" page could also add and remove assignments, for any subject in any class.

**Owner's decisions (A-H):**
- A. The name is the grade level's name and the letter: "Kindergarten 1-A", "Grade 10-A". "KG1" would be a grade level rename.
- B. Only the Registrar manages. Admin, Principal and VP read Classes & Teachers.
- C. Nursery is dropped from the seed (Pre KG is open with the school).
- D. The department stays a field on the class, pre-filled.
- E. No co-teaching until the school asks.
- F. A teacher change takes effect today; no back-dating.
- G. The migration renames nothing.
- H. Homeroom changes stay in place. A confirmed report card prints the teacher who confirmed it (built here: it printed the homeroom teacher of today before).

**Built:**
- **Classes (Registrar), per school year:**
  - Create: school year, grade level, letter, department (pre-filled from the level's other classes), homeroom teacher and capacity. The name is built from the level and letter, never typed.
  - One grade level and letter per year, archived classes included (the message says to restore that one). A unique index backs it.
  - Edit: letter, department, homeroom and capacity, with the name rebuilt. The grade level changes only while no student has ever been enrolled.
  - Delete only when nothing depends on the class: enrolments, assignments (current or ended), gradebook items, attendance, SUPW words, lesson plans, frozen results, Statements of Marks, report confirmations or promotion batches. Otherwise the refusal lists them and offers Archive. Assignments no longer cascade away with a deleted class.
  - Archive is refused while students are actively enrolled.
  - "Copy classes from <last year>": same level, letter, department and capacity, with no homeroom, students or teachers. Skips archived classes, classes with no level or letter, and ones that already exist, and lists them. All or nothing, one audit row per class.
  - A class from before grade levels (Nursery) can still be edited without a level. Giving it a level needs a letter. A class whose old name gave no letter keeps its name until one is set.
- **Teacher assignments (Registrar):**
  - `starts_on` / `ended_on`. One open assignment per class and subject, enforced by a unique index over a generated `open_key`.
  - Only the class's grade level curriculum can be assigned (FormRequest, bulk request and service). The Add form lists the class's curriculum, with subjects that already have a teacher disabled.
  - A class and subject's first teacher starts with the school year.
  - A change of teacher ends the current assignment today and opens one for the new teacher from today. Before the year starts, it just changes the teacher.
  - Remove deletes the assignment when nothing was entered during it; otherwise it ends it today and keeps it ("kept because": grades the teacher entered, SUPW words they recorded, their lesson plans, gradebook items created while it ran).
  - Every existing reader (teacher pages, gradebook notices, lesson plans, student pages, HR panel) reads open assignments only. Ending an assignment removes the old teacher's access, as reassigning did before. Read-only access to past work comes in 11b.
- **Pages:**
  - The Registrar's Teacher Assignment page: by class (every curriculum subject with its teacher, unassigned ones highlighted, out-of-curriculum ones flagged, ended ones listed) and by teacher (homeroom classes and class · subject, ended ones greyed). It has a year picker, the assign form and change/remove.
  - The class page shows when each teacher started and what they entered, "End" instead of "Remove" when work exists, and an "Ended assignments" list.
  - Read-only **Classes & Teachers** (`<role>/classes`) for Admin, Principal and VP, with the same overview and no controls.
  - The Admin's override page and routes are removed (`/admin/teacher-assignments` redirects). The VP's add/remove assignment form and routes are removed; Subjects & Teaching links to Classes & Teachers.
- **Seed:** every class and assignment goes through the services, audited as the demo Registrar: KG1-A, KG2-A, Grade 1-A to 12-A, Grade 8-B, and last year's Grade 8-A (now Middle School, as this year's) and 11-A. Nursery is gone. The other demo students keep their IDs and names. Fresh seed about 1 min 43 s.

**Migrations (2):**
1. `2027_01_05_090000_add_letter_to_sections`: `letter`, filled where the name already is "<level name>-<letter>", and unique (year, level, letter). Rollback gives the year key its own index back first (MySQL let it use the new unique).
2. `2027_01_05_090100_add_dates_to_teaching_assignments`:
   - `starts_on` (backfilled to the year's first term start), `ended_on` and the generated `open_key`.
   - Unique (class, subject, open_key) replaces unique (class, subject).
   - The class and teacher keys change from cascade to restrict.
   - Rollback is refused once any assignment has ended.

On the fresh seed both rolled back exactly (columns, unique pair and cascades restored) and reapplied (17 of 17 letters filled). The refusal was checked with an ended row.

**Tests:**
- `RegistrarClassManagementTest` (rewritten, 23):
  - classes: built names, other years, duplicates (archived too), edits, the level change rule, each delete blocker, archive, copy and its skips
  - assignments: curriculum only (form, bulk, service), one teacher, change of teacher, a change before the year starts, delete vs end (grades, gradebook items, SUPW words, lesson plans), bulk all-or-nothing, teacher pages reading open assignments only
  - pages: by class and by teacher, Admin, Principal and VP read-only with every write refused, other roles refused, the rollback refusal
- `ReportCardTest`: a confirmed card keeps the confirming teacher after a homeroom change.
- `GradeLevelTest`, `SectionPlacementTest` and `VpSubjectCatalogTest` updated. `AdminTeacherAssignmentTest` removed with the Admin override.
- Not a unit test: the seed's classes (a full seed takes about 100 s). Checked on the fresh seed instead.

**Not checked in the browser:** the owner checks the pages.

**Deploy (staging), when asked:** `php artisan migrate` (2 migrations) and an asset build. Staging gets a fresh seed at the next reset anyway.

## Phase 11b: teacher scope (merged)

Fixes QA #4 (a teacher saving for a class and subject they don't teach) and the phase 7 bug (a teacher's pages showing homeroom classes from every school year), on top of 11a's assignments.

**Owner's decisions:**
1. Announcements get the same class check (it was on hold since 23 November).
2. After a rollover a homeroom teacher can't confirm last year's cards; the Principal's release is the sign-off, and the Principal is shown last year's unconfirmed classes so none is skipped silently.
3. After a teacher change the old teacher reads the whole class and subject gradebook as it is now.
4. Tests on small fixtures with a rolled-over year; the seed's last year gets its homeroom and subject teachers through the 11a services.

QA #4 had no repro steps; the "teacher of another class" case of every save covers it.

**Built:**
- **`TeacherScope`** (service), the one place:
  - *teaches*: an open assignment in a non-archived class of the current school year that has started;
  - *homeroom*: the current year's non-archived classes;
  - *attendance*: homeroom or taught classes, this year;
  - *reads*: the above plus this year's assignments of theirs that have ended (read-only).
  Admin, Principal, VP and Registrar access is unchanged. Enforced in the service (its assert methods give a 403), not with separate gates.
- **Saves, 403 and no change outside the scope:**
  - gradebook items (create, edit, move, archive, restore) and categories;
  - marks (grid, per item, CSV import);
  - SUPW words;
  - grade change requests;
  - personality ratings and report confirmation;
  - report-card comments and absence-notice acknowledgements;
  - attendance (the term must also be in the class's year);
  - lesson plans;
  - class announcements.
- **Lists:** Dashboard, My Classes, Attendance, the gradebook picker, the announcement picker and the report-card list show this year's classes only. Lesson plans keep their read-only past years (the only teacher page that offered a look back).
- **After a teacher change:** the old teacher's gradebook picker has "Earlier this year (read-only)"; it opens the class and subject's gradebook as it is now, with a note and no edit controls, no score page and no import. The new teacher saves from the change date.
- **Principal, Setup & Controls:** last year's classes whose cards a class teacher never confirmed (locked terms, every enrolment that wasn't withdrawn, since last year's students are usually Completed) are listed on the page and added to the release warning.
- **Seed:** last year's Grade 8-A and 11-A have the homeroom teacher of this year's 9-A and 12-A, and each subject the teacher who teaches it in this year's class (through the 11a services). The demo teacher had 8-A (homeroom, English, Maths) last year and has 9-A now. No ended assignments, so 11a's rollback still works on a fresh seed.

**Migrations:** none.

**Tests:** `TeacherScopeTest` (12):
- for gradebook items, marks, SUPW words, personality ratings, attendance, lesson plans, announcements and grade change requests:
  - the assigned teacher is allowed;
  - a teacher of another class is refused;
  - the same teacher in the class they had last year is refused;
  - after the assignment ended the teacher is refused and the new teacher allowed;
- comments, absence notices and confirmation are this year's homeroom only;
- last year's homeroom class is on none of the five teacher lists;
- the old teacher's read-only gradebook;
- the Principal's page and release warning list last year's unconfirmed class.

The full suite passes (593).

**Not checked in the browser:** the owner checks the pages; the steps are in PR #58.

**Deploy (staging), when asked:** an asset build; no migrations.

## Phase 10a: clearer fee views (merged)

The school asked for clearer fee views. Both are built from data already kept; nothing about amounts can be edited (Sun stays the source).

**Owner's decisions (2026-12-02):**
1. The family credit column is "Paid / credited", not "Paid": allowances and scholarships appear there.
2. The running balance is worked out from the lines the family sees, never from Sun's running balance (it jumps where a hidden line is left out).
3. The memos and printed names kept in `sun_ledger_versions.previous` are cleared on erasure, like the rest of the ledger text.
4. The statement layout may change when the school sends its own format (L16): one class builds the rows and both templates only print them.

**Built:**
- **Families (guardian and student Fees pages, statement PDF):**
  - `FamilyStatementRows` turns a published statement into rows: month, description, Charged, Paid / credited, Balance.
  - The balance starts at the opening balance and adds each row in Sun's order (month, then the order the lines came in).
  - Lines hidden by hand are one "Adjustments" row (their total), where the first of them falls. Hidden lines that cancel out leave no row.
  - The last balance equals the ledger's closing balance; the summary totals are the columns' totals, so opening + charged − credited = closing.
  - Owing / Settled / In credit at the bottom. A table from tablet width up, one card per line on phones. Already-published statements need no rebuild (rows are worked out when shown).
  - Leadership's read-only view with "show hidden lines" on: the same balance, hidden lines listed one by one, marked.
- **Treasurer, account page:**
  - The ledger lines have Debit, Credit and Balance (Sun's running balance) columns.
  - A Lines / Changes tab pair. **Changes** (`SunAccountHistory`, read-only, newest first, each with who and when):
    - imports: lines added, lines changed with old → new values (from `sun_ledger_versions`), lines missing from the file, balance changes;
    - reverts: lines removed and lines put back;
    - category and visibility changed by hand, "not an ISMS student";
    - links, ended links, unlinks (voided);
    - possible reused codes flagged and resolved;
    - publishing and unpublishing of imports that cover the account.
  - Opening the tab is logged as "Viewed student financial record", like the account page.
- **Erasure:** `RetentionService` also clears the memos and printed names in `sun_ledger_versions.previous`; amounts stay.

**Design defaults (not questions for the school):**
- The "Adjustments" row sits at the month of the first hidden line.
- Family rows show the month only, not Sun's typed date (published statements hold months).
- Only the Treasurer sees the Changes tab (not the Admin or leadership).
- Re-applying the category *rules* isn't in the per-account change log: it doesn't record which lines it changed. Changes by hand are.
- A change made by an import that was later reverted shows the values before that import only: the revert put them back, and the import's own new values aren't kept. Lines an import added keep their values.

**Migrations:** none.

**Tests:**
- `SunFeeViewsTest` (8):
  - the family running balance adds up for every fixture account (hidden lines in the middle, first, last, two apart, all hidden, none, cancelling out; openings owing, in credit and zero), with and without the hidden lines listed;
  - the same for the demo seeder's accounts;
  - families see Charged, Paid / credited and their own balance on the Fees page, the student's page and the PDF, never Sun's running balance or a link to the ledger;
  - the Treasurer's lines show Debit, Credit and Sun's balance;
  - the Changes tab shows every kind of change with who and when, newest first; unlink and "not an ISMS student";
  - only the Treasurer opens it (Admin, Principal, VP, Registrar, Teacher, HR, guardian and student get 403);
  - no amount or memo can be changed through the line route.
- `SunLedgerImportTest`: erasure also clears the values kept in `sun_ledger_versions` (fails without the fix).
- `SunFamilyStatementsTest`: the Adjustments amount is now under Paid / credited.

**Browser check (2026-12-02, before merging):** headless Playwright on the owner's local database: guardian, student and Treasurer pages at 1280px and 390px, the PDFs and the guardian's 403 all passed (11 of 11); screenshots in `D:\SDP\isms-local\checks\10a\`. Merged as #60 (main 41da29c).

**Deploy (staging), when asked:** an asset build; no migrations.

**Open for the school:** L16, the school's own fee statement format.

## Phase 10b: Registrar review and top three (merged)

The school wants the Registrar to check teachers' grading and the top three in each class before results go out, and the VP to see the same.

**Owner's decisions (2026-12-02):**
1. A review covers the marks the Registrar actually saw: it stops counting after the Principal unlocks and relocks the term, or the class is re-frozen after a grade change.
2. Releasing with classes not reviewed warns by default; `require` refuses the release (L9).
3. Ties in the top three: dense positions, every tied student shown (L10).
4. No change to how positions are calculated.

**Built:**
- **Review** (`RegistrarReviewService`): a `report_acknowledgements` row, role `registrar`, the class and term, no student, with who, when, an optional note and the freeze reviewed; audited ("Reviewed class results"). Only once the term is locked. The Registrar can withdraw it until the term is released (audited). A review still counts only while its freeze is active and none of the class's rows in it were superseded after it.
- **Results Review page** (`/results-review`): one class and term; students against each subject's mark (fails in red, SUPW's word), the result, a point total's average, and the position. Frozen figures once locked, otherwise live and marked provisional. The Registrar marks it reviewed (with a note); the VP and the Principal see the same, read-only. Phones: one card per student. Opens on the first class with positions.
- **Release** (Principal, Setup & Controls): once today's term is locked, the classes not reviewed are listed (with why a review stopped counting) and linked to the review page. Releasing warns with the list (`registrar_review` = warn) or is refused with nothing changed (`require`).
- **Top Three** (`/results/top-three`): per class, places 1 to 3 for a term or the year, from `ResultService::sectionTerm()` / `sectionYear()` (stored positions once frozen, live otherwise, marked "Provisional"). Tied students share a place and all are shown. A point total (Grade 10) shows its average too, since Grade 10 is ranked by the printed average. Registrar, VP, and the Principal (read-only).
- **Navigation:** Results Review and Top Three for the Registrar, the VP and the Principal.

**Design defaults (not questions for the school):**
- A review can be recorded after the release too (with `warn`), but not withdrawn then.
- The Setup & Controls list shows only once today's term is locked; the release warning lists every class without a current review.

**Migration:** `2027_01_10_090000_add_registrar_review` (after the latest, 2027_01_05; the repo's prefixes run ahead of today's date):
- `report_acknowledgements.note` (500) and `result_freeze_id` (nullable FK): existing rows untouched;
- report rule `registrar_review` = `warn`, flagged L9.
On a fresh seed it rolled back (columns and the rule row removed) and reapplied.

**Tests:**
- `RegistrarReviewTest` (6):
  - reviewed and audited with the note, refused before the lock and twice; VP and Principal read-only;
  - a relock or a re-freeze makes it stale; withdrawal;
  - only the Registrar reviews; teachers, guardians and students get 403 on both pages;
  - the release warns about classes not reviewed;
  - with `require` the release is refused, nothing changes, and it goes through once reviewed;
  - Top three: a tie at 1st (dense), a frozen term, an open term provisional, the year, read-only for the VP and Principal.
- `ReportCardTest` and `StatementOfMarksTest`: the Admin's report rules form now includes `registrar_review`.

**Browser check (2026-12-02):** headless Playwright on `yasis_check` (fresh seed): Registrar, VP and Principal at 1280px and 390px, the review recorded, read-only views, Top three final and provisional, and Setup & Controls after locking today's term: 18 of 18 passed. Screenshots in `D:\SDP\isms-local\checks\10b\`.

**Deploy (staging), when asked:** one migration and an asset build.

**Open for the school:** L9 (block or warn), L10 (ties in the top three).

## Phase 10c: leave entitlements and reminders (merged)

The school wants HR to see each staff member's leave taken and remaining, and to remind staff. Balances existed (`leave_balances`: allocated, pending, used), but entitlements were only set by the seeder, there was no all-staff report and nothing sent reminders.

**Owner's decisions (2026-12-03):**
1. A request counts in the leave year of its **start date**. A request that crosses the year end (for example 28 December to 3 January) counts entirely in its start year. (Before 10c every balance lookup used the current calendar year, so a December request approved in January took "pending" off one year and "used" from the next.)
2. The Admin and HR edit the leave settings (defaults, leave year, low-balance number); only HR adjusts one staff member's allocation.
3. No cron job: reminders are sent when a request is approved, or by hand.

**Built:**
- **`LeaveYear`** (calendar by default; `school` = from the first day of a school year's first term until the next one's, stored as its start year; a date before any school year uses its calendar year). It replaces the hard-coded `now()->year` in the HR and teacher leave pages, the teacher dashboard and the staff record. The HR dashboard's approved/rejected counts still count requests by calendar year.
- **`LeaveEntitlementService`:**
  - a balance row starts from its type's default (`leave_types.default_days`) wherever one is first needed (it started at 0 before); a new staff member (`UserProvisioningService::provisionStaff`) gets the defaults for the current leave year;
  - HR adjusts one allocation for a year with a required reason, never below used + pending (audited: from, to, reason);
  - the low-balance notice (`LeaveBalanceNotice`): when an approval leaves the low-balance number of days or fewer (default 2), once per staff member, type and year (`leave_balances.low_balance_notified_at`, cleared when an adjustment lifts it back above). In-app; e-mailed too only when a real mailer is set (not `log` or `array`). Nothing for staff without a login (L19);
  - reminders by hand from the page: in-app only, audited, refused for staff without a login.
- **Leave Balances page** (`/hr_office/leave/balances`, HR): every Active, On Leave or Probation staff member, teaching and non-teaching, with allocated, taken, pending and remaining per type; "Low balance" and "No login" marks; filters by leave year, department, type and low balance only; CSV export (audited); Adjust and Remind per row; one card per staff member on phones. A year with no row yet shows the type's default in grey (nothing is written).
- **Leave Settings page** (`/leave-settings`, HR and Admin): each type's default (with "Waiting on the school (L18)" and a "the school confirmed this" box), the leave year (L18), and the low-balance number. Audited (from → to).
- **Seed:** Annual 12 and Sick 10 days as defaults, flagged L18 (the figures the seed always used).

**Design defaults (not questions for the school):**
- "Low balance" is 2 days or fewer, and is a setting.
- Changing a default doesn't change balances already recorded.
- Unpaid leave keeps no balance, as before.

**Migration:** `2027_01_15_090000_add_leave_entitlements`: `leave_types.default_days` and `pending_question` (existing Annual and Sick get 12 and 10, flagged L18), `leave_balances.low_balance_notified_at`. Existing balances and requests untouched. The settings `leave_year` and `leave_low_balance_days` have defaults in code. On a fresh seed it rolled back and reapplied.

**Tests:**
- `LeaveEntitlementsTest` (10): defaults for a new staff member and for a new year's first request; an adjustment with its audit entry, and refused without a reason or below used + pending; the page's figures, filters, low-balance view and CSV; the notice once at the threshold, not again, and again after a raise (e-mailed when mail is configured); nothing for staff without a login, who are marked; the hand reminder (in-app, audited, seen by the teacher); a request across the year end counted in its start year; the school leave year; HR and the Admin edit the settings (audited, L18 cleared when confirmed) but the Admin can't adjust or open the balances page; teachers, guardians and students refused.
- `LeaveBalanceTest`: balances created in the request's own leave year (it failed when run in the last days of December).

The full suite passes (632).

**Browser check (2026-12-03):** headless Playwright on `yasis_check` (fresh seed): HR at 1280px and 390px (the page, filters, CSV, an adjustment, a 10-day approval, settings, a hand reminder) and the teacher seeing both notices at both widths: 12 of 12 passed. Screenshots and the CSV in `D:\SDP\isms-local\checks\10c\`.

**Deploy (staging), when asked:** one migration and an asset build.

**Open for the school:** L18 (entitlements and the leave year), L19 (logins for non-teaching staff). Later (16 December 2026, leave beyond the rules): L20 (Unpaid leave) and L21 (carry-over), see Open questions.

## Round 2 of the school's answers: settings and data (merged)

The school answered the 2 December letter on 3 December 2026 ([YASIS_School_Answers_2.md](YASIS_School_Answers_2.md)). This PR applies the answers that change settings and data. Results (L3, L5, L7), subject attendance (L2) and payroll (L17) come in later PRs. The Treasurer's `G-1 format sample.docx` (real statements) was not opened or copied; the layout comes from the answers file.

**Migration `2027_01_20_090000_apply_school_answers_round_2`** (reversible: what it changed is kept in the setting `migration.school_answers_2` until rolled back):
- `report_rules`: FQ1 (L1) and FQ8 (L14) cleared; `registrar_review` = `require`, L9 cleared.
- Grade 10 Computer (L4): the curriculum row is retired (archived, not deleted), FQ4 cleared.
- 2026-2027 tuition instalments (L11, L12): the school's amounts (`FeeInstalments::SCHOOL_2026`), flags FQ5 and FQ6 cleared. A grade whose tuition total isn't the school's is left as it was and listed in the output.
- Leave (L18): "Annual" renamed "Personal"; Personal 5, Sick 5; the types' L18 flag cleared (the leave year stays open, the `leave_year` setting). This leave year's balances move to 5 unless HR adjusted them by hand (an "Adjusted leave allocation" audit entry for that staff member, type and year). Where more than 5 days are already taken or asked for, the allocation is what's taken (0 left), and the staff member is listed in the output.
- Ledger: `fees.sun_control_account` emptied if it still holds 1000285005; `fees.sun_name_change` = `warn` added; held name-change reviews closed as "same student" when only the grade tag differs, the others turned into warnings; published statements get each line's typed date and reference, the year's first day and the "as of" date.

**Code:**
- **L8:** PE was already listed and counted on the Grade 5-9 Statement of Marks; a test now proves it (720 / 9 = 80; without PE it would be 78.13).
- **L4, frozen results:** the report card lists today's curriculum plus any subject a frozen term shown on it still holds, so a frozen term keeps its Computer row and mark; marks for a subject outside a result's curriculum aren't printed.
- **L12, family card:** a "When to pay" list. The first row is the yearly fee plus the first instalment ("June 2026, on registration day: 560,000 Ks, yearly fee 300,000 + tuition 260,000" for Grade 9); the deposit is separate.
- **L15:** names are compared without a trailing grade tag ("(G-1)", "(G1)", "(Grade 1)", "(KG-2)", or cut off as "(G-"). The setting `fees.sun_name_change`: `warn` (default) shows the change on Ledger Review and the account page, and the lines stay with the linked student; `hold` holds them as before. Both are resolved with the same buttons.
- **Control account (T7):** an account is Student Control only if its code is the setting's and its printed name contains "Control". With the setting empty, no account is; the import summary and Ledger Review say "The Student Control account isn't set". The control flag follows the setting at each import.
- **Ledger settings box** on Ledger Review (Treasurer): the control code and the name check, audited ("Changed ledger settings").
- **L16, family statement (page and PDF):** Date, Reference, Description, Debit, Credit, Balance; "Balance brought forward" dated 1 April first; "Balance as of <date>" last, with "Cr" after a credit balance and the Owing / Settled / In credit status. The date is when Sun printed the listing, or the import day if that date is before the ledger's latest month. Hidden lines are still one "Adjustments" row (no reference). Phones: one card per line with "date · reference".
- **Seed:** the demo ledger's Student Control has a made-up code, 1000099999, and the seeder sets the setting to it; the demo charges follow the school's instalments; leave seeds use Personal 5 / Sick 5.

**After this migration, staging** keeps its demo ledger (imported with the old seed), but the control setting is empty: Ledger Review shows "The Student Control account isn't set", and the old "Student Control" account keeps its flag until the next import. That's the prompt for the Treasurer (T12 below).

**New question for the Treasurer: T12.** What is the current Student Control account code in Sun?

**T12 answered (9 December 2026):** each student keeps one Sun account code for their whole time at the school. The control account setting stays empty, and the reused-code warning stays on. No change to the build.

**Tests:** `SchoolAnswersRound2MigrationTest` (4: settings, curriculum and fees with rollback; leave with rollback; held reviews and statements with rollback; the "as of" date), plus new tests in `SunAccountLinksTest` (grade tag, warn by default, the settings box), `SunLedgerImportTest` (the control rule), `StatementOfMarksTest` (PE), `ReportCardTest` (frozen Grade 10 Computer). Tests that asserted the old defaults were updated.

**Migrate check:** a copy of `yasis_check` with the old values (the 10c seed and browser check): migrated, rolled back (rules, settings, leave types, the Computer row, flags, instalments and all 40 balances identical to before), and migrated again. Teacher A's hand-adjusted Personal balance was kept. Row counts unchanged.

**Browser check (2026-12-03):** headless Playwright on `yasis_check` (fresh seed), Treasurer, Registrar, HR, a guardian (and the Admin's report rules) at 1280px and 390px: 23 of 23 passed. Screenshots and the statement PDF in `D:\SDP\isms-local\checks\A\`.

## Round 2 of the school's answers: results (merged)

Applies L3, L5 and L7 from the school's answers of 3 December ([YASIS_School_Answers_2.md](YASIS_School_Answers_2.md)), and L6's defaults. Q19 is replaced. Frozen terms and years keep their results and positions unless the Principal recalculates with the current rules; every change is audited with the actor's role.

**Decisions (owner, 2026-12-03):**
1. Grade 10 term results have no pass or fail, no points and no class: marks, the average (in the G.P.A row) and positions.
2. With SUPW Incomplete, the final card's placement box says promotion is held, and the Statement of Marks keeps the class of pass.
3. A held student gets a stored Hold decision in the batch; once the batch is applied, the next batch for that class lists only the held students.
4. The MYUM result is staff-only for now (Registrar enters it; the VP and Principal read it).
5. A Grade 10 student whose frozen year shows "Not eligible" is recommended "Not eligible for the DHSC: Retain", unless a DHSC result is entered anyway; then the result decides.

**Migration `2027_01_25_090000_apply_results_answers_round_2`** (reversible: what it changed is kept in the setting `migration.results_answers_2`):
- `result_freezes.result_rules` (JSON): the Report Rules that shape a result (`supw_incomplete`, `dhsc_min_mark`) are stored with each freeze, like the scheme copies. Every existing freeze gets the SUPW rule as it was before (`no`), so frozen years keep their recommendations.
- `student_results.outcome` (pass, fail, incomplete; older rows are read from `passed`) and `dhsc_eligible` (Grade 10 year rows).
- L3: `supw_incomplete_blocks_promotion` = `hold`, FQ3 cleared. The rule's options are now `hold` and `no`; a freeze with the old `yes` still reads as before (Retain).
- L7: every scheme's `failed_ranking` = `not_ranked` (the new column default too), Q20 cleared.
- L5/L6: Q19 cleared from the Grade 10 scheme and its Fail bands. New rule `dhsc_eligibility_min_mark` = 40, flagged L6.
- `promotion_batch_items.action` gains `Hold`.
- down() refuses while any batch item is Hold ("Decide them before rolling back."); otherwise it puts back every rule, flag, ranking and column default and drops the columns.

**Migration `2027_01_25_090100_create_dhsc_results`:** `dhsc_results` (one per student per school year: section, scheme, total points, calculated class, class, pass, the reason for a class set by hand, entered by, changed by) and `dhsc_result_subjects` (mark, letter, points, fail per subject).

**L3, SUPW Incomplete:**
- A student who passes with SUPW Incomplete on the year gets the outcome Incomplete and the recommendation Hold, read "Incomplete (SUPW): promotion waits until SUPW is Complete."
- Prepare Promotion Batch offers Hold or Retain for that student; Promote or Graduate is refused by the form and again when the Principal applies the batch. Hold isn't allowed for anyone else.
- A held student stays in the class when the batch is applied. The class's next batch lists only the students whose last applied decision was Hold and who are still active.
- A late SUPW Complete (the 9a path, also after the lock) turns the frozen year's outcome to pass and the recommendation to Promote or Graduate (audited with the from/to).
- Statement of Marks: RESULT INCOMPLETE, class of pass kept; a late Complete turns it to PASS. The final report card's placement box: "Promotion held: SUPW is Incomplete."

**L7, failed students:** a student who fails reads "Fail" in the Position row, on Results Review and on the cards. Only students who pass are ranked (densely: 1, 2, 2, 3). Total number in class counts everyone. Top three leaves out students who failed. Each freeze keeps its own ranking rule, so earlier freezes keep their positions.

**L5/L6, Grade 10:**
- Term and year results: the average of the counted subjects (in the G.P.A row), positions, total in class. No points, class, pass or fail from the school's marks. The Q19 "class pending" handling is removed. Frozen Grade 10 rows made before this keep their point total and class as stored.
- Eligibility (L6 default, flagged): every counted subject's year mark at least 40 (`dhsc_eligibility_min_mark`). Shown on DHSC Results and with the recommendation; nothing is blocked.
- **DHSC Results** (new page; Registrar, VP, Principal): each Grade 10 class with year marks, average, eligibility and the DHSC result. The Registrar enters MYUM's mark per counted subject; letters, points, total and class come from the Grade 10 scheme (a subject below 40 fails the result). The class can be set by hand to a scheme class with a reason (shown as "set by hand"). Audited as "Entered DHSC result" / "Changed DHSC result".
- Recommendation: "No recommendation: waiting for the DHSC result" (with eligible or not so far) until a result is entered; then Promote on a pass, otherwise Retain. Not eligible on the frozen year: "Not eligible for the DHSC: Retain", unless a result is entered.
- The Grade 10 card's Final column was the school's four-term average (flagged L6 on DHSC Results). L6 was answered on 9 December: the Final column is MYUM's DHSC result since C4.

**Tests:** `ResultsAnswersRound2Test` (6), `DhscResultTest` (4), `ResultsAnswersRound2MigrationTest` (2: the migrated state, and the rollback refusal with a Hold item); tests asserting the old ranking, Q19 and Grade 10 point totals were updated (`ResultServiceTest`, `SchoolAnswersResultsTest`, `ReportCardTest`, `StatementOfMarksTest`, `GradingSchemeTest`, `FamilyResultsTest`, `RegistrarReviewTest`, `SchoolAnswersRound2MigrationTest`). Full suite: 655 tests; one failure (the round 2 settings test assumed FQ3 was still set) fixed and rerun.

**Migrate check:** a copy of `yasis_check` with the old values (the round 2 seed: a frozen 2025-2026 year with 11 recommendations, a frozen Grade 10 Term 1, SUPW rule `no`, Incomplete SUPW words). Migrated: only the rules, flags, rankings, the Hold enum value and the new columns and tables changed; every freeze got `{"supw_incomplete":"no"}`; no stored result changed. Rolled back: identical to before (rules, schemes, bands, freezes, results, columns, tables and every table's row count). Migrated again: identical to the first time. Re-freezing the 2025-2026 year with its own rules gave the same rows; the frozen Grade 10 Term 1 still reads "Point total 64 · First".

**Browser check (2026-12-03):** headless Playwright on `yasis_check` (fresh seed, then all four terms locked: Grade 9-A with SUPW Incomplete for the guardian's child and a failed student, Grade 10-A with a student below 40) for the Registrar, VP, Principal and a guardian at 1280px and 390px: 41 of 41 passed (DHSC entry with a calculated and a hand-set class, the Grade 10 recommendations, Promote refused for a held student, Hold batch approved and applied, the follow-up batch, "Fail" positions, top three, report cards). Screenshots in `D:\SDP\isms-local\checks\B\`. Fixed during the check: the DHSC table's Enter/Change link was off-screen at 1280px; the link is now under the student's name and the subject marks come last.

## Online registration R1: periods, the public form and the applications list (merged)

Specified in [YASIS_Online_Registration.md](YASIS_Online_Registration.md) (committed with this PR). R2 (office review and turning an application into a student) and R3 (sign-in by phone, reset codes, real mail) follow. The open questions M6 to M12 went to the school on 3 December; their defaults are in the table below, flagged by M number.

**Decisions (owner, 2026-12-03):**
1. The confirmation e-mail is sent only when a real mailer is set up (`LeaveEntitlementService::mailConfigured()`). With the log mailer nothing is sent, so no applicant's address or reference reaches `laravel.log`; the reference and a printable summary are on screen. The Submitted event notes why no e-mail went.
2. Files can't be refilled after a refused submit, so the browser checks every step (required fields, the agreements, item 2.8, a parent's name and phone, file types and sizes) before sending. When the server still refuses, a message at the top asks the parent to attach the files again; typed fields are kept (not the NRC).
3. The VP sees every document except item 2.6 (the church letter shows religion). The Admin manages periods but doesn't see applications. The reference year is the year the school year ends (2026-2027 gives `APP-2027-00042`), numbered per school year.
4. The Myanmar wording of Parts III and IV isn't in the repository: each period has a Myanmar box per statement, and the form shows English only until it is filled in.

**Migration `2027_02_01_090000_create_admission_tables`** (new tables only; down() drops them):
- `admission_periods` (school year, opens and closes in Yangon time, note, agreement wording in English and Myanmar, closed early, archived, created/updated by) and `admission_period_grade_levels`.
- `admission_applications`: reference (unique) and its running number, status (Submitted, Under review, Granted, Withheld, Denied) and when it last changed, Part I, the NRC (encrypted cast), typed signatures with date and time, a copy of the agreement wording ticked, `ip_hash` (an HMAC with the app key, never the IP), and `converted_student_id` / `converted_at` for R2.
- `admission_application_contacts` (father, mother, other: name, relationship, occupation, address, same as the father's, phone, Viber, e-mail, main contact), `admission_application_checklist` (2.1 to 2.8, will bring), `admission_application_documents` (on the private `applications` disk, random names under the application's id, `removed_at` for a later retention action) and `admission_application_events` (status changes; no actor = the applicant).
- **R2 adds** `admission_application_signoffs` and the new student and guardian columns; **R3** changes `users` (nullable e-mail, `login_phone`) and adds `password_reset_codes`. Neither changes these tables.

**What it does:**
- **Periods** (`/admissions/periods`, Registrar and Admin): create, edit, close now, archive; audited ("Created / Changed / Closed early / Archived registration period"). The status comes from the dates on each request (no cron). Periods that aren't archived can't overlap. A new period copies the latest period's wording. Nursery has no grade level, so it can't be offered.
- **Public form** (`/apply`, linked from the login page): four steps in the browser (Student, Documents, Parents, Agreement), sent once. English labels with the Myanmar ones beside them. Outside a period: "opens on", "is closed" or "Registration is closed. Please contact the school." The receipt (`/apply/submitted`) shows the reference and a printable summary to the browser that sent it, for 30 minutes; the NRC isn't on it.
- **Documents:** optional for 2.1, 2.2, 2.3, 2.5, 2.6 and 2.7 (M8). JPG, PNG or PDF checked by content (`Admissions\DocumentInspector`), 5 MB each, 10 in all; the browser makes photos over 5 MB smaller (a 25 MB photo arrived as 2.9 MB). Files are written inside the submit's transaction and deleted if it fails. Downloads only through `ApplicationController::document` (permission checked, audited, `nosniff`, `no-store`).
- **Status page** (`/apply/status`): reference plus date of birth gives the status and the date of its last change only; the same "no match" for a wrong reference or date; 10 lookups a minute per IP and 5 wrong tries per reference per 10 minutes.
- **Protection:** 5 submits an hour per IP, a hidden honeypot (a filled one stores nothing and gets a neutral page), a 55 MB request limit (413), CSRF, the NRC kept out of the session's old input (`dontFlash`).
- **Applications list** (`/admissions/applications`: Registrar; read-only for the Principal and the VP): per period, filter by grade and status, search by name or reference, count per grade (M9), a "Possible duplicate" flag for the same name (case and spacing ignored) and date of birth in the period. Ethnicity, blood type, religion, denomination, baptism date and NRC only for the Registrar and the Principal. CSV without them (audited, formula-safe cells, UTF-8 with BOM for Myanmar names).
- **Seed:** an open period for 2026-2027 (all grades) and three invented applications, two of them a possible duplicate.

**Rules for R2 and R3 from what R1 stores:** the contact rule follows the form: at least one parent's or the other guardian's name and phone, and the main contact must have both (M10). A child whose guardian isn't a parent can be sent with the other guardian alone.

**Before deploying:** run the migration; create `storage/app/private/applications` and **add it to the staging backups** next to lesson-plans and fee-imports; check staging's PHP `upload_max_filesize` (at least 5 MB), `post_max_size` (at least 55 MB) and `max_file_uploads` (at least 10); rebuild the assets.

**Tests:** `OnlineRegistrationTest` (11: opening and closing by date, a full submission with every part and the reference format, outside a period and a grade not open, agreements and a phone required, uploads refused by content, size and count with nothing kept, the honeypot and the submit limit, the status page and its limits, downloads by role, private fields hidden from the VP and left out of the CSV, nothing logged with the log mailer, the e-mail only with real mail) and `AdmissionPeriodTest` (3). Full suite: 669 passed.

**Browser check (2026-12-03):** headless Playwright on a fresh `yasis_check` seed: the public form at 1280px and 390px, a submission with a PDF, a 25 MB photo and a PNG, a refused file with the re-attach message, the status page at both widths, the Registrar's list, application page, download, CSV and periods (1280 and 390), the VP and the Principal: 38 of 38 passed, and nothing from the submissions in `laravel.log`. Screenshots in `D:\SDP\isms-local\checks\R1\`.

## Online registration R2: office review and conversion (merged)

Section 4 of [YASIS_Online_Registration.md](YASIS_Online_Registration.md). Built to the approved plan and both migrations.

**Decisions (owner, 2026-12-03):**
1. Review starts with a **Start review** button (Registrar). Opening or viewing an application changes nothing, since browsers can prefetch links. Spec section 4 updated.
2. **Withheld and Denied need a short reason**; Granted needs none.
3. The **Treasurer** reads the applications list and pages to sign their box: no private fields, no item 2.6 documents, no CSV, no other action.
4. Agreement wording allows only `**bold**`: everything is escaped first (`ApplicationForm::emphasis`), so HTML or script typed into a period's wording shows as plain text (tested).
5. From R1's answers: accepting the other guardian alone is right (spec section 2 and M10 now say "at least one parent or guardian"); the Myanmar wording of Parts III and IV is in [YASIS_Agreement_Texts_MY.md](YASIS_Agreement_Texts_MY.md) (from the school's blank form). It is the form's default wording now, so the first period (and the demo seed's) has every Myanmar box filled, with Part IV's second and third sentences in bold in both languages, as on paper.

**Question for the school (3.6 spelling):** the Myanmar 3.6 has "ကျောင်းတော်ြကီး", with the medial ြ after က in the wrong order (normally "ကျောင်းတော်ကြီး"), likely a slip from an older font. It is copied as written; ask the school to confirm before the form goes live. Fixing it later is a change in the period's wording box.

**Migrations:**
- `2027_02_10_090000_create_admission_application_signoffs`: one row per application and box (treasurer, chaplain, transportation, vp_academic, principal, registrar; unique), who signed in ISMS, the paper signer's name for the two boxes signed on behalf, a note, when.
- `2027_02_10_090100_add_registration_fields_to_students_and_guardians`: students get `name_my`, `nationality`, `ethnicity`, `last_school`, `blood_type`, `denomination`, `baptism_date`, `nrc_number` (encrypted); religion stays `religious_background`. Guardians get `name` (backfilled from the login), `occupation`, `viber`, `address`, and **`user_id` becomes nullable**. down() refuses while any guardian has no login (tested).

**What it does:**
- **Review** (`AdmissionReviewService`): Submitted → Under review (Start review) → Granted, Withheld or Denied (Principal) ; Withheld can go back to Under review (Registrar or Principal); Granted and Denied are final. Boxes are signed only while under review, each by its own role; Chaplain & Disciplinary and Transportation by the Registrar with the paper signer's name (M7). The Principal decides only after the Registrar has signed; other missing boxes are a warning on the page and in the flash, never a block. Every step is an event (the applicant's status page shows it) and audited with the role.
- **Conversion** (`ApplicationConversionService`, Registrar, Granted only, one transaction): a new student (Registrar enters the student ID; department, optional class of that grade and year, admission date) with every field copied, or a **returning student re-enrolled** on their own record (found by name, case and spacing ignored, and date of birth, any status; same ID, history kept, status Enrolled, department as chosen, only empty fields filled). For each contact: **link** an existing guardian found by phone (digits, +95 read as 0) or login e-mail, or **add** a new one (Father, Mother or the given relationship, occupation, Viber, address). A new guardian whose e-mail is free gets a Pending login and the setup invite; with no e-mail, or one already used by another account, the guardian is added **without a login** (R3). Shared phones and e-mails never stop a conversion. The main contact becomes primary. The application then links to the student and can no longer change.
- **Guardians without a login:** `Guardian::displayName()` everywhere a guardian's name was read from the login (guardian, student, fee report and fee statement pages); the Guardians list shows "No login yet" and searches name and phone too; the profile edits name, phone, relationship, occupation, Viber and address (no e-mail, no account buttons). Retention erasure handles them and clears the new fields.
- **Student pages:** the new fields on the profile (private ones in their own block) and the edit page (the NRC is never shown in full: an empty box keeps it, a tick removes it).
- **CSV import:** new optional columns `name_my`, `nationality`, `ethnicity`, `last_school`, `blood_type`, `denomination`, `baptism_date`, `nrc_number`, `guardian_occupation`, `guardian_viber`, `guardian_address` (template updated). A guardian with a name but no e-mail is added without a login.
- **Seed:** applications Under review (two boxes signed), Withheld (with a reason), Granted with the mother's phone matching the demo guardian, and Granted returning student matching an invented Transferred record (YAS-2019-0042).

**Known gap for R3 (closed in R3):** the retention tool found a guardian only by login e-mail; it now also finds them by phone or record number.

**Tests:** `AdmissionReviewTest` (11): Start review only by the button (a view changes nothing), each box by its office once and the on-behalf name, the Principal's decision rules and the reasons, Withheld back to review and Granted final, the Treasurer's read-only view, conversion with new guardians (login, no e-mail, e-mail already used, other guardian, primary, NRC encrypted, read-only after), linking an existing guardian by phone with a shared number, re-enrolling a returning student, bold-only agreement wording, the student edit page and the import, and the migration's refused rollback.

**Browser check (2026-12-03):** headless Playwright on a fresh `yasis_check` seed: the Myanmar wording with bold on `/apply`, the whole review at 1280px and at 390px (Registrar's Start review and on-behalf boxes, Treasurer, VP, the Principal waiting for the Registrar, signing and deciding, the Withheld reason required in the browser), the missing-box warning and a Denied decision, conversions with new guardians at both widths, with an existing guardian (by phone) and a returning student, Withheld back to review, a converted application read-only, and the status page: 62 of 62 passed. Screenshots in `D:\SDP\isms-local\checks\R2\`.

**Before deploying:** run both migrations; nothing else new on disk.

**Open point for the owner (answered 3 December):** guardian setup invites were written to `laravel.log` under the `log` mailer. Answer: skip the invite when mail isn't really set up, since a reset link in the log is a working key to that account. Done in R3, for every invite and reset link.

## Online registration R3: signing in without e-mail, and real mail (merged)

Section 5 of [YASIS_Online_Registration.md](YASIS_Online_Registration.md), with an "As built" list where the build differs. Owner's answers on the plan (3 December): a number already used as a login is refused with a link to the current holder; students sign in by e-mail only for now, with reset codes allowed; "I have a reset code" accepts an e-mail as well as a phone number.

**Migrations (2):**
- `2027_02_20_090000_add_login_phone_to_users`: `users.email` nullable (still unique), `users.login_phone` (unique, normalised). Rolling back is refused while any account has no e-mail.
- `2027_02_20_090100_create_password_reset_codes`: user, hashed code, issued by, expires, wrong tries, used, cancelled.

**What's in it:**
- **Sign-in:** one field, "Email or phone number". `@` means e-mail (case ignored); otherwise a normalised phone matched on `login_phone`, only for guardian and student accounts. Staff by e-mail only. Failed sign-ins limited per identifier (the lockout threshold and minutes) as well as per IP and per account.
- **Reset codes** (`ResetCodeService`): the Registrar ("Issue reset code" in a guardian's or student's account actions) or the Admin ("Reset code" on the user panel), for guardian and student accounts only; staff refused (403). 8 characters, 24 hours, hashed, shown once with no-store, a new one cancels the old; inactive and erased accounts refused. "I have a reset code" (`/reset-code`, linked from sign-in and "Forgot password") takes an e-mail or phone, the code and a new password; limited per identifier (5) and per IP (20) in 15 minutes; the same answer for any wrong detail; cancelled at the 5th wrong try; a Pending account becomes Active. All audited without the code.
- **Guardians page, "Sign-in"** (`GuardianLoginService`): give a guardian without a login one (phone and/or e-mail; Pending; the code is shown at once), add, change or remove a phone login (not when it's the only way in). A number already used is refused naming the holder, with a link to their page. The page shows the record number `G-123`. A guardian with a phone login can be saved without an e-mail (also on the Admin's edit page).
- **No links without real mail** (`MailSetup::configured()`, which `mailConfigured()` now uses): SMTP with host, port, user name, password and a real from address. Otherwise no invite or reset link is created, so none reaches `laravel.log`: Register Student, Add guardian, a student's login, conversion, the user import, Resend invite (hidden), Reactivate, the Admin's reset and "Forgot password" (the same answer for any address) say "Email isn't set up yet" and point to Activate or a reset code. E-mail notices skip accounts without an e-mail and keep the in-app copy.
- **Mail settings:** `.env` only (`.env.example` lists the keys empty; `MAIL_ENCRYPTION=ssl` means SMTPS). The Admin's **Mail Test** page (nav) shows the settings without the user name or password and sends one test e-mail to a typed address, only when mail is set up; 5 a minute; audited with the address masked.
- **Retention:** the guardian erase finds a guardian by login e-mail, phone (login or guardian phone, any form) or `G-123`; several matches are listed instead of erased. Erasing clears the phone login and the account's phone and cancels open codes.
- **Seed:** Daw Hla Myint signs in with `0900111222` too; U Demo Win (invented, Saw Htoo Aung's father) has no login, for "Give a login".

**Follow-up (likely):** student sign-in by student ID, waiting for the school's student list template: the ID format decides whether it could be confused with a phone number.

**Tests:** `LoginAndResetCodeTest` (29): phone normalising, sign-in by phone in either form, staff refused by phone, the per-identifier limit and a lockout shared by phone and e-mail, issuing and using a code (hash only, 24 hours, audit without the code, once only), a code by e-mail activating a Pending account, five wrong codes, a wrong number answered like a wrong code, a new code cancelling the old, expiry, staff refused, a student's code, an inactive account refused, giving a login by phone, the shared-number refusal with the holder's link, changing and removing a phone login, editing without e-mail, nothing link-like in the log without mail, "Forgot password" without mail and with it, what counts as mail set up, notices skipping a missing e-mail, erasure by `G-` number, by phone and with two matches, the refused rollback, and the mail test page both ways. Older tests that expect invites now set a complete (invented) SMTP configuration with `useRealMail()`.

**Full suite:** 709 tests; one run at the end (706 passed; 3 older tests needed `useRealMail()`, then passed).

**Browser check (2026-12-03):** headless Playwright on a fresh `yasis_check` seed (mailer `log`), at 1280px and 390px: sign-in by e-mail and by phone (+95 and 0 forms), staff refused by phone, a lockout on a number, a code issued on Daw Hla Myint's page and used with her phone, the Admin's code for a student used with the e-mail, staff refused a code (no button, 403 for both Registrar and Admin), five wrong codes at both widths (cancelled, the right code then refused), U Demo Win given a phone login and signing in after his code, the shared-number refusal linking to the holder, "Forgot password" and the mail test without mail, no reset token created and nothing written to the log: 56 of 56 passed. Screenshots in `D:\SDP\isms-local\checks\R3\`.

**Before deploying:** run both migrations. To turn mail on, set the `MAIL_` keys in the server's `.env`, then use Admin → Mail Test.

## Online registration R4a: the form and language (merged, PR #71)

Section 11.1, 11.2 and the status-page fix of 11.6 of [YASIS_Online_Registration.md](YASIS_Online_Registration.md); R4's text is now section 11 there (the separate R4 file is removed), with an "As built (R4a)" list. R4 is three PRs: R4a (this), R4b (period controls, planned school year, the Documents form fix), R4c (agreement editor). Owner's decisions on the plan (3 December): Myanmar wording drafted in `lang/my` for the school to proofread; the browser draft keeps typed text only (no NRC, uploads, signatures or section 7 fields), is cleared after a successful submit and expires after 7 days; checklist 2.6 always shown with its condition in the label; the language switch only on public pages.

**Migrations:** none.

**What's in it:**
- **Language:** `SetPublicLocale` on /apply, the receipt, /apply/status and /reset-code; `?lang=my|en`, kept in the session and a 90-day cookie. `lang/en/apply.php`, `lang/en/reset_code.php`, their `lang/my` copies and `lang/my/validation.php`. Staff pages and the sign-in page stay English. Paper-form labels show the other language underneath. Dates through `PublicDate` (day first, the month as a word).
- **Font:** Noto Sans Myanmar from `@fontsource/noto-sans-myanmar` (OFL), built into `public/build`, Myanmar range only.
- **The form:** five steps with a progress bar and a Review step (Edit per part); conditional fields hidden, disabled and ignored by the server when they don't apply; religion and denomination as choices with "Other"; day/month/year drop-downs (`DateParts`, the `x-date-parts` component) on the form and the status page; phone numbers accepted as 09… or +95 9… and stored as `09…`; problems listed at the top of the step and beside each field; the browser draft (`resources/js/apply-form.js`); a warning before a language change would lose files or private details.
- **Status page:** "We couldn't find that application." as its error heading.

**For the school to proofread (Myanmar drafts in `lang/my/apply.php`, `lang/my/reset_code.php`, `lang/my/validation.php`):**
- Everything that isn't on the paper form: hints, buttons, step names, error messages, the receipt, the status page and its five status words, the closed and not-yet-open messages, "I have a reset code".
- The checklist items 2.1 to 2.8 and the labels 1.1 (English name), 1.6b, 1.9b, 1.10, 3.12, 3.14 to 3.20, which aren't in the repository in Myanmar.
- The religion choices and "Seventh-day Adventist" in Myanmar.
- Questions: Western or Myanmar digits in dates and numbers (now Western: "1 မေ 2016"), and "နံနက်/ညနေ" for AM/PM.
- Note for the school: phones still set to the old Zawgyi font may show the Unicode Myanmar text wrongly.
- Added later: `apply.expired` (QA fixes 1, PR #75), the message when the application form's page had expired. QA fixes 2 added no new Myanmar text (the birth-date check on step 1 reuses `apply.errors.dob_past`).
- Added later: all of `lang/my/forgot_password.php`, and the changed `intro`, `login`, `wrong` and `attributes.login` in `lang/my/reset_code.php` ("ဝန်ထမ်း အီးမေးလ်" for "staff email"); reset codes without e-mail, 10 December 2026.
- Added by the advisor fixes (4 December): the error pages, all of `lang/my/errors.php` (the code line, the titles and messages for 403, 404, 419 and 500, and the three links), and `apply.footer.help` ("Help (user manual, in English)").

**Tests:** `OnlineRegistrationR4Test` (13): the switch kept for the visit, the cookie, staff and sign-in pages staying English; the English and Myanmar files having the same keys and every key a public page uses (and Laravel's messages for every rule used); server messages, the receipt and the reset-code answer in Myanmar; Myanmar wording first; fields for the other kind of applicant neither required nor kept; denomination only for Christians and the baptism date only for SDA; 2.3 and its upload only for KG; the form's conditional markers and the default same-address tick; the day-month-year date (31 February refused) on the form and the status page; phone numbers in either form; the status page heading. `OnlineRegistrationTest` now sends the religion as a choice.

**Full suite:** 722 passed, one run at the end.

**Browser check (2026-12-03):** headless Playwright on a fresh `yasis_check` seed: the whole form in Myanmar at 390px and 1280px and in English at 1280px and 390px (an empty step's problems, every step, no sideways scroll, a reload on step 2 restoring the draft without the private details, 2.3 for KG only, Myanmar agreements first, Review with Edit and the step buttons, the receipt clearing the draft, the status page found and not found), a returning student and a Buddhist family's hidden fields, the language-change warning, Start again, an 8-day-old draft dropped, blocked storage, "I have a reset code" in Myanmar, the sign-in page staying English, and the font served by the app: 120 of 120 passed. Screenshots in `D:\SDP\isms-local\checks\R4\`. (A first full run hit the form's own limit of 5 submissions an hour per IP on a second pass; the run was repeated on a new seed.)

**Before deploying:** `npm ci` and `npm run build` (new package and two new Vite entries), then upload `public/build`. No migration.

## Online registration R4b: period controls and a planned year (merged, PR #72)

- **Built as approved** (plan with the migration approved 3 Dec 2026; planned years also on Classes and Sections, with two guards). Details in the spec, section 11, "As built (R4b)".
- **Migration:** `2027_03_01_090000_add_dates_to_academic_years` (`starts_on`, `ends_on`, nullable). Rollback refused while a year has dates but no terms.
- **Tests:** `OnlineRegistrationR4bTest`, 10 tests: open now and extend with audit; close, reopen and the one-open rule (including Open now straight after Close now); the dashboard card; creating a planned year; each list that shows it (fee schedule, both calendars, periods, sections, copy classes); each place that leaves it out (Documents year list, a posted id refused, results review); the Documents field names; TeacherScope with a planned-year assignment; a student converted into a planned-year class kept out of current-year lists, and what the guardian sees; the rollback refusal. `StatementOfMarksTest` posts the new document field names.
- **Full suite:** 732 passed.
- **Browser check** (fresh yasis_check seed, 390px and 1280px): 40/40. Screenshots in `D:\SDP\isms-local\checks\R4\`, files `r4b-*.png`. It found one bug, fixed: Open now right after Close now was refused, because the opening was rounded down to the minute and fell before the other period's early close. It now opens to the second.
- **Deploy:** run the migration; no new assets beyond `npm run build`; no `.env` change.

## Online registration R4c: the agreement wording editor (merged, PR #73)

- **Built as planned** (section 11.3). Details in the spec, section 11, "As built (R4c)". No migration.
- **The editor:** the "Agreement wording" page per period (Registrar and Admin). Statements can be added, edited, reordered and removed in English and Myanmar, and the Part IV paragraph edited. A preview in both languages updates as you type.
- **`AgreementWordingService`:** validates the JSON, numbers the statements by position, and audits each save with what changed. `**bold**` is the only formatting; unpaired `**` and tags are refused. The period form links to the page instead of editing the wording.
- **Applications keep their own copy** of the wording; the page says so.
- **Tests:** `OnlineRegistrationR4cTest`, 8 tests: the page and access; add, edit, reorder, remove and renumbering; Part IV in both languages; bold only, with messages naming the statement and language; the service's tidying; an application's own copy; the audit details, "Nothing was changed" and archived periods; the wording check for a parent with the form open. `AdmissionPeriodTest` now edits the wording on the new page.
- **Full suite:** 740 passed.
- **Browser check** (fresh yasis_check seed, 390px and 1280px): 28/28. Screenshots in `D:\SDP\isms-local\checks\R4\`, files `r4c-*.png`. One fix from looking at them: a refused save listed the errors twice (the layout's box and the page's own), so the page's box was removed.
- **Deploy:** `npm run build` as usual; no migration, no `.env` change.

## QA fixes 1 (merged, PR #75)

Five findings from the local QA run of 4 December 2026 (report in `D:\SDP\isms-local\qa\2026-12-04\report.md`). No migration.

- **Finding 2 (major), late term lock:** Setup & Controls marks an ended, unlocked term of the active year "Not locked" and offers "Lock {term} late": a warning that it is late and that results freeze from today's marks, a required reason, and "Lock anyway" when gradebooks have empty categories. Locking goes through `ResultFreezeService::lock`, with an extra "Locked term late" audit row (term, end date, reason). Refused: the current term, a term not ended, a locked term, another year's term. `GovernanceController::currentTermFor()` between two terms (and after the year) now gives the term that ended most recently, not the year's last; this also changes which term the dashboards' flags and the grade-lock toggle use in the gap.
- **Finding 1 (major), Unlock:** `LoginLookup::clearThrottle(User)` clears the per-login sign-in limit for the account's e-mail and phone login. Called by Admin Unlock, a password the Admin sets, a reset code redeemed and an e-mailed reset completed. The per-IP limit is unchanged.
- **Finding 7, reset codes:** post-redirect-get. The POST issues and redirects to `GET .../reset-code`, which shows the code once from the session (no-store). A reload says "This code was already shown. Issue a new one if needed." and issues nothing.
- **Finding 11, stale sign-in form:** a 419 on `POST /login` returns to the sign-in page with "The page had expired. Please sign in again." and the e-mail or phone kept (never the password).
- **Finding 12, stale application:** the open form pings `GET /apply/keep-alive` every 10 minutes and when the page comes back into view, and puts the fresh token in the form. A 419 on `POST /apply` returns to `/apply` in the form's language (hidden `lang` field) with `apply.expired`: answers kept on this device, files to attach again. **The Myanmar wording of `apply.expired` needs a check by a Myanmar reader.**
- **Tests:** `LateTermLockTest` (6), `UnlockClearsSignInLimitTest` (4), `StaleSignInAndApplicationFormTest` (5), and 2 new in `LoginAndResetCodeTest` (its issue helper now follows the redirect).
- **Full suite:** 757 passed.
- **Browser check** (yasis_check, headless, 1280px and 390px): 17/17. Screenshots in `D:\SDP\isms-local\checks\qa-fix-1\` (reset codes masked).
- **Deploy:** `npm run build` as usual; no migration, no `.env` change.

## QA fixes 2 (merged, PR #76)

The rest of the QA report of 4 December 2026 (findings 3, 4, 5, 6, 8, 9, 10 and the eleven suggestions), and a follow-up to #75's reset codes. No migration, no new language strings.

- **Reset code (follow-up to #75):** the code was put in the session in plain text and stayed there (in the sessions table) whenever the code page wasn't opened. It is now a flash value, encrypted with the app key, read once by the code page and gone after that request.
- **Finding 3:** the date of birth must be in the past on step 1, in the browser (same message as the server, `apply.errors.dob_past`).
- **Finding 4, next school year:** the label must be the year after the latest year (suggested; a skipped year is refused), must match its start date (a year starting in 2027 is 2027-2028), and its dates must not overlap another year. The form pre-fills the latest year's dates plus one year.
- **Finding 5:** the Registrar dashboard counts applications waiting for review in the period on the card only; waiting ones from other periods are a separate line. The button opens that period's applications.
- **Finding 6:** the Students list shows this year's class; a class in another year reads "Grade 5-A (2027-2028, planned)".
- **Finding 8:** the gradebook opens on the current term (between terms, the one that ended last); a chosen term still wins.
- **Finding 9:** HR staff attendance fits 390px: the table scrolls inside its card (the scroller is the hidden radio inputs' containing block, so they no longer widen the page).
- **Finding 10:** the ledger check refuses a listing where a journal line key repeats in an account: "Account {code}: journal JV 00100 / 1 appears twice (also on line N)…", before anything is saved.
- **Suggestions:** promotion rows without a recommendation start at "Choose…" and the batch waits for every decision (also refused on the server); Close now asks first; converting into a planned year defaults the admission date to its first day; the guardian badge reads "Guardian view"; HR Remind only for low balances (refused on the server otherwise), and a second reminder the same day asks first; a DHSC Fail with a passing class names the subject below the pass mark; the Treasurer dashboard says when the Student Control code isn't set; a planned year's fee schedule says families see it once the year is current; acknowledging an absence notice after the day was saved offers "change it to Excused?" (homeroom, unlocked terms, audited per day); teacher attendance shows "Scroll sideways for more columns" only while columns are hidden; after a release, each kind of warning is its own line (the layout's flash box shows a list as one line per item).
- **Tests:** new `StudentsListPlannedClassTest`, `GradebookOpensOnCurrentTermTest`; added to `LoginAndResetCodeTest`, `OnlineRegistrationR4Test`, `OnlineRegistrationR4bTest`, `SunLedgerImportTest`, `PromotionRecommendationTest`, `FamilyResultsTest`, `LeaveEntitlementsTest`, `DhscResultTest`, `SunFeePagesTest`, `AbsenceExcusedFlowTest`, `RegistrarReviewTest`; `ReportCardTest` and `TeacherScopeTest` read the release warning as a list.
- **Full suite:** 767 passed.
- **Browser check** (fresh yasis_check seed, headless, 1280px and 390px): 63/63. Screenshots in `D:\SDP\isms-local\checks\qa-fix-2\` (reset code masked). For the promotion form the check gave yasis_check a year freeze (copied from last year's) and lifted it afterwards; the attendance hint was also checked at 360px and 320px, since Grade 9-A fits at 390px on the seed.
- **Deploy:** `npm run build` (the form's date check and the attendance hint are in the JS/Blade); no migration, no `.env` change.

## Advisor fixes (merged, PR #77)

The advisor's review of 4 December 2026, six points, one PR. The owner approved the plan with: the school's attendance rules wherever a rate or absence count is shown; the "never used" rules for both buttons, checked on the server before any delete; and the user manual (now `docs/user-manual.md`) updated to match. No migration.

- **1, this school year only:** `Student::currentSectionIds()` (enrolments in the active year). Student and guardian dashboards, attendance pages, schedule, notices, the fee statement PDF and behaviour use it. The leaks found: the dashboards counted every year's attendance (96%, 11 absences from last year's Grade 8-A), the attendance pages listed the last 30 records of any year, the schedule and its class count used every enrolment, behaviour mixed years without a label; notices and the fee PDF used Active enrolments (a planned-year class would have leaked). Grades and the fee schedule were already this year's. `FamilyAttendanceService` gives the figures with the report card's rules (an excused day is an absence, 3 lates are one; a locked term's frozen days absent); dashboard, Attendance page and report card agree (tested). Behaviour shows this year first, then earlier years labelled.
- **2, "Late":** every label, button, report, export and message through `AttendanceStatus::label()`; the stored value stays `Tardy`. No Myanmar text mentions attendance. Not changed: the Admin's raw data export and existing audit rows (hash-chained).
- **3, template gradebooks:** never "need category weights" (`GradebookTemplateService::appliesTo`); others count only categories not archived.
- **4, nothing with history is deleted:** Admin "Delete (never used)" only for an account that never signed in, made no change and has nothing linked (`UserAccountService::historyReasons`), otherwise "Erase personal details" (name, e-mail, phone, address, birth date, photo erased, password scrambled, deactivated, records kept). Teacher Assignment "Remove (never used)" only when nothing was entered and it was made today or hasn't started, otherwise "End assignment" (ends today, kept). The server checks the rule before deleting.
- **5, accessibility and error pages:** attendance controls named "Attendance for <name>: <status>", remarks "Remark for <name>", corrections "Correct attendance for <name> on <date>"; 136 labels linked to their controls in 31 views, plus the Admin settings, rows-per-page, promotion section and HR leave reason. A headless scan of every menu page per role (and the deeper pages) finds no unnamed control. Error pages 403, 404, 419, 500: in the app with the dashboard link when signed in, the sign-in style page with the home link when signed out, in English or Myanmar on the public pages; 500 reads nothing from the database. A fallback route makes unknown addresses a 404 inside the session.
- **6, Help:** `/help` renders `docs/user-manual.md` (CommonMark, raw HTML stripped) with a contents list; Help in all 9 role menus opens the role's section; the public pages' header and footer open "Applying online (parents)"; the sign-in page opens "Signing in and your account".
- **Tests:** new `FamilyCurrentYearTest`, `TeacherDashboardWeightsTest`, `AccountRemovalRulesTest`, `ErrorPagesTest`, `HelpPageTest`; updated `DashboardChartsTest`, `RegistrarClassManagementTest`, `TeacherScopeTest`, `GradebookOpensOnCurrentTermTest`, `OnlineRegistrationR4bTest`.
- **Full suite:** 785 passed. Earlier runs found: 5 failures (3 from the first, GET-only fallback route giving 405 to POSTs, 2 tests reading the old markup and wording), then 1 (the all-methods fallback gave 404 to an existing address asked with the wrong method, DELETE /behavior/reports/{id}). The fallback now answers 405 with Allow when the address exists, and the styled 404 otherwise, with any method; it skips the CSRF check since it only refuses.
- **Browser check:** headless Playwright on a fresh `yasis_check` seed, 1280px and 390px: 101/101. student@ (past-year Grade 8-A enrolment): dashboard and Attendance page both 4 days absent, schedule Grade 9-A only, behaviour this year first; no "Tardy" on the teacher, Registrar, HR and Principal pages; the teacher dashboard shows "School template"; the Admin's two buttons and the assignment buttons with their confirm texts (dismissed, nothing deleted); 28 named attendance radios; 403/404 in the app, 404 signed out, public 404 and 419 in Myanmar and English; Help from all 9 menus lands on the role's section, the public and sign-in Help links. No sideways scroll at 390px. Screenshots and `results.json` in `D:\SDP\isms-local\checks\advisor-fixes\`. The 500 page is checked by `ErrorPagesTest` only (no safe way to break the check server).
- **Deploy:** `npm run build` (new styles for the manual); `docs/user-manual.md` must be uploaded with the code. No migration, no `.env` change.

## Online registration: free steps (merged, PR #80)

The application form's steps open in any order; the only hard check is at submission (spec section 11.2 and "As built (free steps)"). Owner's decisions (6 December): keep the validation in `PublicApplicationController::validated()` for this PR; the NRC number is still dropped after a server refusal and added to the "attach the files again" notice; only fields the server requires count; a step never opened still lists its required fields under Submit; Enter on step 5 must not submit while Submit is off; double submit guarded.

- **Code:** `ApplicationForm::stepOf()` (the one place that maps an error key to a step), `resources/js/apply-form.js` (status per step, `canSubmit`, the missing list, format checks on leaving a field, submit guards), `resources/views/apply/form.blade.php`, the public layout's notice (`reattach_nrc`).
- **Tests:** `OnlineRegistrationFreeStepsTest` (8). Browser check on a fresh local seed, English and Myanmar at 1280px and 390px (44 checks each, 176 in all): fill step 3 first, jump to step 1, skip to step 5 (Submit off, list by step, Enter and `requestSubmit()` send nothing), follow a list link, fill the rest, reload (draft restored, no NRC, signatures, ticks, section-7 fields or files in it), double click sends one request, a refusal (changed wording; over-long values) comes back with counts, notes and kept text, then a corrected send is accepted. Screenshots in `D:\SDP\isms-local\checks\free-steps\`.
- **For the school to proofread (Myanmar drafts in `lang/my/apply.php`):** `js.state_not_started` (မစရသေးပါ), `js.state_done` (ပြီးပါပြီ), `js.state_to_fix` (ဖြည့်စွက်ရန် :n ခု), `js.missing_title`, `js.missing_none`, `js.submit_why_one`, `js.submit_why_many`, `js.server_note`, `errors.reattach_nrc_title`, `errors.reattach_nrc`.
- **Before deploying:** `npm run build`, upload `public/build`; no migration. Also upload `docs/user-manual.md`.

## C2: online registration switch (PR #83, merged; on staging 9 December)

The school isn't using online registration yet ([YASIS_School_Answers_3.md](YASIS_School_Answers_3.md)). The code, periods and applications stay; a switch hides it. No migration: the setting `online_registration_enabled` is off when it doesn't exist.

- **The switch:** `App\Support\OnlineRegistration`; a card of its own on the Principal's Setup & Controls (its own form and route, `principal.governance.online-registration`, so the term controls are never sent with it). Audited "Turned online registration on" / "off" with from and to; setting it to its current state changes nothing.
- **Off:** `RequireOnlineRegistration` (alias `online-registration`) on both admission route groups answers 404 for every role and for signed-out visitors (it runs before the sign-in check). On the public group (`online-registration:public`) GET /apply and /apply/status show "Online registration is not available" (200, English or Myanmar); sending the form, the receipt, a status lookup and the keep-alive ping get the same page with 404 (JSON 404 for the ping), before the throttles, so nothing is saved or looked up. Hidden: the Admissions and Registration Periods menu items (all roles), the Registrar's Online registration panel (its queries skipped), the sign-in page's apply box, the public footer's form and status links, the help page's "Back to online registration", and the public error pages link to the home page instead.
- **On:** everything as before.
- **Not affected:** Register Student, the old CSV import and the Principal's "assist registration". Creating a planned school year from the periods page is hidden while off; the Admin's Academic Year page still creates years.
- **Myanmar drafts to proofread:** `apply.unavailable.page_title`, `title`, `body`, `contact` in `lang/my/apply.php`.
- **Staging (9 December, 2b45e3f):** the switch is off (no setting row). Checked signed out: /apply and /apply/status show "Online registration is not available" (200), /admissions/periods and /admissions/applications give 404. The Principal's card reads Off with "Turn online registration on" (rendered on the server). Period #1 is still Open in the data but can't be reached while the switch is off.

## C4: Grade 10 Final column (PR #84, merged; on staging 10 December)

L6, answered on 9 December ([YASIS_School_Answers_3.md](YASIS_School_Answers_3.md)).

- **The card** (`ReportCardService::build`, screen and PDF alike): for a `point_total` level (Grade 10), the Final column on the last term's card shows MYUM's DHSC mark per subject as the Registrar entered it on DHSC Results; another track's subjects keep "-". The G.P.A row shows the DHSC total and its class, for example "55 (Second)". Position is blank. Total in class and days absent are as before. The column is never marked provisional.
- **Before the result is entered:** the Final column is blank, with the note "Final: the DHSC result from MYUM isn't entered yet. The school's four-term averages are on DHSC Results." Once entered, the note gives the summary and, on a fail, the subject below the pass mark.
- **Not changed:** terms 1 to 3 (the school's averages and positions), other grades' Final column, eligibility (every counted year mark at least 40), recommendations and promotion, the Statement of Marks, frozen results.
- **L6 flag:** migration `2027_03_10_090000_close_l6_dhsc_eligibility` clears `pending_question` on `dhsc_eligibility_min_mark` (value 40 kept); rolling back puts it back. DHSC Results and Report Card Rules no longer say "waiting on the school".
- **Tests:** `DhscFinalColumnTest` (5); updated `ReportCardTest` (the rules test now keeps FQ2 as its unconfirmed example), `ResultsAnswersRound2Test`, `ResultsAnswersRound2MigrationTest`.
- **Deploy:** 1 migration (data only, no build change).
- **Tests:** new `OnlineRegistrationSwitchTest` (8); the registration tests turn the switch on in `setUp`; `ErrorPagesTest` and `HelpPageTest` check both states. Full suite: 805 passed.
- **Browser check (2026-12-09):** headless Playwright on a fresh `yasis_check` seed (seeded with `DEMO_PASSWORDS_FILE` empty), 1280px and 390px: 80/80 (off, on, off again; guest, Registrar, Admin, VP, Treasurer, Principal). Screenshots in `D:\SDP\isms-local\checks\registration-switch\`.
- **Deploy:** no migration, no build change (the CSS is identical), no `.env` change; upload `docs/user-manual.md` with the code. Deploying closes staging's online registration (period #1 stays as it is, hidden).

## C5: student IDs and sign-in (PR #85, merged; on staging 10 December)

The 9 December decisions on student IDs ([YASIS_School_Answers_3.md](YASIS_School_Answers_3.md)).

- **Registry:** `issued_student_ids` (model `IssuedStudentId`): `key` (trimmed, capitals; unique), the ID as written, the student. Rows are never deleted (the model refuses). `App\Support\StudentId` holds the rule; the Student model's `creating`/`updating` events claim the ID, so every way a student is added goes through it: Register Student, the Principal's assisted registration, the CSV import, Create student from an application, the seeders, and the C8 import to come. Changing an ID keeps the old one reserved. Erasure's `ERASED-<id>` placeholder is never registered, and IDs starting with ERASED- are refused.
- **Stored as written:** surrounding spaces dropped, capitals kept as typed; "a050" and "A050" are the same ID. A form other than a letter and 3 digits is saved with a warning (flash, conversion note, import row).
- **Erasure:** the student's row in the registry stays, so the ID stays reserved; the erased account can't be found by it. Students erased before this PR hold ERASED-<id> and their original IDs aren't recorded, so those can't be reserved (the migration counts them).
- **Sign-in:** `LoginLookup` looks up an e-mail, then a student ID, then a phone number ("A050" would otherwise be read as the phone 050). An ID finds only a student-role family account of the student holding that ID today. The rate-limit key of anything with a letter is the ID key, so A050 and B050 don't share the phone key 050; `clearThrottle` includes the ID. Lockout, the per-ID and per-IP limits are the same as for everyone.
- **Giving a student a sign-in:** the student page's "Create sign-in and temporary password" creates the student account and activates it at once (`UserAccountService::activate`): the temporary password is shown once, `must_reset_password` is set, e-mail optional, no link sent. Audited "Created student portal login" and "Activated user".
- **Migration** `2027_03_20_090000_create_issued_student_ids`: registers every existing student (not ERASED-), prints a count line (registered, not in the usual form, erased with unknown IDs), and stops before creating anything if two students share an ID once trimmed and in capitals. Rollback drops the table.
- **Wording:** the sign-in box reads "Email, phone number or student ID"; the reset code page takes a student ID too (same lookup), English and Myanmar. Myanmar draft to proofread: "ကျောင်းသားအမှတ်" for "student ID" in `lang/my/reset_code.php`. The import page lists rows saved with an unusual ID under "Saved, please check", not as errors.
- **Tests:** `StudentIdTest` (11); a conversion test in `AdmissionReviewTest`; `RegistrarAccountManagementTest` (the sign-in is now active with a temporary password) and `LoginAndResetCodeTest` (wording) updated.
- **Deploy:** 1 migration, no build change. Goes to staging together with C4 (#84).

## C6: class placement (branch class-placement)

From the school's answers of 9 December ([YASIS_School_Answers_3.md](YASIS_School_Answers_3.md)): a grade is split into classes only when it is large; the Registrar moves students between classes of the same grade.

**Migrations:** none.

- **Page:** Registrar menu, "Class Placement" (`/registrar/placement`). Choose the school year (active by default; planned years listed too) and the grade (only grades with a class that year); filter by current class and search by name or student ID. The grade's classes are shown with their counts (Active enrolments / capacity). Each student has a box; "select all" ticks every student in the current filter who can move. "Move selected to" lists the grade's classes with their open seats.
- **The rule** (`ClassPlacementService`): a move only changes `enrollments.section_id` of the student's Active enrolment that year, to another class of the same grade and year. Nothing else is created, so there is never a grade without a class and every roster query stays as it is (they read `section_id` and `status`). Refused, naming the student and the reason: anything recorded for the student in their current class (attendance, gradebook marks, term results, DHSC results, SUPW status); a class of another grade or year, the class they are in, an archived class, a class without a grade level, no Active enrolment this year, an earlier withdrawn or completed enrolment in the target class, and too few open seats. Term results and DHSC results are counted as marks, since both are marks for the class. A batch is all or nothing. The checks run inside a transaction with the target class and the enrolments locked, so attendance taken a moment before still blocks.
- **On the page** a student who can't move has the box off and "No: has attendance and marks in Grade 9-A". A grade with one class says there is nowhere to move.
- **Audit:** "Moved student to another class" per student, with from and to.
- **Not built (Future works):** dated moves after records exist.
- **Tests:** `ClassPlacementTest` (14).

## C8: the school's student list (branch student-list-import)

Decided with the owner on 10 December. The real list (`D:\SDP\isms-local\student-files\Student List.xlsx`) is never committed, uploaded, copied to staging or printed; only its shape was read (one sheet "G. 2", headings in row 2, 14 students, a merged note row, text dates).

**Migrations:** one, `2027_04_20_090000_add_student_list_import_fields`: `students.admission_number`, `students.church`, `guardians.contact_email` (never a sign-in), `guardians.other_phones`, `guardians.contact_to_check` (shown as "Check which parent").

- **Reading** (`StudentListReader`): one sheet per grade, the grade from the sheet name ("G. 2"); headings in row 2 (19, "Last School Attanded" or "Attended", "Email" with or without ":"); a missing, unknown or repeated heading stops that sheet. Blank rows and note rows are skipped. "-" and blanks are empty. Dates d.m.yyyy with or without leading zeros, or Excel dates; an impossible date refuses the row. The Grade column must match the sheet. Religion "SDA(YCC)" becomes Christian, Seventh-day Adventist, church YCC. Names exactly as written (comma included). Nationality/Ethnicity split at the first "/".
- **IDs** (the C5 register): a duplicate in the file refuses every row with it; never issued = new (saved in its standard upper-case form; a format other than letter + three digits saves with a warning); issued with the same name and date of birth = that student ("updated" while enrolled, "returning" otherwise, back to Enrolled); one of the two = "please check", included only when ticked; neither, or an erased record's ID = refused. Existing records are only filled where empty; every difference is listed (the NRC shown as "hidden"); a student who already has guardians gets no new ones from the list.
- **Parents:** "Father/Mother" in Parent Name and Occupation. Phones: every number in the cell with its label; "(V)" = Viber; normalised like phone logins (a number repeated in a cell counts once). First number to the father (primary contact), second to the mother, the rest (and any invalid one, as written) in the father's other_phones; the e-mail to the father as contact_email. Each parent with a number or the e-mail is flagged "Check which parent"; the Registrar clears it on the guardian's page ("Checked"). Records only: no sign-in, no invitation.
- **Siblings:** rows sharing a number (in the file, or with a guardian already in the system) are suggested; a ticked file family shares the first row's parent records, a ticked existing family is linked instead of new parents. Nothing is joined unless ticked.
- **Class per sheet:** an existing class of the grade in the active year or a planned year (pre-chosen when the active year has exactly one), or a new one there (letter and capacity; department from the grade's latest class). Placement follows Class Placement (#89): a student already in another class of the grade that year moves only with no attendance, marks or SUPW there; another grade refuses the row; the class must have the seats (checked again inside the transaction).
- **Preview and Import:** upload → preview (nothing written; the file waits on the private `student_imports` disk, an hour at most, tied to the uploader) → "Check again" with the choices, then Import or Cancel. Import re-reads and re-checks everything and runs in one transaction. One audit entry, "Imported student list", with the actor's role and counts only (no names, IDs or phones).
- **Access:** the Registrar only (as the CSV import). The CSV import is unchanged and links to the new page.
- **The real file, preview only** (local check DB, nothing written): 14 new, 0 refused, 0 warnings; 69 blank rows and 1 note row skipped; both parents in every row; 25 valid numbers (16 marked Viber; one cell lists a number twice); 10 e-mails; 12 SDA rows with a church; no sibling suggestions.
- **Tests:** `StudentListImportTest` (21), with the synthetic workbook from `tests/fixtures/StudentListWorkbook.php`.

## C9: student photos (branch student-photos)

From the school's answers of 9 December: students may see their own photo; the Registrar uploads one per student, or many from a zip named by student ID.

**Migrations:** one, `2027_04_10_090000_move_student_photos_to_private_disk` (data only, no schema change).

- **Storage:** the private `student_photos` disk (`storage/app/private/student-photos`, no URL, not served by the local file route). Random file names; `pending/` holds a bulk zip between preview and Save, deleted after Save or Cancel, or after an hour.
- **One photo** (`StudentPhotoService`): JPEG or PNG, checked by content (finfo and the image header must agree), at most 10 MB and 40 megapixels before decoding. Turned upright (EXIF), scaled to fit 600 × 600 (never enlarged or cropped), saved again as JPEG, which drops the camera's metadata (GPS, device). Replacing deletes the old file after the change is committed. On the student's page: Upload / Replace / Remove; Register Student and Edit use the same service (WebP is no longer accepted). Audited: "Uploaded student photo", "Replaced student photo", "Removed student photo".
- **Who sees it** (`GET /students/{student}/photo`): the same rule as the student's record (`BehaviorAccess::canViewStudent`): the VP, the Principal, the Admin, the Registrar, teachers of the student this school year (homeroom or a teaching assignment), the student, and the student's own guardians. The Treasurer and HR don't. The access check comes first: 403 for anyone else, 404 only when the student has no photo. `Cache-Control: private, max-age=3600`; the URL carries `?v=` from the file name, so a replaced photo is a new URL.
- **Shown** through `<x-student-photo>`, with the initials when there is no photo: the Registrar's student list, side panel, page and edit form; the guardian's child switcher (every guardian page); the student's dashboard.
- **Bulk** (Registrar menu, "Student Photos"; `BulkPhotoUpload`): upload a zip, see the preview, then Save or Cancel. Refused whole, nothing saved: not a zip, empty, password-protected, more than 500 files, more than 200 MB unpacked (counted from the bytes read, each file capped at 10 MB + 1 byte), any name with "/" or "\" (folders, `__MACOSX/`), "..", a drive letter or a control character, or another archive inside (by name, or a zip by content). Nothing is unpacked to disk by name. Each file is then saved (one per student ID, matched through the issued-ID registry, case-insensitive), a duplicate (two or more for one student: none used), unmatched, or not used (not .jpg/.jpeg/.png, or not a JPEG or PNG inside). Save checks the stored zip again. Audit: one entry per photo (via "bulk zip") and a summary with the counts.
- **Moving the old photos:** the migration copies every `public/student-photos/*` file to the private disk under a new name, updates `photo_path` and deletes the public copy (the old URL stops working); a path whose file is missing is cleared. Prints counts only. Rollback copies them back.
- **Erasure** now clears `photo_path` and deletes the file (it was kept before).
- **Backups:** `storage/app/private/student-photos` added to the deploy backup and restore steps, plus `storage/app/public/student-photos` before the migration (`staging-deploy.md`).
- **Student accounts' pictures** (owner's answer, 10 December): a student account has no account picture of its own; it shows the student's private photo (`User::avatarUrl()`: sidebar, Admin's Users list, panel and edit page). The Admin's upload (`users/{user}/photo`, public disk) refuses student accounts and the edit page points to the student's page; "Remove old account photo" stays. The migration takes existing student-account pictures off the public disk: kept as the student's photo when the student has none, otherwise deleted (not restored on rollback). Staff account pictures are unchanged.
- **Tests:** `StudentPhotoTest` (19); `StudentPhotoAndSearchTest` now expects the private disk.

## C3: leave year = school year (branch leave-year, PR #86)

L18, answered on 9 December ([YASIS_School_Answers_3.md](YASIS_School_Answers_3.md)): the leave year is the school year; Personal 5 and Sick 5 reset each school year.

**Part 1, the dry run (reviewed 10 December):**

- `LeaveYear` (signatures of `of`, `current`, `label` unchanged; calendar mode kept): a school year starts on `academic_years.starts_on`, or its first term's start when that is empty, and runs to the day before the next school year starts (the latest one to its `ends_on`, or open). New `range()` / `rangeText()` for the pages ("1 June 2026 to 31 May 2027").
- `App\Services\LeaveYearSwitch`: `plan()` (the dry run, reads only) and `apply()`. A counted request (Approved = used, Pending = pending, leave types with a balance) whose leave year changes moves its days from the old balance to its school year's. Everything else in a balance stays: the allocation (HR's adjustments kept) and days no request explains (seeded or older figures). A balance created for a school year starts from the type's default, or what is already taken if more. **Stops**, changing nothing: a request before every school year; two school years starting in the same calendar year; a balance below zero.
- `php artisan leave:school-year-plan` prints the dry run (staff by staff number, no names) and exits 1 on a stop. Migration `2027_03_30_090000_leave_year_is_the_school_year` prints the same lines, then applies it, sets `leave_year` = school and `leave_year_confirmed` = 1; rollback restores the balances it changed, removes the ones it created while untouched (refuses otherwise), and the settings.
- **Dry run on staging (10 December, read-only, the two classes loaded from a temporary folder outside the web root and deleted afterwards):** 2025-2026 from 1 Jun 2025 (first term) to 31 May 2026; 2026-2027 from 1 Jun 2026 (first term), open. 2 requests counted (the third, Unpaid, has no balance), none moving; 41 balances keep their figures, 0 change, 0 new; balances of 2026 are now shown as 2026-2027. No stops.
- Tests: `LeaveYearSwitchTest` (7); `LeaveEntitlementsTest` starts from the calendar leave year (phase 10c's rules).

**Part 2, the dates in the app and on the leave pages:**

- **Admin, Academic Year:** "School year starts on" and "School year ends on" under Edit (optional; empty, the year starts with its first term). Refused: a start after the first term, a start outside the name's first year (2026-2027 starts in 2026), an end before the last term or before the start, and dates that overlap another year (each year's own date where set, else its terms'). Date changes are audited (`Edited academic year`, details `dates` from → to). The year's card shows "School year: from …" and, when no start date is set, "(first term; no start date set)".
- **The leave guard** (`LeaveYearSwitch::guard`): once the leave year is the school year, balances are stored per leave year but a request's leave year is computed from the dates, so a later date change could separate a request from its balance. Every change that can do this runs inside the guard, in a transaction, and is refused with nothing saved when it would cause one of these itself (what was already so doesn't block an unrelated save): a counted request (Approved or Pending, a type with a balance) would change leave year or fall before every school year, or two school years would start in the same calendar year. The message gives the count and one request number. Guarded: the Admin's year edit (its dates and the term editor), creating a year, deleting a year, creating a planned year (Registrar or Admin, registration), and the leave-year choice on Leave Settings. In the calendar leave year date changes move nothing, so they always pass: that is why staging's dates go in before the switch.
- **Leave pages show the leave year with its dates** ("Leave year 2026-2027 (1 June 2026 to 31 May 2027)", `LeaveYear::describe`): the teacher's leave page and dashboard card, HR's Leave Management balances card, Leave Balances, and the staff record page and side panel. The staff panel used the calendar year (`now()->year`) in its heading and the staff record page listed every year's balances under "current year": both now show the current leave year only.
- **Leave Settings:** the current leave year with its dates, each school year's leave-year dates (whichever mode is chosen) and where they come from, and the guard. Saving the page no longer clears `leave_year_confirmed` once it is set (its box is hidden then, so an unticked box used to turn it back to "Waiting on the school").
- **Low-balance reminders** are stamped per balance row, and each school year has its own row, so a reminder sent in one school year doesn't stop the next one's (tested across 31 May / 1 June).
- **User manual:** teacher leave, HR's Leave Settings, the Admin's school-year dates.
- Tests: `LeaveYearSwitchTest` (13 in all): a request already before every school year doesn't block unrelated saves; the dates through the Admin page (saved, audited, refused when they don't hold the terms, don't match the name or overlap); a date change, a term change and a delete refused when they would move a request, the same change passing in the calendar leave year; the settings switch guarded and the confirmation kept; the leave pages' dates; the reminder across a school-year boundary.

**Deploy order (staging), so the dates are set first, through the app:**

1. Backups; deploy the code and a new CSS build (rebuilt from merged main); **don't run `migrate` yet** (the switch migration stays pending; the leave year stays the calendar year, so date changes move nothing). Leave the leave-year choice on Leave Settings as the calendar year until the migration has run.
2. The Admin sets each school year's start and end dates on Academic Year (the school's real dates, from the owner).
3. `php artisan leave:school-year-plan`: the dry run with those dates, reviewed by the owner.
4. `php artisan migrate --pretend`, then `migrate`: the switch prints the same lines and applies them.

## Reset codes without e-mail (branch reset-code-checklist)

Decided with the owner on 10 December: students sign in with their student ID, staff with their e-mail, parents with their phone number; a forgotten password is reset with a code that staff issue after checking identity; no self-service e-mail reset while mail isn't set up; SMS self-service is Future Works.

**Migrations:** none.

- **Who issues:** the Registrar for guardian and student accounts (a staff account, or a teacher who is also a guardian, is 403 as before); the Admin for every account with a sign-in role except their own (refused with a warning; another Admin can). A record without a role (an HR record with no sign-in) gets none. This reverses R3's "never for a staff account". Staff enter their e-mail with the code.
- **The identity checklist** (`ResetCodeService::CHECKS`, per kind: guardian, student, staff). Every "issue" link (the Admin's "Reset code" tile, the Registrar's "Issue reset code", "Issue a new code") opens `…/reset-code/check`, which shows what's on file (a guardian's linked children with student ID and date of birth and the phone numbers; a student's ID and date of birth; a staff member's e-mail and phone) and the boxes. The POST must carry every key of that account's checklist, or nothing is issued (`checks` error, back to the checklist). The audit entry `Issued reset code` names the issuer and records `account_kind` and `identity_checks`.
- **Guardian phone-login setup** still shows a code straight away, without the checklist (owner's answer 4), audited as `Issued reset code at phone-login setup`.
- **Student ID only:** a student account with no e-mail and no phone login can now get a code (R3 refused it), and redeems it with the student ID. The code page tells staff what the holder enters (student ID, phone number or e-mail, with the value).
- **Forgot password** (`/forgot-password`) is in English or Myanmar (`SetPublicLocale`, `lang/<locale>/forgot_password.php`). Without real mail: "Contact the school office for a reset code…", then the code form (shared partial with "I have a reset code"); no e-mail form and no word about e-mail but the sign-in label; a POST to the old e-mail form returns to the page, the same for any address. With real mail: the e-mail form as before, plus the office and the code form one link away. The reset-code label is now "Student ID, phone number or staff email" (a parent's e-mail still works).
- **Admin "Reset"** for a staff account without mail now says to use "Reset code" (it said "Set password").
- **User manual:** "Forgot your password" (parents, students, staff), "Issuing a reset code (Registrar and Admin)", the Registrar's and the Admin's lines, two troubleshooting rows.
- **Tests** (`LoginAndResetCodeTest`): the Registrar refused for staff (and a teacher-guardian, and the Admin); the Admin's staff code after the staff checklist, used with the e-mail, audit with issuer and checks; the Admin refused for their own account (no tile, page and POST refused), another Admin allowed; a code refused for an empty, partial, padded or wrong-kind checklist and for no `checks` at all, then issued with all; the guardian's on-file details; a student with only a student ID gets a code and signs in with the new password; no code for a role-less record; the phone-login setup code with its own audit action; Forgot password without mail in English and Myanmar (office text, code form, no e-mail form, no "email" beyond "staff email"), a code entered there, errors back there, the same answer for any address; with mail, the e-mail form and the office line.
- **Myanmar drafts to proofread:** all of `lang/my/forgot_password.php` (`page_title`, `title`, `office`, `then_enter`, `with_mail_intro`, `email`, `send`, `no_email`), and in `lang/my/reset_code.php` the changed `intro`, `login`, `wrong`, `attributes.login` ("ဝန်ထမ်း အီးမေးလ်" for "staff email").

## Local demo passwords (branch demo-passwords-file)

After the advisor fixes (#75 to #77) were deployed to staging (main 54c332b, 4 December 2026; see the log in `staging-deploy.md`), the owner asked for the local passwords to match staging's list. `DEMO_PASSWORDS_FILE` (optional, in `.env`, empty in `.env.example` and in phpunit.xml) names a CSV (email, ..., password); when it is readable, the seeders give each listed account that password (`Database\Seeders\Concerns\DemoPasswords`), otherwise seeding is exactly as before. Neither the file nor its path is in the repository. The local databases `yasis_db` and `yasis_check` were set to the list through the User model (64 accounts each; `password_set_at` only on the 24 Active ones). Local logins are therefore no longer `password`: scripts read the CSV. Tests: `DemoPasswordsSeedingTest`. No migration, no deploy.

## Defaults applied so far

| Rule | Default | Question (rules file) | Where it lives |
|---|---|---|---|
| Levels | KG1, KG2, 1 to 12. Nursery has no level and no curriculum. | Q2 | `grade_levels` |
| KG-4 counting | Character Building counts, Social Study doesn't (seven subjects). | Q4 (answered, 9a) | `subject_offerings.counts_in_result` |
| SUPW | No mark, Grades 5-12: Pass, Incomplete or Complete; in no average or GPA. The year's word is the last term's. | Q5 (answered, 9a) | `grading_mode` = `completion`, `subject_statuses` |
| SUPW Incomplete and promotion | The result is Incomplete and promotion is held until SUPW is Complete (Hold in the batch). Freezes from before keep their own rule. | L3 (answered, results PR) | `report_rules.supw_incomplete_blocks_promotion` = hold, `result_freezes.result_rules` |
| Grade 10 counted subjects | Moral, Myanmar, English, Mathematics and one track of three. | Q6 (answered, 9a) | `subject_offerings.track`, `student_tracks` |
| Grade 10 Computer | Not counted. | FQ4 | Grade 10 COMP row flagged FQ4 |
| Grade 11-12 options | One whole track per student: Science (Biology, Chemistry, Physics) or Arts (World History, World Geography, Accounting). | Q7 (answered, 9a) | `subject_offerings.track`, `student_tracks` |
| Grade 11-12 report order | Compulsory subjects, then Biology, Chemistry, Physics, World History, World Geography, Accounting, then SUPW. | not asked | `sort_order` |
| Report labels | The card's capitals, for example `MORAL/VALUES EDU`. | not asked | `report_label` |
| Rounding | Marks, averages and point totals are rounded to whole numbers, half up, before the band lookup (60.5 is Second). The GPA is rounded to two decimals, half up. | Q10 | `grading_schemes` rounding columns, flagged Q10 |
| Grade 10 below 40 | For the DHSC result: a subject below 40 is Fail (0 points) and fails the result; below 40 points is Fail. For eligibility: every counted year mark (the term average per subject) at least 40. | L5 (answered), L6 (answered 9 December) | Grade 10 bands; `report_rules.dhsc_eligibility_min_mark` = 40 (the L6 flag is cleared in C4) |
| Grade 11-12 failed subject | A failed compulsory subject fails the year, whatever the GPA. | not asked (rules file section 6) | `subject_fail_rule` = `any_compulsory` |
| Year mark | A subject's year mark is the simple average of its four rounded term marks, and there is none until every term has a mark. | Q3 (answered) | `ResultService::liveSectionYear()` |
| Building the result | The average, point total and GPA use the rounded subject marks, the figures printed on the card. | Q10 | `ResultService::combine()` |
| "G.P.A" row | The average for KG1-10 (Grade 10: of its seven counted subjects) and the GPA for 11-12. The family pages still label Grade 10's result "Point total". | Q12 (answered, 9a) | `StudentResultData::average` |
| Position | Ranked by the printed figure (Grade 10 by its average). Ties share a position and the next follows on (1, 2, 2, 3). Only complete results are ranked. Freezes made before 9a keep 1, 2, 2, 4. | Q13 (answered, 9a) | `grading_schemes.tie_ranking`, `rank_basis` |
| SUPW (11-12) | No Fail; it counts in nothing. | Q5 (answered) | `completion` grading mode |
| Grade 10 result | Terms and year: the average and positions only. Points, total and class come from MYUM's DHSC result, entered by the Registrar. The card's Final column is the four-term average until C4, then MYUM's DHSC result (L6 answered 9 December). | Q6, L5, L6 (answered) | `ResultService`, `dhsc_results`, `ReportCardService` |
| Pass/Fail subjects | PASS when the rounded mark reaches the scheme's pass mark (the lowest band that is not a fail band). | not asked | `ResultService::subject()` |
| Grade 10 promotion | The DHSC result decides: Promote on a pass, otherwise Retain; waiting until it is entered. Not eligible on the frozen year: Retain, unless a result is entered. | Q11, L5 | `ResultService::promotionRecommendations()` |
| Failed students' position | "Fail", not ranked; only students who pass are ranked. Total number in class counts everyone; top three leaves them out. Each freeze keeps its own rule. | L7 / Q20 (answered, results PR) | `grading_schemes.failed_ranking` = not_ranked |
| Attendance component | Present and Tardy count as attended, Absent counts against. An excused absence counts as an absence (one rule for the mark, Days absent and the 80% check). Every 3 late arrivals count as one absence, whole multiples only, per term. Only the days the student has their own record count (missing days are flagged to the teacher). | Q8 (answered, 9b), FQ1 | `report_rules.excused_absences` (flagged FQ1), `lates_per_absence`, `AttendanceScoreService` |
| Where the fixed template applies | Every grade, KG1 to Grade 12. | Q9 (answered, 9b) | `grading_schemes.uses_gradebook_template` |
| School days in the term | The dates with an attendance record for the section in that term. Each subject uses the section's daily attendance (no attendance per subject). | Q8, FQ2 | `AttendanceScoreService`, `report_rules.subject_attendance_source` flagged FQ2 |
| Empty categories | Left out of the weighting while the term is open. At lock, an empty Examinations category means no final mark for that subject (incomplete). | not asked (owner, 2026-11-27) | `ResultService::liveSectionTerm(final: true)` |
| Report card "Final" column | The whole year: year marks, the year's G.P.A, position and class size, days absent of the four terms. Since 9a; it reverses phase 6's "Term 4's own result". | Q3 (answered, 9a) | `ReportCardService::build()` |
| Report card "G.P.A" row | "G.P.A (AVERAGE %)" for KG1-9; "G.P.A" with the average for Grade 10 (the card's printed label, owner 2026-11-28); "G.P.A" for 11-12. | Q12 (answered, 9a) | `ReportCardService::build()` |
| Report card position | The ranked position from the results (1, 2, 2, 3). | Q13 (answered, 9a) | `ResultService::rank()` |
| Days absent | Absent days, excused absences (by the excused rule) and absences from late arrivals (per term, with the term's own lates). Final adds up the four terms. | Q8 (answered, 9b), FQ1 | `AttendanceScoreService::daysAbsent()` |
| Personality record | Rated once a year on the last term, printed on the final report only. The rule can still be set to the latest rated term or the report's own term. | Q14 (answered, 9a) | `report_rules.personality_shown` = `final_report` |
| Minimum attendance | 80% over the school year; flagged once the year's absences are more than 20% of the year's school days (term dates, school week, calendar holidays and term breaks), late arrivals converted on the year's total. Also flagged: more than 10% of the term's school days absent (per subject, from daily attendance). Flagged, never blocked. | Q16 (answered, 9b; whole period since 9c) | `report_rules.min_attendance_pct`, `attendance_check_period`, `max_subject_absence_pct`, `flag_basis`, `school_week` |
| Examination centre | "YANGON ADVENTIST SEMINARY INTERNATIONAL SCHOOL" on every statement; the Admin can change it. | Q15 (answered, 9a) | `report_rules.examination_centre` |
| Grade 10 statement | None: MYUM's Education Department issues it. | Q11 (answered) | `grade_levels.statement_layout` null for Grade 10 |
| SUPW on the statement | Its word (PASS, INCOMPLETE, COMPLETE): after the counted subjects for Grades 5-9, among the compulsory subjects with HRS "-" for 11-12. | Q5 (answered, 9a) | `StatementOfMarksService::content()` |
| PE on the Grade 5-9 statement | Listed, because PE counts in the average; the sample leaves it out. | Q21 (new) | KG-9 lists every counted subject |
| No statement | An incomplete or blocked year result gets no statement, with the reason. | not asked | `StatementOfMarksService::source()` |
| Failed students | Issued with RESULT FAIL and CLASS OF PASS "—". | not asked (owner, 2026-11-27) | `StatementOfMarksService::content()` |
| 11-12 conversion table | Generated from the scheme's bands, D+ included, with the class-of-pass GPA ranges under it. The sample's table placed D in Third and left out D+. | not asked (owner, 2026-11-27) | `StatementOfMarksService::conversion()`, `classes()` |
| Grade 9 tuition | 2,600,000 Ks, as printed on the fee sheet (grouped with Grades 11-12, not 5-8). | Q17 (confirmed) | — |
| Instalments | Four, due June, August, October and January; each grade's 2026-2027 tuition split equally in whole kyats until the school gives the amounts. The yearly fee with the first; the deposit at registration, new students only. | Q18 (answered in part), FQ6 | `fee_schedule_instalments`, tuition rows flagged FQ6 |
| KG1 tuition | 2,400,000 Ks from the final fee sheet (the spreadsheet's Pre School rate gives 1,600,000). | FQ5 | KG1 tuition row flagged FQ5 |
| Fees owing at report time | A warning when the Registrar prepares a Statement of Marks for a student whose latest published fee statement is Owing; nothing blocked. | FQ8 | `report_rules.outstanding_fees_check` = warn |
| Sun period 01 | April (period 12 is March; the year is the one the financial year ends in). Confirmed by the Treasurer. | T2 (confirmed) | setting `fees.sun_period_one_month` = 4 |
| Account codes | The Treasurer says a code can go to a different student (8b-1 assumed it never would). Links have a year range; a linked code printed under a different name is held until the Treasurer confirms the same student or links the new one. A student has at most one open code. | T3 (answered; follow-up 9 open) | `sun_account_links`, `sun_account_reviews` |
| Hidden from families | Nothing by default: families see every line, allowances included. The Treasurer can hide a single line by hand; families see those as "Adjustments". | T4 (answered; follow-up 7 open) | `fee_categories.restricted_by_default`, flagged T4 |
| Hidden allowances | No netting: allowances are shown as they are. | T5 (answered with T4) | the T5 setting was removed in 8b-2 |
| Credit balances | Shown as "In credit" (Owing above 0, Settled at 0, In credit below 0): payment in advance or overpayment. Confirmed by the Treasurer. | T6 (confirmed) | `SunAccountBalance::status()` |
| Student Control | Account 1000285005. It carries charges as well as receipts, so it is labelled "Student Control balance". Never matched, never shown to families. | T7 (answered) | setting `fees.sun_control_account` |
| Charging pattern | Four instalments, as on the fee sheet (confirmed). The import still reads what the ledger has, and the schedule check compares annual totals. | T10 (confirmed) | `SunScheduleCheck` |
| Who applies online | New students and former students returning; current students continue through promotion. | M6 | the public form's "New student / Former YAS student returning" (R1) |
| Chaplain & Disciplinary, Transportation sign-offs | The Registrar ticks them on their behalf and types the signer's name. | M7 | `AdmissionApplicationSignoff::BOXES` (R2) |
| Documents | Uploads optional (JPG, PNG, PDF, 5 MB each, 10 in all); originals on registration day. | M8 | `ApplicationForm::CHECKLIST`, `applications` disk |
| Places per grade | No limit and no waiting list; the list shows the count per grade. | M9 | Admissions list |
| Contact without e-mail | E-mail optional; the name and phone of at least one parent or guardian required (confirmed 3 December). Guardians sign in by phone since R3. | M10 | the public form; R3 |
| Mail | Staging: a Hostinger mailbox, settings in `.env` only. Production waits for the school. Until then no confirmation, invite or reset link is sent; reset codes instead. | M11 | `MailSetup::configured()`; R3 |
| Religion, ethnicity, NRC on the form | Optional. Seen only by the Registrar and the Principal; the NRC is encrypted. | M12 | `ApplicationForm::SENSITIVE_FIELDS` |

## Open questions waiting on the school
The school's answers are in [YASIS_School_Answers.md](YASIS_School_Answers.md). A KG1/KG2 decision has been recorded under Q2 while the school's answer is pending.

**The Treasurer's answers (T1 to T11), applied in 8b-2:**
- Confirmed: T1 (same report on demand), T2 (period 01 is April), T6 (credit balance), T10 (four instalments).
- Changed the build: T3 (codes can be reused), T4 and T5 (families see every transaction, no netting), T7 (Student Control carries charges too).
- Noted, no change: T8 (adjustments after printing are possible, so the opening balance warning stays), T9 (the ferry fee is still charged monthly; the transport category stays), T11 (not sure about the star; it is stored, with no special handling).

**The academic answers (Q1, Q3-Q9, Q11-Q17):** applied in 9a, and the attendance answers (Q8, Q16) and the Grades 11-12 template (Q9) in 9b. Q17 (confirmed) and the instalments (Q18, answered in part) in the fee PR (phase 10). Q10 (rounding) wasn't answered. The rules file's section 12 marks each one.

**Follow-up questions for the VP still open (numbered FQ1-FQ9 in the data):**
- FQ1. Does an excused absence count as an absence for the 10% mark and the 80% rule? (Default yes: `report_rules.excused_absences`, flagged FQ1.)
- FQ2. Does each subject teacher take attendance every lesson today? Would daily attendance be acceptable for the 10% subject attendance mark? (Default daily: `report_rules.subject_attendance_source`, flagged FQ2.)
- FQ3. Does SUPW "Incomplete" stop a student being promoted? (Answered as L3: yes, applied in the results PR.)
- FQ4. Does Grade 10 Computer count? (Default no: the Grade 10 COMP curriculum row, flagged FQ4.)
- FQ5. Is Pre KG the same as KG1, and is KG1 tuition 1,600,000 or 2,400,000? (Default 2,400,000: KG1 tuition flagged FQ5.)
- FQ6. What are the four 2026-2027 instalment amounts for each grade? (Default equal split: tuition flagged FQ6.)
- FQ7. Is the earlier rule that SDA discounts aren't shown to families now withdrawn? (8b-2 follows the Treasurer: families see every line.)
- FQ8. Should ISMS hold back report cards when fees are owing, or only warn the Registrar? (Default warn: `report_rules.outstanding_fees_check`, flagged FQ8.)
- FQ9. Can a student's account code be given to a new student after they leave? (8b-2 handles either answer.)

**Sent on 2 December (the follow-up letter, see below):** Q19 (replaced by L6), Q20 (L7), Q21 (L8), and FQ1-FQ9 (L1-L4, L11-L15). **Answered on 3 December**, see the L table below. **Applied in the results PR:** L3, L5, L7 (Q19 and Q20 cleared). **Online registration (sent 3 December, open):** M6 to M12, defaults in the table above; M10 now reads "a parent or guardian" (owner, 3 December). **New question:** the Myanmar 3.6 spelling (see the R2 section). **Answered on 9 December** ([YASIS_School_Answers_3.md](YASIS_School_Answers_3.md)): L6 (eligibility as built; the Grade 10 Final column becomes MYUM's DHSC result), L18 (the leave year is the school year), T12 (one code per student; the control setting stays empty), double periods (allowed). **Still open:** Q2 (never asked), Q10, L2 (subject attendance, now with double periods) to build. **L17 (payroll) is Future Works** (owner, 10 December): the school's template, salaries seen only by HR, the Treasurer and the staff member, and the Rice Loan removed; recorded in the Future works section of [YASIS_School_Answers_3.md](YASIS_School_Answers_3.md).

**Leave beyond the rules (16 December 2026, after a defence question; not sent yet).** Each default keeps today's behaviour and is flagged on the staff pages until the school answers:
- L20. Unpaid leave: may staff take leave past their balance (for example a long illness) as unpaid leave, and does it reduce pay? Default: an Unpaid type with no limit, on where it already existed (staging), off on a new install; HR or the Admin turns it on in Leave Settings. A request over the balance is still refused; while Unpaid is on, the message offers the rest as Unpaid and both requests can be made in one step. Leave Balances and its CSV show the unpaid days taken (for payroll later). Flag: `leave_types.pending_question` = L20 on Unpaid.
- L21. Carry-over: may unused Personal or Sick days be carried into the next school year, and how many? Default 0 (nothing carried, as before; balances start again each school year). Flag: the `leave_carry_over_confirmed` setting.

**Timetable (17 December 2026, timetable PR 1; not sent yet).** Each becomes a setting with the default shown, flagged on the staff pages until the school answers:
- L22. Which days does the school meet: Monday to Friday? Default: Monday to Friday, the current setting (`report_rules.school_week`, flagged L22 on Report Card Rules).
- L23. How many periods are there a day, how long is each, and when does the first start? Default: 8 periods of 45 minutes from 8:00; the day ends at 15:00 (the bell schedule's "Start from the defaults", flagged L23).
- L24. When are the breaks and lunch, and does any grade or section (Middle School, High School) have different times? Default for the whole school: break 10:15-10:30, after period 3; lunch 12:00-12:45, after period 5 (flagged L24; a grade can be given its own times).
- L25. How many periods a week does each subject get, in each grade? Default: not set, so the count check is skipped and each subject is flagged (`subject_offerings.periods_per_week` empty).
- L26. Is any day different, such as a shorter Friday, or a Monday assembly or homeroom period? Default: every day the same, no assembly row (flagged L26 on the bell schedule).
- L27. Can a double period run across a break or lunch? Default: no (`timetable_rules.double_across_break`).
- L28. Should the Principal and VP see a timetable while it's still a draft? Default: yes, read-only (`leaders_see_drafts`).
- L29. Can a timetable change take effect from a past date, for corrections? Default: no, today or later (`past_effective_dates`; applies to bell schedules now).
- L30. In Grades 10-12, do the science and arts groups have their track subjects at the same time, with different teachers? Default: yes, two track subjects can share a period (`track_subjects_share_period`).
- L31. Should families see the teacher's name on the timetable? Default: yes (`families_see_teacher`).
- L32. Do classes have a fixed home room, and do specialist rooms need booking? Default: an optional room text box, not checked (`rooms`).

#### School answers, 17 December 2026 (timetable PR A)
- **L22 confirmed:** Monday to Friday. The flag is cleared by the 2027_07_25 migration.
- **L23, L24, L26 still open:** a new copy of the school's timetable differs from their earlier answer (7 periods of 50 minutes from 8:00 with a 10-minute break after each). The default day is now the copy's:
  - periods 1-3 at 9:00-9:45, 9:45-10:30 and 10:30-11:15;
  - lunch 11:15-11:45;
  - periods 4-7 at 11:45-12:30, 12:30-13:15, 13:15-14:00 and 14:00-14:45, with no breaks;
  - Friday has 6 periods (period 7 meets Monday to Thursday).

  All three stay flagged until the school says which schedule is official and gives Friday's exact times. The divisions (Preschool, Elementary, Middle School, High School) have different times: see PR B and L33.
- **L25 partly:** every subject in a grade has the same number of periods a week. The Registrar sets one number per grade (`grade_levels.periods_per_week`), and a subject can still have its own. The school said "twice a week", which is being checked, so the rule `periods_per_week_basis` stays flagged L25.
- **L26 partly:** Friday has 6 periods. Chapel is added as a timetable-only subject (`subjects.timetable_only`). It can be placed in any grade, needs no teacher, isn't counted against the periods a week, and is in no curriculum, so it is never on report cards.
- **L27 confirmed:** a double can run across a short break but not lunch (`double_across_break` = `short_breaks`).
- **L28 confirmed:** the Principal and VP see drafts, to judge the load.
- **L30 confirmed:** science and arts track subjects run at the same time, in different rooms.
- **L31 confirmed:** parents see who teaches which subject (the school's latest answer; yes).
- **L32 confirmed:** each class has a fixed home room (`sections.home_room`); only track subjects name another room; no booking (`rooms` = `home_room`).

#### Divisions (timetable PR B)
- **L33 (new, open):** which grades are in each division. The school has four divisions with different bell times. Defaults (2027_08_01 migration, each division flagged L33):
  - Preschool: KG1, KG2;
  - Elementary: Grades 1-4;
  - Middle School: Grades 5-7;
  - High School: Grades 8-12.

  A grade that doesn't exist is skipped and named in the log at migration. The Registrar edits divisions on Timetable Settings and ticks "Confirmed by the school" to clear L33.
- A division can have its own bell schedule (`bell_schedules.division_id`), with its own dated grade list. Moving a grade between divisions is dated whenever a division involved has its own times: later days follow the new lists, and earlier days keep theirs.
- Teacher clashes across divisions are checked by clock time.

### Lesson attendance (L2): questions L34 to L39 (open, 18 December)
Lesson attendance PR 1 takes attendance in each timetabled lesson, apart from the daily register. Still to ask the school:
- **L34:** who takes the daily register: the homeroom teacher in the morning only, or any teacher of the class (as now)?
- **L35:** does a double period count as one lesson or two in the subject figures?
- **L36:** should a lesson missed while present at school send a message to the guardian, and who follows it up?
- **L37:** do 3 late arrivals make 1 absence in each subject separately?
- **L38:** from which term does the 10% attendance mark switch to lesson attendance?
- **L39:** for the 10%-per-subject rule, is the base the lessons the timetable planned or the lessons actually taken?

Decided by the owner on 18 December as defaults the school's administrator can change on Report Card Rules (shown there as "Set by the school's administrator", never with a question number): a teacher records or changes a lesson up to 2 school days after it, then only the Registrar (`lesson_edit_school_days` = 2); the homeroom teacher can record a lesson (`lesson_homeroom_may_record` = yes); no attendance at Chapel (`lesson_timetable_only` = no); a lesson never taken is left out of the figures and listed as not taken (`lesson_not_taken`); families see a summary per subject (`lesson_family_view`); a student without a track is on both tracks' lesson lists and the Registrar is reminded (`lesson_untracked_students`). Also decided as a fix: the daily register refuses future days, and in a locked term only the Registrar corrects (daily and lesson attendance alike).

### Marks families see: question L40 (open) and L41 (decided), 23 December
- **L40:** may guardians and students see item marks and each subject's running mark during the term? Default yes, marked provisional, without an average, position, class of pass, or pass or fail. The Admin can change it on Report Card Rules ("Families see marks during the term"). No migration: the default is in code (`ReportRule::CODE_DEFAULTS`), and the row is written the first time the Admin changes or confirms it.
- **L41, decided by the owner on 23 December (no longer a question for the school):** the Principal can't release a term before locking it. Every release needs a locked term, because unlocked marks can still change after families see them. The term must also have ended, except the current term when it was locked early (`ResultRelease`).

Also decided by the owner on 23 December, in the same PR: the Principal can release any such term of the active year, not only the current one; an earlier term not released yet is named as a warning; withdrawing a release needs a reason, kept in the audit log; the "Set as active" preview names the current year's terms that aren't released, as a warning. A term can't be released once its year is no longer active. A term that was ever released can't be unlocked, also after its release is withdrawn: its marks change only through a reopen or a grade change request, which the VP approves. The next release marks each card that differs from what the family last saw "Revised" and tells the family. The school's rule for SUPW stays (Q5): Incomplete can become Complete after the lock without the VP, and a change made while the release is withdrawn marks the card too.

Decided by the owner on 23 December: between the end of a term (or its lock) and its release, families see no marks or comments. A released card leaves an unreleased term's column, signatures and notes empty, and fills the Final column, promotion and placement only when every term is released (`FamilyResults`, `ReportCardService::build(family: true)`).

### Question numbers: letter to the school vs rules file
The letter sent to the school left out Q2 (Nursery), so from Q2 onwards each letter number is one less than the rules file's number. **The rules file's numbers are the ones used in the code, the data (`pending_question`) and this file.**

| Letter | Rules file |
|---|---|
| Q1 | Q1 |
| — (not asked) | Q2 |
| Q2 | Q3 |
| Q3 | Q4 |
| Q4 | Q5 |
| Q5 | Q6 |
| Q6 | Q7 |
| Q7 | Q8 |
| Q8 | Q9 |
| Q9 | Q10 |
| Q10 | Q11 |
| Q11 | Q12 |
| Q12 | Q13 |
| Q13 | Q14 |
| Q14 | Q15 |
| Q15 | Q16 |
| Q16 | Q17 |
| Q17 | Q18 |
| — (not sent yet) | Q19 (added 2026-11-26) |
| — (not sent yet) | Q20 (added 2026-11-26) |
| — (not sent yet) | Q21 (added 2026-11-27) |
| T1 to T11 | T1 to T11 (same numbers) |

### Follow-up letter of 2 December (L1 to L19)
The follow-up letter sent to the school on 2 December numbers its questions L1 to L19. The FQ flags in the code and data stay as they are; this table matches an answer either way. The school answered on 3 December ([YASIS_School_Answers_2.md](YASIS_School_Answers_2.md)).

| Letter | In the code, data and this file | Question | The school's answer (3 December 2026) | Where it's applied |
|---|---|---|---|---|
| L1 | FQ1 | Excused absences | Yes, an excused absence counts as an absence | Round 2: FQ1 cleared (the default stays) |
| L2 | FQ2 | Subject attendance | Every class, not once a day; double periods allowed (9 December) | Lesson attendance PR 1 takes it per lesson (one row per student, class, date, period and subject); the figures switch in PR 3; FQ2 stays until then; L34 to L39 open |
| L3 | FQ3 | SUPW Incomplete and promotion | Not promoted until complete; shown as "Incomplete" | Results PR: outcome Incomplete, Hold in the batch, FQ3 cleared |
| L4 | FQ4 | Grade 10 Computer | No Computer in Grade 10 | Round 2: the row is retired, FQ4 cleared; frozen results keep it |
| L5 | — (new) | What the MYUM Grade 10 result contains | Marks per subject, letters, points and class | Results PR: DHSC Results page, the Registrar enters it |
| L6 | — (new; replaces Q19) | DHSC eligibility rule, and what the Grade 10 card's Final column shows | Not answered on 3 December. **9 December:** at least 40% in every subject of the term results (the term average per subject); the Final column is MYUM's DHSC result | Results PR: defaults applied (every counted year mark at least 40; Final column = four-term average), flagged L6; Q19 cleared. C4: the Final column and the flag |
| L7 | Q20 | Position for students who fail | Shown as "Fail", not ranked | Results PR: `failed_ranking` = not_ranked, Q20 cleared |
| L8 | Q21 | PE on the Grade 5-9 statement | Yes, listed and counted | Round 2: already so, now tested |
| L9 | — (new, for 10b) | Whether the Registrar's check blocks release or only warns | Not released until the Registrar has verified | Round 2: `registrar_review` = require, L9 cleared |
| L10 | — (new, for 10b) | Ties in the top three | Show everyone tied | Round 2: confirmed (10b already does it); note updated |
| L11 | FQ5 | KG1 tuition | Pre KG is KG1; KG to Grade 4 is 2,400,000 Ks | Round 2: FQ5 cleared |
| L12 | FQ6 | Instalment amounts | The school's table (one month of tuition in June with the yearly fee, then three months each) | Round 2: instalments set, FQ6 cleared; the family card shows the first payment as yearly fee + first instalment |
| L13 | FQ7 | Families seeing discounts | Yes | Confirmed (8b-2 already shows them) |
| L14 | FQ8 | Report cards and owing fees | Only warn the Registrar | Round 2: FQ8 cleared (the default stays) |
| L15 | FQ9 | Account code reuse | No, codes aren't reused | Round 2: name changes only warn by default (`fees.sun_name_change`), the grade tag is ignored, year-ranged links kept |
| L16 | — (new, for 10a) | The school's fee statement format | Sun's Statement of Account | Round 2: Date, Reference, Description, Debit, Credit (+ Balance), brought forward, "Balance as of" |
| L17 | — (new) | Salary sheet | A blank monthly payroll report; salaries seen only by HR, the Treasurer and the staff member; the Rice Loan removed | Future Works (10 December) |
| L18 | — (new, for 10c) | Leave entitlements and leave year | Five days sick, five days personal; the leave year not answered on 3 December. **9 December:** the school year | Round 2: Annual renamed Personal, 5 and 5. C3 (PR #86): the school year, from its start date to the day before the next school year starts |
| L19 | — (new) | Logins for non-teaching staff | No logins; HR prints their documents | Confirmed (10c already does it) |

## Lesson attendance PR 1 (branch lesson-attendance)
- **What:** attendance in each lesson of the published timetable (`lesson_attendance`: one row per student, class, date, period and subject; a double period is two rows). Kept apart from the daily register: the 10% mark, days absent, the 80% rule, frozen results and `subject_attendance_source` (still `daily`, FQ2) are unchanged.
- **Taking it:** Lesson Attendance (teachers and the Registrar), opened from Take attendance on the Today card, Attendance on My Timetable's periods, or the daily register's "Lessons on [day]" list. Pre-filled from the daily register (Absent, Excused) and guardians' notices (Excused); everyone else Present. Track lessons list that track and students without a track; Chapel has none.
- **Who and when:** the lesson's teacher (from the dated teacher assignment) or the homeroom teacher; up to `lesson_edit_school_days` school days after it; never a future day; a locked term only the Registrar (with the frozen-results warning). Audit: "Recorded lesson attendance" with the lesson and the counts.
- **Daily register fixes:** no future dates; a locked term is refused for teachers (Absence Corrections stays the Registrar's way).
- **Registrar:** Lesson Attendance in the menu; "Students without a track" on the dashboard's work queue.
- **PDF follow-ups from #141:** an empty period row is no longer shaded as a break; empty cells (days before the timetable takes effect, free periods) print "—" in class and teacher PDFs alike.
- **Migration:** `2027_08_20_090000_create_lesson_attendance` (the table and six report rules); `down()` drops both.
- **Next:** PR 2 (views and flags: per-subject summaries, not taken, missed a lesson, families' summary), PR 3 (the switch: the source stored with each freeze, the 10% mark and the subject flag from lessons, L38 and L39).

## Lesson attendance PR 2: views and flags (branch lesson-attendance-views)
- **No migration.** Everything comes from `lesson_attendance` (#142) and the published timetables (`LessonAttendanceSummary`).
- **One unit, periods:** a double is two periods held and two records, so held = taken + not taken (L35 still open). Lates shown as they are (L37). A lesson never taken is left out of the percentages and listed (administrator's rule). "Held" = timetabled periods on school days from the term start to now; holidays, term breaks, days with no timetable and periods today not yet started don't count. `LessonAttendanceService::lessonsBetween()` works a range out with one version query per class.
- **Homeroom teacher:** Lesson Attendance → By subject (homeroom classes only, 403 otherwise): per subject (held, not taken, %), per student × subject, and "present for the day but missed a lesson" (daily Present or Late, lesson Absent; an Excused lesson isn't listed; a double is one line).
- **Subject teacher:** "Lessons still to take" on Lesson Attendance (own lessons this term, Open inside the window, "Ask the Registrar" after it or in a locked term) and a count in the dashboard's Action queue.
- **VP and Principal:** `/lesson-attendance/overview` (both menus, read-only): by class, one class by subject and student with the missed list, lessons not taken by teacher and each teacher's list.
- **Families:** "Lesson attendance by subject" at the bottom of the Attendance page (student and guardian), same period as the tab, a summary only, no question numbers.
- **Registrar:** "Students without a track" links straight to the class's track page when only one class has any.
- **Labels:** every figure has the note "Lesson attendance: … Not used for the report card, the 10% attendance mark or the 80% rule, which come from the daily register."
- **Browser check (390 px, headless Edge, throwaway `yasis_check`, dropped after):** no page scrolls sideways; the families' card fits; the per-student tables scroll inside their own box (`relative overflow-x-auto`: an absolute `sr-only` label had widened the leaders' page). Screenshots in `D:\SDP\isms-local\checks\lesson-attendance-pr2\`.
- **Next:** PR 3 (the switch for the 10% mark and the subject flag, L38, L39; source stored with each freeze).

## Promotion safety (branch promotion-safety)

Decided by the owner on 24 December 2026:

- When the Principal applies a batch, students who left the school or the class are skipped, not the whole batch. SUPW Incomplete or a wrong target class still refuses the whole batch.
- A student already placed in a later school year keeps that class. Report cards name the kept class, and never a placement for a skipped student.
- Skipped students who still need a decision, and students added to a class after its batch, stay on "Students waiting for a decision" (Promotions, and a count on the Registrar's dashboard). The list is worked out from the records, so nobody ticks it off.
- The first decision on a batch wins. Transfer and Mark Graduated run once.
- "Set as active" counts students whose SUPW is still Incomplete, as a warning.
- One migration: `outcome`, `skip_reason` and `kept_section_id` on `promotion_batch_items`. Empty on batches applied before it.

**Follow-up (branch approval-overlaps-and-seats):** grade change and transcript decisions, the teacher's cancel and the Registrar's submit work the same way: the first one wins, and the second person sees what happened (`TwoKeyApprovalService`). Preparing a batch warns when a class would go over its seats, with the numbers, and allows it. The owner decided this on 24 December 2026; it isn't a school question. No migration.

**Found then, fixed in the next section:** Transfer and Mark Graduated didn't end the class place, so the student stayed on their class's lists and held a seat.

## Students who leave: the Left status (branch left-status, PR 1 of 2)

Decided by Morgan on 24 December 2026. These are the owner's decisions, not school questions, so they have no L number:

- **Positions:** a student who leaves before a term's last day has no position in that term and doesn't count in "out of" or in the total number in class. Their marks are kept. One who leaves on the last day or later counts.
- **Families who left** keep the fee statements and can acknowledge released reports until the school year ends (PR 2).

Built in PR 1:

- `enrollments.status` has `Left`, and each time away is a row in `student_leavings` (last school day, and a return date for later). PR 2 needs no data change.
- The last school day counts; attendance after it is kept but doesn't count and can't be recorded.
- Terms already locked never change: a grade change or a reopen uses who had left when the term was locked, so a classmate who left since keeps their place in it.
- Before confirming, the Registrar sees the class, the later attendance records and the blank marks. Undo leaving needs a reason. The class's teachers are told both times.
- A term locked while a student was wrongly marked as left keeps them without a position, also after the undo.
- One migration (`2027_09_10_090000`). It changes no existing row. Students marked Transferred or Graduated before it keep an Active place until PR 2's command.

Still to do in PR 2: what families of a student who left see, coming back in the same year, and the command for installs with students marked before this.

**Counting a student again (owner's decisions, 25 December 2026).** The one exception to "terms already locked never change". When a leaving was undone after the lock and the student has no position in that term, the Principal can tick "Count this student again" in a reopen, and the VP approves after seeing what changes. The reopen's class then takes marks from everyone with a stored result in the term, those who left included, and from nobody else.

- The migration `2027_09_30_090000` adds one empty column, `term_reopening_sections.counted_students`.
- Confirmed by the owner on 25 December 2026: a tick in the year's last term also counts the student in the locked year. Before approving, the VP sees the year's total and position changes beside the term's. A tick in another term doesn't change who is counted in the year; the year's marks still follow every term's.
- Known limit: if an earlier term is locked late, after the last one, a student wrongly marked as left in between can be missing from the locked year while having a position in the last term. The tick isn't offered then.

### Undo graduation (25 December 2026)

Decided by the owner. The Principal can undo one student's graduation by a promotion batch, with a required reason, until the next school year becomes active.

- The student is Enrolled again and their place in the class is Active again. Nobody else in the batch changes, and no result changes. The batch keeps the decision, marked `Undone`.
- The student waits for a new batch, with the usual two approvals. The Registrar, the VP and the class teacher get a notice; only the first two see the reason.
- Refused: the class is archived, the student has another class of this or a later year, or was marked as left on their record since.
- It is for the active year's classes. A student of an earlier year's class graduated late comes back through Student List Import or an application.
- While the graduation can be undone, the student isn't listed as missing a last school day because of an old active place: a leaving recorded there would block the undo.

### Applications and coming back (25 December 2026)

Decided by the owner.

- Turning an application into a student refuses an archived class and a full one. A returning student who still holds a place in the class takes no new seat.
- A second click on the same application changes nothing: the application is locked first and checked again.
- "Enrol again" and "Undo leaving" give back one class. With a place this year, a place in a planned later year isn't given back. Its row is deleted if nothing is recorded in it: a row marked `Withdrawn` would keep the student out of that same class at their promotion. The audit entry names the class.
- A student who was promoted and then left has only the later place, so Undo leaving gives that one back.
- As before, a place left active in a year before the active one doesn't count.

## Notes for the next session
- **PR #38 (refusal logging) was merged after 11b** (main 7a03f6b, 2026-11-29), though it was opened before phase 1. Checked against phases 1-11b: no clash, full suite green. Refusals thrown with `new ActionRefused(...)` log nothing; `ActionRefused::unexpected('key', ...)` (actions no page offers) logs one WARNING with the user ID and the key only.
- **Out-of-phase fixes (branch `login-logout-flaky-fixes`):**
  - Logging out with a stale CSRF token signs out and opens the sign-in page instead of "Page expired" (419). Only the logout route; every other form still gets the 419.
  - Issue #33 (the flaky AbsenceCorrectionTest): two test runs at the same time both ran `migrate:fresh` on `yasis_test`, so the first tests of each failed with QueryExceptions. `tests/bootstrap.php` now holds a MySQL named lock for the whole run, and a second run stops with a message.
  - The signed-in redirect loop on `/` and `/login` was already fixed on 2026-11-20 (c7b32e7); two more cases were added to `SignedInRedirectTest`.
  - The Admin dashboard's no-active-year notice now says teachers have no classes without an active year.
- Later phases look rules up by `grade_levels.code` and `subjects.code`, never by id or name. Fee ranges such as "KG to Grade 6" are ranges of `sort_order`, so they cover KG1 and KG2. Grading is not a range: each level points at its scheme (`grade_levels.grading_scheme_id`).
- **Curriculum as an input to later phases:**
  - Only active offerings (`archived_at` null) are counted.
  - `counts_in_result` decides what goes into an average, point total or GPA.
  - `credit_hours` is the GPA weight.
  - A row with `pending_question` set is an unconfirmed default.
  - For Grades 11-12, a student's counted subjects are the compulsory rows plus the row they chose in each slot (`student_electives`).
- **Testing migrations:**
  - Use a throwaway database: run a fresh `migrate --seed`, and test rolling back on it.
  - **Don't copy staging's database to this PC without asking the owner first** (owner's rule, 2026-11-25). If a staging copy seems necessary, explain why and wait for an answer.
- **Phase 3's requirements for phase 4, done in 4a:**
  - Each term is calculated with the rules in force when it was locked: the freeze copies every scheme's settings and both band sets, so neither band edits nor unversioned setting edits reach a frozen term. `GradingSchemeBand::inForceAt()` is not needed for this.
  - Grade 10 is refused while Q6 (or Q19) is flagged.
  - SUPW's Q5 default is applied explicitly.
  - Rounding uses the scheme's mode and decimals, with no floats.
- **The old department grade scale is retired (4b):** everything that read it now reads `ResultService`, and its hard-deleting Admin page is gone. Only the `grade_scale_bands` table, its rows, the `GradeScaleBand` model, `Department::gradeScaleBands()` and its `AuditLog` category remain, for past records.
- **Out of phase:** the Principal and VP dashboards average raw `Grade` scores without any scale; they read neither the old nor the new results.
- **Fixed in phase 8b-2 (found in 8b-1):** the Admin's Data & Backup page showed the heading `Data retention &amp; erasure` with a literal `&amp;`.
- **Treasurer questions:** all of T1 to T11 are answered (see Open questions). Follow-up questions FQ7 and FQ9 are still open.
- **KG-4's locked Term 1 (2026-2027) was frozen before Character Building counted** (accepted, owner 2026-11-28): its First column averages six subjects, the later terms and the Final seven. There is no real school data yet, and the Principal can recalculate a locked term with the current rules (Setup & Controls, with a reason).
- **Old SUPW marks:** SUPW items and marks entered before 9a stay in the gradebook tables but aren't read. Frozen results keep the SUPW score or PASS/FAIL they were frozen with.
- **A late SUPW Complete** can only be entered for the active school year's terms (the gradebook lists those). A Complete for an earlier year would need a manual correction.
- **Old CSV fee tables:** `imported_fee_records` and `import_batches` keep their rows, but nothing reads them since 8b-2. Dropping them can be a later clean-up PR, after a backup.
- **Out of phase (found in phase 7):** the teacher's Dashboard, My Classes and Attendance pages list the teacher's homeroom sections of every school year (`StaffProfile::homeroomSections` has no year filter), so after a year rollover last year's class shows beside this year's. Not fixed; the past-year seeder leaves its sections without a homeroom teacher so the demo isn't affected.
- **Phase 6 and the report card:** the year result is not on the report card (Q3, option B). Phase 7's Statement of Marks is where `ResultService::sectionYear()` is printed.
- **Fixed after phase 5 (PR #47):** removing a gradebook item or a teacher's own category (Grades 11-12) now archives it (`archived_at`) instead of deleting its grades. Archived items and categories count in no mark, keep their grades, and can be restored by the teacher while the term is open; both actions are audited. Locked terms stay read-only. Template categories still can't be archived.
