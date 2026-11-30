// @ts-check
/**
 * `/privacy`: placeholder privacy notice linked from the sign-in page. Spec 06 replaces the
 * text with the real notice.
 */
import { html } from '../../core/html.js';

/** @type {import('../../core/router.js').Page} */
const privacyPage = {
  title: 'Privacy notice',
  permission: null,
  render(container) {
    container.replaceChildren(
      html`<div class="page-head"><h1 class="page-head__title">Privacy notice</h1></div>
        <div class="card">
          <div class="card__body stack">
            <p>
              This system keeps the account details needed to sign you in and to keep your account secure: your
              username, name, email address, sign-in times and security events.
            </p>
            <p>The full privacy notice will be published here. Ask your administrator if you have questions.</p>
            <p><a href="/login">Back to sign in</a></p>
          </div>
        </div>`,
    );
  },
  destroy() {},
};

export default privacyPage;
