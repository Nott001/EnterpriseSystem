// @ts-check
/**
 * The employee's history from `GET /employees/{id}/timeline` (spec 07 §4): who did what and when,
 * with changed fields. Values the audit log redacted show as "Redacted".
 */
import { html } from '../../core/html.js';
import { formatDateTime } from '../../core/regional.js';
import { SENSITIVE_LABELS } from './shared.js';

/** @type {Record<string, string>} */
const ACTIONS = {
  'employee.created': 'Registered',
  'employee.updated': 'Updated',
  'employee.archived': 'Archived',
  'employee.reinstated': 'Reinstated',
  'employee.sensitive_revealed': 'Sensitive fields viewed',
  'employee.photo_updated': 'Photo updated',
  'employee.photo_removed': 'Photo removed',
};

/** @param {unknown} value */
function shown(value) {
  if (value === '[REDACTED]') return html`<span class="tag tag--gray">Redacted</span>`;
  if (value === null || value === undefined || value === '') return html`<span class="text-muted">empty</span>`;
  if (Array.isArray(value)) return value.map((v) => SENSITIVE_LABELS[String(v)] ?? String(v)).join(', ');
  return String(value);
}

/** @param {string} key */
function fieldLabel(key) {
  return SENSITIVE_LABELS[key] ?? key.replace(/_/g, ' ').replace(/^./, (c) => c.toUpperCase());
}

/**
 * @param {Array<{ action: string, occurred_at: string, actor_name: string | null, changes: any, reason: string | null }>} entries
 * @param {import('../../core/regional.js').Regional} [regional]
 */
export function timelineList(entries, regional) {
  if (entries.length === 0) return html`<p class="text-muted">No history yet.</p>`;
  return html`<ol class="timeline">
    ${entries.map((e) => {
      const after = e.changes?.after && typeof e.changes.after === 'object' ? e.changes.after : {};
      const before = e.changes?.before && typeof e.changes.before === 'object' ? e.changes.before : {};
      const keys = Object.keys(after);
      return html`<li class="timeline__item">
        <p class="timeline__head">
          <strong>${ACTIONS[e.action] ?? e.action}</strong>
          <span class="text-muted">
            · ${e.actor_name ?? 'System'} ·
            <time datetime="${e.occurred_at}">${formatDateTime(e.occurred_at, regional)}</time></span
          >
        </p>
        ${
          keys.length > 0
            ? html`<ul class="timeline__changes">
                ${keys.map(
                  (k) =>
                    html`<li>
                      ${fieldLabel(k)}: ${k in before ? html`${shown(before[k])} → ` : null}${shown(after[k])}
                    </li>`,
                )}
              </ul>`
            : null
        }
        ${e.reason ? html`<p class="timeline__reason">Reason: ${e.reason}</p>` : null}
      </li>`;
    })}
  </ol>`;
}
