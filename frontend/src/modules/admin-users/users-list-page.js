// @ts-check
/**
 * /admin/users — user accounts (spec 05 §3). A server-side `app-data-table` (cards on
 * phones) with status and role filters and a search box; "Create user" needs `users.manage`.
 */
import { announce } from '../../core/a11y.js';
import { html } from '../../core/html.js';
import '../../components/app-data-table.js';
import { identityDeps } from '../account/deps.js';
import { errorText, formatDateTime, mfaTag, roleTags, showAlert, statusTag } from '../account/shared.js';

/** @typedef {import('../../core/router.js').Page} Page */
/** @typedef {import('../account/deps.js').GetDeps} GetDeps */
/** @typedef {import('../../components/app-data-table.js').AppDataTable} AppDataTable */
/** @typedef {import('./role-chooser.js').RoleInfo} RoleInfo */

/** @type {import('../../components/app-data-table.js').Column[]} */
const COLUMNS = [
  { key: 'username', label: 'Username', sortable: true, card: 'title' },
  { key: 'display_name', label: 'Name', sortable: true },
  { key: 'roles', label: 'Roles', format: (roles) => roleTags(roles) },
  { key: 'status', label: 'Status', format: (status) => statusTag(status), card: 'tag' },
  { key: 'mfa_enrolled', label: 'MFA', format: (enrolled) => mfaTag(Boolean(enrolled)) },
  { key: 'last_login_at', label: 'Last sign-in', sortable: true, format: (at) => (at ? formatDateTime(at) : 'Never') },
];

/**
 * @param {GetDeps} [getDeps]
 * @returns {Page}
 */
export function createUsersListPage(getDeps = identityDeps) {
  let generation = 0;

  return {
    title: 'Users',
    permission: 'users.read',
    async render(container) {
      const deps = getDeps();
      const state = { q: '', status: '', role: '', sort: 'username', page: 1, size: 25 };

      const fragment = html`<div class="page-head">
          <h1 class="page-head__title">Users</h1>
          ${
            deps.session.can('users.manage')
              ? html`<div class="page-head__actions">
                  <a class="btn btn--primary" href="/admin/users/new">
                    <svg class="i" aria-hidden="true" focusable="false"><use href="/icons.svg#i-user-plus"></use></svg>
                    <span>${'Create user'}</span>
                  </a>
                </div>`
              : null
          }
        </div>
        <div class="toolbar">
          <form class="input-group toolbar__search" role="search" data-search>
            <svg class="i" aria-hidden="true" focusable="false"><use href="/icons.svg#i-search"></use></svg>
            <label class="visually-hidden" for="users-search">Search users</label>
            <input
              class="input"
              type="search"
              id="users-search"
              name="q"
              placeholder="Search username or name"
              autocomplete="off"
            />
          </form>
          <label class="visually-hidden" for="users-status">Status</label>
          <select class="select toolbar__filter" id="users-status" name="status">
            <option value="">All statuses</option>
            <option value="active">Active</option>
            <option value="disabled">Disabled</option>
          </select>
          <label class="visually-hidden" for="users-role">Role</label>
          <select class="select toolbar__filter" id="users-role" name="role">
            <option value="">All roles</option>
          </select>
        </div>
        <div class="alert alert--danger" role="alert" tabindex="-1" data-form-alert hidden>
          <svg class="i" aria-hidden="true" focusable="false"><use href="/icons.svg#i-alert"></use></svg>
          <span data-form-alert-text></span>
        </div>
        <app-data-table caption="Users" caption-hidden row-href="/admin/users/{id}">
          <div slot="empty" class="empty">
            <div class="empty__icon">
              <svg class="i i--xl" aria-hidden="true" focusable="false"><use href="/icons.svg#i-users"></use></svg>
            </div>
            <p class="empty__title">No users match these filters</p>
          </div>
        </app-data-table>`;

      const table = /** @type {AppDataTable} */ (fragment.querySelector('app-data-table'));
      const alert = /** @type {HTMLElement} */ (fragment.querySelector('[data-form-alert]'));
      const search = /** @type {HTMLFormElement} */ (fragment.querySelector('[data-search]'));
      const statusSelect = /** @type {HTMLSelectElement} */ (fragment.querySelector('select[name="status"]'));
      const roleSelect = /** @type {HTMLSelectElement} */ (fragment.querySelector('select[name="role"]'));
      table.columns = COLUMNS;
      table.sort = state.sort;
      table.loading = true;
      container.replaceChildren(fragment);

      const load = async () => {
        const ticket = ++generation;
        table.loading = true;
        showAlert(alert, '');
        try {
          const result = await deps.api.get('/users', {
            query: {
              filter: { status: state.status || undefined, role: state.role || undefined },
              q: state.q || undefined,
              sort: state.sort,
              page: { number: state.page, size: state.size },
            },
          });
          if (ticket !== generation) return;
          const page = result.meta?.page ?? {};
          const rows = Array.isArray(result.data) ? result.data : [];
          table.rows = rows;
          table.total = Number.isSafeInteger(page.total) ? page.total : rows.length;
          table.page = state.page;
          table.size = state.size;
          table.loading = false;
          announce(`${table.total} ${table.total === 1 ? 'user' : 'users'} found.`);
        } catch (error) {
          if (ticket !== generation) return;
          table.rows = [];
          table.loading = false;
          showAlert(alert, errorText(error));
        }
      };

      search.addEventListener('submit', (event) => {
        event.preventDefault();
        state.q = String(new FormData(search).get('q') ?? '').trim();
        state.page = 1;
        void load();
      });
      statusSelect.addEventListener('change', () => {
        state.status = statusSelect.value;
        state.page = 1;
        void load();
      });
      roleSelect.addEventListener('change', () => {
        state.role = roleSelect.value;
        state.page = 1;
        void load();
      });
      table.addEventListener('app-table-query', (event) => {
        const { page, size, sort } = /** @type {CustomEvent<{ page: number, size: number, sort: string }>} */ (event)
          .detail;
        Object.assign(state, { page, size, sort: sort || 'username' });
        void load();
      });

      await Promise.all([loadRoleOptions(deps, roleSelect), load()]);
    },
    destroy() {
      generation++;
    },
  };
}

/**
 * @param {import('../account/deps.js').IdentityDeps} deps
 * @param {HTMLSelectElement} select
 */
async function loadRoleOptions(deps, select) {
  try {
    const result = await deps.api.get('/roles');
    /** @type {RoleInfo[]} */
    const roles = Array.isArray(result.data) ? result.data : [];
    select.append(html`${roles.map((r) => html`<option value="${r.code}">${r.name}</option>`)}`);
  } catch {
    // The role filter stays at "All roles"; the list still works.
  }
}

export default createUsersListPage();
