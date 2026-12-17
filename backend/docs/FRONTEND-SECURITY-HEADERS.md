# Security headers for the React frontend (production)

The backend now sends its own headers on every API answer. The React pages are
static files, so the server that hosts them (nginx, Apache, a hosting panel) must send these:

    Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data: https://API-HOST; connect-src 'self' https://API-HOST; font-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'
    X-Content-Type-Options: nosniff
    X-Frame-Options: DENY
    Referrer-Policy: strict-origin-when-cross-origin
    Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()
    Strict-Transport-Security: max-age=31536000; includeSubDomains     (only with https)

Replace API-HOST with the real API address (for local testing: http://localhost:8000).

Why each part of the CSP:
- `script-src 'self'`: only our own script files run. An injected `<script>` or `onerror=` handler is refused by the browser even if XSS got through. This is why the inline theme script moved to `public/theme-init.js`.
- `style-src ... 'unsafe-inline'`: React sets some `style={{...}}` attributes (skeleton widths, hero tag positions). Scripts are the dangerous part, so we accept this trade-off.
- `img-src ... data:`: the hero pattern is an inline SVG background; uploaded pictures come from the API host.
- `frame-ancestors 'none'`: nobody can frame our site (clickjacking).

Test it locally with the real production build (the Vite dev server uses inline scripts and would break):
1. Add to `frontend/vite.config.js`, inside `defineConfig({ ... })`:
```js
  preview: {
    headers: {
      'Content-Security-Policy': "default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data: http://localhost:8000; connect-src 'self' http://localhost:8000; font-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'",
      'X-Content-Type-Options': 'nosniff',
      'X-Frame-Options': 'DENY',
      'Referrer-Policy': 'strict-origin-when-cross-origin',
    },
  },
```
2. Stop `npm run dev`. Then:  `npm run build`  and  `npm run preview -- --port 5173 --strictPort`
3. Open http://localhost:5173, press F12 -> Console. Expected: no "Refused to ..." CSP messages; login, theme toggle, search, hero and ad pictures all work.
