// @ts-check
/**
 * Building blocks shared by the Privacy Center pages (spec 12). Everything here is presentation
 * only; permissions are re-checked by the API.
 */
import { html } from '../../core/html.js';
import { DEFAULT_REGIONAL, formatDate, formatDateTime } from '../../core/regional.js';
import { session as appSession } from '../../core/session.js';
import { getAppContext } from '../auth/context.js';
import { errorText } from '../account/shared.js';

export { errorText };

/** @typedef {import('../../core/api-client.js').ApiClient} ApiClient */
/**
 * @typedef {object} PrivacySession
 * @property {(code: string) => boolean} can
 * @property {() => { regional?: import('../../core/regional.js').Regional } | null} me
 */

/**
 * @typedef {object} PrivacyDeps
 * @property {ApiClient} api
 * @property {PrivacySession} session
 * @property {(path: string) => unknown} [navigate]
 */

/** @typedef {() => PrivacyDeps} GetPrivacyDeps */

/** @type {GetPrivacyDeps} */
export function privacyDeps() {
  const { api, navigate } = getAppContext();
  return { api, session: appSession, navigate: (path) => navigate(path) };
}

/** @param {PrivacySession} session */
export const regionalOf = (session) => session.me()?.regional ?? DEFAULT_REGIONAL;

/** @param {string | null | undefined} iso @param {PrivacySession} session */
export const dateText = (iso, session) => formatDate(iso ?? '', regionalOf(session)) || '—';

/** @param {string | null | undefined} iso @param {PrivacySession} session */
export const dateTimeText = (iso, session) => formatDateTime(iso ?? '', regionalOf(session)) || '—';

/**
 * @param {unknown} value
 * @returns {any[]}
 */
export const asArray = (value) => (Array.isArray(value) ? value : []);

/** @param {any} record */
export const idOf = (record) => String(record?.id ?? record?.ulid ?? '');

/** @param {unknown} value @param {string} [fallback] */
export const text = (value, fallback = '—') =>
  value === null || value === undefined || value === '' ? fallback : String(value);

/**
 * A tag whose meaning is in its text, never in its colour alone.
 * @param {string} label
 * @param {'green' | 'gray' | 'red' | 'amber' | 'blue'} tone
 * @param {string} [iconId]
 */
export const tag = (label, tone, iconId) =>
  html`<span class="tag tag--${tone}"
    >${
      iconId
        ? html`<svg class="i" aria-hidden="true" focusable="false"><use href="/icons.svg#${iconId}"></use></svg>`
        : null
    }${label}</span
  >`;

/** @type {Record<string, { label: string, tone: 'green' | 'gray' | 'red' | 'amber' | 'blue' }>} */
export const DSAR_STATUS = {
  received: { label: 'Received', tone: 'blue' },
  verified: { label: 'Identity verified', tone: 'blue' },
  in_progress: { label: 'In progress', tone: 'amber' },
  completed: { label: 'Completed', tone: 'green' },
  denied: { label: 'Denied', tone: 'red' },
};

/** @param {string} status */
export const dsarStatusTag = (status) => {
  const entry = DSAR_STATUS[status] ?? { label: text(status), tone: /** @type {const} */ ('gray') };
  return tag(entry.label, entry.tone);
};

/** @type {Record<string, string>} */
export const DSAR_TYPE = {
  access: 'Access / portability',
  correction: 'Correction',
  objection: 'Objection',
  erasure: 'Erasure / blocking',
  withdraw_consent: 'Withdrawal of consent',
};

/** @param {string} type */
export const dsarTypeLabel = (type) => DSAR_TYPE[type] ?? text(type);

/** @type {Record<string, { label: string, tone: 'green' | 'gray' | 'red' | 'amber' | 'blue' }>} */
export const INCIDENT_STATUS = {
  open: { label: 'Open', tone: 'amber' },
  contained: { label: 'Contained', tone: 'blue' },
  closed: { label: 'Closed', tone: 'green' },
};

/** @param {string} status */
export const incidentStatusTag = (status) => {
  const entry = INCIDENT_STATUS[status] ?? { label: text(status), tone: /** @type {const} */ ('gray') };
  return tag(entry.label, entry.tone);
};

/** @type {Record<string, { label: string, tone: 'green' | 'gray' | 'red' | 'amber' }>} */
export const SEVERITY = {
  low: { label: 'Low', tone: 'gray' },
  medium: { label: 'Medium', tone: 'amber' },
  high: { label: 'High', tone: 'red' },
  critical: { label: 'Critical', tone: 'red' },
};

/** @param {string} severity */
export const severityTag = (severity) => {
  const entry = SEVERITY[severity] ?? { label: text(severity), tone: /** @type {const} */ ('gray') };
  return tag(entry.label, entry.tone);
};

/** @type {Record<string, string>} */
export const ACTIONS = {
  received: 'Request logged',
  verified: 'Identity verified',
  in_progress: 'Work started',
  correction_opened: 'Correction opened',
  denied: 'Request denied',
  due_extended: 'Due date extended',
  note_updated: 'Working note updated',
  attachment_added: 'Attachment added',
  exported: 'Access bundle generated',
  anonymized: 'Erasure run',
  held: 'Erasure held by a legal hold',
  completed: 'Request completed',
  recorded: 'Incident recorded',
  updated: 'Incident updated',
  note: 'Timeline note',
  breach_marked: 'Marked as a personal data breach',
  breach_cleared: 'Breach flag cleared',
  status_open: 'Reopened',
  status_contained: 'Contained',
  npc_notified: 'NPC notified',
  subjects_notified: 'Data subjects notified',
  subjects_not_notified: 'Data subjects not notified',
  reminder_24h: '24-hour breach reminder sent',
  reminder_48h: '48-hour breach reminder sent',
  reminder_66h: '66-hour breach reminder sent',
  overdue: 'NPC deadline passed',
  closed: 'Incident closed',
};

/** @param {string} action */
export const actionLabel = (action) => ACTIONS[action] ?? text(action).replaceAll('_', ' ');

/**
 * Replaces a host with a loading paragraph, then the final content. On failure it shows a
 * retryable-looking, plain alert (no button: the tab is reopened by switching tabs).
 * @param {HTMLElement} host
 * @param {Promise<DocumentFragment | Node> | (() => Promise<DocumentFragment | Node>)} work
 */
export async function loadInto(host, work) {
  host.replaceChildren(html`<p class="text-muted" role="status">Loading…</p>`);
  try {
    host.replaceChildren(await (typeof work === 'function' ? work() : work));
  } catch (error) {
    const message = errorText(error);
    host.replaceChildren(
      html`<div class="alert alert--danger" role="alert">
        <svg class="i" aria-hidden="true" focusable="false"><use href="/icons.svg#i-alert"></use></svg>
        <span class="alert__text">${message}</span>
      </div>`,
    );
  }
}

/**
 * A normalised error message for a failed action.
 * @param {unknown} error
 */
export function messageFor(error) {
  if (error instanceof Error) return error.message;
  return 'Something went wrong. Try again.';
}

/** @param {string} value @param {number} [size] */
export function shortRef(value, size = 8) {
  const raw = text(value, '');
  return raw.length > size ? raw.slice(-size) : raw || '—';
}
