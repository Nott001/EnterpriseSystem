// @ts-check
/**
 * Acknowledgments tab (spec 12 §2.1.3, ADR 037 item 20). For one notice version: which active users
 * acknowledged it and when, and who is still pending (listed first).
 */
import '../../components/app-data-table.js';
import '../../components/app-form-field.js';
import { html } from '../../core/html.js';
import { asArray, dateTimeText, errorText, tag, text } from './shared.js';
import { createPrivacyApi } from './services/privacy-api.js';

/** @typedef {import('./shared.js').PrivacyDeps} PrivacyDeps */
/** @typedef {import('../../components/app-data-table.js').AppDataTable} AppDataTable */

/** @param {HTMLElement} host @param {PrivacyDeps} deps */
export async function acknowledgmentsTab(host, deps) {
  const api = createPrivacyApi(deps.api);
  let latest = 1;
  try {
    const { data } = await deps.api.get('/privacy/notice');
    latest = Number(data?.version ?? 1) || 1;
  } catch {
    // No notice published yet: the field still accepts a version number.
  }
  host.replaceChildren(
    html`<section class="card" data-acknowledgments-tab>
      <div class="card__head">
        <div>
          <h2 class="card__title">Notice acknowledgments</h2>
          <p class="card__sub">Active users only. Pending users see the notice when they next sign in.</p>
        </div>
      </div>
      <div class="card__body stack">
        <form class="form-grid" data-ack-form novalidate>
          <app-form-field label="Notice version" required>
            <input
              class="input num"
              name="version"
              type="text"
              inputmode="numeric"
              autocomplete="off"
              value="${String(latest)}"
            />
          </app-form-field>
          <div class="btn-row"><button type="submit" class="btn btn--neutral">Show</button></div>
        </form>
        <p class="text-muted" role="status" data-ack-summary></p>
        <div class="alert alert--danger" role="alert" data-ack-alert hidden></div>
        <app-data-table caption="Acknowledgments" caption-hidden>
          <div slot="empty" class="empty"><p class="empty__title">No active users</p></div>
        </app-data-table>
      </div>
    </section>`,
  );
  const form = /** @type {HTMLFormElement} */ (host.querySelector('[data-ack-form]'));
  const input = /** @type {HTMLInputElement} */ (form.elements.namedItem('version'));
  const summary = /** @type {HTMLElement} */ (host.querySelector('[data-ack-summary]'));
  const alert = /** @type {HTMLElement} */ (host.querySelector('[data-ack-alert]'));
  const table = /** @type {AppDataTable} */ (host.querySelector('app-data-table'));
  table.columns = [
    { key: 'display_name', label: 'Name', card: 'title', format: (v) => text(v) },
    { key: 'username', label: 'Username', format: (v) => text(v) },
    {
      key: 'status',
      label: 'Status',
      card: 'tag',
      format: (v) => (v === 'acknowledged' ? tag('Acknowledged', 'green', 'i-check') : tag('Pending', 'amber')),
    },
    {
      key: 'acknowledged_at',
      label: 'Acknowledged',
      format: (v) => (v ? dateTimeText(String(v), deps.session) : '—'),
    },
  ];
  const load = async () => {
    const field = /** @type {HTMLElement} */ (input.closest('app-form-field'));
    const version = Number(input.value.trim());
    if (!Number.isInteger(version) || version < 1) {
      field.setAttribute('error', 'Enter a notice version number.');
      input.focus();
      return;
    }
    field.removeAttribute('error');
    alert.hidden = true;
    table.loading = true;
    try {
      const { data } = await api.listAcknowledgments({ filter: { notice_version: version } });
      const rows = asArray(data).map((/** @type {any} */ row) => ({ ...row, id: String(row.user_id) }));
      table.rows = rows;
      table.total = rows.length;
      const pending = rows.filter((row) => row.status === 'pending').length;
      summary.textContent = `Version ${version}: ${rows.length - pending} acknowledged, ${pending} pending.`;
    } catch (error) {
      alert.textContent = errorText(error);
      alert.hidden = false;
      table.rows = [];
      summary.textContent = '';
    } finally {
      table.loading = false;
    }
  };
  form.addEventListener('submit', (event) => {
    event.preventDefault();
    void load();
  });
  await load();
}
