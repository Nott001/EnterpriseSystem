// @ts-check
/**
 * Date and money text following the regional settings (spec 06 §2, ADR 026 item 11). Values come
 * from `/auth/me` (`regional`); the defaults apply when signed out.
 */
import { formatCentavos } from './money.js';

/**
 * @typedef {object} Regional
 * @property {string} timezone IANA name, e.g. Asia/Manila.
 * @property {'YYYY-MM-DD' | 'MM/DD/YYYY' | 'DD/MM/YYYY' | 'MMM D, YYYY'} date_format
 * @property {'symbol' | 'code'} currency_display
 */

/** @type {Regional} */
export const DEFAULT_REGIONAL = Object.freeze({
  timezone: 'Asia/Manila',
  date_format: 'MMM D, YYYY',
  currency_display: 'symbol',
});

/** @type {Map<string, Intl.DateTimeFormat>} */
const formatters = new Map();

/** @param {string} timezone */
function partsFormatter(timezone) {
  let f = formatters.get(timezone);
  if (!f) {
    f = new Intl.DateTimeFormat('en-US', {
      timeZone: timezone,
      year: 'numeric',
      month: '2-digit',
      day: '2-digit',
      hour: '2-digit',
      minute: '2-digit',
      hourCycle: 'h23',
    });
    formatters.set(timezone, f);
  }
  return f;
}

const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

/** @param {string | null | undefined} iso @param {Regional} regional */
function parts(iso, regional) {
  if (!iso) return null;
  const ms = Date.parse(iso);
  if (Number.isNaN(ms)) return null;
  /** @type {Record<string, string>} */
  const p = {};
  for (const { type, value } of partsFormatter(regional.timezone).formatToParts(ms)) p[type] = value;
  return p;
}

/** @param {Record<string, string>} p @param {Regional['date_format']} pattern */
function datePart(p, pattern) {
  switch (pattern) {
    case 'YYYY-MM-DD':
      return `${p.year}-${p.month}-${p.day}`;
    case 'MM/DD/YYYY':
      return `${p.month}/${p.day}/${p.year}`;
    case 'DD/MM/YYYY':
      return `${p.day}/${p.month}/${p.year}`;
    default:
      return `${MONTHS[Number(p.month) - 1]} ${Number(p.day)}, ${p.year}`;
  }
}

/**
 * @param {string | null | undefined} iso ISO 8601 timestamp.
 * @param {Regional} [regional]
 */
export function formatDate(iso, regional = DEFAULT_REGIONAL) {
  const p = parts(iso, regional);
  return p ? datePart(p, regional.date_format) : '';
}

/**
 * @param {string | null | undefined} iso ISO 8601 timestamp.
 * @param {Regional} [regional]
 */
export function formatDateTime(iso, regional = DEFAULT_REGIONAL) {
  const p = parts(iso, regional);
  return p ? `${datePart(p, regional.date_format)} ${p.hour}:${p.minute}` : '';
}

/**
 * @param {number | bigint} centavos
 * @param {Regional} [regional]
 */
export function formatMoney(centavos, regional = DEFAULT_REGIONAL) {
  const text = formatCentavos(centavos);
  return regional.currency_display === 'code' ? text.replace('₱', 'PHP ') : text;
}
