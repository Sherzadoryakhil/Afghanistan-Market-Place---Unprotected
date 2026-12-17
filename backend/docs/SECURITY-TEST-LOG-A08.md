# Security test log: A08 (add these rows to SECURITY-TEST-LOG.md)

| ID | OWASP | Attack | Where | Expected result | Fix | Result after | Evidence |
|----|-------|--------|-------|-----------------|-----|--------------|----------|
| A08-1 | A08 | PHP code hidden inside a JPEG comment segment | POST /api/advertisements/{id}/images | stored file has no code (re-encoded) | none (ImageSanitizer) | | A08UploadAttackTest |
| A08-2 | A08 | Lying about the type (PNG named .jpg, GIF named .jpg) | same | type from content; GIF refused | none | | same |
| A08-3 | A08 | Double extensions and path tricks in the file name | same | stored name always uuid.jpg/png/webp | none | | same |
| A08-4 | A08 | Truncated, empty, text and decompression-bomb files | same | 201 or 422, never 500 | none expected; see note on memory_limit | | same |
| A08-5 | A08 | Wrong shapes of the images field | same | 422 | none | | same |
| A08-6 | A08 | One bad file among good ones; 5-picture limit across requests | same | nothing stored; limit holds | none | | same |
| A08-7 | A08 | Mass assignment: role/status/ids/dates through ad, message, reply, admin status | various | extra fields ignored | none ($fillable + validated()) | | A08MassAssignmentAndIntegrityTest |
| A08-8 | A08 | Tripwire: dangerous columns become fillable in future | 5 models | test fails if so | n/a | | same (14 data sets) |
| A08-9 | A08 | Code integrity: eval/unserialize/shell calls; third-party scripts; lock files | app/, frontend/index.html | none found | none | | same |

Notes for the report:
- OWASP A08:2025 officially covers integrity of code and data (unsigned updates, insecure deserialization, CI/CD). Upload and mass-assignment attacks are usually filed under A01/A05/A06; we group them here as "data integrity" because the defence idea is the same: never trust what the client says about its own data.
- Residual risk: a 4000x4000 picture needs about 64 MB of memory to decode. If the server's memory_limit is small, lower ImageSanitizer::MAX_SIDE (for example 3000).
