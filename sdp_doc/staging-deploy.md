# Staging deploy checklist

For a normal deploy to staging (`isms.morgan-dev.site`, Hostinger shared hosting): new code and migrations, **keeping staging's data and passwords**. A reset (fresh seed) is a different job and always needs its own plan.

There is no automatic backup on the server. Backups are taken by hand at every deploy or reset, before anything changes.

No secrets belong in this file or anywhere in the repository: the server login, the database password, the demo passwords and the basic-auth password stay on the server and in `D:\SDP\isms-local`.

## Rules

- No reseed, no password rotation, no real data on staging. Staging's database is never copied to a developer PC.
- Don't edit the server's `.env`. Mail settings (the `MAIL_` keys) are added by the owner, then tested on Admin → Mail Test.
- Never touch anything under `domains/morgan-dev.site` other than the `isms` web root.
- If a step fails, stop and report. Roll back only when told to.

## 1. Before touching the server

1. On the server, in `~/isms-app`: `git log --oneline -1` (is it the commit you expect?), `git status`, and the size of `storage/logs/laravel.log`.
2. List what is new: `git diff --name-only --diff-filter=A <staging commit> origin/main -- database/migrations`, and whether `composer.lock` or `package-lock.json` changed.
3. **Take the backups** into `~/isms-backups/`, with the same timestamp on every name (`<what>_before-deploy_<YYYYMMDD-HHMMSS>`):
   - the database dump: `mysqldump --single-transaction --no-tablespaces … | gzip`, then check it with `gzip -t` and count the `CREATE TABLE` lines;
   - `storage/app/private/lesson-plans`, `storage/app/private/fee-imports`, `storage/app/private/applications`, `storage/app/private/student-photos`, `storage/app/private/dhsc-results` and `storage/app/private/branding` (the uploaded logo and its icons), each as a `.tgz` (a folder that doesn't exist yet gets an empty archive, so the set is always complete);
   - `storage/app/public/student-photos` as a `.tgz` too, while it exists: the photo migration (`2027_04_10_090000_move_student_photos_to_private_disk`) moves those files into `private/student-photos` and deletes the public copies;
   - the current `public/build`, copied to `public/build-before-deploy-<date>`;
   - checksums of `.env`, `~/isms-app/.htpasswd` and the web root's `.htaccess`, to prove afterwards they are unchanged.
4. Build the assets locally from the commit being deployed (`npm run build`), pack `public/build` as a `.tgz` and upload it with `scp` to `~/isms-backups/`. Check free space on C: first (stop below 3 GB).

## 2. Deploy

1. `php artisan down`
2. `git pull --ff-only origin main`
3. `php artisan migrate --pretend --force`: **after the pull**, because the migration files only arrive with it. Read the output: the list must be exactly the new migrations from step 1.2. Stop here if it isn't.
4. Replace `public/build` with the uploaded one.
5. **School year names (from #107):** before migrating, list them with `php artisan tinker --execute="echo App\\Models\\AcademicYear::pluck('year_label')->implode(', ');"`. Every name must be two consecutive years with a hyphen (`2026-2027`). Admin can't save an edit to a year with any other name, so the owner renames it on Academic Year (or, with approval, it is renamed before going on). Stop and ask if one doesn't fit.
6. Create any new private folder (for example `storage/app/private/applications`, `storage/app/private/student-photos`, `storage/app/private/student-imports`, `storage/app/private/dhsc-results`, `storage/app/private/branding`) with the same mode as `fee-imports` (700). Private disks have no URL. `student-imports` only holds an uploaded student list for an hour at most, so it needs no backup.
7. `php artisan migrate --force`; confirm the exit code and the number of migrations in `migrate:status`.
8. `php artisan optimize:clear`, `php artisan optimize`, `php artisan up`.
9. `php artisan deploy:record`: records the time and commit for System Settings › System information (it can't run `git` on this host).
10. Only once, with the deploy that adds the app-served icons: delete the empty `favicon.ico` from the isms web root (`domains/morgan-dev.site/public_html/isms/favicon.ico`), so `/favicon.ico` reaches the app. Nothing else in the web root changes.

`vendor/` is only rebuilt when `composer.lock` changed: the host disables `proc_open` and friends, so `composer install` doesn't work there. Build it locally (`--no-dev --optimize-autoloader --no-scripts`), upload it as a tarball with relative paths, then run `php artisan package:discover` on the server.

## 3. Checks after the deploy

- **Data checks** for what the deploy was meant to change, with `php artisan tinker` (for example the settings or rules a migration sets). Write them down in the PR for the deploy.
- **Mail:** `MailSetup::configured()` is false until the owner adds the SMTP settings. Admin → Mail Test says "Email isn't set up yet", and "Forgot password" says the same and creates no token.
- **Smoke test** with the credential files in `D:\SDP\isms-local` (never print them): every role signs in and its pages load, plus the pages the deploy added. A headless Playwright script is the quickest way. Note that the host puts a short "Checking your browser" page in front of the first request from a new browser: wait it out before judging a page.
- System Settings › System information shows the new commit and this deploy's time, and Backups shows this deploy's dump.
- `storage/logs/laravel.log` is empty or missing.
- The checksums from step 1.3 still match (`sha256sum -c`).

## 4. Rollback

Take the site down first (`php artisan down`), and do this only when told to.

1. `php artisan migrate:rollback --step=<number of migrations deployed>`, then `git checkout -B main <previous commit>`, restore the old `public/build` from `build-before-deploy-<date>`, `optimize:clear`, `optimize`, `up`.
2. Some migrations refuse to roll back when that would lose data. Example: `2027_02_20_090000_add_login_phone_to_users` refuses once any account has no e-mail (a guardian signing in by phone only). In that case, or if a migration failed halfway, restore the dump instead: `db:wipe --force`, import `isms_before-deploy_<timestamp>.sql.gz`, then the same code, build and cache steps.
3. Restore `lesson-plans`, `fee-imports`, `applications`, `student-photos`, `dhsc-results` and `branding` from their `.tgz` files only if files were lost: a rollback of code alone leaves them in place. Rolling back the photo migration copies the photos back to `public/student-photos`; restoring the dump instead needs the `public/student-photos` archive from step 1.3 as well.

## Log

| Date | From → to | Backups (suffix) | Notes |
|---|---|---|---|
| 2026-12-02 | 0f64ef4 → 88d82c5 (#60 to #62) | `20261202-175258` | 2 migrations |
| 2026-12-03 | 88d82c5 → 7f5c0f0 (#63 to #67) | `20261203-083942` | 8 migrations (136 in all); new folder `applications` |
| 2026-12-03 | 7f5c0f0 → 215a983 (#68 to #70) | `20261203-104435` | no migrations; vendor rebuilt (composer.lock changed) |
| 2026-12-04 | 215a983 → a5289a6 (#71 to #73) | `20261203-172428` | 1 migration (137 in all); new build (Myanmar font, 4 entries); vendor unchanged |
| 2026-12-04 | a5289a6 → 54c332b (#75 to #77) | `20261204-124842` | no migrations (137), `vendor/` unchanged, new build (old one kept as `build-before-deploy-20261204b`); at the owner's request the demo passwords were checked against the 2 December list (64 of 64 matched, nothing reset); the CSV and the checker were uploaded with mode 600 and deleted afterwards |
| 2026-12-04 | 54c332b → 9f67bb0 (#74, #78, #79) | `20261204-141748` | no migrations (137), `vendor/` unchanged; routes/web.php (404/405 rule, #79), seeders and `config/seeding.php` (#78), tests and docs; no `resources/` change, so the build did not change. This row was missing and was rebuilt on 6 December from the server's git reflog (pull at 14:17 UTC) and `~/isms-backups` |
| 2026-12-06 | 9f67bb0 → 71b2369 (#80) | `20261206-071449` | no migrations (137 ran, 0 pending); `vendor/` unchanged (93 production packages match composer.lock, no dev); 11 files through git pull (2 PHP, a Blade view and the public layout, 2 lang files, apply-form.js, docs, tests); new build `apply-form-BKjFgXuy.js` (old one kept as `build-before-deploy-20261206`, upload `build-71b2369.tgz`); smoke 12/12; no laravel.log; .env, .htpasswd and .htaccess checksums unchanged |
| 2026-12-09 | 71b2369 → 2b45e3f (#81, #82, #83) | `20261209-163233` | no migrations (137 ran, 0 pending); `vendor/` unchanged (no composer.lock change); no build change (the local build at 2b45e3f matched staging's manifest), the old build kept as `build-before-deploy-20261209` anyway; online registration switch off (no setting row): /apply and /apply/status show "Online registration is not available", /admissions/* 404, the Principal's card reads Off; no laravel.log; .env, .htpasswd and .htaccess checksums unchanged |
| 2026-12-10 | 2b45e3f → 23c079c (#84, #85) | `20261209-175204` (server time, UTC) | 2 migrations (139 ran, 0 pending); `migrate --pretend` showed only them (the L6 update; create `issued_student_ids` with its foreign and unique keys). L6 flag cleared, value 40 kept. Student ID register: "Student IDs registered: 74 (74 not in the letter + 3 digits form); erased students whose original ID is unknown: 0", matching the 74 students (every student has a row, every key matches its student's ID). `vendor/` unchanged (no composer.lock change); new build `app-Dayxr7y3.css` (old one kept as `build-before-deploy-20261210`, upload `build-23c079c.tgz`). Checked on the server as the Registrar: the Grade 10 card (Grade 10-A, last term) shows the Final column blank with the waiting note, FINAL marked provisional, PDF 200; the student page offers "Create sign-in and temporary password"; the login page reads "Email, phone number or student ID". The sign-in with a student ID in a fresh browser was left to the owner (Claude doesn't type passwords into the site). No laravel.log; .env, .htpasswd and .htaccess checksums unchanged |
| 2026-12-10 | 23c079c → 4637ccb (#86) | `20261209-194413` (server time, UTC) | In two steps, as planned in #86. **Code and build:** `migrate --pretend` showed only `2027_03_30_090000_leave_year_is_the_school_year`, left pending while the owner reviewed the dry run; `vendor/` unchanged; new build `app-IHNmyyUS.css` (old one kept as `build-before-deploy-20261210b`, upload `build-4637ccb.tgz`). The database dump is now taken through a mode-600 option file written by Laravel from its own config and deleted afterwards (reading `.env` with grep failed: access denied); 99 tables. **Migration (owner's approval, same day):** the dry run (`php artisan leave:school-year-plan`) and the migration printed the same: 2025-2026 from 1 Jun 2025 (first term) to 31 May 2026, 2026-2027 from 1 Jun 2026 (first term), open; 2 requests counted, none moving; 41 balances keep their figures (allocated 200, used 11, pending 7, before and after), 0 changed, 0 new; no stops. 140 ran, 0 pending; `leave_year` = school, `leave_year_confirmed` = 1. The school years' start and end dates (1 June to 31 March) are to be set by the owner on Academic Year; a rehearsal through the leave guard, rolled back, accepted them. Checked on the server: Academic Year shows the date fields; Leave Settings (L18 badge gone), Leave Balances, Leave Management, the teacher's leave page and dashboard, and the staff record and panel show "leave year 2026-2027 (from 1 June 2026)". The student sign-in check from #85 is still to be done by the owner. No laravel.log; .env, .htpasswd and .htaccess checksums unchanged |
| 2026-12-11 | 496fd76 → 7fd4823 (#110, #111) | `20261211-024247` (server time, UTC) | **Before:** staging clean at 496fd76, 149 ran, 0 pending; the audit chain verified (605 entries); `laravel.log` held only the known entry from 10 December. **Backups:** the database dump (102 tables, `gzip -t` OK), every private folder (`lesson-plans` missing, so an empty archive), the public disk, the log, the web root listing, the old `vendor/` with its `composer.lock` (`vendor_before-deploy_20261211-024247.tgz`), and checksums. **Deploy:** no migrations (`migrate --pretend`: "Nothing to migrate"; 149 ran, 0 pending). `composer.lock` changed (#111: laravel/framework 12.75.0 → 12.77.0, guzzlehttp/guzzle 7.17.2 → 7.17.5, guzzlehttp/psr7 2.13.6 → 2.13.7), so `vendor/` was rebuilt locally from 7fd4823 with `--no-dev --optimize-autoloader --no-scripts` (93 packages, no local paths), uploaded as `vendor-7fd4823.tgz` (sha256 checked), the old folder moved to `~/isms-backups/vendor-dir_before-deploy_20261211-024247`, then `package:discover`. No build change: the local build at 7fd4823 gives the same `app-DrJ1U3YT.css` / `app-agsb9R2X.js` as staging's. One-time `chmod 700` on `storage/app/private/branding` (it was 750 from the 11 December upload; #111 creates it with 700 from now on). `optimize:clear`, `optimize`, `up`, `deploy:record` (7fd4823 at 2026-12-11 09:13 app time). **After:** `composer audit` on the deployed `composer.lock` (identical to main's): no advisories. Checksums of `.env`, `.htpasswd` and `.htaccess` unchanged; `laravel.log` unchanged; the audit chain verified (609 entries, the 4 new ones are the smoke test's sign-ins). Smoke test, headless Edge, passwords from the local files: the sign-in page (200, the school name shown), Admin and Teacher sign in and their dashboards answer 200 with no console errors; the pages link only `/branding` icons and the browser no longer asks for `/favicon.ico`. Note: a new browser's first request still gets the host CDN's "Checking your browser" page (403); that page has no icon links, so the browser tries `/favicon.ico` there without the basic-auth password (401). The CDN also serves the PNG icons as WebP to browsers that accept it. Both are the host's, not the app's. |
