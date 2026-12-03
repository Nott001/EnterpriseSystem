// @ts-check
/**
 * /people/employees/new and /people/employees/:id/edit — the registration and edit form (spec 07 §4).
 *
 * - Eight tabs; required fields marked; the lawful basis is shown with a link to the privacy notice.
 * - Create posts every filled field (Idempotency-Key). Edit sends only changed fields with If-Match;
 *   sensitive fields start masked and disabled, and are sent only after "Replace".
 * - A server field error selects the tab holding the field. 412 keeps the typed values and offers Reload.
 * - The photo input stays disabled until consent is ticked; the photo uploads after the record saves.
 */
import { ApiError } from '../../core/errors.js';
import { bindForm } from '../../core/forms.js';
import { html } from '../../core/html.js';
import { confirm } from '../../components/app-confirm.js';
import '../../components/app-form-field.js';
import '../../components/app-money-input.js';
import '../../components/app-tabs.js';
import { toast } from '../../components/app-toast.js';
import '../../styles/people.css';
import { goTo, peopleDeps } from './deps.js';
import { FIELDS, TABS, tabOf } from './employee-form-fields.js';
import { errorText, formAlert, isFieldError, showAlert } from './shared.js';

/** @typedef {import('../../core/router.js').Page} Page */
/** @typedef {import('./deps.js').GetPeopleDeps} GetPeopleDeps */
/** @typedef {import('./deps.js').PeopleDeps} PeopleDeps */
/** @typedef {import('./employee-form-fields.js').FieldSpec} FieldSpec */

export const STALE_MESSAGE = 'Someone else updated this record. Reload to see the changes.';
const PHOTO_MAX = 5 * 1024 * 1024;

/**
 * @param {FieldSpec} f
 * @param {boolean} editing
 */
function fieldMarkup(f, editing) {
  const masked = editing && f.sensitive;
  /** @type {any} */
  let control;
  if (f.type === 'select') {
    control = html`<select class="select" name="${f.name}">
      <option value="">Choose…</option>
      ${Object.entries(f.options ?? {}).map(([v, l]) => html`<option value="${v}">${l}</option>`)}
    </select>`;
  } else if (f.type === 'money') {
    control = html`<app-money-input name="${f.name}" min="0" max="100000000"></app-money-input>`;
  } else if (f.type === 'hours') {
    control = html`<input class="input num" name="${f.name}" inputmode="decimal" autocomplete="off" />`;
  } else {
    const type = f.type === 'number' ? 'text' : f.type;
    control = html`<input class="input" type="${type}" name="${f.name}" autocomplete="off" />`;
    const input = /** @type {HTMLInputElement} */ (control.firstElementChild);
    if (f.maxlength) input.maxLength = f.maxlength;
    if (f.inputmode || f.type === 'number') input.inputMode = f.inputmode ?? 'numeric';
  }
  const field = html`<app-form-field label="${f.label}">${control}</app-form-field>`;
  const host = /** @type {HTMLElement} */ (field.firstElementChild);
  if (f.required) host.setAttribute('required', '');
  if (f.hint) host.setAttribute('hint', f.hint);
  if (!masked) return field;
  return html`<div class="replace-field">
    ${field}
    <button type="button" class="btn btn--ghost btn--sm" data-replace="${f.name}" aria-label="${`Replace ${f.label}`}">
      Replace
    </button>
  </div>`;
}

/** "88" or "88.5" hours → hundredths; NaN when invalid. @param {string} text */
export function parseHours(text) {
  const t = text.trim();
  if (!/^\d{1,3}(\.\d{1,2})?$/.test(t)) return Number.NaN;
  const [whole, frac = ''] = t.split('.');
  return Number(whole) * 100 + Number(frac.padEnd(2, '0'));
}

/** @param {number | null | undefined} x100 */
function hoursText(x100) {
  if (typeof x100 !== 'number') return '';
  return x100 % 100 === 0 ? String(x100 / 100) : (x100 / 100).toFixed(2);
}

/**
 * @param {GetPeopleDeps} [getDeps]
 * @returns {Page}
 */
export function createEmployeeFormPage(getDeps = peopleDeps) {
  /** @type {import('../../core/forms.js').FormBinding | null} */
  let binding = null;

  /** @type {Page} */
  const page = {
    title: 'Employee',
    permission: 'employees.manage',
    async render(container, params = {}) {
      const deps = getDeps();
      const id = params.id ?? '';
      const editing = id !== '';
      const path = `/employees/${encodeURIComponent(id)}`;

      /** @type {any} */
      let employee = null;
      /** @type {string | null} */
      let etag = null;
      /** @type {any[]} */
      let departments;
      /** @type {any[]} */
      let positions;
      try {
        const [dep, pos, emp] = await Promise.all([
          deps.api.get('/departments', { query: { filter: { active: 'true' } } }),
          deps.api.get('/positions', { query: { filter: { active: 'true' } } }),
          editing ? deps.api.get(path) : Promise.resolve(null),
        ]);
        departments = Array.isArray(dep.data) ? dep.data : [];
        positions = Array.isArray(pos.data) ? pos.data : [];
        if (emp) {
          employee = emp.data;
          etag = emp.etag ?? emp.meta?.etag ?? null;
        }
      } catch (error) {
        const notFound = error instanceof ApiError && error.status === 404;
        container.replaceChildren(
          html`<div class="page-head">
              <h1 class="page-head__title">${notFound ? 'Employee not found' : 'Employee'}</h1>
            </div>
            <p class="alert alert--danger" role="alert">
              ${notFound ? 'This employee does not exist.' : errorText(error)}
            </p>
            <p><a class="btn btn--neutral" href="/people/employees">Back to employees</a></p>`,
        );
        return;
      }

      const back = editing ? `/people/employees/${encodeURIComponent(id)}` : '/people/employees';
      const fragment = html`<div class="page-head">
          <h1 class="page-head__title">${editing ? `Edit ${employee.display_name}` : 'Add employee'}</h1>
          <div class="page-head__actions"><a class="btn btn--neutral" href="${back}">Cancel</a></div>
        </div>
        <p class="text-muted">
          We keep these details under our employment contract and legal obligation (payroll, SSS, PhilHealth, Pag-IBIG
          and BIR).
          <a href="/privacy">Read the privacy notice</a>.
        </p>
        <form class="stack" data-form="employee" novalidate>
          ${formAlert()}
          <app-tabs label="Employee details">
            ${TABS.map(
              (tab) =>
                html`<section data-tab="${tab.label}">
                  <div class="form-grid">${tab.fields.map((f) => fieldMarkup(f, editing))}</div>
                  ${tab.label === 'Photo & Consent' ? photoMarkup(editing && employee.has_photo) : null}
                </section>`,
            )}
          </app-tabs>
          <div class="btn-row">
            <button type="submit" class="btn btn--primary">${editing ? 'Save changes' : 'Register employee'}</button>
            <a class="btn btn--ghost" href="${back}">Cancel</a>
          </div>
        </form>`;

      const form = /** @type {HTMLFormElement} */ (fragment.querySelector('form'));
      const tabs = /** @type {HTMLElement} */ (form.querySelector('app-tabs'));
      const alert = /** @type {HTMLElement} */ (form.querySelector('[data-form-alert]'));
      /** @param {string} name */
      const el = (name) => /** @type {any} */ (form.querySelector(`[name="${name}"]`));

      const depSelect = /** @type {HTMLSelectElement} */ (el('department_id'));
      const posSelect = /** @type {HTMLSelectElement} */ (el('position_id'));
      depSelect.append(html`${departments.map((d) => html`<option value="${d.id}">${d.name}</option>`)}`);
      const fillPositions = () => {
        const keep = posSelect.value;
        posSelect.replaceChildren(
          html`<option value="">Choose…</option>
            ${positions
              .filter((p) => !p.department || !depSelect.value || p.department.id === depSelect.value)
              .map((p) => html`<option value="${p.id}">${p.title}</option>`)}`,
        );
        posSelect.value = keep;
      };
      depSelect.addEventListener('change', fillPositions);
      fillPositions();

      // Starting values.
      /** @type {Record<string, string>} */
      const initial = {};
      if (editing) {
        const e = employee;
        const plain = {
          ...e,
          department_id: e.department?.id ?? '',
          position_id: e.position?.id ?? '',
          bank_name: e.pay?.bank_name ?? '',
          default_basic_hours: hoursText(e.pay?.default_basic_hours_x100),
          payroll_group: e.pay?.payroll_group ?? 'SEMI_MONTHLY',
        };
        // Keep the current department and position selectable even when inactive.
        if (e.department && !departments.some((d) => d.id === e.department.id))
          depSelect.append(html`<option value="${e.department.id}">${e.department.name} (inactive)</option>`);
        if (e.department) depSelect.value = e.department.id;
        if (e.position && !positions.some((p) => p.id === e.position.id))
          positions.push({ ...e.position, department: e.department });
        fillPositions();
        for (const f of FIELDS.values()) {
          const control = el(f.name);
          if (f.sensitive) {
            control.disabled = true;
            control.placeholder = e.sensitive?.[f.name]?.hint ?? (e.sensitive?.[f.name]?.set ? 'Hidden' : 'Not set');
            continue;
          }
          if (f.type === 'money') {
            // Set as the attribute: the element reads it when it connects.
            const cents = e.pay?.[f.name];
            if (typeof cents === 'number') control.setAttribute('value', String(cents));
            initial[f.name] = typeof cents === 'number' ? String(cents) : '';
            continue;
          }
          control.value = plain[f.name] ?? '';
          initial[f.name] = String(control.value ?? '');
        }
      } else {
        el('default_basic_hours').value = '';
        el('payroll_group').value = 'SEMI_MONTHLY';
      }

      /** @type {Set<string>} */
      const replaced = new Set();
      for (const button of /** @type {NodeListOf<HTMLButtonElement>} */ (form.querySelectorAll('[data-replace]'))) {
        button.addEventListener('click', () => {
          const name = button.dataset.replace ?? '';
          const control = el(name);
          control.disabled = false;
          control.placeholder = '';
          replaced.add(name);
          button.remove();
          control.focus();
        });
      }

      const consent = /** @type {HTMLInputElement} */ (el('consent'));
      const photo = /** @type {HTMLInputElement} */ (el('photo'));
      consent.addEventListener('change', () => {
        photo.disabled = !consent.checked;
        if (!consent.checked) photo.value = '';
      });

      form.querySelector('[data-remove-photo]')?.addEventListener('click', async () => {
        const ok = await confirm({
          title: 'Remove this photo?',
          body: 'The photo is deleted and the consent is withdrawn.',
          confirmLabel: 'Remove photo',
          danger: true,
        });
        if (!ok) return;
        try {
          // Spec 12 (ADR 037 item 19): withdrawing the consent deletes the photo and ends the consent record.
          // A photo uploaded before consent records existed has none; it is removed directly.
          try {
            await deps.api.post(`${path}/consents/photo/withdraw`);
          } catch (error) {
            if (!(error instanceof ApiError && error.code === 'CONSENT_NOT_ACTIVE')) throw error;
            await deps.api.del(`${path}/photo`);
          }
          form.querySelector('[data-current-photo]')?.remove();
          toast.show({ message: 'Photo removed.', tone: 'success' });
        } catch (error) {
          toast.show({ message: errorText(error), tone: 'danger' });
        }
      });

      container.replaceChildren(fragment);

      /** @param {string} name */
      const selectTabOf = (name) => {
        const index = tabOf(name);
        if (index >= 0) tabs.setAttribute('selected', String(index));
      };

      /** @param {Record<string, string | string[]>} errors */
      const showFieldErrors = (errors) => {
        const keys = Object.keys(errors).map((k) => (k === 'default_basic_hours_x100' ? 'default_basic_hours' : k));
        const first = keys.find((k) => tabOf(k) >= 0);
        if (first) selectTabOf(first);
        const renamed = Object.fromEntries(
          Object.entries(errors).map(([k, v]) => [k === 'default_basic_hours_x100' ? 'default_basic_hours' : k, v]),
        );
        return binding?.setErrors(renamed) ?? [];
      };

      /** The body: on create every filled field; on edit only changed ones. */
      const collect = () => {
        /** @type {Record<string, unknown>} */
        const body = {};
        /** @type {Record<string, string>} */
        const problems = {};
        for (const f of FIELDS.values()) {
          if (editing && f.sensitive && !replaced.has(f.name)) continue;
          const control = el(f.name);
          /** @type {unknown} */
          let value;
          let text;
          if (f.type === 'money') {
            value = control.value;
            text = value === null || value === undefined ? '' : String(value);
          } else {
            text = String(control.value ?? '').trim();
            value = text === '' ? null : text;
            if (f.type === 'number' && text !== '') {
              value = /^\d+$/.test(text) ? Number(text) : Number.NaN;
              if (Number.isNaN(value)) problems[f.name] = `Enter ${f.label.toLowerCase()} as a whole number.`;
            }
            if (f.type === 'hours' && text !== '') {
              value = parseHours(text);
              if (Number.isNaN(value)) problems[f.name] = 'Enter hours from 0 to 999.99, for example 88 or 88.5.';
            }
          }
          const key = f.type === 'hours' ? 'default_basic_hours_x100' : f.name;
          if (editing && !f.sensitive) {
            if (text === (initial[f.name] ?? '')) continue;
            body[key] = value;
          } else if (editing) {
            body[key] = value;
          } else {
            if (value === null || value === undefined) {
              if (f.required) problems[f.name] = `Enter ${f.label.toLowerCase()}.`;
              continue;
            }
            body[key] = value;
          }
        }
        return { body, problems };
      };

      const uploadPhoto = async (/** @type {string} */ employeeId) => {
        const file = photo.files?.[0];
        if (!consent.checked || !file) return;
        if (file.size > PHOTO_MAX) {
          toast.show({ message: 'The record was saved, but the photo must be 5 MB or smaller.', tone: 'danger' });
          return;
        }
        const data = new FormData();
        data.append('photo', file);
        data.append('consent', '1');
        try {
          await deps.raw('POST', `/employees/${encodeURIComponent(employeeId)}/photo`, { body: data });
        } catch (error) {
          toast.show({ message: `The record was saved, but the photo was not: ${errorText(error)}`, tone: 'danger' });
        }
      };

      binding = bindForm(form, {
        onSubmit: async () => {
          alert.querySelector('[data-reload]')?.remove();
          showAlert(alert, '');
          const { body, problems } = collect();
          if (Object.keys(problems).length) {
            showFieldErrors(problems);
            return;
          }
          let result;
          try {
            result = editing
              ? Object.keys(body).length === 0
                ? null
                : await deps.api.patch(path, body, { ifMatch: etag ?? undefined })
              : await deps.api.post('/employees', body, { idempotent: true });
          } catch (error) {
            if (error instanceof ApiError && error.status === 412) {
              showAlert(alert, STALE_MESSAGE);
              alert.append(html`<button type="button" class="btn btn--neutral btn--sm" data-reload>Reload</button>`);
              alert.querySelector('[data-reload]')?.addEventListener('click', () => {
                binding?.destroy();
                void page.render(container, params);
              });
              return;
            }
            if (isFieldError(error)) {
              const unmatched = showFieldErrors(/** @type {ApiError} */ (error).errors);
              if (unmatched.length === Object.keys(/** @type {ApiError} */ (error).errors).length)
                showAlert(alert, errorText(error));
              return;
            }
            showAlert(alert, errorText(error));
            return;
          }
          const saved = result?.data ?? employee;
          if (result?.etag) etag = result.etag;
          await uploadPhoto(String(saved.id));
          binding?.markClean();
          toast.show({ message: editing ? 'Changes saved.' : 'Employee registered.', tone: 'success' });
          goTo(deps, `/people/employees/${encodeURIComponent(String(saved.id))}`);
        },
      });
    },
    destroy() {
      binding?.destroy();
      binding = null;
    },
  };
  return page;
}

/** @param {boolean} hasPhoto */
function photoMarkup(hasPhoto) {
  return html`<div class="stack">
    <p>A photo is optional. We keep it only with the employee's consent, and removing it withdraws consent.</p>
    ${
      hasPhoto
        ? html`<div class="btn-row" data-current-photo>
            <span>A photo is on file. A new upload replaces it.</span>
            <button type="button" class="btn btn--danger btn--sm" data-remove-photo>Remove photo</button>
          </div>`
        : null
    }
    <div class="field">
      <label class="check">
        <input type="checkbox" name="consent" value="1" />
        <span>The employee consents to their photo being kept on file.</span>
      </label>
    </div>
    <app-form-field label="Photo" hint="JPEG, PNG or WebP, 5 MB or smaller.">
      <input class="input" type="file" name="photo" accept="image/jpeg,image/png,image/webp" disabled />
    </app-form-field>
  </div>`;
}

export default createEmployeeFormPage();
