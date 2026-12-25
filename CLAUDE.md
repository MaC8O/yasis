# ISMS (YASIS): rules for Claude Code

Laravel 12, PHP 8.3, MariaDB, Blade, Tailwind CSS, Alpine.js. Morgan is the only developer. Tests are PHPUnit classes; don't add Pest.

## Where to look first

- `docs/program-documentation.md`: how the code is organised
- `docs/operations-manual.md`: installing, backups, daily operation
- `sdp_doc/staging-deploy.md`: the deploy checklist and log
- `sdp_doc/academic-rules-progress.md`: the school's answers and open questions
- `sdp_doc/faculty-repo.md`: updating the faculty repository

`sdp_doc/implementation-spec.md` is the original plan and partly out of date. Where it differs from the code, trust the code.

## How we work

- One PR at a time. Explain the plan, and any migration, before writing code, then wait for approval.
- Every PR says whether its deploy needs a migration, a CSS/JS build or `php artisan optimize`.
- Stop when the PR is open and give the link. Morgan merges every PR himself.
- Never merge, deploy or run a migration on staging without his approval.
- A rule the school hasn't confirmed becomes a setting with a default and a question number (L1, L2 and so on). Don't guess it silently.
- When a page changes for users, update `docs/user-manual.md` and rebuild the Word copy with `docs/user-manual/build/manual_to_docx.py`.
- Text for users is plain and short, with sentence-case headings and no em dashes. This is for new text. A lone dash as the mark for an empty value is fine.

## Tests

- All tests use one database, `yasis_test`. Only the main session runs tests, one part at a time.
- Before each part, check that MySQL is reachable, nothing else is using `yasis_test`, and more than 1.5 GB of memory is free. If not, wait and say so.
- Never run tests against `yasis_db`.
- Before a full test run, check again that more than 1.5 GB of memory is free. Run one heavy job at a time.
- Ask Morgan before any load test.
- Open a PR only when every part passes on the final commit. Report the totals. A PR with no code changes doesn't need tests.

## Local MySQL

- Morgan starts and stops the local MySQL from XAMPP. If it isn't running, ask him.
- Never start a second server on the same data folder.

## Private data

- Never commit real student data, Sun files, passwords, `.env` files or database dumps.
- With real data, print only counts and totals. Never print a name, phone number, address, balance or memo.
- Never print, copy or commit passwords, including the staging and demo ones.
- Religion, ethnicity, NRC, blood type and baptism date are for the Registrar and Principal only. Don't load them on other roles' pages. Some older pages, and the Admin's data export, still do; don't add new ones.

## Staging

- Follow `sdp_doc/staging-deploy.md` and back up first.
- Never put files in the web root.
- Never edit or delete audit log entries. They form a hash chain.
- Never import the real student list on staging.

## Subagents

- Use subagents only for reading, searching and reviewing. They must not edit files, run commands or tests, touch any database, or connect to staging.
- Run one at a time, and only when a PR is risky or touches many pages.
- Before opening a PR that touches access, passwords, student data, grades or fees, ask the `pr-reviewer` subagent to review it. Save the diff to a file outside the repository and give it the path.
- Check each finding against the code before acting on it. In the PR report, say what it found and what was fixed.
- Don't use agent teams.
