// @ts-check
/**
 * Navigation registry (spec 06 §2). Modules register their entries; the shell renders what the
 * session permits, grouped by area. Nothing is hard-coded in the shell.
 */

/** Area groups in display order. "POS admin" holds the catalog builder (spec 08, ADR 029 item 20). */
export const NAV_GROUPS = /** @type {const} */ ([
  'Dashboard',
  'POS',
  'POS admin',
  'People',
  'Payroll',
  'Reports',
  'Administration',
]);

/** @typedef {typeof NAV_GROUPS[number]} NavGroupName */

/**
 * @typedef {object} NavEntry
 * @property {string} label
 * @property {string} icon Sprite id in /icons.svg, e.g. `i-users`.
 * @property {string} route Path the entry links to.
 * @property {string | null} permission Permission code required to see the entry (null: any signed-in user).
 * @property {NavGroupName} group
 * @property {number} order Position within the group (lower first).
 */

/** @typedef {{ group: NavGroupName, items: NavEntry[] }} NavGroup */
/** @typedef {{ hasPermission: (code: string) => boolean }} PermissionSource */

export function createNavRegistry() {
  /** @type {NavEntry[]} */
  const entries = [];
  /** @type {Set<() => void>} */
  const listeners = new Set();

  return {
    /** @param {NavEntry} entry */
    register(entry) {
      if (!NAV_GROUPS.includes(entry.group)) throw new Error(`Unknown nav group: ${entry.group}`);
      if (entries.some((e) => e.route === entry.route))
        throw new Error(`A nav entry for ${entry.route} already exists`);
      entries.push(Object.freeze({ ...entry }));
      for (const fn of listeners) fn();
    },

    /**
     * Permitted entries, grouped and ordered; empty groups are left out.
     * @param {PermissionSource} session
     * @returns {NavGroup[]}
     */
    groups(session) {
      return NAV_GROUPS.map((group) => ({
        group,
        items: entries
          .filter((e) => e.group === group && (!e.permission || session.hasPermission(e.permission)))
          .sort((a, b) => a.order - b.order || a.label.localeCompare(b.label)),
      })).filter((g) => g.items.length > 0);
    },

    /** @param {() => void} fn @returns {() => void} */
    subscribe(fn) {
      listeners.add(fn);
      return () => listeners.delete(fn);
    },
  };
}

/** The app's registry. */
export const navRegistry = createNavRegistry();
