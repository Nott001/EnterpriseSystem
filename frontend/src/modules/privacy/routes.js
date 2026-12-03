// @ts-check
/**
 * Privacy Center wiring (spec 12 §2.1, ADR 037 item 32). `routes.js` spreads `privacyRoutes`;
 * `main.js` calls `registerPrivacyNav()` once. The public notice stays at `/privacy` (spec 06).
 */
import { navRegistry } from '../../core/nav-registry.js';

export const PRIVACY_CENTER = 'privacy.manage|privacy.incidents.read';

/** @type {import('../../core/router.js').Route[]} */
export const privacyRoutes = [
  {
    path: '/privacy/center',
    title: 'Privacy Center',
    permission: PRIVACY_CENTER,
    lazy: () => import('./privacy-center-page.js'),
  },
  {
    path: '/privacy/dsars/:id',
    title: 'Data subject request',
    permission: 'privacy.manage',
    lazy: () => import('./dsar-detail-page.js'),
  },
  {
    path: '/privacy/incidents/:id',
    title: 'Incident',
    permission: 'privacy.incidents.read',
    lazy: () => import('./incident-detail-page.js'),
  },
];

/** @param {Pick<typeof navRegistry, 'register'>} [nav] */
export function registerPrivacyNav(nav = navRegistry) {
  nav.register({
    label: 'Privacy Center',
    icon: 'i-shield',
    route: '/privacy/center',
    permission: PRIVACY_CENTER,
    group: 'Administration',
    order: 40,
  });
}
