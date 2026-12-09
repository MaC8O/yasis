# YASIS school answers, round 2 (letter of 2 December 2026)
 
As of 2026-12-03. Sources: `Answer for Morgan.docx` (VP, L1-L10 and L17-L19), `Question Answered.pdf` (Treasurer, L11-L16), `Tuition Discount Schemes 2026-2027 Update.pdf`, `Payroll Report for 2026-27.pdf` (blank template) and `G-1 format sample.docx` (the Treasurer's statement of account).
 
L numbers are the question numbers in the 2 December letter. The mapping to the older FQ and Q flags is in `sdp_doc/academic-rules-progress.md`.
 
Privacy: `G-1 format sample.docx` holds real statements for 74 Grade 1 students (names, codes, payments, balances). Only its layout is described here. The file itself never goes into the repository, the scratchpad or staging. The payroll template is blank apart from the names of the preparer (HR) and approver (Treasurer).
 
## Answers at a glance
 
| L | Question | Answer | Effect on what's built |
|---|---|---|---|
| L1 | Excused absence counts as absence | Yes | Confirms the default. Clear FQ1 |
| L2 | Attendance per lesson or once a day | Every class, not once a day | New work: subject attendance (see below) |
| L3 | SUPW Incomplete at promotion | Not promoted until complete; result shown as Incomplete | Change: a third outcome, "Incomplete", that holds promotion. Not "Retain" |
| L4 | Grade 10 Computer | No Computer subject in Grade 10 | Remove Computer from the Grade 10 curriculum. Clear FQ4 |
| L5 | What the MYUM Grade 10 result contains | Marks per subject, letters, points and class | Registrar enters marks per subject; letters, points, total and class follow from the Grade 10 scheme |
| L6 | DHSC eligibility rule; Grade 10 Final column | Not answered (the question is highlighted but has no answer) | Ask again. Keep the defaults flagged. **Answered 9 December** ([round 3](YASIS_School_Answers_3.md)) |
| L7 | Position for students who fail | Shown as "Fail" | Change: failed students get "Fail" in the Position row and aren't ranked. Top three ignores them |
| L8 | PE on the Grade 5-9 statement and average | Yes | Check PE is listed on the 5-9 Statement of Marks and counted. Clear Q21/L8 |
| L9 | Registrar check: block or warn | Results not released until the Registrar has verified | Set registrar_review = require. Clear L9 |
| L10 | Ties in the top three | Yes, show everyone tied | Confirms 10b. Clear L10 |
| L11 | Pre KG and KG1; KG1 tuition | Pre KG is KG1. KG to Grade 4 is 2,400,000 Ks | Confirms the seeded 2,400,000. Clear FQ5. There is no Nursery level |
| L12 | Instalment amounts | Table attached (below) | Replace the equal split with the school's amounts. Clear FQ6 |
| L13 | Families see discounts and allowances | Yes | Confirms 8b-2. Clear FQ7 |
| L14 | Hold report cards for owing fees | Only warn the Registrar | Confirms the default. Clear FQ8 |
| L15 | Account codes reused | No, a code is not given to a new student | Reverses T3. See "Account codes" below |
| L16 | Fee statement format | The Sun "Statement of Account" (sample) | Adapt the family statement layout (below) |
| L17 | Salary sheet | Blank monthly payroll report (below) | New work: payroll, smaller than feared |
| L18 | Leave entitlements and leave year | Five days sick leave, five days personal leave. Leave year not answered | Change the defaults: Sick 5, Personal 5. "Annual" becomes "Personal". Keep L18 open for the leave year. **Leave year answered 9 December: the school year** ([round 3](YASIS_School_Answers_3.md)) |
| L19 | Logins for non-teaching staff | HR prints their documents | Confirms no logins. Clear L19 |
 
Not sent: the student list template. The G-1 file is a fee statement, not a student list, so the student import still waits for it. (The school sent its student list on 9 December; see [round 3](YASIS_School_Answers_3.md).)
 
## Instalments for 2026-2027 (L12)
 
The first payment, on registration day in June, includes the yearly fee. The refundable deposit (20,000 Ks, new students only) is separate.
 
| Grades | 1st (June, incl. yearly fee) | 2nd (August) | 3rd (October) | 4th (January) | Tuition for the year |
|---|---|---|---|---|---|
| KG to Grade 4 | 490,000 | 720,000 | 720,000 | 720,000 | 2,400,000 |
| Grades 5 and 6 | 505,000 | 765,000 | 765,000 | 765,000 | 2,550,000 |
| Grades 7 and 8 | 555,000 | 765,000 | 765,000 | 765,000 | 2,550,000 |
| Grade 10 | 550,000 | 750,000 | 750,000 | 750,000 | 2,500,000 |
| Grades 9, 11 and 12 | 560,000 | 780,000 | 780,000 | 780,000 | 2,600,000 |
 
Worked out, the first payment is the yearly fee plus one month of tuition, and each later payment is three months of tuition (tuition is charged as ten months):
 
| Grades | Yearly fee | Tuition in 1st | Tuition in 2nd to 4th | Check |
|---|---|---|---|---|
| KG to Grade 4 | 250,000 | 240,000 | 720,000 each | 240,000 + 3 x 720,000 = 2,400,000 |
| Grades 5 and 6 | 250,000 | 255,000 | 765,000 each | 2,550,000 |
| Grades 7 and 8 | 300,000 | 255,000 | 765,000 each | 2,550,000 |
| Grade 10 | 300,000 | 250,000 | 750,000 each | 2,500,000 |
| Grades 9, 11 and 12 | 300,000 | 260,000 | 780,000 each | 2,600,000 |
 
The sheet prints KG to Grade 4's yearly tuition as "2,40,000.00", a typing slip for 2,400,000. Every row adds up, so the table is consistent with the final fee sheet. The Grade 1 statements match it too: tuition is charged as 240,000 for June, then 720,000 for July to September and 720,000 for October to December.
 
The schedule stores tuition instalments, so the instalment amounts are 240,000 / 720,000 / 720,000 / 720,000 for KG to Grade 4, and so on. The card can show the first payment as "490,000 (yearly fee 250,000 + tuition 240,000)".
 
## The fee statement format (L16)
 
The Treasurer gives parents Sun's "Statement of Account", one per student:
 
- Header: STATEMENT OF ACCOUNT, statement date, page, account code, account name. The name carries the grade in brackets, for example "(G-1)", written inconsistently as "(G-1)", "(G1)" or "(G-2)".
- Columns: Date, Reference (for example CR-007, JV-270301), Description, Debits, Credits.
- First row: "BALANCE BROUGHT FORWARD" dated 1 April (the financial year start), with the opening balance.
- Last line: "Account Balance as of <date>", with "Cr" after credit balances.
- No running balance column.
For ISMS: follow this layout on the family Fees page and PDF, with the school's headings (Date, Reference, Description, Debit, Credit), the brought-forward row and "Balance as of". Keeping the running Balance column from 10a is still useful, since the school asked for "debit, credit and balance"; it is an extra column, not a change to their format. Families see the typed date and the reference, as on the Treasurer's statement.
 
## Account codes (L15) and two things the sample shows
 
1. Codes are not reused. The year-ranged links from 8b-2 do no harm and can stay. But the "possible reused code" hold now does more harm than good: account names carry the grade, so every student's printed name changes each year ("(G-1)" to "(G-2)"), and every linked account would be held until the Treasurer confirmed it. Two changes: strip a trailing grade tag ("(G-1)", "(G1)", "(Grade 1)") before comparing names, and turn the hold into a warning only by default (a setting), since codes aren't reused.
2. The control account code has changed. In the 2019-2021 files, 1000285005 was "Student Control". In the 2026-2027 sample, 1000285005 is a Grade 1 student, and the Grade 1 codes run from 1000285005 to 1000285277. The control account code is already a setting, but its default is now wrong, and if left as is, a real student would be treated as the control account. Ask the Treasurer for the current Student Control code. Until then, the importer should refuse to treat an account as the control account if it isn't named like one.
## Payroll (L17)
 
The school's monthly "Payroll Report" for each employee:
 
- Header: school name, address, phone, website, logo, "PAYROLL REPORT FOR <month year>".
- Name.
- Credit: Employee salary, Cost of Living Allowance, Resp(onsibility) Allowance, Internet. Total Credit.
- Deduction: Rice Loan. Total Deduction.
- Net Cash = Total Credit minus Total Deduction.
- Prepared by (HR) and Approved by (Treasurer), with signature lines.
There is no tax, social security or leave deduction on the sheet. So the first version is records plus arithmetic: HR keeps each staff member's standing amounts, runs a month (copying the standing amounts, editable for that month), the Treasurer approves, and the payslip prints in this layout. Staff with a login see their own payslips. HR prints the rest (L19).
 
Open points for the school: who may see salaries besides HR, the Treasurer and the staff member; whether the Rice Loan is a fixed monthly amount and whether its outstanding balance should be tracked; whether other allowances or deductions appear in other months.
 
## Subject attendance (L2)
 
Attendance is taken in every class. The school's two rules then split cleanly:
 
- Classroom attendance (the 10% mark and the 10%-per-subject exam rule) comes from each subject's own attendance.
- School attendance (the 80% rule) stays on the daily attendance.
Suggested design: the subject teacher takes attendance for their class and subject on each day it meets, pre-filled from that day's daily attendance (a student absent all day is pre-marked absent), so a normal lesson is one tap. The late and excused rules apply per subject. The `subject_attendance_source` setting from 9b switches to `subject`. Open point: can a subject meet more than once a day for the same class (double periods)? Default: one record per class, subject and day. **Answered 9 December: double periods are allowed**, so subject attendance needs more than one record per class, subject and day (for example a period number or the lesson's time).
 
## Questions still to ask
 
1. *(Answered 9 December, round 3.)* L6: for the DHSC, is the rule at least 40% in every subject of the school's term results? What should the Grade 10 card's Final column show: the four-term average, or the MYUM result once it arrives?
2. *(Answered 9 December as T12: the setting stays empty; each student keeps one code.)* What is the current Student Control account code in Sun?
3. *(Answered 9 December: the school year.)* Does the leave year follow the calendar year or the school year?
4. Payroll: who can see salaries; is the Rice Loan a fixed monthly amount, and should its balance be tracked?
5. *(Answered 9 December: yes.)* Can a subject meet twice in one day for the same class (double periods)?
6. *(The school's list arrived 9 December.)* The student list template, still to come.
7. The session date (9 or 10 December).
 