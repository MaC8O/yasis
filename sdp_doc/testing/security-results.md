# Security test results

The first checks ran on 47cce82 (10 December); the rechecks below ran on 496fd76 (11 December), the code now on staging. Staging only gets passive checks: ZAP spiders one request at a time and submits no forms. The active scan runs against the local copy only. Raw output is in `raw/zap/`, `raw/ssl/`, `raw/https/` and `raw/audit/`.

## Summary

| Check | Result |
|---|---|
| ZAP passive baseline, signed out (19 URLs) | No high-confidence issue in the app. One real gap: `/apply` with registration off had no security headers (fixed, below). |
| ZAP passive baseline, signed in as a teacher (66 URLs) | The same alerts, no new kind. |
| ZAP passive baseline, signed out, from `/apply`, on 496fd76 (23 URLs) | **The fix is confirmed on staging:** `/apply` now sends `X-Frame-Options`, `nosniff`, HSTS and the CSP, and no page sends `X-Powered-By`. The clickjacking, `X-Powered-By` and "PHP version" alerts are gone. Left: the known CSP and cookie alerts, and HSTS/`nosniff` on the static files under `/build/` and `robots.txt`, which the web server serves without the app (below). |
| Access matrix, 9 roles and signed out, on 496fd76 (local) | **No role reached a page it should not.** 534 routes × 10, 4,430 requests: 3,518 refused as expected, 0 server errors. `access-matrix-results.md`. |
| SSL Labs (results hidden from its boards) | **Grade A** on all 4 addresses (2 IPv4, 2 IPv6). TLS 1.2 and 1.3 only, no chain problems, forward secrecy, post-quantum key exchange offered. Certificate valid until 18 Feb 2027. |
| HTTPS | Plain-HTTP addresses get a 301 to the same HTTPS address. |
| X-Forwarded-For (from #93) | A wrong-password sign-in sent with a made-up `X-Forwarded-For: 203.0.113.77` was logged under the real address. No proxy is trusted, as intended. The audit chain still verified. |
| `composer audit` | No advisories on 47cce82. **On 496fd76 (11 December): 7 new advisories**, published 7–9 December: 6 in laravel/framework 12.75.0 (fixed in 12.77.0) and 1 in guzzle 7.17.2 (fixed in 7.17.4). Fixed by updating laravel/framework to 12.77.0, guzzle to 7.17.5 and guzzlehttp/psr7 to 2.13.7 (patch-level updates; no other package changed): **no advisories** (`raw/audit/composer-audit-after-update.txt`). `npm audit`: 0. |
| `npm audit` | Production packages: none. Build tools: 12 (1 critical, 11 high) on 47cce82. Fixed: 0 after the security PR (below). |

## Fixed because of these checks (security PR)

| Finding | Cause | Change |
|---|---|---|
| `/apply` (registration off) had no clickjacking protection, `nosniff`, HSTS or CSP (ZAP "Missing Anti-clickjacking Header", "X-Content-Type-Options Header Missing", "Strict-Transport-Security Header Not Set") | `SecurityHeaders` ran last in the web group. `RequireOnlineRegistration` is sorted before it and answers early, so its page skipped the headers. The same was true of the sign-in redirect for a signed-out visitor and of the maintenance page. | `SecurityHeaders` runs first, in the global middleware. Tests check `/apply`, a 404, a 405, a 403, the sign-in redirect, a deactivated account's redirect and the maintenance page. |
| `X-Powered-By: PHP/8.3.37` on every page (ZAP "Server Leaks Information via X-Powered-By"; it also drives ZAP's "PHP Version with Known Vulnerabilities", a low-confidence alert read from that header alone) | PHP adds it when the host has `expose_php` on | The app removes it. Checked against a real PHP server with `expose_php` on. The PHP version itself is Hostinger's. |
| axios 1.18.1 (5 advisories) was built into the shipped `app.js` | `bootstrap.js` put it on `window`; nothing used it | `bootstrap.js` and axios removed |
| 11 more advisories in build tools (vite, postcss, nanoid, ws, shell-quote, …) | Old versions in `package-lock.json` | `npm audit fix` without `--force`, every package within its range: 0 left |

The static files under `/build/` are served by the web server directly, not by the app, so they keep only the host's headers. They are scripts and styles, not pages.

## Known and intentional

These alerts are expected and stay as they are:

- **CSP `script-src 'unsafe-inline' 'unsafe-eval'` and `style-src 'unsafe-inline'`** (ZAP Medium). Alpine.js, which runs the interactive parts of the pages, evaluates its directive expressions with the `Function` constructor, which needs `'unsafe-eval'`. The views also use inline scripts and inline handlers (`onsubmit="return confirm(…)"`, `onchange="this.form.submit()"`) and inline styles, which need `'unsafe-inline'`. Removing them would mean moving every handler out of the views and switching to Alpine's CSP build; `SecurityHeaders.php` records this. The policy still limits everything to the site's own origin, blocks plugins (`object-src 'none'`), and locks `base-uri`, `form-action` and `frame-ancestors` to the site. Output is escaped by Blade, which is the main protection against XSS.
- **The `XSRF-TOKEN` cookie is readable by JavaScript** (ZAP "Cookie No HttpOnly Flag", Low). That is its purpose: Laravel sets it so scripts can send the CSRF token back in a header. It is not the session cookie: the session cookie (`yasis-isms-session`) is `HttpOnly`, `Secure` and `SameSite=Lax` (checked on staging). The token is useless to another site, which can't read cookies of this one.

## Other alerts, reviewed

- **"Big Redirect Detected"** (Low): the redirect bodies are Laravel's standard 382-byte "Redirecting to …" page, a few bytes over ZAP's estimate. Nothing else is in them.
- **"Re-examine Cache-control Directives"** (Info): pages send `no-cache, private`, which is right for signed-in pages.
- **"Information Disclosure – Suspicious Comments"** (Info): a JavaScript comment on the gradebook page contains the word "from" ("Attendance comes from the server"). No data or SQL.
- **"User Controllable HTML Element Attribute"** (Info): the calendar puts `?month=` back into a link. The value is read as a whole number (`$request->integer('month')`) and escaped by Blade, so nothing typed reaches the page.
- **"Session Management Response Identified"** (Info): ZAP noting the session cookie.
- **SSL Labs "HSTS: No"**: staging's basic auth answers SSL Labs with a 401 from the web server before the app runs. Behind basic auth, every app page sends `Strict-Transport-Security: max-age=31536000`.
- **This PC's Python could not verify staging's certificate**: its old trust store builds the Let's Encrypt chain through an expired cross-sign. Browsers, SSL Labs ("Chain issues: None") and certifi accept it. The scan script uses certifi.

## Rechecked on 496fd76 (11 December)

### New dependency advisories (found 11 December, fixed)

`composer audit` on 496fd76 lists 7 advisories that were published after the first check (`raw/audit/composer-audit-496fd76.txt`). Which of them this app can reach, from reading its code:

| Advisory | Severity | Reachable here? |
|---|---|---|
| Memory exhaustion when a validation message is built for a wildcard array key | medium | **Possibly.** `/apply` validates wildcard arrays (`checklist.*`) and is open to anyone while registration is open; other forms with wildcard rules need a sign-in. |
| Operator injection in the two-argument `whereRelation()`, `wherePivot()`, `whereNot()` | medium | No: the app only passes fixed values (`wherePivot('is_primary', true)`). |
| Three issues with `X-Forwarded-Prefix` from trusted proxies (URLs, reset links, Vite tags) | medium | No: no proxy is trusted (checked with `X-Forwarded-For`, above). |
| Open redirect bypass in `RedirectResponse::enforceSameOrigin()` | medium | Not called by the app's code. |
| guzzle reads some response header lines as separate headers | low | The app's code makes no outgoing HTTP requests. |

The fix would be `composer update laravel/framework guzzlehttp/guzzle` within the current constraints (12.75.0 → 12.77.0 or later, 7.17.2 → 7.17.4 or later), with the full test suite and a deploy. Approved and made: laravel/framework 12.75.0 → 12.77.0, guzzlehttp/guzzle 7.17.2 → 7.17.5 and guzzlehttp/psr7 2.13.6 → 2.13.7 (guzzle 7.17.4 and later needs it). These three are the only lines changed in `composer.lock`, and no version constraint changed. Afterwards `composer audit` reports no advisories, `npm audit` reports 0, and the full test suite passes (1,005 tests).

- **ZAP signed out from `/apply` on staging** (`raw/zap/zap-staging-apply-signed-out-496fd76.*`): see the summary table. Checked by hand as well: `/apply` and `/apply/status` answer with `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN` and `Strict-Transport-Security: max-age=31536000`.
- **The access matrix**: `access-matrix-results.md`.

Not run, by decision: the ZAP active scan on the local copy and the stepped stress run. The two full load runs and the per-fix timings are the evidence for performance; the passive scans, the access matrix and the feature tests are the evidence for security.
