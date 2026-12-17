// Applies a saved light/dark choice BEFORE the page is painted, so there is no flash
// of the wrong theme. Only the words "light" or "dark" are ever accepted.
// It is a separate file (not inline in index.html) so a strict Content-Security-Policy
// can forbid inline scripts completely.
try {
  var saved = localStorage.getItem('theme');
  if (saved === 'light' || saved === 'dark') {
    document.documentElement.setAttribute('data-theme', saved);
  }
} catch (e) {
  /* storage blocked: the system setting is used */
}
