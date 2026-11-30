// No-flash theme bootstrap (design system; ADR 009). Loaded as a file so the CSP holds.
// localStorage.theme is "light", "dark" or "system" (default: follow the OS).
(() => {
  'use strict';
  let saved = null;
  try {
    saved = window.localStorage.getItem('theme');
  } catch {
    // Storage can be blocked (privacy mode); fall back to the OS preference.
  }
  const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
  const theme = saved === 'light' || saved === 'dark' ? saved : prefersDark ? 'dark' : 'light';
  document.documentElement.setAttribute('data-theme', theme);
})();
