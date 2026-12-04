// @ts-check
/**
 * /account — My Account (spec 05 §3, design system section 16 with the ADR 023 changes).
 * Tabs: Profile (display name and picture, ADR 043; username and email stay read-only), Security (password, two-step verification, recovery codes),
 * Sessions (this device and the others) and Activity (newest 20 security events).
 * Step-up re-auth for "Turn off" and "Regenerate recovery codes" happens inside the API
 * client; these handlers just call the API.
 */
import { announce } from '../../core/a11y.js';
import { bindForm } from '../../core/forms.js';
import { html } from '../../core/html.js';
import { confirm } from '../../components/app-confirm.js';
import '../../components/app-form-field.js';
import '../../components/app-tabs.js';
import { toast } from '../../components/app-toast.js';
import { identityDeps } from './deps.js';
import { loadMfaEnrollment } from './mfa-enrollment.js';
import {
  activityText,
  describeDevice,
  errorText,
  formAlert,
  formatDateTime,
  initials,
  isFieldError,
  mfaTag,
  roleTags,
  showAlert,
  showSecrets,
  statusTag,
  withFieldErrors,
} from './shared.js';

/** @typedef {import('../../core/router.js').Page} Page */
/** @typedef {import('./deps.js').GetDeps} GetDeps */
/** @typedef {import('./deps.js').IdentityDeps} IdentityDeps */

/** AUTH-02 (ADR 023 item 6). */
export const PASSWORD_HINT = 'Use at least 12 characters. Longer passphrases are better.';

/**
 * @typedef {object} SessionRow
 * @property {string} id
 * @property {string | null} ip
 * @property {string | null} user_agent
 * @property {string} last_active_at
 * @property {boolean} current
 */

/**
 * @param {GetDeps} [getDeps]
 * @returns {Page}
 */
export function createAccountPage(getDeps = identityDeps) {
  /** @type {Array<() => void>} */
  let cleanups = [];

  return {
    title: 'My account',
    permission: 'self.profile',
    async render(container) {
      const deps = getDeps();
      const user = deps.session.user() ?? {};
      // "View as" (ADR 040 item 6): the viewed user's password, MFA, sessions and activity stay private.
      const viewingAs = Boolean(/** @type {any} */ (deps.session).me?.()?.viewing_as);
      const fragment = html`<div class="page-head"><h1 class="page-head__title">My account</h1></div>
        <div class="stack">
          <div class="card">
            <div class="card__body account-head">
              <span class="avatar avatar--lg" aria-hidden="true" data-head-avatar>${avatarContent(user, 256)}</span>
              <div class="account-head__text">
                <p class="account-head__name">${user.display_name ?? ''}</p>
                <p class="account-head__meta">${roleTags(user.roles)} ${statusTag(user.status)}</p>
              </div>
            </div>
          </div>
          <div class="card">
            <div class="card__body">
              ${
                viewingAs
                  ? html`<section data-tab="Profile"></section>
                      <p class="text-muted">
                        Security, sessions and activity are hidden while you view as another user.
                      </p>`
                  : html`<app-tabs label="Account sections">
                      <section data-tab="Profile"></section>
                      <section data-tab="Security"></section>
                      <section data-tab="Sessions"></section>
                      <section data-tab="Activity"></section>
                    </app-tabs>`
              }
            </div>
          </div>
        </div>`;
      /** @param {string} label */
      const panel = (label) => /** @type {HTMLElement} */ (fragment.querySelector(`[data-tab="${label}"]`));
      if (viewingAs) {
        renderProfileReadOnly(panel('Profile'), user);
      } else {
        // The page head follows profile changes.
        const onChanged = (/** @type {Record<string, any>} */ next) => {
          const head = container.querySelector('.account-head');
          const name = head?.querySelector('.account-head__name');
          if (name) name.textContent = next.display_name ?? '';
          head?.querySelector('[data-head-avatar]')?.replaceChildren(avatarContent(next, 256));
        };
        cleanups.push(renderProfile(panel('Profile'), user, deps, onChanged));
      }
      if (viewingAs) {
        container.replaceChildren(fragment);
        return;
      }
      cleanups.push(renderSecurity(panel('Security'), deps));
      const sessions = panel('Sessions');
      const activity = panel('Activity');
      container.replaceChildren(fragment);
      await Promise.all([renderSessions(sessions, deps), renderActivity(activity, deps)]);
    },
    destroy() {
      for (const cleanup of cleanups) cleanup();
      cleanups = [];
    },
  };
}

/**
 * The picture shown in an avatar: the profile picture when there is one (ADR 043), else initials.
 * `updated_at` in the URL makes the browser fetch a changed picture.
 * @param {Record<string, any>} user
 * @param {96 | 256} size
 */
function avatarContent(user, size) {
  if (!user.has_avatar) return document.createTextNode(initials(user.display_name));
  const v = encodeURIComponent(String(user.updated_at ?? ''));
  return html`<img class="avatar__img" src="/api/v1/me/avatar?size=${String(size)}&v=${v}" alt="" />`;
}

/**
 * @param {HTMLElement} panel
 * @param {Record<string, any>} user
 */
function renderProfileReadOnly(panel, user) {
  panel.replaceChildren(
    html`<h2 class="form-section__title">Profile</h2>
      <dl class="detail-list">
        <dt>Username</dt>
        <dd class="num">${user.username ?? ''}</dd>
        <dt>Display name</dt>
        <dd>${user.display_name ?? ''}</dd>
        <dt>Email</dt>
        <dd>${user.email || 'Not set'}</dd>
      </dl>`,
  );
}

/**
 * Profile tab (ADR 043): the picture and display name are the user's to change; username and
 * email stay with administrators. The display name is sent with If-Match from GET /me/profile.
 * @param {HTMLElement} panel
 * @param {Record<string, any>} initial
 * @param {IdentityDeps} deps
 * @param {(user: Record<string, any>) => void} onChanged
 * @returns {() => void} cleanup
 */
function renderProfile(panel, initial, deps, onChanged) {
  let user = { ...initial };
  /** @type {string | null} */
  let etag = null;
  panel.replaceChildren(
    html`<div class="split">
      <section aria-labelledby="account-picture-title">
        <h2 class="form-section__title" id="account-picture-title">Profile picture</h2>
        <p class="form-section__desc">JPEG, PNG or WebP, up to 5 MB. Shown on your account and in the top bar.</p>
        ${formAlert()}
        <div class="profile-picture">
          <span class="avatar avatar--xl" aria-hidden="true" data-avatar-preview></span>
          <div class="btn-row">
            <label class="btn btn--secondary file-button">
              <svg class="i" aria-hidden="true" focusable="false"><use href="/icons.svg#i-upload"></use></svg>
              <span data-choose-text>Choose a picture</span>
              <input
                class="file-button__input"
                type="file"
                accept="image/jpeg,image/png,image/webp"
                data-avatar-input
              />
            </label>
            <span data-remove-slot></span>
          </div>
        </div>
      </section>
      <section aria-labelledby="account-profile-title">
        <h2 class="form-section__title" id="account-profile-title">Your details</h2>
        <p class="form-section__desc">Ask an administrator to change your username or email.</p>
        <dl class="detail-list profile-details">
          <dt>Username</dt>
          <dd class="num">${user.username ?? ''}</dd>
          <dt>Email</dt>
          <dd>${user.email || 'Not set'}</dd>
        </dl>
        <form class="stack form-narrow" data-form="profile" novalidate>
          ${formAlert()}
          <app-form-field label="Display name" required>
            <input class="input" type="text" name="display_name" autocomplete="name" maxlength="100" />
          </app-form-field>
          <div class="btn-row"><button type="submit" class="btn btn--primary">Save name</button></div>
        </form>
      </section>
    </div>`,
  );

  const preview = /** @type {HTMLElement} */ (panel.querySelector('[data-avatar-preview]'));
  const input = /** @type {HTMLInputElement} */ (panel.querySelector('[data-avatar-input]'));
  const pictureAlert = /** @type {HTMLElement} */ (panel.querySelector('section [data-form-alert]'));
  const removeSlot = /** @type {HTMLElement} */ (panel.querySelector('[data-remove-slot]'));
  const form = /** @type {HTMLFormElement} */ (panel.querySelector('form[data-form="profile"]'));
  const nameAlert = /** @type {HTMLElement} */ (form.querySelector('[data-form-alert]'));
  const nameInput = /** @type {HTMLInputElement} */ (form.querySelector('input[name="display_name"]'));
  nameInput.value = user.display_name ?? '';

  /** @param {Record<string, any>} next @param {string | null} [nextEtag] */
  const apply = async (next, nextEtag) => {
    user = { ...user, ...next };
    if (nextEtag) etag = nextEtag;
    showPicture();
    onChanged(user);
    // The top bar shows the name and picture from the session.
    await deps.session.load?.();
  };

  const showPicture = () => {
    preview.replaceChildren(avatarContent(user, 256));
    removeSlot.replaceChildren(
      user.has_avatar ? html`<button type="button" class="btn btn--ghost" data-remove>Remove picture</button>` : '',
    );
    removeSlot.querySelector('[data-remove]')?.addEventListener('click', remove);
  };

  /** @param {boolean} on */
  const busy = (on) => {
    input.disabled = on;
    /** @type {HTMLElement} */ (panel.querySelector('[data-choose-text]')).textContent = on
      ? 'Uploading…'
      : 'Choose a picture';
  };

  const upload = async () => {
    const file = input.files?.[0];
    if (!file) return;
    showAlert(pictureAlert, '');
    if (file.size > 5 * 1024 * 1024) {
      showAlert(pictureAlert, 'The picture must be 5 MB or smaller.');
      input.value = '';
      return;
    }
    const body = new FormData();
    body.append('image', file);
    busy(true);
    try {
      const result = await deps.api.post('/me/avatar', body);
      await apply(result.data ?? {}, result.etag);
      announce('Profile picture updated.');
      toast.show({ message: 'Profile picture updated.', tone: 'success' });
    } catch (error) {
      showAlert(pictureAlert, errorText(error));
    } finally {
      busy(false);
      input.value = '';
    }
  };

  const remove = async () => {
    showAlert(pictureAlert, '');
    try {
      const result = await deps.api.del('/me/avatar');
      await apply(result.data ?? {}, result.etag);
      input.focus();
      toast.show({ message: 'Profile picture removed.', tone: 'success' });
    } catch (error) {
      showAlert(pictureAlert, errorText(error));
    }
  };

  input.addEventListener('change', upload);
  showPicture();

  const loaded = deps.api.get('/me/profile').then(
    (result) => {
      etag = result.etag;
    },
    () => {},
  );

  const binding = bindForm(form, {
    guard: false,
    onSubmit: async (values) => {
      showAlert(nameAlert, '');
      const name = String(values.display_name ?? '').trim();
      if (!name) {
        binding.setErrors({ display_name: 'Enter your display name.' });
        return;
      }
      await loaded;
      try {
        const result = await deps.api.patch('/me/profile', { display_name: name }, { ifMatch: etag ?? undefined });
        await apply(result.data ?? {}, result.etag);
      } catch (error) {
        if (isFieldError(error)) throw error;
        showAlert(
          nameAlert,
          error instanceof Object && /** @type {any} */ (error).status === 412
            ? 'Your profile changed in another tab. Reload the page and try again.'
            : errorText(error),
        );
        return;
      }
      nameInput.value = user.display_name ?? '';
      toast.show({ message: 'Name saved.', tone: 'success' });
    },
  });

  return () => {
    binding.destroy();
    input.removeEventListener('change', upload);
  };
}

/**
 * @param {HTMLElement} panel
 * @param {IdentityDeps} deps
 * @returns {() => void} cleanup
 */
function renderSecurity(panel, deps) {
  panel.replaceChildren(
    html`<div class="split">
      <section aria-labelledby="account-password-title">
        <h2 class="form-section__title" id="account-password-title">Change password</h2>
        <p class="form-section__desc">${PASSWORD_HINT}</p>
        <form class="stack form-narrow" data-form="password" novalidate>
          ${formAlert()}
          <app-form-field label="Current password" required>
            <input class="input" type="password" name="current_password" autocomplete="current-password" />
          </app-form-field>
          <app-form-field label="New password" hint="${PASSWORD_HINT}" required>
            <input class="input" type="password" name="password" autocomplete="new-password" maxlength="128" />
          </app-form-field>
          <app-form-field label="Confirm new password" required>
            <input class="input" type="password" name="password_confirmation" autocomplete="new-password" />
          </app-form-field>
          <div class="btn-row"><button type="submit" class="btn btn--primary">Update password</button></div>
        </form>
      </section>
      <section aria-labelledby="account-mfa-title" data-mfa></section>
    </div>`,
  );

  const form = /** @type {HTMLFormElement} */ (panel.querySelector('form[data-form="password"]'));
  const alert = /** @type {HTMLElement} */ (form.querySelector('[data-form-alert]'));
  const binding = bindForm(form, {
    guard: false,
    onSubmit: async (values) => {
      showAlert(alert, '');
      const current = String(values.current_password ?? '');
      const password = String(values.password ?? '');
      /** @type {Record<string, string>} */
      const missing = {};
      if (!current) missing.current_password = 'Enter your current password.';
      if (!password) missing.password = 'Enter a new password.';
      else if (password !== String(values.password_confirmation ?? ''))
        missing.password_confirmation = "The passwords don't match.";
      if (Object.keys(missing).length) {
        binding.setErrors(missing);
        return;
      }
      try {
        await deps.api.post('/me/password', { current_password: current, password });
      } catch (error) {
        const mapped = withFieldErrors(error, {
          PASSWORD_POLICY: 'password',
          AUTH_INVALID_CREDENTIALS: 'current_password',
        });
        if (isFieldError(mapped)) throw mapped;
        showAlert(alert, errorText(error));
        return;
      }
      form.reset();
      toast.show({ message: 'Password changed.', tone: 'success' });
    },
  });

  const enrollment = createEnrollmentHolder();
  renderMfa(/** @type {HTMLElement} */ (panel.querySelector('[data-mfa]')), deps, enrollment);
  return () => {
    binding.destroy();
    enrollment.stop();
  };
}

/**
 * Holds the handle `mountMfaEnrollment` returns, so the component is torn down exactly once:
 * when enrollment finishes or when the page is left part-way through.
 */
function createEnrollmentHolder() {
  /** @type {{ destroy: () => void } | null} */
  let handle = null;
  return {
    /** @param {unknown} mounted */
    set(mounted) {
      const candidate = /** @type {{ destroy?: unknown } | null} */ (mounted);
      handle =
        candidate && typeof candidate.destroy === 'function'
          ? /** @type {{ destroy: () => void }} */ (candidate)
          : null;
    },
    stop() {
      const current = handle;
      handle = null;
      current?.destroy();
    },
  };
}

/**
 * @param {HTMLElement} section
 * @param {IdentityDeps} deps
 * @param {ReturnType<typeof createEnrollmentHolder>} enrollment
 */
function renderMfa(section, deps, enrollment) {
  const user = deps.session.user() ?? {};
  const enrolled = Boolean(user.mfa_enrolled);
  const required = Boolean(user.mfa_required);
  section.replaceChildren(
    html`<h2 class="form-section__title" id="account-mfa-title" tabindex="-1">
        Two-step verification ${mfaTag(enrolled)}
      </h2>
      <p class="form-section__desc">
        ${
          enrolled
            ? 'You sign in with your password and a code from your authenticator app.'
            : 'Add a code from an authenticator app to your sign-in, so a stolen password is not enough.'
        }
      </p>
      <div class="alert alert--danger" role="alert" tabindex="-1" data-mfa-alert data-form-alert hidden>
        <svg class="i" aria-hidden="true" focusable="false"><use href="/icons.svg#i-alert"></use></svg>
        <span data-form-alert-text></span>
      </div>
      ${
        enrolled && required
          ? html`<p class="field__hint">Two-step verification is required for your role, so it can't be turned off.</p>`
          : null
      }
      <div class="btn-row">
        ${
          enrolled
            ? html`<button type="button" class="btn btn--neutral" data-action="regenerate">
                  Regenerate recovery codes
                </button>
                ${
                  required
                    ? null
                    : html`<button type="button" class="btn btn--danger-ghost" data-action="disable">Turn off</button>`
                }`
            : html`<button type="button" class="btn btn--primary" data-action="setup">
                <svg class="i" aria-hidden="true" focusable="false"><use href="/icons.svg#i-shield"></use></svg>Set up
              </button>`
        }
      </div>
      <div class="enroll-host" data-enroll hidden></div>`,
  );

  const alert = /** @type {HTMLElement} */ (section.querySelector('[data-mfa-alert]'));
  const heading = /** @type {HTMLElement} */ (section.querySelector('h2'));
  const host = /** @type {HTMLElement} */ (section.querySelector('[data-enroll]'));

  const refresh = async () => {
    try {
      await deps.session.load?.();
    } catch {
      // The page still re-renders from the last known user.
    }
    renderMfa(section, deps, enrollment);
    /** @type {HTMLElement} */ (section.querySelector('h2')).focus();
  };

  section.querySelector('[data-action="setup"]')?.addEventListener('click', async (event) => {
    const button = /** @type {HTMLButtonElement} */ (event.currentTarget);
    showAlert(alert, '');
    try {
      const mount = await loadMfaEnrollment();
      button.hidden = true;
      host.hidden = false;
      host.replaceChildren();
      enrollment.stop();
      const mounted = await mount(host, {
        api: deps.api,
        onDone: () => {
          enrollment.stop();
          toast.show({ message: 'Two-step verification is on.', tone: 'success' });
          void refresh();
        },
      });
      enrollment.set(mounted);
    } catch (error) {
      button.hidden = false;
      host.hidden = true;
      showAlert(alert, errorText(error));
    }
  });

  section.querySelector('[data-action="regenerate"]')?.addEventListener('click', async () => {
    showAlert(alert, '');
    const ok = await confirm({
      title: 'Regenerate recovery codes?',
      body: 'Your current recovery codes stop working and you get 10 new ones.',
      confirmLabel: 'Regenerate codes',
    });
    if (!ok) return;
    try {
      const result = await deps.api.post('/me/mfa/recovery-codes');
      const codes = Array.isArray(result.data?.recovery_codes) ? result.data.recovery_codes.map(String) : [];
      await showSecrets({
        heading: 'Your new recovery codes',
        intro: 'Each code signs you in once if you lose your authenticator app.',
        secrets: codes,
      });
      heading.focus();
    } catch (error) {
      showAlert(alert, errorText(error));
    }
  });

  section.querySelector('[data-action="disable"]')?.addEventListener('click', async () => {
    showAlert(alert, '');
    const ok = await confirm({
      title: 'Turn off two-step verification?',
      body: 'Signing in will need only your password.',
      confirmLabel: 'Turn off two-step verification',
      danger: true,
    });
    if (!ok) return;
    try {
      await deps.api.del('/me/mfa');
    } catch (error) {
      showAlert(alert, errorText(error));
      return;
    }
    toast.show({ message: 'Two-step verification is off.', tone: 'success' });
    await refresh();
  });
}

/**
 * @param {HTMLElement} panel
 * @param {IdentityDeps} deps
 */
async function renderSessions(panel, deps) {
  panel.replaceChildren(
    html`<h2 class="form-section__title" id="account-sessions-title" tabindex="-1">Active sessions</h2>
      <p class="form-section__desc">Devices signed in to your account. Sign out any you don't recognise.</p>
      <div data-sessions-body><p class="field__hint">Loading sessions…</p></div>`,
  );
  const body = /** @type {HTMLElement} */ (panel.querySelector('[data-sessions-body]'));
  const heading = /** @type {HTMLElement} */ (panel.querySelector('h2'));

  /** @type {SessionRow[]} */
  let rows;
  try {
    const result = await deps.api.get('/me/sessions');
    rows = Array.isArray(result.data) ? result.data : [];
  } catch (error) {
    body.replaceChildren(html`<p class="alert alert--danger" role="alert">${errorText(error)}</p>`);
    return;
  }

  /** @param {SessionRow} row */
  const signOut = async (row) => {
    const device = describeDevice(row.user_agent);
    const ok = await confirm({
      title: 'Sign out this device?',
      body: `${device} will need to sign in again.`,
      confirmLabel: 'Sign out',
    });
    if (!ok) return;
    try {
      await deps.api.del(`/me/sessions/${encodeURIComponent(row.id)}`);
    } catch (error) {
      toast.show({ message: errorText(error), tone: 'danger' });
      return;
    }
    rows = rows.filter((r) => r !== row);
    draw();
    announce(`Signed out ${device}.`);
    heading.focus();
  };

  /** @param {SessionRow} row */
  const action = (row) => {
    if (row.current) return html`<span class="tag tag--green">This device</span>`;
    const fragment = html`<button
      type="button"
      class="btn btn--danger-ghost"
      aria-label="${`Sign out ${describeDevice(row.user_agent)}`}"
    >
      Sign out
    </button>`;
    fragment.querySelector('button')?.addEventListener('click', () => void signOut(row));
    return fragment;
  };

  const draw = () => {
    if (rows.length === 0) {
      body.replaceChildren(html`<p>No active sessions.</p>`);
      return;
    }
    body.replaceChildren(
      html`<div class="table-wrap hide-below-md" role="region" aria-label="Active sessions" tabindex="0">
          <table class="table">
            <caption class="visually-hidden">
              Active sessions
            </caption>
            <thead>
              <tr>
                <th scope="col">Device</th>
                <th scope="col">IP address</th>
                <th scope="col">Last active</th>
                <th scope="col"><span class="visually-hidden">Actions</span></th>
              </tr>
            </thead>
            <tbody>
              ${rows.map(
                (row) =>
                  html`<tr>
                    <td>${describeDevice(row.user_agent)}</td>
                    <td class="num">${row.ip ?? '—'}</td>
                    <td>${formatDateTime(row.last_active_at)}</td>
                    <td class="align-end">${action(row)}</td>
                  </tr>`,
              )}
            </tbody>
          </table>
        </div>
        <ul class="record-list hide-from-md" aria-label="Active sessions">
          ${rows.map(
            (row) =>
              html`<li>
                <div class="record-card">
                  <div class="record-card__head">
                    <span class="record-card__title">${describeDevice(row.user_agent)}</span>
                    ${row.current ? html`<span class="tag tag--green">This device</span>` : null}
                  </div>
                  <dl class="record-card__meta">
                    <dt>IP address</dt>
                    <dd class="num">${row.ip ?? '—'}</dd>
                    <dt>Last active</dt>
                    <dd>${formatDateTime(row.last_active_at)}</dd>
                  </dl>
                  ${row.current ? null : html`<div class="btn-row">${action(row)}</div>`}
                </div>
              </li>`,
          )}
        </ul>`,
    );
  };
  draw();
}

/**
 * @param {HTMLElement} panel
 * @param {IdentityDeps} deps
 */
async function renderActivity(panel, deps) {
  panel.replaceChildren(
    html`<h2 class="form-section__title">Recent security activity</h2>
      <p class="form-section__desc">The latest 20 sign-ins and account changes.</p>
      <div data-activity-body><p class="field__hint">Loading activity…</p></div>`,
  );
  const body = /** @type {HTMLElement} */ (panel.querySelector('[data-activity-body]'));
  try {
    const result = await deps.api.get('/me/security-activity');
    /** @type {Array<{ action: string, outcome: string, occurred_at: string, ip: string | null }>} */
    const events = Array.isArray(result.data) ? result.data.slice(0, 20) : [];
    body.replaceChildren(
      events.length === 0
        ? html`<p>No security activity yet.</p>`
        : html`<ol class="record-list" aria-label="Recent security activity">
            ${events.map(
              (event) =>
                html`<li>
                  <div class="record-card">
                    <div class="record-card__head">
                      <span class="record-card__title">${activityText(event.action, event.outcome)}</span>
                      ${event.outcome === 'success' ? null : html`<span class="tag tag--red">Not successful</span>`}
                    </div>
                    <dl class="record-card__meta">
                      <dt>When</dt>
                      <dd>${formatDateTime(event.occurred_at)}</dd>
                      <dt>IP address</dt>
                      <dd class="num">${event.ip ?? '—'}</dd>
                    </dl>
                  </div>
                </li>`,
            )}
          </ol>`,
    );
  } catch (error) {
    body.replaceChildren(html`<p class="alert alert--danger" role="alert">${errorText(error)}</p>`);
  }
}

export default createAccountPage();
