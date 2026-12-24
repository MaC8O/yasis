# ISMS operations manual

This manual is for the school's system administrator (the Admin, IT and Media). It covers installing ISMS, putting it on shared hosting, the user roles, and the daily jobs: backups, a new school year, reset codes, mail, logs, the audit check and updates. For how the code works, see the [program documentation](program-documentation.md). For using the system, see the [user manual](user-manual.md).

Values in angle brackets, such as `<database-password>`, are placeholders. Never put real passwords, server addresses or student data in this repository.

## Requirements

| Item | Version |
|---|---|
| PHP | 8.2 or later (8.3 is used), with `pdo_mysql` and the extensions the packages need: `mbstring`, `openssl`, `fileinfo`, `dom`, `xml`, `gd`, `zip`, `iconv`, `ctype` and `tokenizer` (most PHP installations have them) |
| Database | MariaDB 10.4 or later, or MySQL 8 (see "MariaDB 10.3 and 10.4" below) |
| Composer | 2.x, to install the PHP packages |
| Node.js and npm | Node 20 or later, only to build the page styles and scripts |
| Web server | Apache (with `.htaccess`) or Nginx, serving the `public` folder |
| Disk | About 1 GB for the code and packages, plus room for uploads and backups |

## Installing on a local machine

These steps make a working copy on a PC, for example with XAMPP.

1. Get the code and install the packages:

   ```bash
   git clone <repository-url> isms
   cd isms
   composer install
   npm install
   npm run build
   ```

2. Create the settings file and its key:

   ```bash
   cp .env.example .env
   php artisan key:generate
   ```

3. Create an empty database (for example `isms`, character set `utf8mb4`) and put its details in `.env`:

   ```ini
   APP_URL=http://localhost:8000
   DB_CONNECTION=mysql
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_DATABASE=isms
   DB_USERNAME=<database-user>
   DB_PASSWORD='<database-password>'
   ```

   Put the password in single quotes. Without quotes or inside double quotes, Laravel replaces `${NAME}` with the value of another setting, so a password containing `${` would be read wrongly. Inside single quotes every character is read exactly as written, so single quotes are the safe choice for any password.

4. Build the tables. This also adds the subjects, grade levels and default settings the system needs:

   ```bash
   php artisan migrate
   php artisan storage:link
   ```

5. Choose one of the two:

   - **Demo copy** (invented students, staff and fees, for trying the system): `php artisan db:seed`. Every demo account gets a demo password. Never do this on a server used by the school.
   - **Real use** (an empty system): create the nine roles, then your own Admin account:

     ```bash
     php artisan tinker --execute="foreach (['admin','principal','vp_academic','registrar','teacher','treasurer','hr_office','guardian','student'] as \$r) { Spatie\Permission\Models\Role::findOrCreate(\$r, 'web'); } App\Support\BehaviorPermissions::sync(); App\Support\LessonPlanPermissions::sync();"
     php artisan yasis:create-admin "<Full name>" <email@school>
     ```

     Then add the departments and leave types. There is no page for these, so they are added once from the command line. The names below are the school's structure from the report (section 3.2); change them if the school's structure differs:

     ```bash
     php artisan tinker --execute="foreach (['High School'=>'Secondary','Middle School'=>'Secondary','Elementary'=>'Primary','Pre-School'=>'Early Years','Administration'=>'Administrative','Finance'=>'Administrative','Human Resource'=>'Administrative'] as \$n => \$l) { App\Models\Department::firstOrCreate(['name' => \$n], ['level' => \$l]); } App\Models\LeaveType::firstOrCreate(['name' => 'Personal'], ['is_paid' => true, 'default_days' => 5]); App\Models\LeaveType::firstOrCreate(['name' => 'Sick'], ['is_paid' => true, 'default_days' => 5]); App\Models\LeaveType::firstOrCreate(['name' => 'Unpaid'], ['is_paid' => false]);"
     ```

     The levels `Secondary`, `Primary` and `Early Years` hold classes; `Administrative` departments are for staff only. Personal and sick leave give five days a year each, as the school decided.

     `yasis:create-admin` printed a strong random password once. Keep it somewhere safe, for example in a password manager. Then sign in and add the school year (with its terms) and the staff accounts from the Admin pages.

6. Start it: `php artisan serve`, then open http://localhost:8000.

## Deploying to shared hosting

The test site runs on Hostinger shared hosting. The full checklist the developer used is `sdp_doc/staging-deploy.md`. In short:

**Layout.** The application lives in a folder outside the web root (for example `~/isms-app`). The web root holds only `index.php` (which loads the application from that folder), `.htaccess`, `robots.txt`, and two links into the application: `build` (to `public/build`) and `storage` (to `storage/app/public`). The site can be put behind a site password (basic authentication) while it is a test site.

**Things the host does not allow.** The host disables `proc_open`, so `composer install` and `php artisan about` do not work there.

- Build `vendor/` on your own PC from the same commit: `composer install --no-dev --optimize-autoloader --no-scripts`, pack it, upload it, unpack it on the server and run `php artisan package:discover`. This is needed only when `composer.lock` changed.
- Build the styles and scripts on your PC too (`npm run build`) and upload `public/build`.

**Passwords with `$` in `.env`.** Put `DB_PASSWORD` in single quotes, as above. A backup script must not read the password with `grep`, because the value in the file may differ from what Laravel uses. Read it from Laravel instead, into a shell variable, without printing it:

```bash
DBP=$(php artisan tinker --execute="echo config('database.connections.mysql.password');")
```

**Each update.**

1. Back up first (see "Backups").
2. `php artisan down`
3. `git pull --ff-only origin main`
4. `php artisan migrate --pretend --force` and read the list: it must be exactly the new migrations.
5. Replace `public/build` with the one you built; replace `vendor/` if `composer.lock` changed.
6. Create any new private folder the release notes name, with mode 700.
7. `php artisan migrate --force`
8. `php artisan optimize:clear`, `php artisan optimize`, `php artisan up`
9. `php artisan deploy:record`, so System Settings shows the commit and time of this update.
10. Check: every role signs in, `storage/logs/laravel.log` has nothing new, and `php artisan audit:verify` passes.

**Going back.** If an update must be undone: `php artisan down`, `php artisan migrate:rollback --step=<number of migrations in the update>`, check out the previous commit, put back the old `public/build`, then `optimize:clear`, `optimize`, `up`. Some migrations refuse to roll back when that would lose data. Then restore the backup instead (see "Restoring").

**Scheduled task.** One task runs hourly: `sun:purge-pending` deletes Sun uploads left unimported for more than an hour. It also runs on every upload, so the system works without a scheduler. If the host offers cron, add `php artisan schedule:run` every minute.

## User roles

| Role | Main tasks |
|---|---|
| Admin | Staff accounts and sign-ins, school years and terms, curriculum and rules, System Settings, data retention, audit log |
| Principal | Locks terms and releases results, second approval of promotion, transcripts and grade changes, announcements, the online registration switch |
| VP Academic | First approval of grade changes, promotion and transcripts, behaviour, attendance flags, lesson plan review |
| Registrar | Students and guardians, the student list import, classes and placement, teacher assignments, results review, DHSC, documents, reset codes for families |
| Teacher | Daily attendance, gradebook, report card comments, lesson plans, leave requests |
| Treasurer | Fee schedule, Sun Accounts import, student fee accounts and reports |
| HR Office | Staff records, staff attendance, leave decisions and balances |
| Guardian | Their children's results, attendance, fees and notices; reports absences |
| Student | Their own results, attendance, fees, behaviour and subjects |

Most people have one role; a staff member who is also a parent has both (for example Teacher and Guardian). Staff sign in with their school e-mail, students with their student ID, and parents with an e-mail or a phone number.

## Backups

Shared hosting does not back up the application for you in a way the system can see, so take backups yourself, at least before every update and at the end of each term.

A backup is:

- the database: `mysqldump --single-transaction --no-tablespaces -h <host> -u <database-user> <database> | gzip > ~/isms-backups/db_<date>.sql.gz`, using the password read from Laravel as above (`MYSQL_PWD="$DBP" mysqldump …`). Check it with `gzip -t`.
- the uploaded files, each folder as a `.tgz`: `storage/app/private/lesson-plans`, `fee-imports`, `applications`, `student-photos`, `dhsc-results` and `branding`.

Keep backups outside the web root (the system looks in `isms-backups` next to the application folder, or the folder in `BACKUP_DIR`). System Settings › Backups shows when the newest database dump was made and its size. The host's own backups (in its control panel) are a second copy. Admin › Data & Backup also gives a ZIP of the main records as CSV files. It is not a backup: it leaves out fees, unreleased marks and private details, and nothing can be restored from it.

### Restoring

1. `php artisan down`
2. `php artisan db:wipe --force`
3. `gunzip -c ~/isms-backups/db_<date>.sql.gz | mysql -h <host> -u <database-user> <database>` (with `MYSQL_PWD` set as above)
4. Unpack the folder archives into `storage/app/private` if files were lost.
5. `php artisan optimize:clear`, `php artisan optimize`, `php artisan up`
6. `php artisan audit:verify` to confirm the audit log is intact.

## Starting a new school year

1. During the year, the Registrar or Admin creates the next year as a planned year ("Create the next school year"). Its name is the two years with a hyphen, for example `2027-2028`.
2. The Admin adds its four terms and, if needed, the year's start and end dates.
3. At the end of the year, the Principal locks the last term. The Registrar prepares promotion batches, which the VP Academic and then the Principal approve. Statements of Marks are issued from the frozen results.
4. The Registrar places students in the new year's classes and assigns teachers.
5. The Admin activates the new year ("Set as active"). A preview first shows which student and guardian accounts will be deactivated because the student has no class in the new year. They are archived, never deleted, and come back when the student is enrolled again. If fewer than half of last year's students are enrolled, the preview warns you: finish the class lists first. It also names any term of the current year whose results aren't released: the Principal should release it before the switch, because it can't be released afterwards.
6. Leave balances start again with the new school year. HR can check the plan with `php artisan leave:school-year-plan`, which changes nothing.

## Reset codes

Most families have no e-mail, so the office resets passwords with one-time codes.

- The Registrar issues codes for students and guardians. The Admin issues them for any account except their own.
- Before the code appears, tick every item of the identity checklist. For a parent, for example: the child's name, the child's student ID and date of birth, and the phone the caller is using. Without all ticks there is no code.
- Read the code to the person by phone or Viber. It works once, for 24 hours, and a new code cancels the old one.
- The person opens the sign-in page, chooses "Forgot password? Ask the office for a reset code" (or "I have a reset code"), enters the code and a new password.

Every code issued is in the audit log, with who issued it and which checks were ticked.

## Setting up mail

ISMS works without e-mail: notices appear inside the system and passwords are reset with codes. To send e-mail as well:

1. Get an SMTP mailbox for the school (host, port, user name, password, sender address).
2. Add them to the server's `.env` (only there, never in the repository):

   ```ini
   MAIL_MAILER=smtp
   MAIL_HOST=<smtp-host>
   MAIL_PORT=587
   MAIL_USERNAME=<mailbox-user>
   MAIL_PASSWORD='<mailbox-password>'
   MAIL_FROM_ADDRESS=<sender@school>
   MAIL_FROM_NAME="${APP_NAME}"
   ```

3. Run `php artisan optimize:clear` and `php artisan optimize`.
4. In System Settings › Email, check that it says mail is set up (the password is never shown), and send a test e-mail to yourself.

Once mail works, the sign-in page shows the e-mail reset link next to the reset code link, and notices are also sent by e-mail.

## Reading the logs

- **Errors:** `storage/logs/laravel.log`. On the server it should stay empty. Each entry starts with the date and time, the level (for example `ERROR`) and the message. Nothing from uploaded files or passwords is written there.
- **Who did what:** Admin › Audit log, with a search, a date range and a category filter, and a CSV export of what is shown. Every change is there with the old and new values, the IP address and a short device description.
- **System information:** System Settings › System information shows the version, PHP and database versions, the last update, storage use and the audit check.

## Checking the audit log

The audit log is a chain: each entry includes a fingerprint of the one before. If anyone changes or deletes an entry in the database, the chain breaks.

- From the server: `php artisan audit:verify`. It answers "Audit chain intact" with the number of entries checked, or names the first broken entry.
- From the browser: System Settings › System information › "Check now".

Run it after every update and restore. Never edit or delete audit entries by hand.

## Other commands

| Command | What it does |
|---|---|
| `php artisan yasis:create-admin "<name>" <email> [--staff-id=…] [--password=…]` | Creates an active Admin account. Without `--password`, a strong one is generated and printed once. |
| `php artisan audit:verify` | Checks the audit log's hash chain. |
| `php artisan deploy:record` | Records the time and commit of an update for System Settings. |
| `php artisan results:freeze-locked-terms --actor=<email>` | Stores the results of any locked term that has no frozen results yet. |
| `php artisan gradebook:adopt-template --actor=<email>` | Moves open-term gradebooks onto the fixed gradebook template. |
| `php artisan students:record-last-days --actor=<email>` | For an installation where students left before last school days were recorded (December 2026). Takes the day from the audit log. Shows counts first, and changes nothing until you answer yes, or add `--confirm` where there is no interactive terminal. Students without an audit entry are left for the Registrar. |
| `php artisan leave:school-year-plan` | Shows what switching the leave year to the school year would change. Changes nothing. |
| `php artisan sun:purge-pending` | Deletes Sun uploads left unimported for more than an hour. |

## MariaDB 10.3 and 10.4

MariaDB 10.3 and 10.4 can miss rows when a query has an `IN` list of 1,000 values or more, because they turn long lists into a temporary table. ISMS makes such queries with large imports (for example a Sun import of more than 1,000 accounts). MariaDB 12 and MySQL 8 are not affected.

On 10.3 or 10.4, turn the conversion off:

```sql
SET GLOBAL in_predicate_conversion_threshold = 0;
```

That lasts until the database restarts. To keep it, add it to the server's configuration file (`my.ini` or `my.cnf`) under `[mysqld]`:

```ini
in_predicate_conversion_threshold = 0
```

More detail is in `sdp_doc/testing/environment-notes.md`.

MariaDB before 10.10 also gives the first required `timestamp` column of a new table `ON UPDATE current_timestamp()`, so that date moves whenever its row is updated. The migration `2027_09_20_090000_stop_dates_changing_on_update` removes it from the five columns that had it: when results were locked, a report card was acknowledged, an account was archived, a reopen was requested and a card was revised. It changes no stored date, so a date that had already moved stays wrong. The right time of a lock is in the row's `created_at` and in the audit log. In a new migration, write `->useCurrent()` or `->nullable()` on a timestamp; a test fails if any column changes by itself.

## Security

- Use HTTPS only. Keep `APP_DEBUG=false` and `APP_ENV=production` on the server.
- Keep `.env`, backups and uploaded files outside the web root. The private upload folders have mode 700.
- Passwords need at least 8 characters with upper and lower case letters and a number. New accounts must choose their own password at the first sign-in. These limits, the lockout after wrong passwords and the idle sign-out are in System Settings › Security.
- Give each person only the role they need, and deactivate accounts of staff who leave.
- Erasing a person's details (Data & Backup, or the Users page) keeps the history but removes their name, contact details and photo.
