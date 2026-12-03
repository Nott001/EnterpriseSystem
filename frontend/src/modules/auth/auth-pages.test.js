import { beforeEach, describe, expect, it, vi } from 'vitest';
import { createMfaPage, MFA_INVALID } from './mfa-page.js';
import { createChangePasswordPage } from './change-password-page.js';
import { createForgotPasswordPage, FORGOT_CONFIRMATION } from './forgot-password-page.js';
import { createResetPasswordPage, TOKEN_INVALID } from './reset-password-page.js';
import { PASSWORD_HINT } from './layout.js';
import { ApiError } from '../../core/errors.js';

const flush = () => new Promise((resolve) => setTimeout(resolve, 0));

/**
 * @param {(deps: any) => import('../../core/router.js').Page} factory
 * @param {string} url
 * @param {(path: string, body: any) => any} [onPost]
 */
function setup(factory, url, onPost = () => ({ status: 200, data: { status: 'ok' } })) {
  history.replaceState(null, '', url);
  let stage = 'complete';
  const api = /** @type {any} */ ({
    get: vi.fn(async () => ({ status: 204, data: null })),
    post: vi.fn(async (/** @type {string} */ path, /** @type {any} */ body) => onPost(path, body)),
  });
  const session = /** @type {any} */ ({
    load: vi.fn(async () => ({})),
    logout: vi.fn(async () => {}),
    stage: vi.fn(() => stage),
    isAuthenticated: () => true,
    user: () => null,
  });
  const navigate = vi.fn();
  const container = document.createElement('main');
  document.body.replaceChildren(container);
  const page = factory({ api, session, navigate });
  page.render(container, {});
  /** @param {Record<string, string>} values */
  const submit = async (values) => {
    for (const [name, value] of Object.entries(values)) {
      /** @type {HTMLInputElement} */ (container.querySelector(`[name="${name}"]`)).value = value;
    }
    /** @type {HTMLFormElement} */ (container.querySelector('form')).requestSubmit();
    await flush();
  };
  return {
    api,
    session,
    navigate,
    container,
    page,
    submit,
    /** @param {string} s */
    setStage: (s) => {
      stage = s;
    },
  };
}

beforeEach(() => {
  document.body.replaceChildren();
});

describe('MFA page', () => {
  it('asks for a 6-digit numeric one-time code', () => {
    const { container } = setup(createMfaPage, '/login/mfa');
    const input = container.querySelector('[name="code"]');
    expect(input?.getAttribute('inputmode')).toBe('numeric');
    expect(input?.getAttribute('autocomplete')).toBe('one-time-code');
    expect(input?.getAttribute('maxlength')).toBe('6');
  });

  it('verifies the code and continues to next', async () => {
    const t = setup(createMfaPage, '/login/mfa?next=%2Fadmin%2Fusers');
    await t.submit({ code: '123 456' });
    expect(t.api.post).toHaveBeenCalledWith(
      '/auth/mfa/verify',
      { code: '123456', remember_device: false },
      { skipAuthHandler: true },
    );
    expect(t.session.load).toHaveBeenCalled();
    expect(t.navigate).toHaveBeenCalledWith('/admin/users', { replace: true });
  });

  it('asks the server to remember this device when the box is ticked', async () => {
    const t = setup(createMfaPage, '/login/mfa');
    /** @type {HTMLInputElement} */ (t.container.querySelector('[name="remember_device"]')).checked = true;
    await t.submit({ code: '123456' });
    expect(t.api.post).toHaveBeenCalledWith(
      '/auth/mfa/verify',
      { code: '123456', remember_device: true },
      { skipAuthHandler: true },
    );
  });

  it('goes on to the password change when the server says so', async () => {
    const t = setup(createMfaPage, '/login/mfa', () => ({ data: { status: 'password_change_required' } }));
    await t.submit({ code: '123456' });
    expect(t.navigate).toHaveBeenCalledWith('/login/change-password', { replace: true });
  });

  it('a wrong code shows the error and focuses the field', async () => {
    const t = setup(createMfaPage, '/login/mfa', () => {
      throw new ApiError({ status: 401, code: 'AUTH_MFA_INVALID', title: 'x' });
    });
    await t.submit({ code: '000000' });
    expect(t.container.querySelector('[role="alert"]')?.textContent?.trim()).toBe(MFA_INVALID);
    expect(document.activeElement).toBe(t.container.querySelector('[name="code"]'));
    expect(t.navigate).not.toHaveBeenCalled();
  });

  it('a lock caused by wrong codes says when to try again and stays on the page', async () => {
    const t = setup(createMfaPage, '/login/mfa', () => {
      throw new ApiError({ status: 423, code: 'AUTH_LOCKED', title: 'x', retryAfter: 900 });
    });
    await t.submit({ code: '000000' });
    expect(t.container.querySelector('[role="alert"]')?.textContent?.trim()).toBe(
      'Your account is locked. Try again in 15 minutes.',
    );
    expect(t.navigate).not.toHaveBeenCalled();
  });

  it('a lost pending login goes back to /login', async () => {
    const t = setup(createMfaPage, '/login/mfa', () => {
      throw new ApiError({ status: 401, code: 'UNAUTHENTICATED', title: 'x' });
    });
    await t.submit({ code: '000000' });
    expect(t.navigate).toHaveBeenCalledWith('/login?reason=expired', { replace: true });
  });

  it('"Use a recovery code" switches the field', async () => {
    const t = setup(createMfaPage, '/login/mfa');
    /** @type {HTMLButtonElement} */ (t.container.querySelector('[data-mfa-toggle]')).click();
    const input = /** @type {HTMLInputElement} */ (t.container.querySelector('[name="code"]'));
    expect(t.container.querySelector('label')?.textContent).toBe('Recovery code');
    expect(input.getAttribute('inputmode')).toBe('text');
    expect(input.hasAttribute('pattern')).toBe(false);
    await t.submit({ code: ' abcd-efgh ' });
    expect(t.api.post).toHaveBeenCalledWith(
      '/auth/mfa/verify',
      { code: 'abcd-efgh', remember_device: false },
      { skipAuthHandler: true },
    );
  });

  it('rejects a malformed code without calling the server', async () => {
    const t = setup(createMfaPage, '/login/mfa');
    await t.submit({ code: '12' });
    expect(t.api.post).not.toHaveBeenCalled();
    expect(t.container.querySelector('[role="alert"]')?.textContent?.trim()).toBe('Enter the 6-digit code.');
  });
});

describe('change-password page', () => {
  const values = {
    current_password: 'old password 1',
    password: 'new long password',
    password_confirmation: 'new long password',
  };

  it('shows the AUTH-02 hint and new-password autocomplete', () => {
    const { container } = setup(createChangePasswordPage, '/login/change-password');
    expect(container.textContent).toContain(PASSWORD_HINT);
    expect(PASSWORD_HINT).toContain('12 to 128 characters');
    expect(container.querySelector('[name="password"]')?.getAttribute('autocomplete')).toBe('new-password');
    expect(container.querySelector('[name="current_password"]')?.getAttribute('autocomplete')).toBe('current-password');
  });

  it('posts /me/password, reloads the session and continues', async () => {
    const t = setup(createChangePasswordPage, '/login/change-password?next=%2Fadmin%2Fusers', () => ({
      status: 204,
      data: null,
    }));
    await t.submit(values);
    expect(t.api.post).toHaveBeenCalledWith('/me/password', {
      current_password: 'old password 1',
      password: 'new long password',
    });
    expect(t.session.load).toHaveBeenCalled();
    expect(t.navigate).toHaveBeenCalledWith('/admin/users', { replace: true });
  });

  it('continues to MFA enrollment when that step is next', async () => {
    const t = setup(createChangePasswordPage, '/login/change-password', () => ({ status: 204, data: null }));
    t.setStage('mfa_enrollment');
    await t.submit(values);
    expect(t.navigate).toHaveBeenCalledWith('/login/enroll-mfa', { replace: true });
  });

  it('checks the confirmation matches', async () => {
    const t = setup(createChangePasswordPage, '/login/change-password');
    await t.submit({ ...values, password_confirmation: 'something else!' });
    expect(t.api.post).not.toHaveBeenCalled();
    const confirm = t.container.querySelector('[name="password_confirmation"]');
    expect(confirm?.getAttribute('aria-invalid')).toBe('true');
    expect(document.activeElement).toBe(confirm);
  });

  it('maps a PASSWORD_POLICY error onto the new password field', async () => {
    const t = setup(createChangePasswordPage, '/login/change-password', () => {
      throw new ApiError({
        status: 422,
        code: 'PASSWORD_POLICY',
        title: 'x',
        errors: { password: ['This password appears in a list of breached passwords.'] },
      });
    });
    await t.submit(values);
    const field = t.container.querySelector('[name="password"]');
    expect(field?.getAttribute('aria-invalid')).toBe('true');
    expect(field?.closest('.field')?.textContent).toContain('breached passwords');
    expect(t.navigate).not.toHaveBeenCalled();
  });

  it('offers Sign out', async () => {
    const t = setup(createChangePasswordPage, '/login/change-password');
    const button = [...t.container.querySelectorAll('button')].find((b) => b.textContent?.trim() === 'Sign out');
    button?.click();
    await flush();
    expect(t.session.logout).toHaveBeenCalled();
    expect(t.navigate).toHaveBeenCalledWith('/login');
  });
});

describe('forgot-password page', () => {
  it('always shows the same confirmation', async () => {
    for (const answer of [
      () => ({ status: 202, data: null }),
      () => {
        throw new ApiError({ status: 422, code: 'VALIDATION', title: 'x', errors: { email: ['bad'] } });
      },
      () => {
        throw new ApiError({ status: 404, code: 'NOT_FOUND', title: 'x' });
      },
    ]) {
      const t = setup(createForgotPasswordPage, '/forgot-password', answer);
      await t.submit({ email: ' ana@example.test ' });
      expect(t.api.post).toHaveBeenCalledWith(
        '/auth/password/forgot',
        { email: 'ana@example.test' },
        { skipAuthHandler: true },
      );
      expect(t.container.querySelector('[data-forgot-message]')?.textContent).toBe(FORGOT_CONFIRMATION);
      expect(/** @type {HTMLElement} */ (t.container.querySelector('form')).hidden).toBe(true);
    }
  });

  it('asks to retry when the server cannot be reached', async () => {
    const t = setup(createForgotPasswordPage, '/forgot-password', () => {
      throw new ApiError({ status: 0, code: 'NETWORK_ERROR', title: "We couldn't reach the server." });
    });
    await t.submit({ email: 'ana@example.test' });
    expect(t.container.querySelector('[role="alert"]')?.textContent).toContain("couldn't reach");
    expect(/** @type {HTMLElement} */ (t.container.querySelector('form')).hidden).toBe(false);
  });

  it('uses email autocomplete', () => {
    const { container } = setup(createForgotPasswordPage, '/forgot-password');
    expect(container.querySelector('[name="email"]')?.getAttribute('autocomplete')).toBe('email');
  });
});

describe('reset-password page', () => {
  const TOKEN = 'a'.repeat(64);

  it('reads the token, removes it from the address bar and posts the new password', async () => {
    const t = setup(createResetPasswordPage, `/reset-password?token=${TOKEN}`, () => ({ status: 204, data: null }));
    expect(location.search).toBe('');
    await t.submit({ password: 'new long password', password_confirmation: 'new long password' });
    expect(t.api.post).toHaveBeenCalledWith(
      '/auth/password/reset',
      { token: TOKEN, password: 'new long password' },
      { skipAuthHandler: true },
    );
    expect(t.navigate).toHaveBeenCalledWith('/login?reason=password-reset', { replace: true });
  });

  it('an invalid token offers a new link', async () => {
    const t = setup(createResetPasswordPage, `/reset-password?token=${TOKEN}`, () => {
      throw new ApiError({ status: 422, code: 'RESET_TOKEN_INVALID', title: 'x' });
    });
    await t.submit({ password: 'new long password', password_confirmation: 'new long password' });
    expect(t.container.querySelector('[role="alert"]')?.textContent?.trim()).toBe(TOKEN_INVALID);
    const link = /** @type {HTMLElement} */ (t.container.querySelector('a[href="/forgot-password"]'));
    expect(link.hidden).toBe(false);
  });

  it('a missing token shows the invalid-link message straight away', () => {
    const t = setup(createResetPasswordPage, '/reset-password');
    expect(t.container.querySelector('[role="alert"]')?.textContent?.trim()).toBe(TOKEN_INVALID);
    expect(/** @type {HTMLElement} */ (t.container.querySelector('form')).hidden).toBe(true);
  });

  it('maps a PASSWORD_POLICY error onto the field', async () => {
    const t = setup(createResetPasswordPage, `/reset-password?token=${TOKEN}`, () => {
      throw new ApiError({ status: 422, code: 'PASSWORD_POLICY', title: 'x', errors: { password: ['Too short.'] } });
    });
    await t.submit({ password: 'short', password_confirmation: 'short' });
    expect(t.container.querySelector('[name="password"]')?.getAttribute('aria-invalid')).toBe('true');
  });
});
