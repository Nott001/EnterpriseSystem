// @ts-check
/**
 * POS admin wiring (spec 08, ADR 029 item 20). `routes.js` spreads `posAdminRoutes` into its table and
 * `main.js` calls `registerPosAdmin()` once: the "POS admin" nav group (visible with `catalog.read`) and the
 * renderer of the "Terminals this user can operate" section on User Accounts (ADR 029 item 3).
 * Every page reads with `catalog.read`; edit controls appear only with `catalog.manage`.
 */
import { html } from '../../core/html.js';
import { navRegistry } from '../../core/nav-registry.js';
import { registerExtensionRenderer } from '../admin-users/extension-renderers.js';

const READ = 'catalog.read';

/** @type {import('../../core/router.js').Route[]} */
export const posAdminRoutes = [
  { path: '/pos-admin', title: 'POS layouts', permission: READ, lazy: () => import('./profiles-page.js') },
  { path: '/pos-admin/products', title: 'Products', permission: READ, lazy: () => import('./products-page.js') },
  {
    path: '/pos-admin/products/new',
    title: 'New product',
    permission: 'catalog.manage',
    lazy: () => import('./product-editor-page.js'),
  },
  {
    path: '/pos-admin/products/:id',
    title: 'Product',
    permission: READ,
    lazy: () => import('./product-editor-page.js'),
  },
  {
    path: '/pos-admin/discounts',
    title: 'Discount types',
    permission: READ,
    lazy: () => import('./discounts-page.js'),
  },
  { path: '/pos-admin/terminals', title: 'Terminals', permission: READ, lazy: () => import('./terminals-page.js') },
  {
    path: '/pos-admin/terminals/:id/preview',
    title: 'Terminal preview',
    permission: READ,
    lazy: () => import('./terminal-preview-page.js'),
  },
  {
    path: '/pos-admin/profiles/:id',
    title: 'Layout builder',
    permission: READ,
    lazy: () => import('./builder-page.js'),
  },
];

/**
 * The terminals section on a user's account page: code, name and profiles, with a link to Terminals.
 * @param {any} data `{ terminals: [{ id, code, name, active, profiles: string[] }] }`
 */
export function terminalsSection(data) {
  const terminals = Array.isArray(data?.terminals) ? data.terminals : [];
  return html`${
      terminals.length === 0
        ? html`<p class="text-muted">This user is not assigned to any terminal.</p>`
        : html`<ul class="plain-list">
            ${terminals.map(
              (/** @type {any} */ t) =>
                html`<li>
                  <strong>${t.code}</strong> ${t.name}${t.active ? '' : ' (inactive)'}
                  <span class="text-muted"
                    >${Array.isArray(t.profiles) && t.profiles.length ? ` · ${t.profiles.join(', ')}` : ''}</span
                  >
                </li>`,
            )}
          </ul>`
    }
    <p><a href="/pos-admin/terminals">Manage terminal assignments</a></p>`;
}

export function registerPosAdmin() {
  const entries = [
    { label: 'Layouts', icon: 'i-grid', route: '/pos-admin', order: 10 },
    { label: 'Products', icon: 'i-package', route: '/pos-admin/products', order: 20 },
    { label: 'Discounts', icon: 'i-receipt', route: '/pos-admin/discounts', order: 30 },
    { label: 'Terminals', icon: 'i-monitor', route: '/pos-admin/terminals', order: 40 },
  ];
  for (const entry of entries) {
    navRegistry.register({ ...entry, permission: READ, group: 'POS admin' });
  }
  registerExtensionRenderer('terminals', terminalsSection);
}
