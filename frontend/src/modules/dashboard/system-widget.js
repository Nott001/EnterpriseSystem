// @ts-check
/**
 * Dashboard "System" widget (spec 06 §2): app version, the last audit-chain verification and the
 * failed background jobs. Data from `GET /dashboard` key `system`:
 * `{ app_version, audit_last_verified: { at, valid, checked } | null, failed_jobs }`.
 * Read-only: its only control is the "Open audit log" link, shown with `audit.read`
 * (acceptance criterion 2: an Auditor sees no write actions).
 */
import { html } from '../../core/html.js';
import { formatDateTime } from '../../core/regional.js';
import { count, fact, icon, regionalOf, statusTag } from './widget-session.js';

/**
 * @param {import('./widget-session.js').WidgetSession} session
 * @returns {import('../../core/widget-registry.js').WidgetRenderer}
 */
export function createSystemWidget(session) {
  return {
    title: 'System',
    render(data) {
      const d = data && typeof data === 'object' ? data : {};
      const v = d.audit_last_verified && typeof d.audit_last_verified === 'object' ? d.audit_last_verified : null;
      const audit = v
        ? html`${
              v.valid === true ? statusTag('Valid', 'green', 'i-check-circle') : statusTag('Invalid', 'red', 'i-alert')
            }
            <span class="dash-muted"
              >${count(v.checked)} entries checked ·
              <time datetime="${v.at}">${formatDateTime(String(v.at ?? ''), regionalOf(session))}</time></span
            >`
        : statusTag('Never verified', 'gray', 'i-info');
      const failed = typeof d.failed_jobs === 'number' ? d.failed_jobs : null;
      return html`<dl class="dash-facts">
          ${fact('App version', html`<span class="dash-mono">${String(d.app_version ?? '—')}</span>`)}
          ${fact('Audit chain', audit)}
          ${fact(
            'Failed jobs',
            html`<span class="dash-num" data-failed-jobs>${count(failed)}</span>${
                failed ? html` ${statusTag('Needs attention', 'amber', 'i-alert')}` : null
              }`,
          )}
        </dl>
        ${
          session.can('audit.read')
            ? html`<p class="dash-actions">
                <a class="dash-link" href="/admin/audit">${icon('i-book')}<span>Open audit log</span></a>
              </p>`
            : null
        }`;
    },
  };
}
