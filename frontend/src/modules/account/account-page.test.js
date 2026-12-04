import { beforeEach, describe, expect, it, vi } from 'vitest';
import { buttonNamed, byLabel, fakeBackend, fakeSession, flush, problem, submit, typeInto } from './test-support.js';

const mount = vi.fn();
vi.mock('./mfa-enrollment.js', () => ({
  loadMfaEnrollment: async () => mount,
}));

const { createAccountPage } = await import('./account-page.js');

/** GET /me/profile with its ETag (ADR 043). */
const PROFILE = { 'GET /me/profile': { body: { data: {} }, headers: { ETag: '"e1"' } } };

const SESSIONS = [
  {
    id: 'a'.repeat(64),
    ip: '203.0.113.5',
    user_agent: 'Mozilla/5.0 (Windows NT 10.0) Chrome/130.0',
    last_active_at: '2026-11-30T01:00:00Z',
    current: true,
  },
  {
    id: 'b'.repeat(64),
    ip: '198.51.100.7',
    user_agent: 'Mozilla/5.0 (iPad; CPU OS 18_0) Safari/605.1',
    last_active_at: '2026-11-29T01:00:00Z',
    current: false,
  },
];

/**
 * @param {{ user?: Record<string, any>, handlers?: Record<string, any>, permissions?: string[] }} [options]
 */
async function renderAccount({ user = {}, handlers = {}, permissions = ['self.profile'] } = {}) {
  const backend = fakeBackend({
    'GET /me/sessions': { body: { data: SESSIONS } },
    'GET /me/security-activity': {
      body: {
        data: [
          { action: 'auth.login', outcome: 'success', occurred_at: '2026-11-30T01:00:00Z', ip: '203.0.113.5' },
          { action: 'auth.login', outcome: 'failed', occurred_at: '2026-11-29T23:00:00Z', ip: '198.51.100.7' },
          { action: 'password.changed', outcome: 'success', occurred_at: '2026-11-28T01:00:00Z', ip: null },
        ],
      },
    },
    ...handlers,
  });
  const session = fakeSession({ permissions, user });
  const container = document.createElement('div');
  document.body.append(container);
  const page = createAccountPage(() => ({ api: backend.api, session, navigate: vi.fn() }));
  await page.render(container, {});
  await flush();
  return { container, calls: backend.calls, session, page };
}

/** @param {HTMLElement} root @param {string} label */
const panel = (root, label) => /** @type {HTMLElement} */ (root.querySelector(`[data-tab="${label}"]`));

describe('account page', () => {
  beforeEach(() => {
    document.body.replaceChildren();
    mount.mockReset();
  });

  it('has Profile, Security, Sessions and Activity tabs', async () => {
    const { container } = await renderAccount();
    const tabs = Array.from(container.querySelectorAll('[role="tab"]')).map((t) => t.textContent?.trim());
    expect(tabs).toEqual(['Profile', 'Security', 'Sessions', 'Activity']);
  });

  it('shows username and email read-only and the display name in a form (ADR 043)', async () => {
    const { container } = await renderAccount({ handlers: PROFILE });
    const profile = panel(container, 'Profile');
    expect(profile.textContent).toContain('ana.cruz');
    expect(profile.textContent).toContain('ana@example.test');
    expect(profile.textContent).toContain('Ask an administrator to change your username or email.');
    const form = /** @type {HTMLFormElement} */ (profile.querySelector('form[data-form="profile"]'));
    expect(byLabel(form, 'Display name').value).toBe('Ana Cruz');
    expect(profile.querySelector('input[name="username"], input[name="email"]')).toBeNull();
  });

  it('renames the user with If-Match, then reloads the session and the page head', async () => {
    const { container, calls, session } = await renderAccount({
      handlers: {
        ...PROFILE,
        'PATCH /me/profile': { body: { data: { display_name: 'Ana Reyes' } }, headers: { ETag: '"e2"' } },
      },
    });
    const load = vi.spyOn(session, 'load');
    const form = /** @type {HTMLFormElement} */ (
      panel(container, 'Profile').querySelector('form[data-form="profile"]')
    );
    typeInto(byLabel(form, 'Display name'), '  Ana Reyes ');
    submit(form);
    await flush();
    const patch = calls.find((c) => c.method === 'PATCH' && c.path === '/me/profile');
    expect(patch?.body).toEqual({ display_name: 'Ana Reyes' });
    expect(patch?.headers['If-Match']).toBe('"e1"');
    expect(load).toHaveBeenCalled();
    expect(container.querySelector('.account-head__name')?.textContent).toBe('Ana Reyes');
  });

  it('asks for a display name without calling the API', async () => {
    const { container, calls } = await renderAccount({ handlers: PROFILE });
    const form = /** @type {HTMLFormElement} */ (
      panel(container, 'Profile').querySelector('form[data-form="profile"]')
    );
    typeInto(byLabel(form, 'Display name'), '   ');
    submit(form);
    await flush();
    expect(calls.some((c) => c.method === 'PATCH')).toBe(false);
    expect(form.textContent).toContain('Enter your display name.');
  });

  it('uploads a profile picture and shows it; removes it again', async () => {
    const withAvatar = { has_avatar: true, updated_at: '2026-12-04T10:00:00Z' };
    const { container, calls } = await renderAccount({
      handlers: {
        ...PROFILE,
        'POST /me/avatar': { body: { data: withAvatar } },
        'DELETE /me/avatar': { body: { data: { has_avatar: false } } },
      },
    });
    const profile = panel(container, 'Profile');
    expect(profile.querySelector('[data-avatar-preview] img')).toBeNull();
    const input = /** @type {HTMLInputElement} */ (byLabel(profile, 'Choose a picture'));
    expect(input.accept).toBe('image/jpeg,image/png,image/webp');
    Object.defineProperty(input, 'files', { value: [new File(['x'], 'me.png', { type: 'image/png' })] });
    input.dispatchEvent(new Event('change'));
    await flush();
    expect(calls.some((c) => c.method === 'POST' && c.path === '/me/avatar')).toBe(true);
    const img = /** @type {HTMLImageElement} */ (profile.querySelector('[data-avatar-preview] img'));
    expect(img.getAttribute('src')).toBe('/api/v1/me/avatar?size=256&v=2026-12-04T10%3A00%3A00Z');
    expect(img.alt).toBe('');

    buttonNamed(profile, 'Remove picture').click();
    await flush();
    expect(calls.some((c) => c.method === 'DELETE' && c.path === '/me/avatar')).toBe(true);
    expect(profile.querySelector('[data-avatar-preview] img')).toBeNull();
    expect(buttonNamed(profile, 'Remove picture')).toBeNull();
  });

  it('keeps the profile read-only while viewing as another user, without asking for it', async () => {
    const backend = fakeBackend({});
    const session = { ...fakeSession({ permissions: ['self.profile'] }), me: () => ({ viewing_as: { admin: {} } }) };
    const container = document.createElement('div');
    document.body.append(container);
    await createAccountPage(() => ({ api: backend.api, session, navigate: vi.fn() })).render(container, {});
    await flush();
    const profile = panel(container, 'Profile');
    expect(profile.textContent).toContain('Ana Cruz');
    expect(profile.querySelector('form, input')).toBeNull();
    expect(backend.calls).toEqual([]);
  });

  it('changes the password with the AUTH-02 hint', async () => {
    const { container, calls } = await renderAccount({ handlers: { 'POST /me/password': { status: 204 } } });
    const security = panel(container, 'Security');
    expect(security.textContent).toContain('Use at least 12 characters. Longer passphrases are better.');
    const form = /** @type {HTMLFormElement} */ (security.querySelector('form[data-form="password"]'));
    typeInto(byLabel(form, 'Current password'), 'old pass phrase here');
    typeInto(byLabel(form, 'New password'), 'a much longer passphrase');
    typeInto(byLabel(form, 'Confirm new password'), 'a much longer passphrase');
    submit(form);
    await flush();
    expect(calls.find((c) => c.path === '/me/password')?.body).toEqual({
      current_password: 'old pass phrase here',
      password: 'a much longer passphrase',
    });
    expect(byLabel(form, 'New password').value).toBe('');
  });

  it('rejects a mismatched confirmation without calling the API', async () => {
    const { container, calls } = await renderAccount();
    const form = /** @type {HTMLFormElement} */ (container.querySelector('form[data-form="password"]'));
    typeInto(byLabel(form, 'Current password'), 'old pass phrase here');
    typeInto(byLabel(form, 'New password'), 'a much longer passphrase');
    typeInto(byLabel(form, 'Confirm new password'), 'something else entirely');
    submit(form);
    await flush();
    expect(calls.some((c) => c.path === '/me/password')).toBe(false);
    expect(byLabel(form, 'Confirm new password').getAttribute('aria-invalid')).toBe('true');
  });

  it('maps PASSWORD_POLICY errors to the new password field', async () => {
    const { container } = await renderAccount({
      handlers: {
        'POST /me/password': problem('PASSWORD_POLICY', 'Choose a different password.', 422, {
          password: ['This password is too common.'],
        }),
      },
    });
    const form = /** @type {HTMLFormElement} */ (container.querySelector('form[data-form="password"]'));
    typeInto(byLabel(form, 'Current password'), 'old pass phrase here');
    typeInto(byLabel(form, 'New password'), 'password1234');
    typeInto(byLabel(form, 'Confirm new password'), 'password1234');
    submit(form);
    await flush();
    expect(byLabel(form, 'New password').getAttribute('aria-invalid')).toBe('true');
    expect(form.textContent).toContain('This password is too common.');
  });

  it('hides "Turn off" when /auth/me reports mfa_required, without calling GET /roles', async () => {
    const { container, calls } = await renderAccount({
      user: { mfa_enrolled: true, mfa_required: true, roles: [{ code: 'HR', name: 'HR Officer' }] },
    });
    const security = panel(container, 'Security');
    expect(buttonNamed(security, 'Turn off')).toBeNull();
    expect(buttonNamed(security, 'Regenerate recovery codes')).not.toBeNull();
    expect(security.textContent).toMatch(/required for your role/i);
    expect(calls.some((c) => c.path === '/roles')).toBe(false);
  });

  it('shows the server message inline when turning MFA off returns AUTH_MFA_REQUIRED', async () => {
    const { container } = await renderAccount({
      user: { mfa_enrolled: true, mfa_required: false },
      handlers: { 'DELETE /me/mfa': problem('AUTH_MFA_REQUIRED', 'Your role requires two-step verification.') },
    });
    buttonNamed(panel(container, 'Security'), 'Turn off')?.click();
    await flush();
    buttonNamed(
      /** @type {HTMLElement} */ (document.querySelector('app-modal')),
      'Turn off two-step verification',
    )?.click();
    await flush();
    const alert = /** @type {HTMLElement} */ (panel(container, 'Security').querySelector('[data-mfa-alert]'));
    expect(alert.hidden).toBe(false);
    expect(alert.textContent).toContain('Your role requires two-step verification.');
  });

  it('shows "Turn off" when no role requires MFA and turns MFA off after confirming', async () => {
    const { container, calls, session } = await renderAccount({
      user: { mfa_enrolled: true, mfa_required: false },
      handlers: { 'DELETE /me/mfa': { status: 204 } },
    });
    session.load = async () => {
      session.setUser({ mfa_enrolled: false });
      return session.user();
    };
    buttonNamed(panel(container, 'Security'), 'Turn off')?.click();
    await flush();
    const dialog = /** @type {HTMLElement} */ (document.querySelector('app-modal'));
    buttonNamed(dialog, 'Turn off two-step verification')?.click();
    await flush();
    expect(calls.some((c) => c.method === 'DELETE' && c.path === '/me/mfa')).toBe(true);
    expect(buttonNamed(panel(container, 'Security'), 'Set up')).not.toBeNull();
  });

  it('shows regenerated recovery codes once', async () => {
    const codes = Array.from({ length: 10 }, (_, i) => `code-${i}`);
    const { container } = await renderAccount({
      user: { mfa_enrolled: true },
      handlers: { 'POST /me/mfa/recovery-codes': { body: { data: { recovery_codes: codes } } } },
    });
    buttonNamed(panel(container, 'Security'), 'Regenerate recovery codes')?.click();
    await flush();
    buttonNamed(/** @type {HTMLElement} */ (document.querySelector('app-modal')), 'Regenerate codes')?.click();
    await flush();
    const shown = /** @type {HTMLElement} */ (document.querySelector('app-modal'));
    expect(shown.textContent).toContain('code-0');
    expect(shown.textContent).toContain('code-9');
    buttonNamed(shown, 'Done')?.click();
    await flush();
    expect(document.body.textContent).not.toContain('code-0');
  });

  it('mounts the enrollment component on "Set up"', async () => {
    const { container } = await renderAccount();
    buttonNamed(panel(container, 'Security'), 'Set up')?.click();
    await flush();
    expect(mount).toHaveBeenCalledTimes(1);
    const [target, options] = mount.mock.calls[0];
    expect(target).toBeInstanceOf(HTMLElement);
    expect(panel(container, 'Security').contains(target)).toBe(true);
    expect(typeof options.api.post).toBe('function');
    expect(typeof options.onDone).toBe('function');
  });

  it('destroys the enrollment component once when the page is left mid-enrollment', async () => {
    const destroy = vi.fn();
    mount.mockReturnValue({ destroy });
    const { container, page } = await renderAccount();
    buttonNamed(panel(container, 'Security'), 'Set up')?.click();
    await flush();
    page.destroy?.();
    page.destroy?.();
    expect(destroy).toHaveBeenCalledTimes(1);
  });

  it('destroys the enrollment component when enrollment finishes, and not again on leaving', async () => {
    const destroy = vi.fn();
    mount.mockReturnValue({ destroy });
    const { container, page } = await renderAccount();
    buttonNamed(panel(container, 'Security'), 'Set up')?.click();
    await flush();
    await mount.mock.calls[0][1].onDone();
    await flush();
    expect(destroy).toHaveBeenCalledTimes(1);
    page.destroy?.();
    expect(destroy).toHaveBeenCalledTimes(1);
  });

  it('marks the current session with "This device" and offers Sign out on the others', async () => {
    const { container, calls } = await renderAccount({
      handlers: { [`DELETE /me/sessions/${'b'.repeat(64)}`]: { status: 204 } },
    });
    const sessions = panel(container, 'Sessions');
    const rows = Array.from(sessions.querySelectorAll('tbody tr'));
    expect(rows).toHaveLength(2);
    expect(rows[0].textContent).toContain('This device');
    expect(rows[0].querySelector('button')).toBeNull();
    expect(rows[1].textContent).not.toContain('This device');
    expect(rows[1].textContent).toContain('198.51.100.7');

    /** @type {HTMLButtonElement} */ (rows[1].querySelector('button')).click();
    await flush();
    buttonNamed(/** @type {HTMLElement} */ (document.querySelector('app-modal')), 'Sign out')?.click();
    await flush();
    expect(calls.some((c) => c.method === 'DELETE' && c.path === `/me/sessions/${'b'.repeat(64)}`)).toBe(true);
    expect(panel(container, 'Sessions').querySelectorAll('tbody tr')).toHaveLength(1);
  });

  it('lists security activity in plain language', async () => {
    const { container } = await renderAccount();
    const activity = panel(container, 'Activity');
    expect(activity.textContent).toContain('Signed in');
    expect(activity.textContent).toContain('Sign-in failed');
    expect(activity.textContent).toContain('Password changed');
    expect(activity.textContent).not.toContain('auth.login');
  });
});
