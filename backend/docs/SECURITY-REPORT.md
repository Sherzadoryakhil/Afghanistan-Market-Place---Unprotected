# Security test report: Secure Afghanistan Marketplace and Services Platform (Phase 17)

Authors: Sherzad Oryakhil, Abid Adil · Standard: OWASP Top 10:2025 · Method: Build, Test, Identify weakness, Demonstrate, Fix, Retest, Document.
Scope: the local project (Laravel 12 API + React frontend + MySQL). Tests ran against the development database; every test rolls back its changes.
**How to read the "Result" columns: they are filled from YOUR runs (phase17-retest-report.txt). Do not copy a "pass" into the final report unless you saw it.**

## 1. Summary

| | |
|---|---|
| Automated security tests | 139 (12 test files in `tests/Feature/Security`) |
| Manual attacks | browser console, evil website page, DevTools cookie checks, report command |
| Weaknesses found by code review and test | 10 |
| Weaknesses fixed | 10 (each: test red before, green after: confirm in your run) |
| Risks knowingly accepted | 6 (section 4) |

## 2. The ten categories

| OWASP 2025 | What we attacked | Main defences | Tests | Status |
|---|---|---|---|---|
| A01 Broken Access Control | IDOR on ads, images, chats; ownership takeover; privilege escalation; 8 admin routes as user and guest; data leaks | Policies, `can:` middleware, 403/404 rules (D-13), `validated()`, AccessMatrixTest | A01BrokenAccessControlTest (30) | no weakness found; confirm green |
| A02 Security Misconfiguration | Clickjacking, sniffing, downgrade, debug leaks, forgotten files, debug routes | SecurityHeaders middleware (**fix**), CSP for API, HSTS over https, APP_DEBUG=false in production, `public/` scan | A02SecurityHeadersAndConfigTest (7) | weakness fixed |
| A03 Software Supply Chain Failures | Unpinned versions, foreign package sources, missing integrity hashes, install scripts, known vulnerabilities | Lock files, integrity hashes, tests, `security-audit.ps1`, no CDN scripts | A03SupplyChainTest (5) + audits | depends on your audit output |
| A04 Cryptographic Failures | Password storage, leaks, cookie flags, CSRF/CORS | bcrypt, HttpOnly + SameSite cookie, XSRF token, CORS allow-list | A04CookiesCorsTest (5) + manual | no weakness found |
| A05 Injection | SQL injection (search, filters, sort, login, stored text), XSS (ads, messages, name) | Bound parameters, `escapeLike`, validation lists, React output encoding (D-16), source scan for HTML sinks | A05SqlInjectionTest (21), A05XssTest (5) + manual | no weakness found |
| A06 Insecure Design | Ad flooding, message spam, blocked scammer still selling, unlimited write routes, absurd prices | D-17, D-18, D-19, D-20 (**fixes**), threat model | A06DesignAbuseTest (6) | 4 weaknesses fixed |
| A07 Authentication Failures | Brute force, user enumeration, blocked login, weak passwords, password guessing, **stolen session survives password change** | Lockout, identical answers, strong rules, throttles, other sessions deleted (**fix**) | A07AuthenticationAttackTest (11) | 1 weakness fixed |
| A08 Software or Data Integrity Failures | Hostile uploads (polyglot, bombs, names), mass assignment, code integrity | Image re-encoding, `$fillable` tripwire, scans for eval/unserialize, no foreign scripts | A08UploadAttackTest (15), A08MassAssignmentAndIntegrityTest (21) | no weakness found |
| A09 Security Logging & Alerting Failures | Missing alert on attack, secrets in logs | activity_logs, lockout alert (**fix**), `security:report` | A09LoggingAlertingTest (6) | weakness fixed |
| A10 Mishandling of Exceptional Conditions | Broken input, huge input, failure half-way, wrong method, fail-closed | Validation, transactions (**fix**), custom 405 (**fix**), deny by default | A10ExceptionalConditionsTest (7) | 2 weaknesses fixed |

(Server-Side Request Forgery was merged into A01 in the 2025 list; the app never fetches addresses supplied by users, so it is not applicable.)

## 3. Weaknesses found and fixed

| # | OWASP | Weakness | How demonstrated | Fix | File |
|---|-------|----------|------------------|-----|------|
| 1 | A07 | A stolen session stayed valid after the victim changed the password | test red + two-browser check | other sessions deleted on password change | ProfileController |
| 2 | A02 | No protective headers on answers | test red + `curl -i` | SecurityHeaders middleware | SecurityHeaders.php, bootstrap/app.php |
| 3 | A02 | Inline script blocked any strict Content-Security-Policy | review | script moved to a file; CSP given for the frontend host | index.html, theme-init.js |
| 4 | A10 | Wrong HTTP method revealed route hints | test red | plain 405 answer | bootstrap/app.php |
| 5 | A10 | A failure could leave a conversation without a message | test red (simulated failure) | database transaction | ConversationController |
| 6 | A09 | Nobody was alerted about password guessing | test red | warning log line + `security:report` | AuthController, SecurityReport.php |
| 7 | A06 | One account could post unlimited ads | test red | D-17 | AdvertisementController, config/marketplace.php |
| 8 | A06 | One account could message unlimited strangers | test red | D-18 | ConversationController |
| 9 | A06 | A blocked seller's ads stayed public | test red | D-19 | AdvertisementController, ConversationController |
| 10 | A06 | Write routes without any rate limit | test red | D-20 | routes/api.php |

Evidence to attach per row: the red test output (before) and the green output (after), copied from your terminal.

## 4. Accepted risks (honest limits)
1. Registering with an existing email says it is taken (needed to fix typos). Limited to 10 per minute per IP. No email verification exists (not in the SRS).
2. Local development uses http without the Secure cookie flag. Production needs https and `SESSION_SECURE_COOKIE=true`.
3. No two-factor login and no password reset by email (not in the SRS).
4. Alerts go to a log file and a command, not to a phone or email.
5. Limits stop volume, not a determined attacker with many accounts; two simultaneous requests can overshoot a limit by one or two.
6. Bait and switch (changing the price after chatting) and a user "report this ad" button are not in the SRS.

## 5. What this testing does NOT prove
- It tests our own code and settings locally. It is not a professional penetration test, and it does not cover the final hosting (https, firewall, server headers on `/storage` and on the React host, backups).
- The frontend has no automated tests; its security rests on React's output encoding, the source scan and the manual XSS steps.
- Dependency safety changes every week: re-run the audits before the final presentation.

## 6. Production deployment checklist (for Phase 18)
`APP_ENV=production`, `APP_DEBUG=false` · https everywhere, `SESSION_SECURE_COOKIE=true`, HSTS · only the `public` folder is the web root · `FRONTEND_URL` and `SANCTUM_STATEFUL_DOMAINS` set to the real domains · frontend host sends the headers from `FRONTEND-SECURITY-HEADERS.md` · web server sends `X-Content-Type-Options: nosniff` for `/storage` · `php artisan config:cache route:cache` · `npm ci` and `npm run build` · database user with only the rights the app needs · scheduled backups · run `security:report` daily · re-run `phase17-retest.ps1`.
