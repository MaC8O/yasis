# Testing notes: the fixes found by testing, and the dashboard floor

All timings are with **one user**, on the local production-mode copy (`environment-notes.md`), with the scaled-up invented data: 1,100 students, 153,756 attendance records and 76,699 marks. The raw output is in `raw/query-counts/`.

## Fixes made because of the tests

| PR | Found by | What was wrong | Result |
|---|---|---|---|
| #95 | 10-user smoke test | Two audit writes at the same moment deadlocked (a gap lock on the newest audit row); 2 of 23 sign-in requests failed with a 500 | One-row chain head locked by primary key, plus 3 tries on a deadlock. The rerun had no errors. |
| #96 | Smoke test timings | The attendance calculation filtered the class's whole list again for each student (about 340 ms per class and term), 3–9 times per page; the teacher dashboard read a year of records | Family dashboards, attendance and results pages: 2–4 s → 0.2–0.4 s |
| #97 | Rerun smoke test (Principal dashboard 12 s under 10 users) | The flag counts sent every record of 80 class calculations to PHP; the averages loaded every mark ever recorded | Principal 5.8 → about 2.4 s, VP about 4.7 → about 2.0 s. The averages now cover the current school year only (owner's decision). |
| #98 | Same | 80 per-class flag queries; the fee summary loaded every student to count statements | Principal about 2.4 → 1.5 s, VP about 2.0 → 1.3 s |

## The expected cost of a live whole-school summary

After #98 the Principal dashboard takes about **1.5 s** and the VP dashboard about **1.3 s**; every other page tested takes under 0.5 s. That's the expected cost of a dashboard that summarises the whole school live, every time it opens.

| Part (after #98) | Principal | VP |
|---|---:|---:|
| Attendance flag counts: 2 whole-school queries (year to date reads about 153,000 records; this term reads far fewer) | about 0.7 s | about 0.65 s |
| The year's mark average (about 73,000 marks) | about 0.25 s | about 0.3 s |
| Rule look-ups (174–196, about 1 ms each; no settings cache, as decided) | about 0.1 s | about 0.06 s |
| Page rendering and the small counts | about 0.3–0.4 s | about 0.2 s |

### Why this is the floor

- **The work grows with the year.** The flags and the averages have to read this year's attendance and marks: the year-to-date flag check is the school's rule (Q16), and a flag counts only once every record is read.
- **The queries are already as simple as they can be.** The database does the counting; only one row per student comes back. The two attendance queries scan the table once.
- **The remaining options don't pay:**
  - a covering index saved only about 45 ms once the counts were batched;
  - reading by term instead of by class saved about 120 ms, but it would slow down the single-class flag lists on the report card pages.
- **Going lower would change how fresh the figures are, not what they are:**
  - keep running totals updated when attendance or marks are saved; or
  - cache the dashboard for a few minutes.

  Neither is recommended at this school's size. On staging's 74 students these dashboards open in well under a second.
- **Hardware:** these figures come from one laptop, where the database, PHP and (in the load test) k6 share 8 threads. A dedicated server would be faster.

### What this means for the load test

The Principal and the VP are two accounts. In the load test's role mix, "staff" (Admin, Principal and VP together) is 5% of users. Their dashboards are expected to stay the slowest pages, at about 1.3–1.5 s with one user and more under load. That's a known, accepted cost, not a defect.
