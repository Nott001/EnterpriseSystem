// @ts-check
/**
 * One audit entry in an `app-drawer` (spec 06 §2): who, what, when, where, the before/after
 * diff of changed fields, the trace ID and the chain hashes. Values the server redacted
 * (`[REDACTED]`) show as a muted "Redacted" tag. Read-only: entries are never edited.
 */
import { ApiError } from '../../core/errors.js';
import { html } from '../../core/html.js';
import { DEFAULT_REGIONAL, formatDateTime } from '../../core/regional.js';
import '../../components/app-drawer.js';

/** @typedef {import('../../components/app-drawer.js').AppDrawer} AppDrawer */

export const REDACTED = '[REDACTED]';

/** @param {unknown} value */
export function displayValue(value) {
  if (value === REDACTED) return html`<span class="tag tag--gray">Redacted</span>`;
  if (value === null || value === undefined || value === '') return html`<span class="text-muted">—</span>`;
  if (typeof value === 'string') return value;
  return JSON.stringify(value);
}

/** @param {string} outcome */
export function outcomeTag(outcome) {
  const tone = outcome === 'success' ? 'green' : outcome === 'denied' ? 'amber' : 'red';
  const text = outcome ? outcome.charAt(0).toUpperCase() + outcome.slice(1) : 'Unknown';
  return html`<span class="tag tag--${tone}">${text}</span>`;
}

/** @param {{ subject_type?: string | null, subject_id?: string | null }} entry */
export function subjectText(entry) {
  if (!entry.subject_type && !entry.subject_id) return '—';
  return `${entry.subject_type ?? '—'} · ${entry.subject_id ?? '—'}`;
}

/**
 * @param {{ before?: Record<string, unknown> | null, after?: Record<string, unknown> | null } | null} changes
 */
function diffTable(changes) {
  if (!changes) return html`<p class="text-muted">This entry records no field changes.</p>`;
  const before = changes.before ?? {};
  const after = changes.after ?? {};
  const keys = [...new Set([...Object.keys(before), ...Object.keys(after)])];
  if (keys.length === 0) return html`<p class="text-muted">This entry records no field changes.</p>`;
  return html`<div class="table-wrap" role="region" aria-labelledby="audit-changes-title" tabindex="0">
    <table class="table diff-table" data-diff>
      <caption class="visually-hidden">
        Before and after values
      </caption>
      <thead>
        <tr>
          <th scope="col">Field</th>
          <th scope="col">Before</th>
          <th scope="col">After</th>
        </tr>
      </thead>
      <tbody>
        ${keys.map((key) => {
          const changed = JSON.stringify(before[key]) !== JSON.stringify(after[key]);
          return html`<tr class="${changed ? 'diff--changed' : ''}">
            <th scope="row" class="num">${key}</th>
            <td>${displayValue(before[key])}</td>
            <td>${displayValue(after[key])}</td>
          </tr>`;
        })}
      </tbody>
    </table>
  </div>`;
}

/**
 * @param {any} entry
 * @param {import('../../core/regional.js').Regional} regional
 */
function details(entry, regional) {
  const actor = entry.actor
    ? `${entry.actor.name ?? entry.actor.id}${Array.isArray(entry.actor.roles) && entry.actor.roles.length ? ` (${entry.actor.roles.join(', ')})` : ''}`
    : 'System';
  /** @type {Array<[string, unknown]>} */
  const rows = [
    ['When', formatDateTime(entry.occurred_at, regional)],
    ['Actor', actor],
    ['Action', html`<span class="num">${entry.action}</span>`],
    ['Outcome', outcomeTag(entry.outcome)],
    ['Subject', subjectText(entry)],
    ['Reason', entry.reason || '—'],
    ['IP address', entry.ip || '—'],
    ['Device', entry.user_agent || '—'],
    ['Terminal', entry.terminal_id || '—'],
    ['Trace ID', html`<span class="audit-hash">${entry.trace_id || '—'}</span>`],
  ];
  return html`<dl class="detail-list">
      ${rows.map(
        ([label, value]) =>
          html`<dt>${label}</dt>
            <dd>${value}</dd>`,
      )}
    </dl>
    <h3 class="form-section__title" id="audit-changes-title">Changes</h3>
    ${diffTable(entry.changes ?? null)}
    <h3 class="form-section__title">Chain</h3>
    <dl class="detail-list">
      <dt>Hash</dt>
      <dd class="audit-hash">${entry.hash || '—'}</dd>
      <dt>Previous hash</dt>
      <dd class="audit-hash">${entry.prev_hash || '—'}</dd>
    </dl>`;
}

/**
 * @param {{ api: import('../../core/api-client.js').ApiClient, regional?: import('../../core/regional.js').Regional }} options
 * @returns {{ element: AppDrawer, open: (id: string) => Promise<void> }}
 */
export function createDetailDrawer({ api, regional = DEFAULT_REGIONAL }) {
  const element = /** @type {AppDrawer} */ (document.createElement('app-drawer'));
  element.setAttribute('heading', 'Audit entry');
  let ticket = 0;

  return {
    element,
    async open(id) {
      const mine = ++ticket;
      element.body.replaceChildren(html`<p class="text-muted" aria-busy="true">Loading the entry…</p>`);
      element.open();
      try {
        const result = await api.get(`/audit-logs/${encodeURIComponent(id)}`);
        if (mine !== ticket) return;
        element.body.replaceChildren(html`<div class="stack">${details(result.data, regional)}</div>`);
      } catch (error) {
        if (mine !== ticket) return;
        const text = error instanceof ApiError ? error.detail || error.title : 'Something went wrong. Try again.';
        element.body.replaceChildren(html`<p class="alert alert--danger" role="alert">${text}</p>`);
      }
    },
  };
}
