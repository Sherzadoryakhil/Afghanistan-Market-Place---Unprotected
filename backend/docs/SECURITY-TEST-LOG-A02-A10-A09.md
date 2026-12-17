# Security test log: A02, A10, A09 (add these rows to SECURITY-TEST-LOG.md)

| ID | OWASP | Attack / weakness | Result before | Fix | Result after | Evidence |
|----|-------|-------------------|---------------|-----|--------------|----------|
| A02-1 | A02 | Clickjacking / sniffing: no protective headers on answers | **red (weakness)** | SecurityHeaders middleware (all answers, incl. errors) | | A02SecurityHeadersAndConfigTest |
| A02-2 | A02 | API answers without a Content-Security-Policy | **red** | CSP `default-src 'none'` on /api and /sanctum | | same |
| A02-3 | A02 | Downgrade to http (HSTS) | **red** | HSTS only over https | | same |
| A02-4 | A02 | Internal details leaked in error pages (APP_DEBUG) | green with debug off; control test shows the leak with debug on | production must keep APP_DEBUG=false | | same + manual |
| A02-5 | A02 | Forgotten files in public/, exposed debug routes | green expected | none | | same |
| A02-6 | A02 | Inline script in index.html blocks a strict CSP | weakness (noted in Task 2) | moved to public/theme-init.js; CSP given in docs | | docs/FRONTEND-SECURITY-HEADERS.md + manual |
| A10-1 | A10 | Broken/huge/null-byte input | green expected | none | | A10ExceptionalConditionsTest |
| A10-2 | A10 | Afghan-language text and emoji round trip | green expected (needs utf8mb4) | none | | same |
| A10-3 | A10 | Wrong HTTP method reveals route hints | **red** | custom 405 answer | | same |
| A10-4 | A10 | **Failure half-way leaves an empty conversation** | **red (weakness)** | DB::transaction in startFromAd and reply | | same |
| A10-5 | A10 | Suspended/blocked users denied everywhere (fail closed) | green expected | none | | same |
| A09-1 | A09 | Security events logged with IP, never with passwords | green expected | none | | A09LoggingAlertingTest |
| A09-2 | A09 | **No alerting when someone guesses passwords** | **red (weakness)** | Log::warning alert (email hashed) + `php artisan security:report` | | same |

Honest limits (write in the report): the alert goes to the application log (storage/logs/laravel.log); in production it would be forwarded to e-mail or a chat service. The security report is run by hand. Server-level headers for /storage files and for the React host must be set in the web server configuration.
