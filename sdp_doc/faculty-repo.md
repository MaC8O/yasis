# Faculty repository (IT484)

The faculty's institutional repository for IT484 is
https://github.com/Faculty-of-IT/20252026s2-MaC8O (private). The evaluation committee checks the
code there, and report section 4.5 links to it. Development stays in MaC8O/yasis; the faculty
repository gets a copy of yasis `main` with its full history.

The two histories were joined on 13 December 2026 (faculty commit 39ae728, yasis d9f6c03) with
`--allow-unrelated-histories`, keeping the faculty `README.md` and `doc/` and everything else from
yasis. Later updates are ordinary merges.

## Updating it

```bash
git remote add faculty https://github.com/Faculty-of-IT/20252026s2-MaC8O.git   # once
git fetch origin && git fetch faculty
git checkout -B faculty-merge faculty/main
git merge --no-ff origin/main -m "Merge MaC8O/yasis main (<commit>) into the faculty repository"
git ls-files | grep -iE '(^|/)\.env$|htpasswd|\.sql(\.gz)?$|\.xlsx?$|\.csv$'   # must print nothing
git push faculty faculty-merge:main                                            # never --force
```

## Rules

- Merge, never force-push: the faculty history (the proposal, the course files, the supervisor's
  commits) must stay.
- Keep everything under `doc/` as the faculty has it.
- Leave the `feedback` branch and the GitHub Classroom "Feedback" pull request (#1) alone.
- **README:** keep the faculty `README.md` (the course guide). When the yasis README changes (the
  docs PR will replace Laravel's stock text), don't replace the course text: keep the faculty
  README and add a short "ISMS project" section at its top, with links to `docs/` (user manual,
  report sections, presentation).
- Before pushing, check the tracked files for `.env`, password files, database dumps, the real
  student list or Sun files (names only), as above. Stop if anything shows up.
- If the push is refused, stop and report the exact message.
