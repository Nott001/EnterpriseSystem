// @ts-check
/**
 * DSAR register tab (spec 12 §2.1.1). A paged table of requests; the row opens the request
 * detail page where the status actions live. The create dialog logs a request from any channel.
 */
import '../../components/app-data-table.js';
import '../../components/app-form-field.js';
import '../../components/app-modal.js';
import { html } from '../../core/html.js';
import { toast } from '../../components/app-toast.js';
import { deadlineBadge } from './deadline-badge.js';
import { createPrivacyApi } from './services/privacy-api.js';
import {
  asArray,
  dateText,
  dsarStatusTag,
  dsarTypeLabel,
  errorText,
  idOf,
  shortRef,
  text,
} from './shared.js';

/** @typedef {import('./shared.js').PrivacyDeps} PrivacyDeps */
/** @typedef {import('../../components/app-data-table.js').AppDataTable} AppDataTable */
/** @typedef {import('../../components/app-modal.js').AppModal} AppModal */

const TYPES = [
  ['access', 'Access / portability'],
  ['correction', 'Correction'],
  ['objection', 'Objection'],
  ['erasure', 'Erasure / blocking'],
  ['withdraw_consent', 'Withdrawal of consent'],
];

/**
 * @param {PrivacyDeps} deps
 * @param {() => void} onCreated
 */
function openCreateDialog(deps, onCreated) {
  const api = createPrivacyApi(deps.api);
  const fragment = html`<app-modal size="md" heading="Log a data subject request" data-dsar-dialog>
    <form class="stack" novalidate>
      <div class="alert alert--danger" role="alert" data-dialog-alert hidden></div>
      <app-form-field label="Request type" required>
        <select class="select" name="type">
          ${TYPES.map(([value, label]) => html`<option value="${value}">${label}</option>`)}
        </select>
      </app-form-field>
      <div class="form-grid">
        <app-form-field label="Requester name" required>
          <input class="input" name="requester_name" autocomplete="off" maxlength="200" />
        </app-form-field>
        <app-form-field label="Requester contact" hint="Phone or email, as given to us." required>
          <input class="input" name="requester_contact" autocomplete="off" maxlength="200" />
        </app-form-field>
      </div>
      <p class="text-muted">Link the request to an employee or a user account (at least one).</p>
      <div class="form-grid">
        <app-form-field label="Employee ID" hint="Optional when a user is linked.">
          <input class="input" name="subject_employee_id" autocomplete="off" spellcheck="false" />
        </app-form-field>
        <app-form-field label="User ID" hint="Optional when an employee is linked.">
          <input class="input" name="subject_user_id" autocomplete="off" spellcheck="false" />
        </app-form-field>
      </div>
    </form>
    <div slot="footer" class="btn-row">
      <button type="button" class="btn btn--neutral" data-cancel>Cancel</button>
      <button type="button" class="btn btn--primary" data-save>Log request</button>
    </div>
  </app-modal>`;
  const modal = /** @type {AppModal} */ (fragment.firstElementChild);
  const form = /** @type {HTMLFormElement} */ (modal.querySelector('form'));
  const alert = /** @type {HTMLElement} */ (modal.querySelector('[data-dialog-alert]'));
  const save = /** @type {HTMLButtonElement} */ (modal.querySelector('[data-save]'));
  /** @param {string} name */
  const control = (name) =>
    /** @type {HTMLInputElement | HTMLSelectElement} */ (form.elements.namedItem(name));

  modal.querySelector('[data-cancel]')?.addEventListener('click', () => modal.close('cancel'));
  save.addEventListener('click', async () => {
    alert.hidden = true;
    const employee = control('subject_employee_id').value.trim();
    const user = control('subject_user_id').value.trim();
    const name = control('requester_name').value.trim();
    const contact = control('requester_contact').value.trim();
    /** @type {Record<string, string>} */
    const problems = {};
    if (!name) problems.requester_name = 'Enter the requester name.';
    if (!contact) problems.requester_contact = 'Enter how to reach the requester.';
    if (!employee && !user) problems.subject_employee_id = 'Link an employee or a user account.';
    for (const field of form.querySelectorAll('app-form-field')) field.removeAttribute('error');
    if (Object.keys(problems).length) {
      for (const [key, message] of Object.entries(problems)) {
        control(key)?.closest('app-form-field')?.setAttribute('error', message);
      }
      control(Object.keys(problems)[0])?.focus();
      return;
    }
    save.disabled = true;
    try {
      await api.createDsar({
        type: control('type').value,
        requester_name: name,
        requester_contact: contact,
        subject_employee_id: employee || null,
        subject_user_id: user || null,
      });
      toast.show({ message: 'Data subject request logged.', tone: 'success' });
      modal.close('created');
      onCreated();
    } catch (error) {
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

/**
 * @param {HTMLElement} host
 * @param {PrivacyDeps} deps
 */
export async function renderDsarList(host, deps) {
  const api = createPrivacyApi(deps.api);
  let page = 1;
  let size = 25;
  let sort = '-received_at';

  const fragment = html`<section class="stack" data-dsar-tab>
    <div class="card">
      <div class="card__head">
        <div>
          <h2 class="card__title">Data subject requests</h2>
          <p class="card__sub">Requests from any channel. Requester details stay private to this register.</p>
        </div>
        <button type="button" class="btn btn--primary btn--sm" data-new-dsar>
          <svg class="i" aria-hidden="true" focusable="false"><use href="/icons.svg#i-plus"></use></svg>
          <span>Log request</span>
        </button>
      </div>
      <div class="card__body">
        <div class="alert alert--danger" role="alert" data-list-alert hidden></div>
        <app-data-table caption="Data subject requests" caption-hidden>
          <div slot="empty" class="empty"><p class="empty__title">No data subject requests yet</p></div>
        </app-data-table>
      </div>
    </div>
  </section>`;
  host.replaceChildren(fragment);
  const table = /** @type {AppDataTable} */ (fragment.querySelector('app-data-table'));
  const alert = /** @type {HTMLElement} */ (fragment.querySelector('[data-list-alert]'));

  let now = Date.now();
  const load = async () => {
    table.loading = true;
    alert.hidden = true;
    try {
      const { data, meta } = await api.listDsars({
        page: { number: page, size },
        sort,
      });
      now = Date.now();
      table.rows = asArray(data).map((/** @type {any} */ row) => ({
        ...row,
        id: idOf(row),
        _subject: text(row.subject?.display_name ?? row.subject_name ?? row.subject?.name),
      }));
      table.total = Number(meta?.total ?? table.rows.length);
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

  table.columns = [
    {
      key: 'id',
      label: 'Request',
      format: (value) => shortRef(String(value)),
      card: 'title',
    },
    { key: 'type', label: 'Type', format: (value) => dsarTypeLabel(String(value ?? '')) },
    { key: '_subject', label: 'Subject' },
    {
      key: 'received_at',
      label: 'Received',
      format: (value) => dateText(String(value ?? ''), deps.session),
    },
    {
      key: 'due_at',
      label: 'Due',
      format: (value) => deadlineBadge(String(value ?? ''), { kind: 'dsar', now }),
      card: 'tag',
    },
    {
      key: 'status',
      label: 'Status',
      format: (value) => dsarStatusTag(String(value ?? '')),
      card: 'tag',
    },
  ];
  table.setAttribute('row-href', '/privacy/dsars/{id}');
  table.addEventListener('app-table-query', (event) => {
    const detail = /** @type {CustomEvent<{ page: number, size: number, sort: string }>} */ (event).detail;
    page = detail.page;
    size = detail.size;
    sort = detail.sort || sort;
    void load();
  });
  fragment.querySelector('[data-new-dsar]')?.addEventListener('click', () => {
    openCreateDialog(deps, () => void load());
  });

  await load();
}
