# Security test log: A07 / A04 (add these rows to SECURITY-TEST-LOG.md)

| ID | OWASP | Attack | Where | Result before | Fix | Result after | Evidence |
|----|-------|--------|-------|---------------|-----|--------------|----------|
| A07-1 | A07 | Brute force login (5 wrong tries, then the right password) | POST /api/login | refused with 429 expected | none (5 tries / minute / email + IP, plus 30 / minute / IP) | | A07AuthenticationAttackTest |
| A07-2 | A07 | User enumeration through login answers | POST /api/login | identical answers expected | none (same message, dummy hash for unknown email) | | same |
| A07-3 | A07 | Login to blocked or suspended account | POST /api/login | 403 expected | none | | same |
| A07-4 | A07 | Weak passwords at registration (4 cases) | POST /api/register | 422 expected | none | | same |
| A07-5 | A07 | Guess the current password on the change form | PUT /api/profile/password | 429 after 5 expected | none (throttle:5,1) | | same |
| A07-6 | A07 | **Stolen session survives a password change** | PUT /api/profile/password | **test red: weakness found** | ProfileController::revokeOtherSessions deletes the user's other rows in the sessions table | green | same (step 1 red, step 2 green) |
| A04-1 | A04 | Password storage and leakage | DB, /api/user, /api/profile | bcrypt, no hash in responses expected | none | | A04CookiesCorsTest |
| A04-2 | A04 | Session cookie flags (HttpOnly, SameSite) | config/session.php | expected on | none | | same + DevTools check |
| A04-3 | A04 | Foreign website asks for cookie access (CORS) | OPTIONS /api/* | refused expected | none (only FRONTEND_URL allowed) | | same + evil.html |
| A04-4 | A04 | CSRF: request without token, and from a foreign site | PUT /api/profile, POST /api/logout | 419 / blocked expected | none (Sanctum CSRF + SameSite=Lax + CORS) | | manual steps |

Known and accepted (write in the report, do not hide):
- A07-R1: registering with an email that already exists says so (needed so a person can fix a typo). Mitigation: register is limited to 10 per minute per IP. A stricter design would send an email instead; out of scope (no email sending in the SRS).
- A04-R1: SESSION_SECURE_COOKIE=false and plain http only because this is local development. In production: HTTPS, SESSION_SECURE_COOKIE=true.
- No two-factor login and no password-reset by email (not in the SRS).
