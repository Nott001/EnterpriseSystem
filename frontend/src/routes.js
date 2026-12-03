// @ts-check
/**
 * Route table (01 §6). Spec 04 ships the error pages; spec 05 adds the sign-in pages (`guest` and
 * `step` routes, see core/router.js). Spec 06 makes `/` the dashboard (`dashboard.view`; a signed-in
 * user without it goes to `/account`, ADR 026 item 16) and `/privacy` the published notice. The component gallery exists only in builds made with VITE_ENABLE_GALLERY=true
 * (e2e and local development); production builds drop it and its chunk.
 */
import {
  forbiddenPage,
  notFoundPage,
  serverErrorPage,
  sessionExpiredPage,
  tooManyRequestsPage,
  unauthorizedPage,
} from './modules/errors/error-pages.js';
import { accountRoutes } from './routes.account.js';
import { auditRoutes } from './modules/audit/register.js';
import { peopleRoutes } from './modules/people/register.js';
import { payrollRoutes } from './modules/payroll/register.js';
import { posAdminRoutes } from './modules/pos-admin/register.js';
import { reportsRoutes } from './modules/reports/register.js';
import { privacyRoutes } from './modules/privacy/routes.js';
import { salesRoutes } from './modules/sales/register.js';
import { settingsRoutes } from './modules/settings/register.js';

/** @typedef {import('./core/router.js').Route} Route */
/** @typedef {import('./core/router.js').Page} Page */

/**
 * @param {Page} page
 * @returns {() => Promise<Page>}
 */
const now = (page) => () => Promise.resolve(page);

/** @type {Route[]} */
export const routes = [
  {
    path: '/',
    title: 'Dashboard',
    permission: 'dashboard.view',
    forbiddenRedirect: '/account',
    lazy: () => import('./modules/dashboard/dashboard-page.js'),
  },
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
  { path: '/privacy', title: 'Privacy notice', auth: false, lazy: () => import('./modules/privacy/privacy-page.js') },
];

// My Account and user administration (spec 05).
routes.push(...accountRoutes);

// Settings and the audit log viewer (spec 06).
routes.push(...settingsRoutes, ...auditRoutes);

// Employees, departments and positions (spec 07).
routes.push(...peopleRoutes);

// POS catalog and builder (spec 08).
routes.push(...posAdminRoutes);
routes.push(...salesRoutes);

// Payroll: runs, payslips, rule sets, loans and My Payslips (spec 10).
routes.push(...payrollRoutes);

// Reports, exports and access reviews (spec 11).
routes.push(...reportsRoutes);

// Privacy Center: requests, retention, holds, consents, acknowledgments and incidents (spec 12).
routes.push(...privacyRoutes);

if (import.meta.env.VITE_ENABLE_GALLERY === 'true') {
  routes.push({
    path: '/_gallery',
    title: 'Component gallery',
    auth: false,
    lazy: () => import('./modules/dev/gallery-page.js'),
  });
}
