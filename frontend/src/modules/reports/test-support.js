// Test helpers for the report pages. Imported by *.test.js files only; never by production code.
export { buttonNamed, fakeBackend, flush, problem, setChecked, typeInto } from '../account/test-support.js';

export const TODAY = '2026-11-20';
export const USER_ID = '01KB0SRR000000000000000001';

/** @param {string[]} permissions */
export function reportsSession(permissions) {
  return {
    can: (/** @type {string} */ code) => code.split('|').some((c) => permissions.includes(c)),
    me: () => ({
      user: { id: USER_ID },
      regional: { timezone: 'Asia/Manila', date_format: 'YYYY-MM-DD', currency_display: 'symbol' },
    }),
  };
}

/**
 * Deps for a page factory.
 * @param {any} api
 * @param {string[]} permissions
 */
export function depsFor(api, permissions = ['reports.sales']) {
  /** @type {string[]} */
  const visited = [];
  return {
    deps: {
      api,
      session: reportsSession(permissions),
      today: () => TODAY,
      navigate: (/** @type {string} */ p) => visited.push(p),
    },
    visited,
  };
}

/** @param {Record<string, any>[]} rows @param {Record<string, number>} [totals] */
export function page(rows, totals = {}) {
  return {
    body: {
      data: rows,
      meta: {
        page: { number: 1, size: 25, total: rows.length, total_pages: 1 },
        totals,
        range: { preset: 'today', from: TODAY, to: TODAY },
      },
    },
  };
}

/** Mounts a fresh container. */
export function mount() {
  document.body.replaceChildren();
  const container = document.createElement('main');
  document.body.append(container);
  return container;
}
