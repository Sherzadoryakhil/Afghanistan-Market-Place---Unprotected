# Security test log: A05 Injection (add these rows to SECURITY-TEST-LOG.md)

| ID | OWASP | Attack | Where | Result before | Fix | Result after | Evidence |
|----|-------|--------|-------|---------------|-----|--------------|----------|
| A05-1 | A05 | SQL injection in search text (8 payloads: OR 1=1, UNION, stacked, quotes, wildcards) | GET /api/advertisements?q= | pending your run | none expected (bound parameters, escaped LIKE) | pending | A05SqlInjectionTest |
| A05-2 | A05 | SQL injection in filters, sort, page, ids (8 payloads) | GET /api/advertisements?... | pending | none expected (validation rules, whereNumber) | pending | same |
| A05-3 | A05 | SQL injection in login email/password | POST /api/login | pending | none expected | pending | same |
| A05-4 | A05 | Second-order SQL injection (SQL text saved in ad and message, used again) | POST /api/advertisements, messages | pending | none expected | pending | same |
| A05-5 | A05 | Stored XSS payloads in ad, message, profile name | API + React | pending | none expected (D-16: output encoding in React) | pending | A05XssTest + manual step |
| A05-6 | A05 | Dangerous HTML sinks added to React code | frontend/src | pending | none expected | pending | test_frontend_source_has_no_dangerous_html_sinks |
