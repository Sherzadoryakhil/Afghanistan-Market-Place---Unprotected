import { useCallback, useEffect, useMemo, useState } from 'react';
import { ThemeContext } from './ThemeContext.js';

const STORAGE_KEY = 'theme';
const DARK_QUERY = '(prefers-color-scheme: dark)';

/** The saved choice, or null when the visitor never chose. Storage may be blocked. */
function readChoice() {
  try {
    const saved = localStorage.getItem(STORAGE_KEY);
    return saved === 'light' || saved === 'dark' ? saved : null;
  } catch {
    return null;
  }
}

function readSystem() {
  return window.matchMedia?.(DARK_QUERY).matches ? 'dark' : 'light';
}

/**
 * Light and dark mode.
 *  - Until the visitor presses the toggle, the device setting is followed (and follows changes).
 *  - After that, the choice is remembered in this browser (localStorage: a per-viewer convenience,
 *    never sent to the server and never used for anything private).
 */
export function ThemeProvider({ children }) {
  const [choice, setChoice] = useState(readChoice);
  const [system, setSystem] = useState(readSystem);

  // Follow the device setting while no choice was made.
  useEffect(() => {
    const query = window.matchMedia?.(DARK_QUERY);
    if (!query) return undefined;

    const onChange = (event) => setSystem(event.matches ? 'dark' : 'light');
    query.addEventListener('change', onChange);
    return () => query.removeEventListener('change', onChange);
  }, []);

  const theme = choice ?? system;

  // Tell the stylesheet which theme to use.
  useEffect(() => {
    const root = document.documentElement;
    if (choice) root.setAttribute('data-theme', choice);
    else root.removeAttribute('data-theme');
  }, [choice]);

  const toggleTheme = useCallback(() => {
    const next = theme === 'dark' ? 'light' : 'dark';
    setChoice(next);

    try {
      localStorage.setItem(STORAGE_KEY, next);
    } catch {
      // Not remembered after a reload, but it still works for this visit.
    }
  }, [theme]);

  const value = useMemo(() => ({ theme, toggleTheme }), [theme, toggleTheme]);

  return <ThemeContext.Provider value={value}>{children}</ThemeContext.Provider>;
}
