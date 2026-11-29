// @ts-check
import './styles/index.css';
import './components/app-shell.js';
import { createApiClient } from './core/api-client.js';
import { createRouter } from './core/router.js';
import { session } from './core/session.js';
import { forbiddenPage, notFoundPage, serverErrorPage, unauthorizedPage } from './modules/errors/error-pages.js';
import { routes } from './routes.js';

const appName = import.meta.env.VITE_APP_NAME || 'ERP-lite';

/** @type {import('./components/app-shell.js').AppShell} */
const shell = /** @type {any} */ (document.createElement('app-shell'));
document.getElementById('app')?.replaceChildren(shell);

export const router = createRouter({
  routes,
  outlet: shell.main,
  session,
  pages: { notFound: notFoundPage, unauthorized: unauthorizedPage, forbidden: forbiddenPage, error: serverErrorPage },
  appName,
});

/** The app's single API client (02). A 401 from any request shows the sign-in page. */
export const api = createApiClient({
  onUnauthenticated: () => {
    void router.navigate('/401', { replace: true });
  },
});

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

await router.start();
resetFocusToDocumentStart();
