# YASIS school answers, round 3 (decisions of 9 December 2026)

As of 2026-12-09. The school answered the open points from the 3 December letter, and the owner agreed each decision below. L numbers are the question numbers of the 2 December letter ([YASIS_School_Answers_2.md](YASIS_School_Answers_2.md)); T numbers are the Treasurer's.

Privacy: the school also sent its real student list (`Student_List.xlsx`). It stays on the owner's PC only, outside the repository. It is never committed, uploaded or copied to staging, and only counts and column patterns are written down. The importer is built and tested against a synthetic workbook with the same layout.

## Answers at a glance

| Point | Answer | Effect on what's built |
|---|---|---|
| L6, DHSC eligibility | A Grade 10 student may sit the DHSC with at least 40% in every subject of the term results. Read as the term average per subject, which is the subject's year mark. | Already built that way: every counted subject's year mark (the average of its four term marks) at least 40 (`report_rules.dhsc_eligibility_min_mark`). The L6 flag is cleared. |
| L6, Grade 10 Final column | The DHSC result from MYUM. | Change (PR 4): the Final column of the Grade 10 card shows MYUM's mark per subject; the G.P.A row shows the DHSC total and its class; Position is blank. Until the result is entered, the column is blank with a note. Eligibility and the promotion recommendation don't change. |
| L2, double periods | Allowed: the same subject can be taught twice in one day for a class. | No timetable exists, so nothing refuses them today. Subject attendance (L2, still to build) must allow more than one record per class, subject and day. No timetable is built. |
| T12, Student Control code | Each student keeps one Sun account code for their whole time at the school. | No change: the control account setting stays empty, and the reused-code warning stays on. |
| L18, leave year | The school year, not the calendar year. | Change (PR 3): a leave year runs from one school year's start date to the day before the next school year starts, so leave in April and May counts toward the year that just ended. Balances (Personal 5, Sick 5) start again each school year. Existing leave keeps its days and is counted in the right leave year. |
| Online registration | Not used yet. Keep the code. | Change (PR 2): a switch on Setup & Controls, owned by the Principal, off by default. Off hides the Admissions menus and pages for every role, answers 404 on the staff admission addresses, and shows "Online registration is not available" at `/apply` and `/apply/status`. Periods, applications and code are kept. Adding a single student by hand stays. |
| How students come into ISMS | The student list import, then photos uploaded afterwards. | New (PR 8 and PR 9). |
| Student IDs | A letter and three digits (for example A050). The ID never changes from first enrolment to Grade 12, and a student who leaves and returns keeps it. Students sign in with it. | Change (PR 5): IDs unique for good, stored exactly as written, never reused (an erased record keeps its ID reserved), matched without regard to case. A different format is warned about, not refused. Sign-in with the ID and a password the Registrar issues, changed at first sign-in. |
| Classes | A grade is split into classes (10-A, 10-B) only when it is large. The school's list gives only the grade. | The Registrar chooses the class per sheet in the import (PR 8) and moves students between classes of the same grade on a placement page (PR 6). |
| "Parent Name" and "Occupation" columns | Father first, mother second, separated by "/". | Read that way by the importer (PR 8). |

## Build order

One branch and one PR each, the owner reviews each before the next starts: 1 (these docs), 2 (registration switch), 4 (Grade 10 Final column), 5 (student IDs and sign-in), 3 (leave year), 6 (class placement), 8 (student list import), 9 (student photos).

- **PR 6, class placement:** moves students between classes of the same grade and year, with filters, select some or all, and the class counts. A move is allowed only while the student has no attendance, marks or SUPW record in their current class that year; otherwise it is refused, naming the reason. Roster queries stay as they are.
- **PR 3, leave year:** staging's school years get their start and end dates first (as data, through the app or a reviewed seeder). The recount prints a dry run (how many balances change, from which leave year to which) and stops if a leave request falls outside every school year.
- **PR 9, photos:** students may see their own photo. The bulk upload takes a zip, with limits: images only (checked by content), no folders or nested zips, a maximum file count and unpacked size, and names that can't leave the target folder.

## Future works

- **Dated class moves in the middle of a year.** Moving a student after attendance, marks or SUPW exist in their class would need an effective date, the old records kept with the old class, and every class list and result made aware of the dates. Marks belong to each class's own gradebook, so a move inside a term would split that term's marks across two classes. Not built; PR 6 refuses such a move instead.
- **Myanmar for the signed-in portals.** The public pages (online registration, Forgot password) have English and Myanmar; the signed-in pages for students, guardians and staff are English only. Decided by the owner on 10 December, with the student and guardian Attendance page (PR C): no language switch in the portals for now.
- **A timetable** (days and periods). Not needed for now; double periods are allowed whenever one is built.
- **Payroll (L17).** Moved to Future Works by the owner on 10 December. What the school told us, for when it is built:
  - **The template:** the school's monthly "Payroll Report for <month year>" per employee (blank template `Payroll Report for 2026-27.pdf`, described in [YASIS_School_Answers_2.md](YASIS_School_Answers_2.md#payroll-l17)): the school header, the name, Credit (Employee salary, Cost of Living Allowance, Responsibility Allowance, Internet; Total Credit), Deduction (Total Deduction), Net Cash = Total Credit minus Total Deduction, Prepared by (HR) and Approved by (Treasurer) with signature lines. No tax, social security or leave deduction.
  - **Who sees salaries:** only HR, the Treasurer and the staff member themselves.
  - **The Rice Loan is removed:** it is no longer a deduction, so no loan amount or balance is kept.
  - The first version would be records plus arithmetic: standing amounts per staff member, a monthly run HR can edit, the Treasurer's approval, and the payslip printed in this layout.

### From the usability review of 10 December 2026

Large and medium findings not in the two fix PRs (#107 and the consistency PR), and parts of small ones that were left out:

- **Phone card layouts for the admin tables (ALL-1, ADM-4).** Users, Guardians, Students, Audit log and HR Staff as stacked cards on a phone, as Report Card and DHSC already are. For now every wide table says "Scroll sideways for more columns".
- **Help by role (ALL-5).** Open Help at the reader's own section, the others folded, a search box and 44 px links. Splitting it into pages is a larger option.
- **Teacher Assignment redesign (REG-9).** A "subjects without a teacher" filter and a per-class editor. Each class now folds, and classes with a subject still to assign are open.
- **One name for each subject (ALL-3).** The curriculum says "Moral/Values Education", "Social Study" and "MAPE (Music, Art and PE)"; gradebook and cards say "MORAL/VALUES EDU", "SOCIAL STUDY", "PE" and "MUSIC". Needs the school to choose the names. The DHSC page now has a key for the short codes.
- **"Class" and "section", "parent" and "guardian" in running text (ALL-3).** Menu labels and page titles now match and "Sections" reads "Classes"; the wording inside about 20 pages still says "section", and staff pages mix "parent" and "guardian".
- **Question codes on "Waiting on the school" badges.** The codes (L18, FQ4 …) are now a tooltip on Leave Settings, Report Card Rules and Fee Categories; the Curriculum, Gradebook Template and Fee Schedule notes still list them "in the rules file" for whoever answers the school's questions. Remove them once every question is answered.
- **A confirmation for "Release term results" (LEAD-1 follow-up).** Locking now has its own section and confirmation; releasing results is still a tickbox in Governance controls.

Small findings that would change behaviour, left for the owner's decision:

- **LEAD-4:** an optional reason when the Principal returns a promotion batch or transcript, shown to the VP or Registrar.
- **HR-2:** an optional reason when HR rejects leave, shown to the staff member. (The balance beside each request is done.)
- **REG-4:** a "Continue checking …xlsx / Discard" bar when a Student List Import preview is waiting. (The CSV importer is renamed.)
- **TCH-5:** count only days up to today in "Days recorded", so an approved future leave day isn't counted yet. (The empty-state line is done.)
- **ADM-2:** Data Retention on its own page (or under Data & Backup), and the sign-ins page listing who is waiting. (Data Retention is folded at the end of Users for now.)
