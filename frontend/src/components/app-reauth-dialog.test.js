import { beforeEach, describe, expect, it, vi } from 'vitest';
import { requestReauth } from './app-reauth-dialog.js';
import { ApiError } from '../core/errors.js';

/** @param {any} dialog */
const form = (dialog) => /** @type {HTMLFormElement} */ (dialog.querySelector('form'));
/** @param {any} dialog @param {string} name */
const input = (dialog, name) => /** @type {HTMLInputElement} */ (dialog.querySelector(`input[name="${name}"]`));
const flush = () => new Promise((resolve) => setTimeout(resolve, 0));

/** @param {boolean} [mfaEnrolled] */
function mount(mfaEnrolled = false) {
  const api = { post: vi.fn(async () => ({ status: 200, data: { reauth_until: '2026-11-30T00:10:00Z' } })) };
  const dialog = /** @type {any} */ (document.createElement('app-reauth-dialog'));
  dialog.api = api;
  dialog.mfaEnrolled = mfaEnrolled;
  document.body.append(dialog);
  const result = dialog.open();
  return { api, dialog, result };
}

beforeEach(() => {
  document.body.replaceChildren();
});

describe('<app-reauth-dialog>', () => {
  it('opens a modal asking for the password, with focus in the field', () => {
    const { dialog } = mount();
    expect(dialog.querySelector('dialog').open).toBe(true);
    expect(dialog.querySelector('.modal__title').textContent).toBe("Confirm it's you");
    expect(document.activeElement).toBe(input(dialog, 'password'));
    expect(input(dialog, 'password').getAttribute('autocomplete')).toBe('current-password');
    expect(dialog.querySelector('[data-reauth-toggle]').hidden).toBe(true);
  });

  it('resolves true after a 200 and closes', async () => {
    const { api, dialog, result } = mount();
    input(dialog, 'password').value = 'correct horse battery';
    form(dialog).requestSubmit();
    await expect(result).resolves.toBe(true);
    expect(api.post).toHaveBeenCalledWith(
      '/auth/reauth',
      { password: 'correct horse battery' },
      { skipAuthHandler: true },
    );
    expect(dialog.querySelector('dialog').open).toBe(false);
  });

  it('shows the server error on 401 and stays open', async () => {
    const { api, dialog } = mount();
    api.post.mockRejectedValueOnce(
      new ApiError({ status: 401, code: 'AUTH_INVALID_CREDENTIALS', title: 'Invalid username or password.' }),
    );
    input(dialog, 'password').value = 'wrong password!!';
    form(dialog).requestSubmit();
    await flush();
    const alert = dialog.querySelector('[role="alert"]');
    expect(alert.hidden).toBe(false);
    expect(alert.textContent).toContain('That password is not correct.');
    expect(dialog.querySelector('dialog').open).toBe(true);
    expect(input(dialog, 'password').value).toBe('');
    expect(input(dialog, 'password').getAttribute('aria-invalid')).toBe('true');
    expect(document.activeElement).toBe(input(dialog, 'password'));
  });

  it('Esc resolves false', async () => {
    const { dialog, result, api } = mount();
    dialog
      .querySelector('dialog')
      .dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true, cancelable: true }));
    await expect(result).resolves.toBe(false);
    expect(api.post).not.toHaveBeenCalled();
  });

  it('Cancel resolves false', async () => {
    const { dialog, result } = mount();
    dialog.querySelector('[data-reauth-cancel]').click();
    await expect(result).resolves.toBe(false);
  });

  it('"Use authenticator code" switches to a numeric one-time-code field', async () => {
    const { api, dialog, result } = mount(true);
    const toggle = dialog.querySelector('[data-reauth-toggle]');
    expect(toggle.hidden).toBe(false);
    toggle.click();
    const code = input(dialog, 'code');
    expect(code.closest('[hidden]')).toBeNull();
    expect(code.getAttribute('inputmode')).toBe('numeric');
    expect(code.getAttribute('autocomplete')).toBe('one-time-code');
    expect(document.activeElement).toBe(code);
    expect(toggle.textContent).toBe('Use password');
    code.value = '123 456';
    form(dialog).requestSubmit();
    await expect(result).resolves.toBe(true);
    expect(api.post).toHaveBeenCalledWith('/auth/reauth', { code: '123456' }, { skipAuthHandler: true });
  });

  it('asks for a value before calling the server', async () => {
    const { api, dialog } = mount();
    form(dialog).requestSubmit();
    await flush();
    expect(api.post).not.toHaveBeenCalled();
    expect(dialog.querySelector('[role="alert"]').textContent).toContain('Enter your password.');
  });
});

describe('requestReauth', () => {
  it('shares one dialog between concurrent requests and removes it afterwards', async () => {
    const api = { post: vi.fn(async () => ({ status: 200, data: {} })) };
    const first = requestReauth({ api });
    const second = requestReauth({ api });
    expect(second).toBe(first);
    expect(document.querySelectorAll('app-reauth-dialog')).toHaveLength(1);
    const dialog = /** @type {any} */ (document.querySelector('app-reauth-dialog'));
    input(dialog, 'password').value = 'pw pw pw pw pw';
    form(dialog).requestSubmit();
    await expect(first).resolves.toBe(true);
    await flush();
    expect(document.querySelector('app-reauth-dialog')).toBeNull();
  });
});
