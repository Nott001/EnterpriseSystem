// @ts-check
/**
 * POS register wiring (spec 09 §8). `routes.js` spreads `salesRoutes` into its table and `main.js` calls
 * `registerSales()` once: the "Register" entry, shown to cashiers (`pos.sell`) and supervisors (`pos.authorize`).
 */
import { navRegistry } from '../../core/nav-registry.js';

export const REGISTER_PERMISSION = 'pos.sell|pos.authorize';

/** @type {import('../../core/router.js').Route[]} */
export const salesRoutes = [
  { path: '/pos', title: 'Register', permission: REGISTER_PERMISSION, lazy: () => import('./register-page.js') },
];

export function registerSales() {
  navRegistry.register({
    label: 'Register',
    icon: 'i-cart',
    route: '/pos',
    order: 5,
    permission: REGISTER_PERMISSION,
    group: 'POS',
  });
}
