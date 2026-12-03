// @ts-check
/**
 * Report date presets (spec 11 §3, ADR 035 item 21), mirroring the backend's `DateRange`: business days in Manila;
 * a cut-off is the 1st–15th or the 16th–end of the month.
 */

/** @type {Record<string, string>} */
export const PRESETS = {
  today: 'Today',
  this_cutoff: 'This cut-off',
  this_month: 'This month',
  last_month: 'Last month',
  custom: 'Custom range',
};

/** @param {number} y @param {number} m 1-12 */
const lastDay = (y, m) => new Date(Date.UTC(y, m, 0)).getUTCDate();
/** @param {number} y @param {number} m @param {number} d */
const iso = (y, m, d) => `${String(y).padStart(4, '0')}-${String(m).padStart(2, '0')}-${String(d).padStart(2, '0')}`;

/**
 * The range a preset covers on `today` (YYYY-MM-DD). `custom` returns today–today.
 * @param {string} preset
 * @param {string} today
 * @returns {{ from: string, to: string }}
 */
export function presetRange(preset, today) {
  const [y, m, d] = today.split('-').map(Number);
  switch (preset) {
    case 'this_cutoff':
      return d <= 15
        ? { from: iso(y, m, 1), to: iso(y, m, 15) }
        : { from: iso(y, m, 16), to: iso(y, m, lastDay(y, m)) };
    case 'this_month':
      return { from: iso(y, m, 1), to: iso(y, m, lastDay(y, m)) };
    case 'last_month': {
      const [py, pm] = m === 1 ? [y - 1, 12] : [y, m - 1];
      return { from: iso(py, pm, 1), to: iso(py, pm, lastDay(py, pm)) };
    }
    default:
      return { from: today, to: today };
  }
}

/** Days from `from` to `to` inclusive. @param {string} from @param {string} to */
export function daysIn(from, to) {
  return Math.round((Date.parse(`${to}T00:00:00Z`) - Date.parse(`${from}T00:00:00Z`)) / 86_400_000) + 1;
}
