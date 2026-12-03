// @ts-check
/**
 * Incidents tab (spec 12 §2.1.4, ADR 037 items 21–22). Breaches show the time left on the 72-hour
 * NPC clock in text. `privacy.manage` records incidents; the Auditor reads only.
 */
import '../../components/app-data-table.js';
import '../../components/app-modal.js';
import { toast } from '../../components/app-toast.js';
import { html } from '../../core/html.js';
import { ApiError } from '../../core/errors.js';
import { deadlineBadge } from './deadline-badge.js';
import { fillIncidentFields, incidentFields, readIncidentFields, showFieldErrors } from './incident-form.js';
import { createPrivacyApi } from './services/privacy-api.js';
import { asArray, dateTimeText, errorText, idOf, incidentStatusTag, severityTag, tag, text } from './shared.js';

/** @typedef {import('./shared.js').PrivacyDeps} PrivacyDeps */
/** @typedef {import('../../components/app-data-table.js').AppDataTable} AppDataTable */
/** @typedef {import('../../components/app-modal.js').AppModal} AppModal */

/**
 * @param {PrivacyDeps} deps
 * @param {(id: string) => void} onCreated
 */
export function openRecordIncident(deps, onCreated) {
  const api = createPrivacyApi(deps.api);
  const fragment = html`<app-modal size="lg" heading="Record an incident" data-incident-dialog>
    <form class="stack" novalidate>
      <div class="alert alert--danger" role="alert" data-dialog-alert hidden></div>
      ${incidentFields()}
    </form>
    <div slot="footer" class="btn-row">
      <button type="button" class="btn btn--neutral" data-cancel>Cancel</button>
      <button type="button" class="btn btn--primary" data-save>Record incident</button>
    </div>
  </app-modal>`;
  const modal = /** @type {AppModal} */ (fragment.firstElementChild);
  const form = /** @type {HTMLFormElement} */ (modal.querySelector('form'));
  const alert = /** @type {HTMLElement} */ (modal.querySelector('[data-dialog-alert]'));
  const save = /** @type {HTMLButtonElement} */ (modal.querySelector('[data-save]'));
  fillIncidentFields(form, { discovered_at: new Date().toISOString() });
  modal.querySelector('[data-cancel]')?.addEventListener('click', () => modal.close('cancel'));
  save.addEventListener('click', async () => {
    alert.hidden = true;
    const { body, problems } = readIncidentFields(form);
    if (!showFieldErrors(form, problems)) return;
    save.disabled = true;
    try {
      const { data } = await api.createIncident(body);
      toast.show({ message: 'Incident recorded.', tone: 'success' });
      modal.close('created');
      onCreated(idOf(data));
    } catch (error) {
      if (error instanceof ApiError && error.errors) showFieldErrors(form, error.errors);
      alert.textContent = errorText(error);
      alert.hidden = false;
    } finally {
      save.disabled = false;
    }
  });
  modal.addEventListener('app-modal-close', () => modal.remove(), { once: true });
  document.body.append(modal);
  modal.open();
}

/** @param {HTMLElement} host @param {PrivacyDeps} deps */
export async function renderIncidentsTab(host, deps) {
  const api = createPrivacyApi(deps.api);
  const canManage = deps.session.can('privacy.manage');
  let page = 1;
  let size = 25;
  let sort = '-discovered_at';
  host.replaceChildren(
    html`<section class="card" data-incidents-tab>
      <div class="card__head">
        <div>
          <h2 class="card__title">Incidents</h2>
          <p class="card__sub">A personal data breach must be reported to the NPC within 72 hours of discovery.</p>
        </div>
        ${
          canManage
            ? html`<button type="button" class="btn btn--primary btn--sm" data-new-incident>
                <svg class="i" aria-hidden="true" focusable="false"><use href="/icons.svg#i-plus"></use></svg>
                <span>Record incident</span>
              </button>`
            : null
        }
      </div>
      <div class="card__body">
        <div class="alert alert--danger" role="alert" data-incidents-alert hidden></div>
        <app-data-table caption="Incidents" caption-hidden row-href="/privacy/incidents/{id}">
          <div slot="empty" class="empty"><p class="empty__title">No incidents recorded</p></div>
        </app-data-table>
      </div>
    </section>`,
  );
  const table = /** @type {AppDataTable} */ (host.querySelector('app-data-table'));
  const alert = /** @type {HTMLElement} */ (host.querySelector('[data-incidents-alert]'));
  let now = Date.now();
  table.columns = [
    { key: 'title', label: 'Incident', card: 'title', format: (v) => text(v) },
    { key: 'severity', label: 'Severity', format: (v) => severityTag(String(v ?? '')) },
    { key: 'discovered_at', label: 'Discovered', format: (v) => dateTimeText(String(v ?? ''), deps.session) },
    {
      key: 'is_personal_data_breach',
      label: 'Breach',
      format: (v) => (v ? tag('Personal data breach', 'red', 'i-alert') : 'No'),
    },
    {
      key: 'npc_deadline_at',
      label: 'NPC deadline',
      card: 'tag',
      format: (v, row) => {
        if (!row.is_personal_data_breach) return '—';
        if (row.npc_notified_at) return tag('NPC notified', 'green', 'i-check');
        return deadlineBadge(String(v ?? ''), { kind: 'breach', now });
      },
    },
    { key: 'status', label: 'Status', card: 'tag', format: (v) => incidentStatusTag(String(v ?? '')) },
  ];
  const load = async () => {
    table.loading = true;
    alert.hidden = true;
    try {
      const { data, meta } = await api.listIncidents({ page: { number: page, size }, sort });
      now = Date.now();
      table.rows = asArray(data).map((/** @type {any} */ row) => ({ ...row, id: idOf(row) }));
      table.total = Number(meta?.page?.total ?? table.rows.length);
      table.page = page;
      table.size = size;
      table.sort = sort;
    } catch (error) {
      alert.textContent = errorText(error);
      alert.hidden = false;
      table.rows = [];
    } finally {
      table.loading = false;
    }
  };
  table.addEventListener('app-table-query', (event) => {
    const detail = /** @type {CustomEvent<{ page: number, size: number, sort: string }>} */ (event).detail;
    page = detail.page;
    size = detail.size;
    sort = detail.sort || sort;
    void load();
  });
  host.querySelector('[data-new-incident]')?.addEventListener('click', () =>
    openRecordIncident(deps, (id) => {
      if (deps.navigate && id) deps.navigate(`/privacy/incidents/${encodeURIComponent(id)}`);
      else void load();
    }),
  );
  await load();
}
