// @ts-check
/**
 * /pos-admin/terminals — terminals (spec 08 §3.5): code, name, location, status, assigned profiles (one
 * default) and the cashiers and supervisors who may use each. With `catalog.manage`: add, edit, assign
 * profiles and assign users. Only active users with `pos.sell` or `pos.authorize` can be assigned
 * (ADR 029 item 4); only active profiles can be assigned (item 14).
 */
import { announce } from '../../core/a11y.js';
import { html } from '../../core/html.js';
import '../../components/app-data-table.js';
import '../../components/app-form-field.js';
import { toast } from '../../components/app-toast.js';
import '../../styles/pos-admin.css';
import { startViewAs } from '../view-as/view-as.js';
import { posAdminDeps } from './deps.js';
import { activeTag, errorText, formAlert, formDialog, MANAGE, pageHead, showAlert, valueOf } from './shared.js';

/** @typedef {import('../../core/router.js').Page} Page */
/** @typedef {import('./deps.js').GetPosAdminDeps} GetPosAdminDeps */
/** @typedef {import('./deps.js').PosAdminDeps} PosAdminDeps */
/** @typedef {import('../../components/app-data-table.js').AppDataTable} AppDataTable */

/** @param {PosAdminDeps} deps @param {any | null} row */
function detailsDialog(deps, row) {
  const editing = row !== null;
  return formDialog({
    heading: editing ? `Edit ${row.code}` : 'Add terminal',
    size: 'sm',
    fields: html`${
        editing
          ? null
          : html`<app-form-field label="Code" hint="For example T03. It cannot be changed later." required>
              <input
                class="input"
                name="code"
                maxlength="16"
                autocomplete="off"
                autocapitalize="characters"
                spellcheck="false"
              />
            </app-form-field>`
      }
      <app-form-field label="Name" required
        ><input class="input" name="name" maxlength="64" autocomplete="off"
      /></app-form-field>
      <app-form-field label="Location"
        ><input class="input" name="location" maxlength="100" autocomplete="off"
      /></app-form-field>
      <label class="check-line"><input type="checkbox" name="active" /> Active (cashiers can sign in on it)</label>`,
    onOpen: (form) => {
      /** @type {HTMLInputElement} */ (form.elements.namedItem('name')).value = row?.name ?? '';
      /** @type {HTMLInputElement} */ (form.elements.namedItem('location')).value = row?.location ?? '';
      /** @type {HTMLInputElement} */ (form.elements.namedItem('active')).checked = row ? Boolean(row.active) : true;
    },
    collect: (form) => {
      /** @type {Record<string, string>} */
      const errors = {};
      const code = editing ? '' : valueOf(form, 'code').toUpperCase();
      const name = valueOf(form, 'name');
      if (!editing && !/^[A-Z0-9][A-Z0-9_-]{0,15}$/.test(code))
        errors.code = 'Use up to 16 capital letters, digits, - or _.';
      if (!name) errors.name = 'Enter a name.';
      if (Object.keys(errors).length) return { errors };
      const location = valueOf(form, 'location') || null;
      const active = /** @type {HTMLInputElement} */ (form.elements.namedItem('active')).checked;
      /** @type {Record<string, unknown>} */
      const body = editing ? {} : { code };
      if (!editing || name !== row.name) body.name = name;
      if (!editing || location !== (row.location ?? null)) body.location = location;
      if (!editing || active !== row.active) body.active = active;
      return editing && Object.keys(body).length === 0 ? null : { body };
    },
    save: async (body) =>
      editing
        ? (await deps.api.patch(`/catalog/terminals/${row.id}`, body, { ifMatch: row.etag })).data
        : (await deps.api.post('/catalog/terminals', body)).data,
  });
}

/** @param {PosAdminDeps} deps @param {any} row @param {any[]} profiles */
function profilesDialog(deps, row, profiles) {
  const assigned = new Map((row.profiles ?? []).map((/** @type {any} */ p) => [p.id, p]));
  const choices = profiles.filter((p) => p.status === 'active' || assigned.has(p.id));
  return formDialog({
    heading: `Layouts on ${row.code}`,
    fields: html`<fieldset class="stack">
      <legend>Choose the layouts cashiers can switch between, and the one that opens first.</legend>
      ${
        choices.length === 0
          ? html`<p class="text-muted">There are no active layouts yet.</p>`
          : choices.map(
              (p) =>
                html`<div class="check-grid">
                  <label
                    ><input type="checkbox" name="profile" value="${p.id}" />
                    ${p.name}${p.published_version === null ? ' (not published yet)' : ''}</label
                  >
                  <label
                    ><input type="radio" name="default" value="${p.id}" /> Default<span class="visually-hidden"
                      >${` for ${p.name}`}</span
                    ></label
                  >
                </div>`,
            )
      }
    </fieldset>`,
    onOpen: (form) => {
      for (const box of form.querySelectorAll('input[name="profile"]')) {
        const input = /** @type {HTMLInputElement} */ (box);
        input.checked = assigned.has(input.value);
      }
      for (const radio of form.querySelectorAll('input[name="default"]')) {
        const input = /** @type {HTMLInputElement} */ (radio);
        input.checked = Boolean(assigned.get(input.value)?.is_default);
      }
    },
    collect: (form) => {
      const chosen = Array.from(form.querySelectorAll('input[name="profile"]:checked')).map(
        (el) => /** @type {HTMLInputElement} */ (el).value,
      );
      const def =
        /** @type {HTMLInputElement | null} */ (form.querySelector('input[name="default"]:checked'))?.value ?? '';
      if (chosen.length === 0) return { errors: { profiles: 'Choose at least one layout.' } };
      if (!chosen.includes(def)) return { errors: { profiles: 'Mark one of the chosen layouts as the default.' } };
      return { body: { profiles: chosen.map((id) => ({ profile_id: id, is_default: id === def })) } };
    },
    save: async (body) => (await deps.api.put(`/catalog/terminals/${row.id}/profiles`, body)).data,
  });
}

/** @param {PosAdminDeps} deps @param {any} row @param {any[]} users */
function usersDialog(deps, row, users) {
  const assigned = new Set((row.users ?? []).map((/** @type {any} */ u) => u.id));
  return formDialog({
    heading: `Cashiers on ${row.code}`,
    fields: html`<fieldset class="stack">
      <legend>Only active users who can sell or authorize at the POS are listed.</legend>
      ${
        users.length === 0
          ? html`<p class="text-muted">
              No user can sell at the POS yet. Give a user the Cashier or Supervisor role first.
            </p>`
          : html`<div class="check-grid">
              ${users.map((u) => html`<label><input type="checkbox" name="user" value="${u.id}" /> ${u.display_name} <span class="text-muted">${u.username}</span></label>`)}
            </div>`
      }
    </fieldset>`,
    onOpen: (form) => {
      for (const box of form.querySelectorAll('input[name="user"]')) {
        const input = /** @type {HTMLInputElement} */ (box);
        input.checked = assigned.has(input.value);
      }
    },
    collect: (form) => ({
      body: {
        user_ids: Array.from(form.querySelectorAll('input[name="user"]:checked')).map(
          (el) => /** @type {HTMLInputElement} */ (el).value,
        ),
      },
    }),
    save: async (body) => (await deps.api.put(`/catalog/terminals/${row.id}/users`, body)).data,
  });
}

/**
 * "View as a cashier" from a terminal (ADR 045): choose one of the accounts assigned to the terminal. The server
 * starts the read-only view and the register opens already bound to this terminal (`/pos?terminal=…`).
 * @param {PosAdminDeps} deps @param {any} row
 */
function cashierViewDialog(deps, row) {
  const users = Array.isArray(row.users) ? row.users : [];
  return formDialog({
    heading: `View ${row.code} as a cashier`,
    size: 'sm',
    saveLabel: 'Open cashier view',
    fields: html`<p class="text-muted">
        Choose the cashier account whose point of view to open. The view is read-only, personal data is hidden, and the
        bar at the bottom returns you to your own account. Administrator accounts can't be viewed.
      </p>
      <fieldset class="stack">
        <legend class="visually-hidden">Cashier account</legend>
        ${users.map(
          (/** @type {any} */ u) =>
            html`<label class="check-line">
              <input type="radio" name="user" value="${u.id}" /> ${u.display_name ?? 'Unnamed account'}
            </label>`,
        )}
      </fieldset>`,
    collect: (form) => {
      const chosen = /** @type {HTMLInputElement | null} */ (form.querySelector('input[name="user"]:checked'));
      if (!chosen) return { errors: { user: 'Choose a cashier account.' } };
      return { body: { user_id: chosen.value } };
    },
    save: async (body) => {
      await startViewAs(deps.api, String(body.user_id), deps.reloadTo, `/pos?terminal=${encodeURIComponent(row.id)}`);
      return true;
    },
  });
}

/**
 * @param {GetPosAdminDeps} [getDeps]
 * @returns {Page}
 */
export function createTerminalsPage(getDeps = posAdminDeps) {
  return {
    title: 'Terminals',
    permission: 'catalog.read',
    async render(container) {
      const deps = getDeps();
      const manage = deps.session.can(MANAGE);
      const canViewAs = deps.session.can('users.view_as');
      const fragment = html`${pageHead(
          'Terminals',
          manage
            ? html`<button type="button" class="btn btn--primary" data-add>
                <svg class="i" aria-hidden="true" focusable="false"><use href="/icons.svg#i-plus"></use></svg>
                <span>Add terminal</span>
              </button>`
            : null,
        )}
        <p class="text-muted">
          A terminal loads the published version of each assigned layout. Only assigned users can open it.
        </p>
        ${formAlert()}
        <app-data-table caption="Terminals" caption-hidden></app-data-table>`;
      const table = /** @type {AppDataTable} */ (fragment.querySelector('app-data-table'));
      const alert = /** @type {HTMLElement} */ (fragment.querySelector('[data-form-alert]'));
      /** @type {any[]} */
      let rows = [];
      const button = (/** @type {string} */ attr, /** @type {string} */ label, /** @type {any} */ row) =>
        html`<button type="button" class="btn btn--ghost btn--sm" data-action="${attr}" data-id="${row.id}">
          ${label}<span class="visually-hidden">${` ${row.code}`}</span>
        </button>`;
      table.columns = [
        { key: 'code', label: 'Code', card: 'title' },
        { key: 'name', label: 'Name' },
        { key: 'location', label: 'Location', format: (l) => l ?? '—' },
        { key: 'active', label: 'Status', format: (a) => activeTag(Boolean(a)), card: 'tag' },
        {
          key: 'profiles',
          label: 'Layouts',
          format: (p) =>
            Array.isArray(p) && p.length
              ? p.map((x) => `${x.name}${x.is_default ? ' (default)' : ''}`).join(', ')
              : '—',
        },
        {
          key: 'users',
          label: 'Users',
          format: (u) => (Array.isArray(u) && u.length ? u.map((x) => x.display_name ?? '—').join(', ') : '—'),
        },
        ...(manage || canViewAs
          ? [
              {
                key: 'id',
                label: 'Actions',
                format: (/** @type {any} */ _v, /** @type {any} */ row) =>
                  html`<div class="btn-row">
                    ${
                      manage
                        ? html`${button('edit', 'Edit', row)} ${button('profiles', 'Layouts', row)}
                          ${button('users', 'Users', row)}`
                        : null
                    }
                    ${
                      canViewAs && row.active && Array.isArray(row.users) && row.users.length
                        ? button('view-as', 'Cashier view', row)
                        : null
                    }
                  </div>`,
              },
            ]
          : []),
      ];
      table.loading = true;
      container.replaceChildren(fragment);

      const load = async () => {
        try {
          rows = (await deps.api.get('/catalog/terminals')).data ?? [];
          table.rows = rows;
          table.total = rows.length;
          table.loading = false;
        } catch (error) {
          table.rows = [];
          table.loading = false;
          showAlert(alert, errorText(error));
        }
      };
      /** @param {any} saved */
      const done = async (saved) => {
        if (!saved) return;
        toast.show({ message: `${saved.code} saved.`, tone: 'success' });
        announce(`${saved.code} saved.`);
        await load();
      };
      container
        .querySelector('[data-add]')
        ?.addEventListener('click', async () => done(await detailsDialog(deps, null)));
      table.addEventListener('click', async (event) => {
        const target = /** @type {HTMLElement} */ (event.target).closest('[data-action]');
        const row = rows.find((r) => r.id === target?.getAttribute('data-id'));
        if (!target || !row) return;
        try {
          const action = target.getAttribute('data-action');
          if (action === 'view-as') {
            await cashierViewDialog(deps, row);
            return;
          }
          if (action === 'edit') await done(await detailsDialog(deps, row));
          else if (action === 'profiles')
            await done(await profilesDialog(deps, row, (await deps.api.get('/catalog/profiles')).data ?? []));
          else
            await done(
              await usersDialog(deps, row, (await deps.api.get('/catalog/terminals/eligible-users')).data ?? []),
            );
        } catch (error) {
          showAlert(alert, errorText(error));
        }
      });
      await load();
    },
  };
}

export default createTerminalsPage();
