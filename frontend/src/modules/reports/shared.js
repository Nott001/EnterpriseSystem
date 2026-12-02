// @ts-check
/** Formatting and small renderers shared by the report pages (spec 11). */
import { formatCentavos } from '../../core/money.js';

export { errorText, formAlert, showAlert } from '../account/shared.js';
export { pageHead } from '../pos-admin/shared.js';

/** @param {unknown} centavos */
export const peso = (centavos) => (centavos === null || centavos === undefined ? '' : formatCentavos(Number(centavos)));

/** @param {unknown} n */
export const num = (n) => (typeof n === 'number' && Number.isFinite(n) ? n.toLocaleString('en-US') : '');

/** Parts per million → "12.5%". @param {unknown} ppm */
export const percent = (ppm) => (typeof ppm === 'number' ? `${(ppm / 10_000).toFixed(1)}%` : '');

/** ISO instant → "2026-11-03 14:05" in Manila. @param {unknown} instant */
export function manilaTime(instant) {
  if (typeof instant !== 'string' || instant === '') return '';
  const t = Date.parse(instant);
  if (Number.isNaN(t)) return '';
  return new Date(t + 8 * 3_600_000).toISOString().slice(0, 16).replace('T', ' ');
}

/** @param {string} id */
export const icon = (id) => {
  const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
  svg.setAttribute('class', 'i');
  svg.setAttribute('aria-hidden', 'true');
  svg.setAttribute('focusable', 'false');
  const use = document.createElementNS('http://www.w3.org/2000/svg', 'use');
  use.setAttribute('href', `/icons.svg#${id}`);
  svg.append(use);
  return svg;
};

/** @type {Record<string, string>} */
export const METHODS = { CASH: 'Cash', CARD_EXTERNAL: 'Card', EWALLET_EXTERNAL: 'E-wallet' };

export const WEEKDAYS = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
