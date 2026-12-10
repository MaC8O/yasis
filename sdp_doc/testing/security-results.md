# Security test results

Staging is on 47cce82 (10 December). Staging only gets passive checks: ZAP spiders one request at a time and submits no forms. The active scan runs against the local copy only. Raw output is in `raw/zap/`, `raw/ssl/`, `raw/https/` and `raw/audit/`.

## Summary

| Check | Result |
|---|---|
| ZAP passive baseline, signed out (19 URLs) | No high-confidence issue in the app. One real gap: `/apply` with registration off had no security headers (fixed, below). |
| ZAP passive baseline, signed in as a teacher (66 URLs) | The same alerts, no new kind. |
| SSL Labs (results hidden from its boards) | **Grade A** on all 4 addresses (2 IPv4, 2 IPv6). TLS 1.2 and 1.3 only, no chain problems, forward secrecy, post-quantum key exchange offered. Certificate valid until 18 Feb 2027. |
| HTTPS | Plain-HTTP addresses get a 301 to the same HTTPS address. |
| X-Forwarded-For (from #93) | A wrong-password sign-in sent with a made-up `X-Forwarded-For: 203.0.113.77` was logged under the real address. No proxy is trusted, as intended. The audit chain still verified. |
| `composer audit` | No advisories. |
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

## Still to run (after the gradebook and security PRs are deployed)

- ZAP signed out on `/apply` again, to confirm the headers on staging.
- The ZAP active scan on the local copy.
- The access matrix for the 9 roles.
