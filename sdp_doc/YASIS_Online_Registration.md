# YASIS online registration

As of 2026-12-03. Source: the school's `2026-2027 Application Form.docx` (blank form, no personal data) and the read-only check of main at 1abb688.

This file specifies online registration for ISMS: registration periods, a public application form that follows the school's paper form, the office review, turning a granted application into a student, and signing in without an email address. It is built as three PRs (R1, R2, R3). Send a plan before each PR, and every migration needs approval.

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