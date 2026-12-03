// @ts-check
/**
 * Consents tab (spec 12 §2.1.3, ADR 037 item 19). Who gave which consent, when, and whether it was
 * withdrawn. Withdrawing the photo consent happens on the employee page (`employees.manage`).
 */
import '../../components/app-data-table.js';
import { html } from '../../core/html.js';
import { asArray, dateTimeText, errorText, tag, text } from './shared.js';
import { createPrivacyApi } from './services/privacy-api.js';

/** @typedef {import('./shared.js').PrivacyDeps} PrivacyDeps */
/** @typedef {import('../../components/app-data-table.js').AppDataTable} AppDataTable */

/** @type {Record<string, string>} */
const PURPOSES = { photo: 'Employee photo' };

/** @param {HTMLElement} host @param {PrivacyDeps} deps */
export async function renderConsentsTab(host, deps) {
  const api = createPrivacyApi(deps.api);
  let page = 1;
  let size = 25;
  host.replaceChildren(
    html`<section class="card" data-consents-tab>
      <div class="card__head">
        <div>
          <h2 class="card__title">Consents</h2>
          <p class="card__sub">
            Consent is the lawful basis only for the employee photo. Withdraw it on the employee page.
          </p>
        </div>
      </div>
      <div class="card__body">
        <div class="alert alert--danger" role="alert" data-consents-alert hidden></div>
        <app-data-table caption="Consents" caption-hidden>
          <div slot="empty" class="empty"><p class="empty__title">No consents recorded</p></div>
        </app-data-table>
      </div>
    </section>`,
  );
  const table = /** @type {AppDataTable} */ (host.querySelector('app-data-table'));
  const alert = /** @type {HTMLElement} */ (host.querySelector('[data-consents-alert]'));
  table.columns = [
    { key: 'employee_name', label: 'Employee', card: 'title', format: (v) => text(v, 'Unknown employee') },
    { key: 'purpose', label: 'Purpose', format: (v) => PURPOSES[String(v)] ?? text(v) },
    { key: 'given_at', label: 'Given', format: (v) => dateTimeText(String(v ?? ''), deps.session) },
    {
      key: 'withdrawn_at',
      label: 'Withdrawn',
      format: (v) => (v ? dateTimeText(String(v), deps.session) : '—'),
    },
    {
      key: 'active',
      label: 'State',
      card: 'tag',
      format: (v) => (v ? tag('Active', 'green') : tag('Withdrawn', 'gray')),
    },
  ];
  const load = async () => {
    table.loading = true;
    alert.hidden = true;
    try {
      const { data, meta } = await api.listConsents({ page: { number: page, size } });
      table.rows = asArray(data).map((/** @type {any} */ row) => ({
        ...row,
        id: `${row.employee_id}-${row.given_at}`,
      }));
      table.total = Number(meta?.page?.total ?? table.rows.length);
      table.page = page;
      table.size = size;
    } catch (error) {
      alert.textContent = errorText(error);
      alert.hidden = false;
      table.rows = [];
    } finally {
      table.loading = false;
    }
  };
  table.addEventListener('app-table-query', (event) => {
    const detail = /** @type {CustomEvent<{ page: number, size: number }>} */ (event).detail;
    page = detail.page;
    size = detail.size;
    void load();
  });
  await load();
}
