// @ts-check
/**
 * /pos-admin — POS profiles (spec 08 §3.1): name, status, last published version and date, unpublished
 * changes and the terminals that use each profile. With `catalog.manage`: create. A name opens the builder,
 * which holds duplicate, archive and unarchive (rows are links on phones, so they carry no buttons).
 */
import { announce } from '../../core/a11y.js';
import { html } from '../../core/html.js';
import '../../components/app-data-table.js';
import '../../components/app-form-field.js';
import '../../styles/pos-admin.css';
import { goTo, posAdminDeps } from './deps.js';
import {
  errorText,
  formDialog,
  formatDateTime,
  MANAGE,
  pageHead,
  profileTags,
  showAlert,
  formAlert,
  valueOf,
} from './shared.js';

/** @typedef {import('../../core/router.js').Page} Page */
/** @typedef {import('./deps.js').GetPosAdminDeps} GetPosAdminDeps */
/** @typedef {import('./deps.js').PosAdminDeps} PosAdminDeps */
/** @typedef {import('../../components/app-data-table.js').AppDataTable} AppDataTable */
/** @typedef {import('../../components/app-data-table.js').Column} Column */

/**
 * Asks for a name and creates the profile; resolves with it, or null.
 * @param {PosAdminDeps} deps
 */
export function newProfileDialog(deps) {
  return formDialog({
    heading: 'New POS profile',
    saveLabel: 'Create profile',
    size: 'sm',
    fields: html`<app-form-field label="Name" hint="For example Food, Books or Pizza." required>
      <input class="input" name="name" maxlength="100" autocomplete="off" autofocus />
    </app-form-field>`,
    collect: (form) => {
      const name = valueOf(form, 'name');
      return name ? { body: { name } } : { errors: { name: 'Enter a name.' } };
    },
    save: async (body) => (await deps.api.post('/catalog/profiles', body)).data,
  });
}

/**
 * @param {GetPosAdminDeps} [getDeps]
 * @returns {Page}
 */
export function createProfilesPage(getDeps = posAdminDeps) {
  let generation = 0;
  return {
    title: 'POS profiles',
    permission: 'catalog.read',
    async render(container) {
      const deps = getDeps();
      const manage = deps.session.can(MANAGE);
      let status = 'active';

      /** @type {Column[]} */
      const columns = [
        { key: 'name', label: 'Profile', card: 'title' },
        {
          key: 'published_version',
          label: 'Status',
          format: (_v, row) => html`<span class="tag-row">${profileTags(/** @type {any} */ (row))}</span>`,
          card: 'tag',
        },
        { key: 'published_at', label: 'Last published', format: (v) => (v ? formatDateTime(v) : '—') },
        { key: 'page_count', label: 'Pages', align: 'end' },
        {
          key: 'terminals',
          label: 'Terminals',
          format: (t) => (Array.isArray(t) && t.length ? t.map((x) => x.code).join(', ') : '—'),
        },
      ];
      const fragment = html`${pageHead(
          'POS profiles',
          manage
            ? html`<button type="button" class="btn btn--primary" data-new>
                <svg class="i" aria-hidden="true" focusable="false"><use href="/icons.svg#i-plus"></use></svg>
                <span>New profile</span>
              </button>`
            : null,
        )}
        <p class="text-muted">
          A profile is one store's layout: its subpages, products, prices, payments and receipt text. Terminals load the
          published version.
        </p>
        <div class="toolbar">
          <label class="visually-hidden" for="profiles-status">Status</label>
          <select class="select toolbar__filter" id="profiles-status">
            <option value="active">Active profiles</option>
            <option value="archived">Archived profiles</option>
          </select>
        </div>
        ${formAlert()}
        <app-data-table caption="POS profiles" caption-hidden row-href="/pos-admin/profiles/{id}">
          <div slot="empty" class="empty"><p class="empty__title">No profiles here yet</p></div>
        </app-data-table>`;
      const table = /** @type {AppDataTable} */ (fragment.querySelector('app-data-table'));
      const alert = /** @type {HTMLElement} */ (fragment.querySelector('[data-form-alert]'));
      table.columns = columns;
      table.loading = true;
      container.replaceChildren(fragment);

      /** @type {any[]} */
      let rows = [];
      const load = async () => {
        const ticket = ++generation;
        table.loading = true;
        try {
          const result = await deps.api.get('/catalog/profiles', { query: { filter: { status } } });
          if (ticket !== generation) return;
          rows = Array.isArray(result.data) ? result.data : [];
          table.rows = rows;
          table.total = rows.length;
          table.loading = false;
          announce(`${rows.length} ${rows.length === 1 ? 'profile' : 'profiles'}.`);
        } catch (error) {
          if (ticket !== generation) return;
          table.rows = [];
          table.loading = false;
          showAlert(alert, errorText(error));
        }
      };

      container.querySelector('#profiles-status')?.addEventListener('change', (event) => {
        status = /** @type {HTMLSelectElement} */ (event.target).value;
        void load();
      });
      container.querySelector('[data-new]')?.addEventListener('click', async () => {
        const created = await newProfileDialog(deps);
        if (created) goTo(deps, `/pos-admin/profiles/${created.id}`);
      });
      await load();
    },
    destroy() {
      generation++;
    },
  };
}

export default createProfilesPage();
