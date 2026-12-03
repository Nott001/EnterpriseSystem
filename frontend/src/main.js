// @ts-check
import './styles/index.css';
import './components/app-shell.js';
import { requestReauth } from './components/app-reauth-dialog.js';
import { createApiClient } from './core/api-client.js';
import { startIdleWatch } from './core/idle.js';
import { createRouter } from './core/router.js';
import { session } from './core/session.js';
import { setAppContext } from './modules/auth/context.js';
import { mountSessionControls, registerAuthNav } from './modules/auth/session-controls.js';
import { registerDashboard } from './modules/dashboard/register.js';
import { createPrivacyGate } from './modules/privacy/register.js';
import { renderNotice } from './modules/privacy/markdown.js';
import { registerAuditNav } from './modules/audit/register.js';
import { registerPeopleNav } from './modules/people/register.js';
import { registerPayrollNav } from './modules/payroll/register.js';
import { registerPosAdmin } from './modules/pos-admin/register.js';
import { registerReports } from './modules/reports/register.js';
import { registerPrivacyNav } from './modules/privacy/routes.js';
import { registerSales } from './modules/sales/register.js';
import { configureAdminPages, registerSettingsNav } from './modules/settings/register.js';
import { forbiddenPage, notFoundPage, serverErrorPage, unauthorizedPage } from './modules/errors/error-pages.js';
import { routes } from './routes.js';
import { mountViewAsBanner } from './modules/view-as/view-as.js';

const appName = import.meta.env.VITE_APP_NAME || 'OmniProduct';

// Module registrations (spec 06): nav entries and dashboard widgets. Later specs add theirs here.
registerDashboard();
registerAuthNav();
registerSettingsNav();
registerAuditNav();
registerPeopleNav();
registerPosAdmin();
registerSales();
registerPayrollNav();
registerReports();
registerPrivacyNav();
configureAdminPages({ renderHtml: renderNotice });

/** @type {import('./components/app-shell.js').AppShell} */
const shell = /** @type {any} */ (document.createElement('app-shell'));
shell.session = session;
document.getElementById('app')?.replaceChildren(shell);

export const router = createRouter({
  routes,
  outlet: shell.main,
  session,
  pages: { notFound: notFoundPage, unauthorized: unauthorizedPage, forbidden: forbiddenPage, error: serverErrorPage },
  appName,
});

/** @param {string} path */
const navigate = (path) => router.navigate(path, { replace: true });

let routerStarted = false;
/**
 * Before the router starts, only the address bar changes (start() renders it); afterwards, the router navigates.
 * @param {string} path
 */
const navigateSoon = (path) => (routerStarted ? navigate(path) : history.replaceState(null, '', path));

/**
 * The app's single API client (02). Every server answer restarts the idle clock; a 401
 * `REAUTH_REQUIRED` opens the step-up dialog; a 403 `PRIVACY_ACK_REQUIRED` opens the privacy
 * acknowledgment modal (spec 06); a lost session (`SESSION_EXPIRED` or another 401)
 * forgets the user and, on a page that needs sign-in, goes to the sign-in page.
 */
export const api = createApiClient({
  onResponse: () => session.touch(),
  onReauthRequired: () => requestReauth({ api, mfaEnrolled: Boolean(session.user()?.mfa_enrolled) }),
  onPrivacyAckRequired: () => privacyGate.onRequired(),
  onUnauthenticated: (error) => {
    session.clear();
    const route = router.current?.route;
    if (route && route.auth === false) return;
    const here = location.pathname + location.search;
    void navigate(
      error.code === 'SESSION_EXPIRED' ? '/login?reason=expired' : `/login?next=${encodeURIComponent(here)}`,
    );
  },
});

session.attach(api);
const privacyGate = createPrivacyGate({ api, session, navigate: navigateSoon });
setAppContext({ api, navigate: (path, options) => router.navigate(path, options) });

/**
 * On first load leave the keyboard at the top of the document, so the first Tab reaches the
 * skip link. (The router focuses each page's h1, which is right for in-app navigation.)
 * A focused, then removed, placeholder moves the sequential focus starting point to the start.
 */
function resetFocusToDocumentStart() {
  if (document.activeElement instanceof HTMLElement) document.activeElement.blur();
  const marker = document.createElement('span');
  marker.tabIndex = -1;
  document.body.prepend(marker);
  marker.focus({ preventScroll: true });
  marker.remove();
}

await session.load();
mountSessionControls(shell, { session, navigate: (path) => router.navigate(path) });
mountViewAsBanner({ session, api });
startIdleWatch({ session, navigate });
// A signed-in user who has not acknowledged the current privacy notice sees the modal first.
await privacyGate.check();
routerStarted = true;
await router.start();
resetFocusToDocumentStart();
// Start-up is over (e2e waits for this before typing, so the focus reset can't land mid-test).
document.documentElement.setAttribute('data-app-ready', '');
