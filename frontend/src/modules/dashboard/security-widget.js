// @ts-check
/**
 * Dashboard "Security" widget (spec 06 §2): two-step verification status, the previous sign-in and
 * the number of active sessions. Data from `GET /dashboard` key `security`:
 * `{ mfa_enrolled, mfa_required, previous_login_at, previous_login_ip, active_sessions }`.
 */
import { html } from '../../core/html.js';
import { formatDateTime } from '../../core/regional.js';
import { count, fact, regionalOf, statusTag } from './widget-session.js';

/**
 * @param {import('./widget-session.js').WidgetSession} session
 * @returns {import('../../core/widget-registry.js').WidgetRenderer}
 */
export function createSecurityWidget(session) {
  return {
    title: 'Security',
    render(data) {
      const d = data && typeof data === 'object' ? data : {};
      const enrolled = d.mfa_enrolled === true;
      const mfa = enrolled
        ? statusTag('On', 'green', 'i-check-circle')
        : d.mfa_required
          ? html`${statusTag('Required, not set up', 'red', 'i-alert')}
              <a class="dash-link" href="/account" data-mfa-setup>Set up two-step verification</a>`
          : statusTag('Off', 'gray', 'i-info');
      const when =
        typeof d.previous_login_at === 'string' ? formatDateTime(d.previous_login_at, regionalOf(session)) : '';
      const previous = when
        ? html`<time datetime="${d.previous_login_at}">${when}</time>${
              d.previous_login_ip ? html`<span class="dash-muted"> from ${String(d.previous_login_ip)}</span>` : null
            }`
        : 'This is your first sign-in';
      return html`<dl class="dash-facts">
          ${fact('Two-step verification', mfa)} ${fact('Previous sign-in', previous)}
          ${fact('Active sessions', html`<span class="dash-num" data-active-sessions>${count(d.active_sessions)}</span>`)}
        </dl>
        <p class="dash-actions"><a class="dash-link" href="/account">Manage your account and sessions</a></p>`;
    },
  };
}
