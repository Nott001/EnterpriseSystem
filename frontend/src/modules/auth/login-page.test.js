import { beforeEach, describe, expect, it, vi } from 'vitest';
import { createLoginPage, INVALID_CREDENTIALS } from './login-page.js';
import { ApiError } from '../../core/errors.js';

const flush = () => new Promise((resolve) => setTimeout(resolve, 0));

/** @param {(path: string, body: any) => any} onPost */
function setup(onPost, search = '') {
  history.replaceState(null, '', `/login${search}`);
  const api = /** @type {any} */ ({
    get: vi.fn(async () => ({ status: 204, data: null })),
    post: vi.fn(async (/** @type {string} */ path, /** @type {any} */ body) => onPost(path, body)),
  });
  const session = /** @type {any} */ ({
    load: vi.fn(async () => ({})),
    logout: vi.fn(async () => {}),
    stage: () => null,
    isAuthenticated: () => false,
    user: () => null,
  });
  const navigate = vi.fn();
  const container = document.createElement('main');
  document.body.replaceChildren(container);
  createLoginPage({ api, session, navigate }).render(container, {});
  /** @param {string} username @param {string} password */
  const submit = async (username = 'ana.cruz', password = 'a long passphrase') => {
    /** @type {HTMLInputElement} */ (container.querySelector('[name="username"]')).value = username;
    /** @type {HTMLInputElement} */ (container.querySelector('[name="password"]')).value = password;
    /** @type {HTMLFormElement} */ (container.querySelector('form')).requestSubmit();
    await flush();
  };
  return { api, session, navigate, container, submit };
}

const ok = (/** @type {string} */ status) => () => ({ status: 200, data: { status } });

beforeEach(() => {
  document.body.replaceChildren();
});

describe('login page', () => {
  it('renders username and password with the right autocomplete and no business data', () => {
    const { container } = setup(ok('ok'));
    expect(container.querySelector('h1')?.textContent).toBe('Welcome back');
    const username = container.querySelector('[name="username"]');
    expect(username?.getAttribute('autocomplete')).toBe('username');
    expect(container.querySelector('label[for="login-username"]')?.textContent).toBe('Username');
    expect(container.querySelector('[name="password"]')?.getAttribute('autocomplete')).toBe('current-password');
    expect(container.querySelector('a[href="/forgot-password"]')?.textContent).toBe('Forgot password?');
    expect(container.querySelector('a[href="/privacy"]')).not.toBeNull();
    expect(container.textContent).not.toMatch(/Remember me|PIN|attempts left|₱/);
    expect(container.querySelector('.kpi')).toBeNull();
  });

  it('fetches the CSRF cookie, then posts the trimmed username', async () => {
    const { api, submit } = setup(ok('ok'));
    await submit('  ana.cruz ', 'pw with spaces ');
    expect(api.get).toHaveBeenCalledWith('/auth/csrf', { skipAuthHandler: true });
    expect(api.post).toHaveBeenCalledWith(
      '/auth/login',
      { username: 'ana.cruz', password: 'pw with spaces ' },
      { skipAuthHandler: true },
    );
  });

  it.each([
    ['ok', '/'],
    ['mfa_required', '/login/mfa'],
    ['password_change_required', '/login/change-password'],
    ['mfa_enrollment_required', '/login/enroll-mfa'],
  ])('maps status %s to %s', async (status, path) => {
    const { navigate, session, submit } = setup(ok(status));
    await submit();
    expect(navigate).toHaveBeenCalledWith(path, { replace: true });
    expect(session.load).toHaveBeenCalledTimes(status === 'mfa_required' ? 0 : 1);
  });

  it('carries a safe next through the steps and drops a hostile one', async () => {
    let t = setup(ok('mfa_required'), '?next=%2Fadmin%2Fusers');
    await t.submit();
    expect(t.navigate).toHaveBeenCalledWith('/login/mfa?next=%2Fadmin%2Fusers', { replace: true });
    t = setup(ok('ok'), '?next=%2Fadmin%2Fusers');
    await t.submit();
    expect(t.navigate).toHaveBeenCalledWith('/admin/users', { replace: true });
    t = setup(ok('ok'), '?next=%2F%2Fevil.example');
    await t.submit();
    expect(t.navigate).toHaveBeenCalledWith('/', { replace: true });
  });

  it('a 423 shows the lock message from Retry-After', async () => {
    const { container, submit } = setup(() => {
      throw new ApiError({ status: 423, code: 'AUTH_LOCKED', title: 'Locked.', retryAfter: 900 });
    });
    await submit();
    const alert = container.querySelector('[role="alert"]');
    expect(alert?.hasAttribute('hidden')).toBe(false);
    expect(alert?.textContent?.trim()).toBe('Your account is locked. Try again in 15 minutes.');
  });

  it('a 401 shows the generic message, clears the password and focuses the username', async () => {
    const { container, submit, navigate } = setup(() => {
      throw new ApiError({ status: 401, code: 'AUTH_INVALID_CREDENTIALS', title: 'x' });
    });
    await submit();
    expect(container.querySelector('[role="alert"]')?.textContent?.trim()).toBe(INVALID_CREDENTIALS);
    expect(INVALID_CREDENTIALS).toBe('Invalid username or password.');
    expect(document.activeElement).toBe(container.querySelector('[name="username"]'));
    expect(/** @type {HTMLInputElement} */ (container.querySelector('[name="password"]')).value).toBe('');
    expect(navigate).not.toHaveBeenCalled();
  });

  it('asks for both fields before calling the server', async () => {
    const { api, container, submit } = setup(ok('ok'));
    await submit('', '');
    expect(api.post).not.toHaveBeenCalled();
    expect(container.querySelector('[role="alert"]')?.textContent?.trim()).toBe('Enter your username and password.');
    expect(document.activeElement).toBe(container.querySelector('[name="username"]'));
  });

  it('shows why the user is here after the session expired', () => {
    const { container } = setup(ok('ok'), '?reason=expired');
    expect(container.querySelector('[role="status"]')?.textContent?.trim()).toBe(
      'Your session expired. Sign in again to continue.',
    );
  });

  it('the show-password button toggles the input type and its state', () => {
    const { container } = setup(ok('ok'));
    const toggle = /** @type {HTMLButtonElement} */ (container.querySelector('.input-action'));
    const input = /** @type {HTMLInputElement} */ (container.querySelector('[name="password"]'));
    toggle.click();
    expect(input.type).toBe('text');
    expect(toggle.getAttribute('aria-pressed')).toBe('true');
    expect(toggle.getAttribute('aria-label')).toBe('Hide password');
    toggle.click();
    expect(input.type).toBe('password');
  });
});
