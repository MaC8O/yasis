# YASIS online registration

As of 2026-12-03. Source: the school's `2026-2027 Application Form.docx` (blank form, no personal data) and the read-only check of main at 1abb688.

This file specifies online registration for ISMS: registration periods, a public application form that follows the school's paper form, the office review, turning a granted application into a student, and signing in without an email address. It was built as three PRs (R1, R2, R3) and is polished in R4 (section 11, three PRs: R4a, R4b, R4c). Send a plan before each PR, and every migration needs approval.

Open questions were sent to the school on 3 December, numbered M1 to M13 in that letter. Each default below is flagged with its M number in `sdp_doc/academic-rules-progress.md`.

---

## 1. What exists today

- No admission or application flow. Nothing in the app represents an applicant.
- The Registrar adds a student on Register Student (`StudentController::store`): student ID, name, photo, date of birth, gender, admission date, department, optional class, and a guardian (existing, new or none). A new guardian needs name, email, relationship and phone, and goes through `UserProvisioningService::provisionAccount` (a Pending account with an emailed setup link).
- Other ways in: the CSV import (`StudentsImport`), the Guardians page, and the Principal's bare Registration page.
- Student fields: one `name`, `date_of_birth`, `gender`, `religious_background` (free text, 60 characters). No Myanmar name, nationality, ethnicity, last school, blood type, denomination, baptism date or NRC.
- Guardians: one user per guardian with a relationship text. No father/mother structure, no occupation, no Viber field. `users.address` and `guardians.phone` / `users.phone` exist.
- Sign-in is by email only. `users.email` is NOT NULL and unique. "Forgot password", invites and admin resets are all keyed by email.
- Mail is `log` locally and on staging.
- Private uploads: the `lesson_plans` and `fee_imports` disks (no URL, content-checked by `LessonPlanFileInspector`, random file names, download only through a controller that checks permission, `nosniff` and `no-store` headers).

---

## 2. The school's form

The paper form is bilingual. The online form keeps the English and Myanmar labels side by side, as on paper. Labels below are copied from the form.

### Header

Yangon Adventist Seminary International School, 34, Natmauk Lane (1) Bahan, Yangon 11201, Myanmar. Phone 09 787 6666 19. Email info@yasis.education. "Application Form (ကျောင်းလျှောက်လွှာပုံစံ)", the academic year, and the date.

Intro line: "Please read the form carefully and ensure to fill all the blanks and get ready for the required documents for admission."

### Part I. Student information (ကျောင်းသူ၊ ကျောင်းသား၏ သတင်းအချက်အလက်များ)

| No. | Field | Notes |
|---|---|---|
| 1.1 | Name of Student (English) | Required |
| 1.2 | ကျောင်းသူ၊ ကျောင်းသားအမည် (မြန်မာဘာသာဖြင့်) | Name in Myanmar script. Required |
| 1.3 | Date of Birth (မွေးသက္ကရာဇ်) | Required |
| 1.4 | Nationality and Ethnicity (နိုင်ငံသားနှင့် လူမျိုး) | Two fields. Ethnicity optional (M12) |
| 1.5 | Gender (လိင်) | Required |
| 1.6a | Last School attended (နောက်ဆုံးတက်ရောက်ခဲ့သည့် ကျောင်း) | Required for new students |
| 1.6b | Last attended date in YAS (if you are old student) | Former students only |
| 1.7 | Blood Type (သွေးအမျိုးအစား) | Optional, with "Don't know" |
| 1.8 | Grade to attend (တက်ရောက်လိုသည့် အတန်း) | Required. Choices are the period's open grades |
| 1.9a | Religion/Church (ကိုးကွယ်ယုံကြည့်သည့်ဘာသာ) | Optional (M12) |
| 1.9b | Denomination (if Christian) | Optional |
| 1.10 | Date of Baptism (if SDA) | Optional |

### Part II. Checklist for admission (ကျောင်းဝင်ခွင့်ရရေး စိစစ်ရန်)

Each item is shown with a tick box ("I will bring this on registration day") and an optional upload (M8). The originals still come to the school on registration day.

| No. | Item | Applies to |
|---|---|---|
| 2.1 | Latest academic report (CPR), original, from the previous school | New students |
| 2.2 | Character recommendation from the previous school (administrator, subject or class teacher) | New students |
| 2.3 | Copy of the birth certificate | KG students |
| 2.4 | Refundable deposit of 20,000 MMK, refunded only on leaving the school with the clearance form | New students. Paid at school, never online |
| 2.5 | Three current passport-size colour photographs | New students |
| 2.6 | Recommendation letter from the church pastor and baptismal or child dedication certificate | If the student's parents are SDA |
| 2.7 | General medical certificate, taken within three months | All |
| 2.8 | Must be able to use online platforms (Viber, Telegram, Zoom) and attend on-campus teaching | All. A tick box only |

### Part III. Agreement by the student (ကျောင်းသား၊ ကျောင်းသူ၏ သဘောတူညီချက်)

Ten statements, each a required tick box. Store the exact wording shown, per period, so a later wording change doesn't change what an earlier applicant agreed to.

- 3.1 I do not indulge in smoking, vaping, chewing pan or tobacco, or in the use of narcotics and alcoholic beverages.
- 3.2 I will uphold Biblical principles of life and conduct.
- 3.3 I will take Christian religious instruction and attend religious meetings.
- 3.4 I understand and agree to study Moral (Value Education) which is incorporated in the curriculum.
- 3.5 I will uphold the dress standards of the school including the non-use of jewelry, rings, make-up, hair dyeing and other eye-catching fashions.
- 3.6 I will abide by the rule that bringing electronic gadgets (smart phone, mobile phone, ear phone, laptop, iPad, tablet, etc.) to school is prohibited.
- 3.7 I will abide by all the rules and regulations of the school and conform to any decision taken by the faculty if I fail to keep any of them.
- 3.8 I understand that attending this school is a privilege, not a right, and will support it by being an excellent student.
- 3.9 I understand that bullying (physical, social media, verbal and harassment, individual or group) is prohibited and is a serious violation of the school code of conduct.
- 3.10 I will study the student handbook (issued by the school) and comply accordingly.

The Myanmar text of each statement is on the paper form. Put both languages in the stored wording. Morgan supplies the Myanmar text from the form if it isn't in the repository.

Signature: the student types their full name. Store the typed name and the date and time. NRC number (if any): optional, encrypted (section 7).

Parents, in the same part:

| No. | Field | Notes |
|---|---|---|
| 3.11 | Name of Father (ဖခင်အမည်) | |
| 3.12 | Father's occupation | |
| 3.13 | Name of Mother (မိခင်အမည်) | |
| 3.14 | Mother's occupation | |
| 3.15 | Father's address | |
| 3.16 | Father's phone/Viber no. | "Phone numbers are expected to be active and working for emergency communication" |
| 3.17 | Father's email address | Optional |
| 3.18 | Mother's address | Can be "same as father's" |
| 3.19 | Mother's phone/Viber no. | |
| 3.20 | Mother's email address | Optional |

The name and phone number of at least one parent or guardian are required (M10). Add an optional "Other guardian" block (name, relationship, phone, email) for a child whose guardian isn't a parent. Mark one contact as the main contact for the school.

### Part IV. Agreement by parent/guardian (မိဘ/အုပ်ထိန်းသူ၏ သဘောတူညီချက်)

The paragraph: "I desire that my child study in this school. Therefore, I understand that my child's admission and continuance in the school depend on his/her adherence to the rules and regulations of the school, and I will cooperate and conform to the decisions taken by the school for any upcoming issue. I agree to pay all the educational and other expenses incurred by my child for the academic year in due dates." Plus the Myanmar text. A required tick box and the parent's typed name as signature, with the date and time.

### Part V. Admission (for office use only) (ရုံးတွင်းသီးသန့်)

Granted / Withheld / Denied, and sign-offs by: Treasurer, Chaplain & Disciplinary, Transportation, VP Academic, Principal, Registrar. Built in R2.

---

## 3. R1: registration periods and the public form

### Registration periods

- The Registrar creates, edits, closes early and archives a period: academic year, opens at, closes at (date and time, Yangon time), the grades open for application, and a note shown at the top of the form. Admin can do the same. Audited.
- Only one period can be open at a time.
- No cron job. The public form checks the period's dates on each request. Before a period, it shows "Registration for <year> opens on <date>". After, "Registration for <year> is closed". If none is planned, "Registration is closed. Please contact the school."
- The agreement wording (Parts III and IV) is stored per period, copied from the previous period when a new one is created.

### Public form

- Address: `/apply`. No account needed. Linked from the login page.
- One page in the order of the paper form, optionally split into steps in the browser, but submitted once. No server-side drafts: an unauthenticated draft would need its own access control. It must work well on a phone, since most parents will use one.
- Validation messages in plain English, with Myanmar labels kept beside each field.
- Submitting gives a reference number, for example `APP-2027-00042` (period year plus a running number), shown on screen with a printable summary.
- If an email was given, send a confirmation with the reference number. On staging the mail is only logged until R3 sets up real mail.
- Duplicate check: the same child name and date of birth in the same period shows a warning to the Registrar, not to the applicant.

### Status page

- `/apply/status`: the applicant enters the reference number and the child's date of birth.
- It shows only the status: Submitted, Under review, Granted, Withheld or Denied, with the date of the last change. Nothing else from the application.
- Rate-limited, so reference numbers can't be guessed.

### Documents

- Optional uploads for checklist items 2.1, 2.2, 2.3, 2.5, 2.6 and 2.7 (M8).
- JPG, PNG or PDF only, checked by content (extend the lesson-plan inspector or add an image/PDF inspector), 5 MB each, at most 10 files per application. Phone photos are often larger than 5 MB, so the form says so clearly, and the page may shrink images in the browser before upload.
- Files are uploaded with the final submit, in the same request, so no half-finished application leaves orphaned files. If the submit fails, nothing is kept.
- A new private disk (`applications`, `storage/app/private/applications`), no URL, random file names under the application's id.
- Download only by staff through a controller that checks permission, with `nosniff` and `no-store`.
- This disk must be included in the staging and production backups, next to lesson-plans and fee-imports.

### The Registrar's applications list

- Per period: filter by grade and status, search by name or reference, count per grade (M9).
- Open an application to see everything, with documents.
- CSV export without the sensitive fields in section 7.
- Read-only for the Principal and the VP.

---

## 4. R2: office review and conversion

### Review

- Status flow: Submitted, then Under review (the Registrar presses "Start review" on the application; opening or viewing it changes nothing, since browsers can prefetch links), then the Principal's decision: Granted, Withheld or Denied. A Withheld application can go back to Under review.
- Sign-offs, one per office box, each with who, when and an optional note:
  - Treasurer, VP Academic, Principal and Registrar sign in the system with their own accounts.
  - Chaplain & Disciplinary and Transportation have no ISMS role. Default: the Registrar ticks these on their behalf and types the name of the person who signed on paper (M7).
- The Principal decides only after the Registrar's sign-off. The other sign-offs are shown as a checklist with a warning if any is missing, not a block.
- Every step is audited with the actor's role.

### Converting a granted application

- The Registrar presses "Create student" on a granted application. The form opens pre-filled from the application: student ID (entered by the Registrar), names, date of birth, gender, grade level, class (optional), admission date.
- Father and mother become guardian records, linked with relationship Father and Mother, plus the other guardian if given. The main contact becomes the primary guardian.
- If a guardian with the same phone number or email already exists (a sibling's parent), offer to link the existing guardian instead of creating a new one. This also matters for the sibling discount.
- Guardian accounts are created as now (Pending). For a guardian without email, the account waits for R3's sign-in by phone, so R2 creates the guardian record and leaves the login for R3 to enable.
- Returning former students (1.6b filled in): before creating anything, search existing student records, including archived and withdrawn ones, by name and date of birth. If one matches, offer to re-enrol that record (same student ID, history kept) instead of creating a duplicate. The Registrar confirms the match.
- The application keeps a link to the student it became, and becomes read-only.

### New student fields

Added to the student record in R2 (the application holds them from R1):

- `name_my` (name in Myanmar script)
- `nationality`, `ethnicity`
- `last_school`
- `blood_type`
- `denomination`, `baptism_date` (alongside the existing `religious_background`)
- `nrc_number` (encrypted)

And on the guardian: `occupation`, `viber` (if different from phone), `address`.

The Registrar's student edit page and the CSV import learn the new fields, so a student added by hand or by import has the same fields as one added by application.

---

## 5. R3: signing in without email, and real mail

### Login by phone number

- Many parents have no email address. Guardians can sign in with their phone number instead (M10).
- `users.email` becomes nullable (still unique when present). Add `users.login_phone`, unique, normalised (digits only, a leading 0 or +95 handled the same way).
- The login form has one field, "Email or phone number". The lookup tries email first, then phone. Lockout and the IP throttle keep working on whichever identifier was used.
- Shared phones: in many families the father and mother give the same number. A phone number can be the login of only one account. When a second guardian has the same number, the Registrar picks which guardian signs in with it, and the other gets their own number or email, or no login. Conversion in R2 must not fail on this: it creates the guardian record and leaves the login to the Registrar.
- Staff keep signing in with email.

### Password reset without email

- "Forgot password" by email stays for anyone with an email.
- For accounts without email: the Registrar (or Admin) presses "Issue reset code" on the guardian's account. The system shows a one-time 8-character code, valid for 24 hours, stored hashed. The Registrar passes it on by phone or Viber.
- The guardian goes to "I have a reset code", enters phone number and code, and sets a new password. The code then stops working.
- Issuing a code is audited. A code can't be issued for a staff account through this path.
- Entering codes is rate-limited per phone number and per IP, and a code is cancelled after 5 wrong tries, so it can't be guessed. Issuing a new code cancels the previous one.

### Notifications

Every feature that emails must skip accounts without an email and keep the in-app notification. The read-only check found three: behavior notices, lesson-plan notices and leave-balance notices, plus password reset and setup invites.

### Real mail

- Staging: a mailbox on Morgan's Hostinger domain (for example noreply@morgan-dev.site), SMTP settings in `.env` only, never in the repository.
- Production: the school's own address (M11). Someone at the school provides the mail settings.
- No personal Gmail account as the sender: Gmail limits daily sending and isn't meant for this.

### As built (R3)

Where the build differs from or adds to the text above:

- **Who signs in by phone:** guardians only, for now. Staff sign in by e-mail only; a phone on a staff account is never looked up. Students sign in by e-mail, and reset codes work for them. Student sign-in by student ID is a likely follow-up, waiting for the school's student list template (the ID format decides whether it could be confused with a phone number).
- **The login field** is labelled "Email or phone number" and keeps the name `email` in the form. Anything with `@` is looked up as an e-mail (case ignored); anything else as a phone login, normalised (digits only, +95 or 95 read as a leading 0).
- **Throttling:** besides the account lockout and the per-IP limit, failed sign-ins are counted per identifier (the e-mail or the normalised number), whether or not an account has it, so the +95 and 0 forms count together.
- **Phone logins are set by the Registrar** on the guardian's page ("Sign-in"): give a guardian without a login one (a phone number and/or an e-mail; the account starts Pending and a reset code is shown at once, no e-mail is sent), or add, change or remove a guardian's phone login (removing is refused when there's no e-mail). A number that is already someone's login is refused, naming the holder with a link to their page; the Registrar changes theirs first.
- **Reset codes** are 8 characters without look-alikes, shown once as `XXXX-XXXX` (no-store, not in the audit entry), and accepted without the dash and in lower case. "I have a reset code" accepts an e-mail as well as a phone number. Every wrong detail (number, code, account) gives the same answer. A code activates a Pending account. Inactive and erased accounts get no code; staff accounts never (refused outright).
- **Mail "set up"** means the mailer is SMTP (or another real transport) with a host, port, user name, password and a from address that isn't the placeholder. Until then nothing with a link is sent anywhere: Register Student, Add guardian, a student's login, conversion, the Admin's reset, Resend invite, the user import and "Forgot password" say "Email isn't set up yet" and point to "Activate" or a reset code. With real mail everything is e-mailed as before.
- **Settings** come from `.env` only: `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_ENCRYPTION` (`ssl` for 465, `tls` for 587), `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME`. The Admin's **Mail test** page shows them (never the user name or password) and sends one test e-mail to an address the Admin types, only when mail is set up (5 a minute, audited with the address masked).
- **Erasure:** the Admin's retention action finds a guardian by login e-mail, by phone (the phone login or the guardian's own phone) or by the record number `G-123` now shown on the Registrar's guardian page. When several guardians match, it lists them and asks for the number. Erasing clears the phone login and cancels open reset codes.

---

## 6. Data model sketch

Names are suggestions. The R1 plan should confirm them and say which tables R2 needs, so R1's design doesn't change later.

- `admission_periods`: academic_year_id, opens_at, closes_at, open_grade_levels (JSON or a pivot), note, agreement_texts (JSON, both languages), status, archived_at.
- `applications`: period id, reference, status, student fields from Part I, sensitive fields (section 7), main_contact, student signature name and signed_at, parent signature name and signed_at, submitted_at, ip hash (not the raw IP), converted_student_id (R2).
- `application_contacts`: application id, role (father, mother, other), name, relationship, occupation, address, phone, viber, email, is_main.
- `application_checklist`: application id, item code (2.1 to 2.8), will_bring (bool).
- `application_documents`: application id, item code, disk path, original name, mime, size, uploaded_at.
- `application_signoffs` (R2): application id, box (treasurer, chaplain, transportation, vp, principal, registrar), signed_by user id, signed_for_name, note, signed_at.
- `application_events`: status changes with who and when, for the status page date and the audit trail.

Nothing is hard-deleted. An application can be archived. A rejected or abandoned application's documents can be removed by the Admin's retention action after a set time, with the application row kept.

---

## 7. Privacy

This form collects the most sensitive data in ISMS, about children.

- Encrypted at rest: NRC number.
- Visible only to the Registrar and the Principal: religion, denomination, baptism date, ethnicity, blood type, NRC. Other staff see the application without them.
- Optional on the form: religion, ethnicity and NRC (M12).
- Nothing from an application is written to `laravel.log`. Validation errors are logged without field values.
- The CSV export leaves the sensitive fields out.
- Tests use invented names and data only.
- The repository is public: no real application, document or form data in it.

### Protection for a public form

- Rate limit by IP on submit, upload and status.
- A hidden honeypot field. A filled honeypot is rejected quietly.
- A server-side limit on request size.
- CSRF as everywhere else.
- Uploads checked by content, never served from a public path.

---

## 8. Defaults for open questions

| M | Question | Default |
|---|---|---|
| M6 | New students only, or everyone re-registers each year? | New students and former students returning. Current students continue through promotion |
| M7 | Who signs Chaplain & Disciplinary and Transportation? | The Registrar ticks them on their behalf and types the signer's name |
| M8 | Upload documents online or bring them? | Uploads optional; originals on registration day |
| M9 | Places per grade and waiting list? | No limit. The list shows the count per grade |
| M10 | Parents without email sign in by phone? | Yes. Email optional; the name and phone of at least one parent or guardian required |
| M11 | Sender address and mail settings? | Staging uses a Hostinger mailbox. Production waits for the school |
| M12 | Religion, ethnicity, NRC required? | Optional |

---

## 9. Tests

All with invented data.

- R1: a period opening and closing by date; the form refused outside a period and for a grade not open; a full submission with every part; agreements required; at least one phone required; the reference number format; the status page showing only the status and refusing a wrong date of birth; rate limits; the honeypot; uploads refused by content, size and count; downloads refused for non-staff; sensitive fields hidden from the VP and missing from the CSV; nothing personal in the log.
- R2: the status flow and who may do each step; sign-offs on behalf with a typed name; conversion creating the student and guardians with every field; linking an existing guardian by phone or email; the application becoming read-only; audit entries.
- R3: login by email and by phone; lockout per identifier; a reset code issued, used once, expired after 24 hours, refused for staff; notifications skipping accounts without email; staff still signing in by email.

---

## 10. Out of scope

- Online payment. The deposit and fees are paid at school.
- SMS or automated Viber messages (both need a paid provider).
- Interviews or entrance tests.
- Re-registration of current students (unless M6 says otherwise).

---

## 11. R4: polishing online registration

Added 2026-12-03 after testing R1 to R3 on staging. R4 changes no rules of the admission process. It makes the form easier for parents and the period easier for the Registrar to control. Send a plan first; any migration needs approval.

### 11.1 Burmese throughout

- A language switch, English / မြန်မာ, at the top of /apply, the receipt, /apply/status and "I have a reset code". The choice is remembered for that visit (session, and a cookie as a convenience).
- Every label, hint, button, validation message, the receipt, the status words and the closed or not-yet-open messages come from Laravel language files (`lang/en/...` and `lang/my/...`), not from the views. The form's own field labels already exist in both languages in section 2; use them.
- Myanmar wording that isn't on the paper form (hints, error messages, buttons) is drafted for the school to proofread. Keep it all in the `my` language files so a correction is one place. Flag it in the progress file as a question for the school.
- Unicode only. Load a Myanmar font that covers the script (for example Noto Sans Myanmar), served from the app itself, not a third-party CDN. Note for the school: phones still set to the old Zawgyi font may show Unicode text wrongly.
- The agreements already have both languages per period. In Myanmar mode, the Myanmar text is shown first.

### 11.2 Easier to fill in

- Steps with a progress bar: Student, Parents and guardian, Documents, Agreements, Review. A parent can open any step at any time (Next, Back, Enter in a text box, or the step bar), whatever is filled in; everything typed is kept. Each of the first four steps shows its state in the step bar: not started, done, or the number of items still to complete. The only hard check is at the end: Submit (on the Review step) is off until every field the server requires is complete and valid, and under it a list of what is missing, by step, each item a link to its field. Still one submit at the end (no server drafts, section 3).
- A Review step that shows everything entered, with an Edit link per section, before Submit.
- Conditional fields:
  - 1.6b "Last attended date in YAS" only for a returning student; 1.6a "Last school" only for a new one.
  - 1.9b Denomination only when the religion is Christian; 1.10 Baptism date only when the religion is SDA (Seventh-day Adventist).
  - Checklist 2.3 birth certificate only for KG1 and KG2; 2.4 deposit and 2.5 photos only for new students; 2.6 pastor's letter only when a parent is SDA.
  - Mother's address "same as father's" ticked by default.
- Date of birth as three drop-downs (day, month name, year), day first, in both languages. Not the browser's date box, which shows mm/dd/yyyy. The same on the status page.
- Phone fields with a hint ("09 …") and the same normalising as sign-in, so "+95 9…" and "09…" are both accepted.
- A draft kept in the parent's own browser (localStorage), restored if the page is reloaded or the connection drops, with a "Start again" button that clears it. The NRC number and uploaded files are never stored there. Reads and writes wrapped so the form still works when storage is blocked.
- Required fields clearly marked, a format problem (phone, e-mail, date, file type or size) shown next to the field when the parent leaves it (it never stops them moving on), large touch targets, and a check at 390px for every step.

### 11.3 Agreement wording as full CRUD

- An "Agreement wording" page per period for the Registrar (and Admin): add, edit, reorder and remove the student statements (Part III) and edit the parent paragraph (Part IV), each in English and Myanmar, with a preview in both languages.
- `**bold**` stays the only formatting allowed (section 4 rule, R2 test).
- A new period copies the wording of the previous one, as now.
- Applications keep their own copy of the wording they agreed to (R1), so editing never changes a submitted application. The page says so.
- Every change is audited.

### 11.4 A flexible school year

- The period form's school year list shows existing years plus "Create the next school year". That opens a small form for the year's name (for example 2027-2028) and start and end dates, and creates it as a planned year: not active, no terms required. Activating it stays the Admin's job on the Academic Year page, as now.
- Check first how academic years are stored (status, active flag) and say in the plan how a planned year is kept out of every "current year" lookup.
- Audited.

### 11.5 Opening and closing at a glance

- On the periods page and the period's page, buttons for the current state:
  - Planned: "Open now" (opens_at becomes now) and "Edit dates".
  - Open: "Close now" (records the early close) and "Extend to …" (a new closing date).
  - Closed: "Reopen until …" (needs a closing date in the future).
- A clear state label with times in Yangon time: "Opens in 2 hours (3 Dec, 6:00 PM)", "Open, closes in 5 days (12 Dec, 6:00 PM)", "Closed early on …".
- The Registrar's dashboard shows the open period, its closing time and the number of applications waiting for review.
- All times are entered and shown in Yangon time (Asia/Yangon), with the zone written beside every time field, since staff may be in other time zones.
- Each action is audited. The rule "only one open period at a time" still holds.

### 11.6 Small fixes

- /apply/status: the error box heading says "The application was not sent. Please fix the following item:", which belongs to the application form. On the status page it should say "We couldn't find that application." with the existing message below.
- The Registrar's Documents page has two forms with identical field names. Give each its own names or ids.

### 11.7 Tests and checks

- Tests: language switching and the `my` files covering every key used by the public pages (a test that no key is missing); conditional fields validated only when shown; the day-month-year date; phone normalising; the agreement editor (add, reorder, remove, bold only, an application's own copy unchanged); creating a planned year that no "current year" lookup picks up; each open and close action with its audit entry and the one-open-period rule; the two small fixes.
- Browser check on a fresh yasis_check seed, at 390px and 1280px: the whole form in Myanmar and in English, a reload in the middle restoring the draft, the review step, each open and close button, creating the next school year, and the agreement editor.

### As built (R4a: the form and language)

Where the build differs from or adds to the text above:

- **Language:** `?lang=my` or `?lang=en` on /apply, the receipt, /apply/status or /reset-code switches the language (the `SetPublicLocale` middleware, on those routes only). It is kept in the session and in a 90-day cookie. Staff pages and the sign-in page stay in English. The words are in `lang/en/apply.php`, `lang/en/reset_code.php` and their `lang/my` copies, plus `lang/my/validation.php` for Laravel's own rule messages (any rule not listed falls back to English). Paper-form labels (numbered 1.x to 3.x, part titles) show the other language underneath, as on paper.
- **Myanmar drafts:** every Myanmar text that isn't on the paper form, and the checklist items, are drafts listed for the school to proofread. Dates in Myanmar use Myanmar month names with Western digits ("1 မေ 2016", "ညနေ 5:49"); the digits are a question for the school.
- **Font:** Noto Sans Myanmar (SIL OFL 1.1, the `@fontsource/noto-sans-myanmar` package), built into `public/build`. Only the Myanmar range is declared, so a browser downloads it only for a page with Myanmar text.
- **Changing the language mid-form** reloads the page. The browser draft brings the typed text back; when files, private details, ticks or signatures would be lost, the page says so first and asks.
- **Steps:** Student, Parents and guardian, Documents, Agreements, Review, with a progress bar. Enter in a text box moves on instead of sending. (Free movement between steps replaces the original "forward only through complete steps": see "As built (free steps)" below.)
- **Conditional fields** are hidden and disabled (not sent) in the browser, and the server ignores them when they don't apply: the last school only for a new student, the date in YAS only for a former student, the denomination only when the religion is Christian, the baptism date only for the Seventh-day Adventist denomination, checklist 2.3 (and its upload) only for KG1 and KG2, 2.4 and 2.5 (and the photo upload) only for a new student. 2.6 is always shown with its condition in the label. "Same as the father's address" is ticked by default.
- **Religion and denomination** are now choices: Christian, Buddhist, Muslim, Hindu or Other (with a text box), and for a Christian family Seventh-day Adventist or another church (with a text box). The stored value is the English choice or the typed text, as before.
- **Dates** (date of birth on the form and the status page, and the baptism date) are three drop-downs, day first, the month as a word; a date that doesn't exist (31 February) is refused with its own message.
- **Phone numbers** are accepted as `09…` or `+95 9…`, with spaces, dashes or brackets, and kept in one form (`09400111222`). A number from another country keeps its `+` (`+66812345678`). Anything else is refused.
- **The browser draft** (localStorage, key `yasis-apply-draft:<period id>`) is saved as the parent types and restored on reload unless the server has just sent the form back with its own values. It never holds the NRC number, ethnicity, blood type, religion, denomination, baptism date, the agreement ticks, the signatures or files. It expires after 7 days, "Start again" clears it, and the receipt page clears it after a successful submit.
- **Errors** are shown beside each field, in the page's language; server errors are shown the same way. (The boxes at the top of each step went with free steps, below.)
- **Status page:** its error box now says "We couldn't find that application." The status words are translated; `data-status-value` keeps the English value.

### As built (free steps)

Parents can move between all five steps in any order; the only hard check is at submission.

- **Moving:** Next, Back, Enter in a text box (steps 1-4) and the step bar always move, whatever is filled in. The step bar items are buttons with `aria-current` on the open step.
- **State of a step** (steps 1-4), in the button's text and colour and `data-step-state`: *Not started* (nothing typed or chosen apart from the page's presets: nationality Myanmar, main contact father, mother's address same as the father's), *Done*, or *N to complete*. It updates as the parent types.
- **What counts:** only what the server requires, checked with the browser's own rules plus the form's extra ones (a phone, a date that exists, at least one parent with name and phone, the main contact's name and phone, the other guardian's relationship, the 2.8 tick, every agreement tick, both signatures, at most 10 files). Conditional fields count only when shown. Optional parts (denomination, baptism date, documents, the second parent) never block Submit.
- **Format checks** (phone, e-mail, a date that doesn't exist or is not in the past) appear beside the field when the parent leaves it. They never block moving. An empty required field gets no message there; it is listed under Submit instead.
- **Submit** is disabled on step 5 until nothing is missing, with a line under it saying why (`aria-describedby`). The list under it is a polite live region, grouped by step. A step the parent never opened still lists its required fields. Each item opens its step and focuses the field. Enter on step 5 and a script's `requestSubmit()` do nothing while it is off. Once the POST starts the button is disabled again, so a double click sends one request.
- **The server still checks everything** (`PublicApplicationController::validated()`, no change to the rules). A refused submission returns to the form at the first step with an error; each error key maps to its step (`ApplicationForm::stepOf`); the step bar shows the counts and the list under Submit shows the server's messages until the parent changes that field. A message that belongs to no field (the agreement wording changed) shows as a note and does not block Submit. Everything typed is kept except files and the NRC number (R4a); the notice names both ("attach the files again", "type the NRC number again").
- **The draft** is unchanged: it keeps typed text only (no NRC, signatures, agreement ticks, section 7 fields or files), expires after 7 days, and the parent returns to the step they were on (at most step 4).
- New words are in `lang/en/apply.php` and `lang/my/apply.php` (the `js` array and `errors.reattach_nrc*`); the Myanmar ones are drafts for the school to proofread.

### As built (R4b: period controls and a planned year)

- **One migration**, `2027_03_01_090000_add_dates_to_academic_years`: `starts_on` and `ends_on` (date, nullable) on `academic_years`. Existing years keep both empty; their dates still come from their terms. Rolling back is refused while a year has dates but no terms.
- **A planned year** is a year that isn't active and hasn't begun: its `starts_on` is in the future, or none of its terms has started. `AcademicYear::planned()` / `notPlanned()`. Every "current year" lookup uses `is_active`, so none of them picks up a planned year.
- **Create the next school year** is a small form under the period form (name suggested from the latest year, start, end). It creates the year not active and without terms, audited as "Created planned school year", and returns to the period form with the year chosen. Adding its terms and activating it stay the Admin's job on Academic Year.
- **Where a planned year shows,** marked "(planned)": the fee schedule, the Admin's and the Registrar's calendar, registration periods, Classes and Sections (including "copy classes from the previous year") and teaching assignments. **Where it doesn't:** results review (active year only) and the Statement of Marks year list on the Documents page; a posted planned-year id is refused too.
- **Guards:** TeacherScope counts only the active year, so a teacher assigned to a planned-year class gets no access to it until the year is activated. A granted application for a planned year can be converted into that year's class; the student is then "Enrolled" but is left out of current-year counts and lists (`Student::currentlyEnrolled()`: Registrar and Principal dashboards, the Students page count, the Board report, the Sections "not placed" list). Attendance and gradebooks are by active-year class, so the student isn't there either. Meanwhile the guardian sees the child on their pages with nothing recorded yet (no attendance, grades or fee records); the student has no login yet. Once the Admin activates the year, the student counts as a current student.
- **Opening and closing at a glance:** on the periods list and the period's page. Planned: Open now (opening becomes this second) and Edit dates. Open: Close now and Extend to …. Closed: Reopen until … (a future time). State labels in Yangon time: "Opens in 4 weeks (2 Jan, 9:13 PM)", "Open, closes in 2 months (1 Feb, 9:21 PM)", "Closed early on 3 Dec, 8:51 PM". "(Asia/Yangon)" beside every time field. Each action is audited ("Opened registration period now", "Extended registration period", "Reopened registration period"), and the one-open-period rule is checked for each.
- **Registrar dashboard:** an "Online registration" card with the open period (or the next planned one), its closing time and the number of applications waiting (Submitted or Under review).
- **Documents page (11.6):** the document form's fields are `document_student_id` and `document_type`; the Statement of Marks form keeps `student_id_number`.

### As built (R4c: the agreement wording editor)

- **No migration.** The wording stays in `admission_periods.agreement_texts` (JSON), as in R1.
- **The page:** "Agreement wording" on each period's row and on the period's edit page (`/admissions/periods/{id}/wording`), for the Registrar and the Admin. Archived periods have none.
  - Part III statements can be added (up to 30), edited, moved up or down, and removed (at least one stays). Each has English (required) and Myanmar (optional).
  - Part IV is the parent's paragraph, in English (required) and Myanmar (optional).
  - A preview with English and မြန်မာ tabs shows the wording as the public form does. In Myanmar the Myanmar text comes first. It updates as you type.
  - Nothing is saved until "Save wording". "Undo unsaved changes" reloads the saved wording.
- **The period form** no longer edits the wording; it links to the page. A new period still starts with the latest period's wording.
- **`AgreementWordingService`** checks the JSON:
  - It trims, keeps line breaks, and numbers the statements 3.1, 3.2 … in the order sent.
  - It checks the limits: 1 to 30 statements; English 1000 characters and Myanmar 2000 for a statement; 3000 and 5000 for Part IV.
  - Each problem is named by statement and language, for example "Statement 3.10 (Myanmar): a ** has no partner."
  - After a refused save, the page shows what was typed.
- **Formatting:** `**bold**` is the only formatting. A `**` without its partner and any tag such as `<b>` or `<script>` are refused. A comparison such as "age < 5" is plain text. Display still escapes everything (`ApplicationForm::emphasis()`), and the preview does the same.
- **Applications keep their own copy** of the wording they agreed to, so a change never alters an application already sent. The page says so and gives the count.
- **Saving while a parent has the form open:** that parent is asked to read the new wording and tick again, through the wording check from R1.
- **Audit:** each save is logged as "Changed agreement wording", with the statement count before and after, the statements changed and removed, whether Part IV changed, and both versions in full. Saving without changes is refused with "Nothing was changed."
