// @ts-check
/**
 * `/login/enroll-mfa`: forced MFA enrollment (ADR 018 step 3) for a user whose role requires
 * MFA. Wraps `mountMfaEnrollment` in the sign-in layout.
 */
import { safeNext } from '../../core/router.js';
import { html } from '../../core/html.js';
import { mountMfaEnrollment } from './enroll-mfa.js';
import { authLayout, pathForStage, resolveDeps, signOutButton } from './layout.js';

/** @typedef {import('./layout.js').AuthDeps} AuthDeps */

/**
 * @param {Partial<AuthDeps> & { loadQr?: import('./enroll-mfa.js').MfaEnrollmentOptions['loadQr'] }} [overrides]
 * @returns {import('../../core/router.js').Page}
 */
export function createEnrollMfaPage(overrides = {}) {
  /** @type {{ destroy: () => void } | null} */
  let flow = null;
  return {
    title: 'Set up two-step verification',
    permission: null,
    render(container) {
      const deps = resolveDeps(overrides);
      const next = safeNext(new URLSearchParams(location.search).get('next'));
      const fragment = html`<div class="auth__body"><div data-enroll-host></div></div>`;
      const body = /** @type {HTMLElement} */ (fragment.firstElementChild);
      const host = /** @type {HTMLElement} */ (body.querySelector('[data-enroll-host]'));
      body.append(signOutButton(deps));
      container.replaceChildren(
        authLayout({
          title: 'Set up two-step verification',
          intro: 'Your role needs a second step at sign-in. It takes about two minutes.',
          body: fragment,
        }),
      );
      flow = mountMfaEnrollment(host, {
        api: deps.api,
        loadQr: overrides.loadQr,
        onDone: async () => {
          await deps.session.load();
          await deps.navigate(pathForStage(deps.session.stage(), next), { replace: true });
        },
      });
    },
    destroy() {
      flow?.destroy();
      flow = null;
    },
  };
}

export default createEnrollMfaPage();
