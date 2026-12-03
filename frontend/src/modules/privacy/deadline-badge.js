// @ts-check
/**
 * Deadline text for DSAR due dates and the 72-hour NPC breach clock (spec 12, ADR 036 item 22).
 * The remaining time is always written out, so the badge still means something without colour
 * (WCAG 1.4.1). Badges are used in lists, detail pages and the Pending actions widget.
 */
import { html } from '../../core/html.js';

const HOUR = 3_600_000;
const MINUTE = 60_000;

/**
 * Human text for the time left until `deadline`. Past deadlines read "Overdue" and add how
 * long they have been overdue once that is at least an hour.
 * @param {string | null | undefined} deadline ISO 8601 timestamp.
 * @param {number} [now] Milliseconds since epoch (tests freeze it).
 */
export function deadlineText(deadline, now = Date.now()) {
  const at = Date.parse(deadline ?? '');
  if (Number.isNaN(at)) return '';
  const remaining = at - now;
  if (remaining <= 0) {
    const hours = Math.floor(-remaining / HOUR);
    return hours >= 1 ? `Overdue by ${hours} h` : 'Overdue';
  }
  const hours = Math.floor(remaining / HOUR);
  if (hours >= 1) return `${hours} h left`;
  const minutes = Math.max(1, Math.ceil(remaining / MINUTE));
  return `${minutes} min left`;
}

/**
 * @param {string | null | undefined} deadline
 * @param {number} [now]
 * @returns {'green' | 'gray' | 'amber' | 'red'}
 */
export function deadlineTone(deadline, now = Date.now()) {
  const at = Date.parse(deadline ?? '');
  if (Number.isNaN(at)) return 'gray';
  const remaining = at - now;
  if (remaining <= 0) return 'red';
  if (remaining <= 24 * HOUR) return 'red';
  if (remaining <= 48 * HOUR) return 'amber';
  return 'gray';
}

/** @param {'dsar' | 'breach'} kind */
function kindLabel(kind) {
  return kind === 'breach' ? 'NPC breach notification deadline' : 'DSAR due date';
}

/**
 * @param {string | null | undefined} deadline
 * @param {{ kind?: 'dsar' | 'breach', now?: number, label?: string }} [options]
 * @returns {DocumentFragment}
 */
export function deadlineBadge(deadline, { kind = 'dsar', now = Date.now(), label } = {}) {
  const remaining = deadlineText(deadline, now);
  if (!remaining) return html`<span class="text-muted">—</span>`;
  const tone = deadlineTone(deadline, now);
  const name = label ?? kindLabel(kind);
  return html`<span class="tag tag--${tone}" data-deadline="${kind}" title="${`${name}: ${remaining}`}">
    <svg class="i" aria-hidden="true" focusable="false"
      ><use href="/icons.svg#${tone === 'red' ? 'i-alert' : 'i-clock'}"></use
    ></svg>
    <span>${remaining}</span>
    <span class="visually-hidden">${` (${name})`}</span>
  </span>`;
}
