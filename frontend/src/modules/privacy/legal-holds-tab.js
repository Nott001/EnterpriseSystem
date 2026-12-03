// @ts-check
/**
 * Legal holds tab (spec 12 §2.1.2, ADR 037 item 16). A hold stops disposal for its subject;
 * releasing keeps the record with who released it, when and why.
 */
import '../../components/app-data-table.js';
import '../../components/app-form-field.js';
import { toast } from '../../components/app-toast.js';
import { html } from '../../core/html.js';
import { askReason, errorText } from '../account/shared.js';
import { createPrivacyApi } from './services/privacy-api.js';
import { asArray, dateTimeText, idOf, tag, text } from './shared.js';

/** @typedef {import('./shared.js').PrivacyDeps} PrivacyDeps */
/** @typedef {import('../../components/app-data-table.js').AppDataTable} AppDataTable */

const SUBJECT_TYPES = ['employee', 'user', 'pay_run', 'sale', 'dsar', 'incident'];

/** @param {HTMLElement} host @param {PrivacyDeps} deps */
export async function renderLegalHoldsTab(host, deps) {
  const api = createPrivacyApi(deps.api);
  const fragment = html`<section class="stack" data-legal-holds-tab>
    <div class="card">
      <div class="card__head">
        <div>
          <h2 class="card__title">Legal holds</h2>
          <p class="card__sub">A hold stops disposal for its subject until it is released. Nothing is deleted.</p>
        </div>
      </div>
      <div class="card__body stack">
        <form class="form-grid" data-hold-form novalidate>
          <app-form-field label="Subject type" required>
            <select class="select" name="subject_type">
              ${SUBJECT_TYPES.map((type) => html`<option value="${type}">${type.replaceAll('_', ' ')}</option>`)}
            </select>
          </app-form-field>
          <app-form-field
            label="Subject ID"
            hint="The ULID of the employee, user, pay run, sale, DSAR or incident."
            required
          >
            <input class="input" name="subject_ulid" autocomplete="off" spellcheck="false" />
          </app-form-field>
          <app-form-field label="Reason" hint="Recorded in the audit log; not shown to the subject." required>
            <input class="input" name="reason" autocomplete="off" maxlength="500" />
          </app-form-field>
          <div class="btn-row">
            <button type="submit" class="btn btn--primary">Place hold</button>
          </div>
        </form>
        <div class="alert alert--danger" role="alert" data-holds-alert hidden></div>
        <app-data-table caption="Legal holds" caption-hidden>
          <div slot="empty" class="empty"><p class="empty__title">No legal holds</p></div>
        </app-data-table>
      </div>
    </div>
  </section>`;
  host.replaceChildren(fragment);
  const form = /** @type {HTMLFormElement} */ (host.querySelector('[data-hold-form]'));
  const alert = /** @type {HTMLElement} */ (host.querySelector('[data-holds-alert]'));
  const table = /** @type {AppDataTable} */ (host.querySelector('app-data-table'));
  /** @param {string} name */
  const control = (name) => /** @type {HTMLInputElement | HTMLSelectElement} */ (form.elements.namedItem(name));

  const load = async () => {
    table.loading = true;
    alert.hidden = true;
    try {
      const { data } = await api.listLegalHolds();
      table.rows = asArray(data).map((/** @type {any} */ row) => ({ ...row, id: idOf(row) }));
    } catch (error) {
      alert.textContent = errorText(error);
      alert.hidden = false;
    } finally {
      table.loading = false;
    }
  };

  const release = async (/** @type {any} */ row) => {
    const reason = await askReason({
      title: 'Release this legal hold?',
      body: 'The subject becomes eligible for retention disposal again. The hold record stays.',
      confirmLabel: 'Release hold',
    });
    if (reason === null) return;
    try {
      await api.releaseLegalHold(idOf(row), reason);
      toast.show({ message: 'Legal hold released.', tone: 'success' });
      await load();
    } catch (error) {
      alert.textContent = errorText(error);
      alert.hidden = false;
    }
  };

  table.columns = [
    { key: 'subject_type', label: 'Subject type', format: (v) => text(v), card: 'title' },
    { key: 'subject_ulid', label: 'Subject ID', format: (v) => text(v) },
    { key: 'reason', label: 'Reason', format: (v) => text(v) },
    { key: 'placed_at', label: 'Placed', format: (v) => dateTimeText(String(v ?? ''), deps.session) },
    {
      key: 'released_at',
      label: 'State',
      format: (v, row) => (row.released_at ? tag('Released', 'gray') : tag('Active', 'red', 'i-lock')),
      card: 'tag',
    },
    {
      key: 'id',
      label: 'Action',
      format: (_v, row) =>
        row.active === false || row.released_at
          ? html`<span class="text-muted">—</span>`
          : html`<button type="button" class="btn btn--neutral btn--sm" data-release="${idOf(row)}">Release</button>`,
      card: 'hidden',
    },
  ];
  table.addEventListener('click', (event) => {
    const button = event.target instanceof Element ? event.target.closest('[data-release]') : null;
    if (!button) return;
    const row = table.rows.find((r) => idOf(r) === button.getAttribute('data-release'));
    if (row) void release(row);
  });

  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    alert.hidden = true;
    const subject = control('subject_ulid').value.trim();
    const reason = control('reason').value.trim();
    for (const field of form.querySelectorAll('app-form-field')) field.removeAttribute('error');
    if (!subject) {
      control('subject_ulid').closest('app-form-field')?.setAttribute('error', 'Enter the subject ID.');
      control('subject_ulid').focus();
      return;
    }
    if (!reason) {
      control('reason').closest('app-form-field')?.setAttribute('error', 'Enter a reason.');
      control('reason').focus();
      return;
    }
    const submit = /** @type {HTMLButtonElement} */ (form.querySelector('button[type="submit"]'));
    submit.disabled = true;
    try {
      await api.placeLegalHold({
        subject_type: control('subject_type').value,
        subject_ulid: subject,
        reason,
      });
      toast.show({ message: 'Legal hold placed.', tone: 'success' });
      form.reset();
      await load();
    } catch (error) {
      alert.textContent = errorText(error);
      alert.hidden = false;
    } finally {
      submit.disabled = false;
    }
  });

  await load();
}
