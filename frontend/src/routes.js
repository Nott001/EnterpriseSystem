// @ts-check
/**
 * Route table (01 §6). Spec 04 ships the empty home page and the error pages; spec 05 adds the
 * sign-in pages (`guest` and `step` routes, see core/router.js) and the privacy notice. The component gallery exists only in builds made with VITE_ENABLE_GALLERY=true
 * (e2e and local development); production builds drop it and its chunk.
 */
import { html } from './core/html.js';
import {
  forbiddenPage,
  notFoundPage,
  serverErrorPage,
  sessionExpiredPage,
  tooManyRequestsPage,
  unauthorizedPage,
} from './modules/errors/error-pages.js';
import { accountRoutes } from './routes.account.js';

/** @typedef {import('./core/router.js').Route} Route */
/** @typedef {import('./core/router.js').Page} Page */

/** @type {Page} */
const homePage = {
  title: 'Welcome',
  permission: null,
  render(container) {
    const appName = import.meta.env.VITE_APP_NAME || 'ERP-lite';
    container.replaceChildren(
      html`<div class="page-head"><h1 class="page-head__title">Welcome</h1></div>
        <p>${appName} is ready. Modules appear in the menu as they are added.</p>`,
    );
  },
  destroy() {},
};

/**
 * @param {Page} page
 * @returns {() => Promise<Page>}
 */
const now = (page) => () => Promise.resolve(page);

/** @type {Route[]} */
export const routes = [
  { path: '/', title: 'Welcome', auth: false, lazy: now(homePage) },
  { path: '/401', title: unauthorizedPage.title ?? '', auth: false, lazy: now(unauthorizedPage) },
  { path: '/403', title: forbiddenPage.title ?? '', auth: false, lazy: now(forbiddenPage) },
  { path: '/404', title: notFoundPage.title ?? '', auth: false, lazy: now(notFoundPage) },
  { path: '/419', title: sessionExpiredPage.title ?? '', auth: false, lazy: now(sessionExpiredPage) },
  { path: '/429', title: tooManyRequestsPage.title ?? '', auth: false, lazy: now(tooManyRequestsPage) },
  { path: '/500', title: serverErrorPage.title ?? '', auth: false, lazy: now(serverErrorPage) },

  // Sign-in (spec 05). Lazy chunks; the enrollment chunk pulls in `uqr` only when needed.
  { path: '/login', title: 'Sign in', auth: false, guest: true, lazy: () => import('./modules/auth/login-page.js') },
  {
    path: '/login/mfa',
    title: 'Two-step verification',
    auth: false,
    step: 'pending_mfa',
    lazy: () => import('./modules/auth/mfa-page.js'),
  },
  {
    path: '/login/change-password',
    title: 'Change your password',
    auth: false,
    step: 'password_change',
    lazy: () => import('./modules/auth/change-password-page.js'),
  },
  {
    path: '/login/enroll-mfa',
    title: 'Set up two-step verification',
    auth: false,
    step: 'mfa_enrollment',
    lazy: () => import('./modules/auth/enroll-mfa-page.js'),
  },
  {
    path: '/forgot-password',
    title: 'Reset your password',
    auth: false,
    guest: true,
    lazy: () => import('./modules/auth/forgot-password-page.js'),
  },
  {
    path: '/reset-password',
    title: 'Choose a new password',
    // Not `guest`: a signed-in user following an emailed link still gets to use it.
    auth: false,
    lazy: () => import('./modules/auth/reset-password-page.js'),
  },
  { path: '/privacy', title: 'Privacy notice', auth: false, lazy: () => import('./modules/auth/privacy-page.js') },
];

// My Account and user administration (spec 05).
routes.push(...accountRoutes);

if (import.meta.env.VITE_ENABLE_GALLERY === 'true') {
  routes.push({
    path: '/_gallery',
    title: 'Component gallery',
    auth: false,
    lazy: () => import('./modules/dev/gallery-page.js'),
  });
}
