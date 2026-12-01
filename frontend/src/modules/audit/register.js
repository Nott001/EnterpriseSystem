// @ts-check
/**
 * Audit log module wiring (spec 06). `routes.js` spreads `auditRoutes` into its table and
 * `main.js` calls `registerAuditNav()` once.
 */
import { navRegistry } from '../../core/nav-registry.js';

/** @type {import('../../core/router.js').Route[]} */
export const auditRoutes = [
  {
    path: '/admin/audit',
    title: 'Audit log',
    permission: 'audit.read',
    lazy: () => import('./audit-log-page.js'),
  },
];

export function registerAuditNav() {
  navRegistry.register({
    label: 'Audit log',
    icon: 'i-shield',
    route: '/admin/audit',
    permission: 'audit.read',
    group: 'Administration',
    order: 30,
  });
}
