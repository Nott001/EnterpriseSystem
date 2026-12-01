// @ts-check
/**
 * /pos-admin/products — the global product library (spec 08 §3.3): image, SKU, name, type, base price and
 * status; search by name or SKU, filters by status, type and profile; sort by name, SKU or price.
 * Cards below 720px. "New product" needs `catalog.manage`.
 */
import { announce } from '../../core/a11y.js';
import { html } from '../../core/html.js';
import '../../components/app-data-table.js';
import '../../styles/pos-admin.css';
import { posAdminDeps } from './deps.js';
import { activeTag, errorText, formAlert, MANAGE, money, pageHead, productImageUrl, showAlert } from './shared.js';

/** @typedef {import('../../core/router.js').Page} Page */
/** @typedef {import('./deps.js').GetPosAdminDeps} GetPosAdminDeps */
/** @typedef {import('../../components/app-data-table.js').AppDataTable} AppDataTable */
/** @typedef {import('../../components/app-data-table.js').Column} Column */

/** @param {any} row */
function imageCell(row) {
  return row.has_image
    ? html`<img
        class="avatar avatar--sm"
        src="${productImageUrl(row.id)}"
        alt=""
        width="32"
        height="32"
        loading="lazy"
      />`
    : html`<span class="avatar avatar--sm" aria-hidden="true"
        ><svg class="i" focusable="false"><use href="/icons.svg#i-package"></use></svg
      ></span>`;
}

/** @type {Column[]} */
const COLUMNS = [
  { key: 'has_image', label: 'Image', format: (_v, row) => imageCell(row), card: 'hidden' },
  { key: 'name', label: 'Name', sortable: true, card: 'title' },
  { key: 'sku', label: 'SKU', sortable: true },
  { key: 'type', label: 'Type', format: (t) => (t === 'bundle' ? 'Bundle' : 'Item') },
  { key: 'base_price_centavos', label: 'Base price', sortable: true, align: 'end', format: (c) => money(c) },
  { key: 'active', label: 'Status', format: (a) => activeTag(Boolean(a)), card: 'tag' },
];

/**
 * @param {GetPosAdminDeps} [getDeps]
 * @returns {Page}
 */
export function createProductsPage(getDeps = posAdminDeps) {
  let generation = 0;
  return {
    title: 'Products',
    permission: 'catalog.read',
    async render(container) {
      const deps = getDeps();
      const state = { q: '', active: '1', type: '', profile: '', sort: 'name', page: 1, size: 25 };
      const fragment = html`${pageHead(
          'Products',
          deps.session.can(MANAGE)
            ? html`<a class="btn btn--primary" href="/pos-admin/products/new">
                <svg class="i" aria-hidden="true" focusable="false"><use href="/icons.svg#i-plus"></use></svg>
                <span>New product</span>
              </a>`
            : null,
        )}
        <div class="toolbar">
          <form class="input-group toolbar__search" role="search" data-search>
            <svg class="i" aria-hidden="true" focusable="false"><use href="/icons.svg#i-search"></use></svg>
            <label class="visually-hidden" for="products-search">Search products</label>
            <input
              class="input"
              type="search"
              id="products-search"
              name="q"
              placeholder="Name or SKU"
              autocomplete="off"
              maxlength="100"
            />
          </form>
          <label class="visually-hidden" for="products-active">Status</label>
          <select class="select toolbar__filter" id="products-active" name="active">
            <option value="1">Active</option>
            <option value="0">Archived</option>
            <option value="">All statuses</option>
          </select>
          <label class="visually-hidden" for="products-type">Type</label>
          <select class="select toolbar__filter" id="products-type" name="type">
            <option value="">Items and bundles</option>
            <option value="item">Items</option>
            <option value="bundle">Bundles</option>
          </select>
          <label class="visually-hidden" for="products-profile">Profile</label>
          <select class="select toolbar__filter" id="products-profile" name="profile">
            <option value="">All profiles</option>
          </select>
        </div>
        ${formAlert()}
        <app-data-table caption="Products" caption-hidden row-href="/pos-admin/products/{id}">
          <div slot="empty" class="empty"><p class="empty__title">No products match</p></div>
        </app-data-table>`;
      const table = /** @type {AppDataTable} */ (fragment.querySelector('app-data-table'));
      const alert = /** @type {HTMLElement} */ (fragment.querySelector('[data-form-alert]'));
      const search = /** @type {HTMLFormElement} */ (fragment.querySelector('[data-search]'));
      table.columns = COLUMNS;
      table.sort = state.sort;
      table.loading = true;
      container.replaceChildren(fragment);

      const load = async () => {
        const ticket = ++generation;
        table.loading = true;
        try {
          const result = await deps.api.get('/catalog/products', {
            query: {
              q: state.q.length >= 2 ? state.q : undefined,
              filter: {
                active: state.active || undefined,
                type: state.type || undefined,
                profile: state.profile || undefined,
              },
              sort: state.sort,
              page: { number: state.page, size: state.size },
            },
          });
          if (ticket !== generation) return;
          const rows = Array.isArray(result.data) ? result.data : [];
          table.rows = rows;
          table.total = result.meta?.page?.total ?? rows.length;
          table.page = state.page;
          table.size = state.size;
          table.loading = false;
          announce(`${table.total} ${table.total === 1 ? 'product' : 'products'} found.`);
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
      for (const name of /** @type {const} */ (['active', 'type', 'profile'])) {
        const select = /** @type {HTMLSelectElement} */ (container.querySelector(`select[name="${name}"]`));
        select.addEventListener('change', () => {
          state[name] = select.value;
          state.page = 1;
          void load();
        });
      }
      table.addEventListener('app-table-query', (event) => {
        const { page, size, sort } = /** @type {CustomEvent<{ page: number, size: number, sort: string }>} */ (event)
          .detail;
        Object.assign(state, { page, size, sort: sort || 'name' });
        void load();
      });
      const profiles = /** @type {HTMLSelectElement} */ (container.querySelector('select[name="profile"]'));
      const loadProfiles = async () => {
        try {
          const list = (await deps.api.get('/catalog/profiles')).data ?? [];
          profiles.append(
            html`${list.map((/** @type {any} */ p) => html`<option value="${p.id}">${p.name}</option>`)}`,
          );
        } catch {
          // Keep "All profiles".
        }
      };
      await Promise.all([loadProfiles(), load()]);
    },
    destroy() {
      generation++;
    },
  };
}

export default createProductsPage();
