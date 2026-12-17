# Security test log (feeds Phase 18)

OWASP Top 10:2025. Method per attack: Build -> Test -> Weakness -> Demonstrate -> Fix -> Retest -> Document.

| ID | OWASP | Attack | Where | Result before | Fix | Result after | Evidence |
|----|-------|--------|-------|---------------|-----|--------------|----------|
| A01-1 | A01 | IDOR: edit / delete / upload to another user's ad | PUT/DELETE/POST /api/advertisements/{id}... | pending your run | none needed expected | pending | A01BrokenAccessControlTest |
| A01-2 | A01 | Create or move an ad in another user's name | POST/PUT /api/advertisements | pending | none | pending | same file |
| A01-3 | A01 | IDOR on conversations (read, write, list) | /api/conversations... | pending | none | pending | same file |
| A01-4 | A01 | Privilege escalation via role/status in register and profile | /api/register, /api/profile | pending | none | pending | same file |
| A01-5 | A01 | Forced browsing of 8 admin routes (user, guest) | /api/admin/* | pending | none | pending | same file |
| A01-6 | A01 | Private data leak and removed-ad guessing | GET /api/advertisements/{id} | pending | none | pending | same file |

Fill "Result before/after" with what you actually saw (passed / red block).
