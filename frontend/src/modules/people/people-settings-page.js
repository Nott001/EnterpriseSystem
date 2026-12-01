// @ts-check
/**
 * /people/settings — departments and positions (spec 07 §3.4, `employees.manage`).
 *
 * Two simple lists with add, edit and deactivate. Nothing is deleted: a unit in use is deactivated
 * instead, and stays on the records that hold it. Codes are fixed once created. Edits send If-Match.
 */
import { announce } from '../../core/a11y.js';
import { ApiError } from '../../core/errors.js';
import { html } from '../../core/html.js';
import { confirm } from '../../components/app-confirm.js';
import '../../components/app-data-table.js';
import '../../components/app-form-field.js';
import '../../components/app-modal.js';
import { toast } from '../../components/app-toast.js';
import '../../styles/people.css';
import { peopleDeps } from './deps.js';
import { errorText } from './shared.js';

/** @typedef {import('../../core/router.js').Page} Page */
/** @typedef {import('./deps.js').GetPeopleDeps} GetPeopleDeps */
/** @typedef {import('./deps.js').PeopleDeps} PeopleDeps */
/** @typedef {import('../../components/app-data-table.js').AppDataTable} AppDataTable */
/** @typedef {import('../../components/app-modal.js').AppModal} AppModal */

/**
 * @typedef {object} UnitKind
 * @property {'departments' | 'positions'} path
 * @property {string} noun
 * @property {'name' | 'title'} labelKey
 * @property {string} labelText
 */

/** @type {UnitKind} */
const DEPARTMENTS = { path: 'departments', noun: 'department', labelKey: 'name', labelText: 'Name' };
/** @type {UnitKind} */
const POSITIONS = { path: 'positions', noun: 'position', labelKey: 'title', labelText: 'Title' };

const CODE_HINT = 'Up to 16 capital letters, digits, - or _. It cannot be changed later.';

/** @param {boolean} active */
function statusTag(active) {
  return html`<span class="${`tag ${active ? 'tag--green' : 'tag--gray'}`}">${active ? 'Active' : 'Inactive'}</span>`;
}

/**
 * The add/edit dialog. `save` returns the saved row, or throws an ApiError (field errors stay in the dialog).
 * @param {{ kind: UnitKind, row: any | null, departments: any[], save: (body: Record<string, unknown>) => Promise<any> }} options
 * @returns {Promise<any | null>}
 */
function unitDialog({ kind, row, departments, save }) {
  const editing = row !== null;
  const heading = `${editing ? 'Edit' : 'Add'} ${kind.noun}`;
  const fragment = html`<app-modal size="sm" heading="${heading}" data-unit-dialog>
    <form class="stack" novalidate>
      <p class="alert alert--danger" role="alert" data-dialog-alert hidden></p>
      <app-form-field label="Code" hint="${CODE_HINT}" required>
        <input
          class="input"
          name="code"
          autocomplete="off"
          autocapitalize="characters"
          spellcheck="false"
          maxlength="16"
        />
      </app-form-field>
      <app-form-field label="${kind.labelText}" required>
        <input class="input" name="${kind.labelKey}" autocomplete="off" maxlength="100" />
      </app-form-field>
      ${
        kind === POSITIONS
          ? html`<app-form-field
              label="Department"
              hint="Leave as any department when the position is used across departments."
            >
              <select class="select" name="department_id">
                <option value="">Any department</option>
                ${departments.filter((d) => d.active || d.id === row?.department?.id).map((d) => html`<option value="${d.id}">${d.name}</option>`)}
              </select>
            </app-form-field>`
          : null
      }
    </form>
    <div slot="footer" class="btn-row">
      <button type="button" class="btn btn--neutral" data-cancel>Cancel</button>
      <button type="button" class="btn btn--primary" data-save>Save</button>
    </div>
  </app-modal>`;
  const modal = /** @type {AppModal} */ (fragment.firstElementChild);
  const form = /** @type {HTMLFormElement} */ (modal.querySelector('form'));
  const alert = /** @type {HTMLElement} */ (modal.querySelector('[data-dialog-alert]'));
  const saveButton = /** @type {HTMLButtonElement} */ (modal.querySelector('[data-save]'));
  /** @param {string} name */
  const control = (name) => /** @type {HTMLInputElement | HTMLSelectElement} */ (form.elements.namedItem(name));
  /** @param {string} name */
  const fieldOf = (name) => /** @type {HTMLElement} */ (control(name).closest('app-form-field'));

  if (editing) {
    control('code').value = row.code;
    control('code').disabled = true;
    control(kind.labelKey).value = row[kind.labelKey] ?? '';
    if (kind === POSITIONS) control('department_id').value = row.department?.id ?? '';
  }

  /** @type {any} */
  let saved = null;
  const submit = async () => {
    alert.hidden = true;
    for (const f of form.querySelectorAll('app-form-field')) f.removeAttribute('error');
    const code = control('code').value.trim().toUpperCase();
    const label = control(kind.labelKey).value.trim();
    /** @type {Record<string, string>} */
    const missing = {};
    if (!editing && !/^[A-Z0-9_-]{1,16}$/.test(code))
      missing.code = 'Enter a code of up to 16 capital letters, digits, - or _.';
    if (!label) missing[kind.labelKey] = `Enter a ${kind.labelText.toLowerCase()}.`;
    if (Object.keys(missing).length) {
      for (const [k, m] of Object.entries(missing)) fieldOf(k).setAttribute('error', m);
      control(Object.keys(missing)[0]).focus();
      return;
    }
    /** @type {Record<string, unknown>} */
    const body = {};
    if (!editing) body.code = code;
    if (!editing || label !== row[kind.labelKey]) body[kind.labelKey] = label;
    if (kind === POSITIONS) {
      const dep = control('department_id').value || null;
      if (!editing || dep !== (row.department?.id ?? null)) body.department_id = dep;
    }
    if (editing && Object.keys(body).length === 0) {
      modal.close('cancel');
      return;
    }
    saveButton.disabled = true;
    try {
      saved = await save(body);
      modal.close('confirm');
    } catch (error) {
      if (error instanceof ApiError && Object.keys(error.errors).length > 0) {
        let shown = false;
        for (const [k, messages] of Object.entries(error.errors)) {
          const input = form.elements.namedItem(k);
          if (input) {
            fieldOf(k).setAttribute('error', messages.join(' '));
            shown = true;
          }
        }
        if (!shown) {
          alert.textContent = errorText(error);
          alert.hidden = false;
        }
      } else {
        alert.textContent = errorText(error);
        alert.hidden = false;
      }
    } finally {
      saveButton.disabled = false;
    }
  };

  form.addEventListener('submit', (event) => {
    event.preventDefault();
    void submit();
  });
  saveButton.addEventListener('click', () => void submit());
  modal.querySelector('[data-cancel]')?.addEventListener('click', () => modal.close('cancel'));

  return new Promise((resolve) => {
    modal.addEventListener(
      'app-modal-close',
      () => {
        modal.remove();
        resolve(saved);
      },
      { once: true },
    );
    document.body.append(modal);
    modal.open();
  });
}

/**
 * @param {GetPeopleDeps} [getDeps]
 * @returns {Page}
 */
export function createPeopleSettingsPage(getDeps = peopleDeps) {
  return {
    title: 'Departments & positions',
    permission: 'employees.manage',
    async render(container) {
      const deps = getDeps();
      /** @type {Record<'departments' | 'positions', any[]>} */
      const rows = { departments: [], positions: [] };

      /** @param {UnitKind} kind */
      const sectionMarkup = (kind) =>
        html`<section class="card" data-section="${kind.path}" aria-labelledby="${`people-${kind.path}-title`}">
          <div class="card__head">
            <h2 class="card__title" id="${`people-${kind.path}-title`}">
              ${kind === DEPARTMENTS ? 'Departments' : 'Positions'}
            </h2>
            <button type="button" class="btn btn--neutral btn--sm" data-add>
              <svg class="i" aria-hidden="true" focusable="false"><use href="/icons.svg#i-plus"></use></svg>
              <span>${`Add ${kind.noun}`}</span>
            </button>
          </div>
          <div class="card__body">
            <p class="alert alert--danger" role="alert" data-section-alert hidden></p>
            <app-data-table caption="${kind === DEPARTMENTS ? 'Departments' : 'Positions'}" caption-hidden>
              <div slot="empty" class="empty"><p class="empty__title">${`No ${kind.path} yet`}</p></div>
            </app-data-table>
          </div>
        </section>`;

      container.replaceChildren(
        html`<div class="page-head">
            <div class="page-head__text">
              <h1 class="page-head__title">Departments &amp; positions</h1>
              <p class="page-head__sub">
                Units in use cannot be deleted. Deactivate them instead: they stay on the records that hold them.
              </p>
            </div>
          </div>
          <div class="detail-grid detail-grid--two">${sectionMarkup(DEPARTMENTS)}${sectionMarkup(POSITIONS)}</div>`,
      );

      /** @param {UnitKind} kind */
      const sectionOf = (kind) => /** @type {HTMLElement} */ (container.querySelector(`[data-section="${kind.path}"]`));
      /** @param {UnitKind} kind */
      const tableOf = (kind) => /** @type {AppDataTable} */ (sectionOf(kind).querySelector('app-data-table'));

      /** @param {UnitKind} kind @param {any} row */
      const actions = (kind, row) =>
        html`<span class="btn-row">
          <button
            type="button"
            class="btn btn--ghost btn--sm"
            data-edit="${row.id}"
            aria-label="${`Edit ${row[kind.labelKey]}`}"
          >
            Edit
          </button>
          <button
            type="button"
            class="btn btn--ghost btn--sm"
            data-toggle="${row.id}"
            aria-label="${`${row.active ? 'Deactivate' : 'Activate'} ${row[kind.labelKey]}`}"
          >
            ${row.active ? 'Deactivate' : 'Activate'}
          </button>
        </span>`;

      /** @param {UnitKind} kind */
      const draw = (kind) => {
        const table = tableOf(kind);
        table.columns = [
          { key: 'code', label: 'Code' },
          { key: kind.labelKey, label: kind.labelText, card: 'title' },
          ...(kind === POSITIONS
            ? [{ key: 'department', label: 'Department', format: (/** @type {any} */ d) => d?.name ?? 'Any' }]
            : []),
          { key: 'employee_count', label: 'Active employees', align: /** @type {const} */ ('end') },
          { key: 'active', label: 'Status', format: (/** @type {boolean} */ a) => statusTag(a), card: 'tag' },
          { key: 'id', label: 'Actions', format: (_v, row) => actions(kind, row) },
        ];
        table.rows = rows[kind.path];
        table.total = rows[kind.path].length;
        table.loading = false;
      };

      /** @param {UnitKind} kind @param {any} saved */
      const put = (kind, saved) => {
        const list = rows[kind.path];
        const at = list.findIndex((r) => r.id === saved.id);
        if (at >= 0) list[at] = saved;
        else list.push(saved);
        list.sort((a, b) => String(a.code).localeCompare(String(b.code)));
        draw(kind);
      };

      /** @param {UnitKind} kind */
      const load = async (kind) => {
        const alert = /** @type {HTMLElement} */ (sectionOf(kind).querySelector('[data-section-alert]'));
        tableOf(kind).loading = true;
        try {
          const result = await deps.api.get(`/${kind.path}`);
          rows[kind.path] = Array.isArray(result.data) ? result.data : [];
          alert.hidden = true;
        } catch (error) {
          rows[kind.path] = [];
          alert.textContent = errorText(error);
          alert.hidden = false;
        }
        draw(kind);
      };

      /** @param {UnitKind} kind @param {any | null} row */
      const openDialog = async (kind, row) => {
        const saved = await unitDialog({
          kind,
          row,
          departments: rows.departments,
          save: async (body) =>
            row
              ? (await deps.api.patch(`/${kind.path}/${encodeURIComponent(row.id)}`, body, { ifMatch: row.etag })).data
              : (await deps.api.post(`/${kind.path}`, body)).data,
        });
        if (!saved) return;
        put(kind, saved);
        toast.show({ message: `${kind.noun === 'department' ? 'Department' : 'Position'} saved.`, tone: 'success' });
        if (kind === DEPARTMENTS) void load(POSITIONS);
      };

      /** @param {UnitKind} kind @param {any} row */
      const toggle = async (kind, row) => {
        if (row.active) {
          const ok = await confirm({
            title: `Deactivate ${row[kind.labelKey]}?`,
            body: `It can no longer be chosen for new records. ${row.employee_count} active employee(s) keep it until changed.`,
            confirmLabel: 'Deactivate',
            danger: true,
          });
          if (!ok) return;
        }
        try {
          const result = await deps.api.patch(
            `/${kind.path}/${encodeURIComponent(row.id)}`,
            { active: !row.active },
            { ifMatch: row.etag },
          );
          put(kind, result.data);
          announce(`${row[kind.labelKey]} ${result.data.active ? 'activated' : 'deactivated'}.`);
        } catch (error) {
          toast.show({ message: errorText(error), tone: 'danger' });
        }
      };

      for (const kind of [DEPARTMENTS, POSITIONS]) {
        const section = sectionOf(kind);
        section.querySelector('[data-add]')?.addEventListener('click', () => void openDialog(kind, null));
        section.addEventListener('click', (event) => {
          const target = /** @type {HTMLElement} */ (event.target).closest('button[data-edit], button[data-toggle]');
          if (!(target instanceof HTMLButtonElement)) return;
          const id = target.dataset.edit ?? target.dataset.toggle;
          const row = rows[kind.path].find((r) => r.id === id);
          if (!row) return;
          if (target.dataset.edit) void openDialog(kind, row);
          else void toggle(kind, row);
        });
      }

      await Promise.all([load(DEPARTMENTS), load(POSITIONS)]);
    },
  };
}

export default createPeopleSettingsPage();
