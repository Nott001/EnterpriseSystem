// @ts-check
/**
 * Settings module wiring (spec 06). `routes.js` spreads `settingsRoutes` into its table and
 * `main.js` calls `registerSettingsNav()` once. `configureAdminPages({ renderHtml })` lets
 * main.js pass the privacy module's `renderNotice` for the published notice.
 */
import { navRegistry } from '../../core/nav-registry.js';

export { configureAdminPages } from './deps.js';

/** @type {import('../../core/router.js').Route[]} */
export const settingsRoutes = [
  {
    path: '/admin/settings',
    title: 'Settings',
    permission: 'settings.read',
    lazy: () => import('./settings-page.js'),
  },
  {
    path: '/admin/settings/:group',
    title: 'Settings',
    permission: 'settings.read',
    lazy: () => import('./settings-page.js'),
  },
];

export function registerSettingsNav() {
  navRegistry.register({
    label: 'Settings',
    icon: 'i-sliders',
    route: '/admin/settings/regional',
    permission: 'settings.read',
    group: 'Administration',
    order: 20,
  });
}
