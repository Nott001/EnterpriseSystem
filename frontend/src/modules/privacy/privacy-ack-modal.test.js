import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { fakeBackend } from '../account/test-support.js';
import { createPrivacyAck } from './privacy-ack-modal.js';

const flush = async () => {
  for (let i = 0; i < 6; i++) await new Promise((resolve) => setTimeout(resolve, 0));
};

const notice = (/** @type {number} */ version, /** @type {string} */ text) => ({
  body: {
    data: {
      version,
      published_at: '2026-11-30T02:00:00Z',
      body_md: text,
      body_html: `<h2>Notice v${version}</h2><p>${text}</p><script>alert(1)</script>`,
    },
  },
});

/** @param {Record<string, any>} handlers */
function setup(handlers) {
  const backend = fakeBackend(handlers);
  const { api } = backend;
  const session = { logout: vi.fn(async () => {}), me: () => null };
  const navigate = vi.fn();
  const gate = createPrivacyAck({ api, session, navigate, host: document.body });
  return { backend, gate, session, navigate };
}

const modal = () => /** @type {any} */ (document.querySelector('app-modal[data-privacy-ack]'));
const dialog = () => /** @type {HTMLDialogElement} */ (modal()?.querySelector('dialog'));

beforeEach(() => {
  document.body.replaceChildren();
});
afterEach(() => {
  document.body.replaceChildren();
});

describe('privacy acknowledgment modal', () => {
  it('shows the sanitised notice with no close button and a link to the full notice', async () => {
    const { gate } = setup({ 'GET /privacy/notice': notice(1, 'We keep your data safe.') });
    void gate.request();
    await flush();
    expect(dialog().open).toBe(true);
    expect(modal().getAttribute('heading')).toBe('Privacy notice');
    expect(dialog().querySelector('[data-modal-close]')).toBeNull();
    const body = /** @type {HTMLElement} */ (dialog().querySelector('[data-notice-body]'));
    expect(body.querySelector('h3')?.textContent).toBe('Notice v1');
    expect(body.querySelector('script')).toBeNull();
    expect(dialog().textContent).toContain('Version 1');
    const link = /** @type {HTMLAnchorElement} */ (dialog().querySelector('a[data-full-notice]'));
    expect(link.getAttribute('href')).toBe('/privacy');
    expect(link.getAttribute('target')).toBe('_blank');
    expect(link.getAttribute('rel')).toContain('noopener');
  });

  it('ignores Escape and the dialog cancel event', async () => {
    const { gate } = setup({ 'GET /privacy/notice': notice(1, 'Text') });
    void gate.request();
    await flush();
    const esc = new KeyboardEvent('keydown', { key: 'Escape', bubbles: true, cancelable: true });
    /** @type {HTMLElement} */ (dialog().querySelector('button')).dispatchEvent(esc);
    const cancel = new Event('cancel', { cancelable: true });
    dialog().dispatchEvent(cancel);
    expect(cancel.defaultPrevented).toBe(true);
    await flush();
    expect(dialog().open).toBe(true);
  });

  it('reopens if the browser closes it without an acknowledgment', async () => {
    const { gate } = setup({ 'GET /privacy/notice': notice(1, 'Text') });
    void gate.request();
    await flush();
    dialog().close();
    await flush();
    expect(dialog().open).toBe(true);
  });

  it('the modal posts the version and closes; on 409 it reloads the text', async () => {
    let version = 1;
    let posts = 0;
    const { gate, backend } = setup({
      'GET /privacy/notice': () => notice(version, `Text ${version}`),
      'POST /me/privacy-acknowledgment': (/** @type {any} */ call) => {
        posts += 1;
        if (call.body.version !== version) {
          return { status: 409, body: { status: 409, code: 'PRIVACY_NOTICE_OUTDATED', title: 'Outdated.' } };
        }
        return { status: 204 };
      },
    });
    const result = gate.request();
    await flush();
    version = 2; // a new notice is published while the modal is open
    /** @type {HTMLButtonElement} */ (dialog().querySelector('[data-ack]')).click();
    await flush();
    expect(posts).toBe(1);
    expect(dialog().open).toBe(true);
    expect(dialog().querySelector('[data-notice-body] h3')?.textContent).toBe('Notice v2');
    expect(dialog().querySelector('[data-ack-status]')?.textContent).toContain('A new version');
    /** @type {HTMLButtonElement} */ (dialog().querySelector('[data-ack]')).click();
    await flush();
    const ackCalls = backend.calls.filter((c) => c.method === 'POST');
    expect(ackCalls.map((c) => c.body)).toEqual([{ version: 1 }, { version: 2 }]);
    expect(await result).toBe(true);
    expect(modal()).toBeNull();
  });

  it('Sign out ends the session, goes to the sign-in page and resolves false', async () => {
    const { gate, session, navigate } = setup({ 'GET /privacy/notice': notice(1, 'Text') });
    const result = gate.request();
    await flush();
    /** @type {HTMLButtonElement} */ (dialog().querySelector('[data-signout]')).click();
    expect(await result).toBe(false);
    expect(session.logout).toHaveBeenCalled();
    expect(navigate).toHaveBeenCalledWith('/login?reason=signed-out');
    expect(modal()).toBeNull();
  });

  it('shares one modal between concurrent requests', async () => {
    const { gate } = setup({
      'GET /privacy/notice': notice(1, 'Text'),
      'POST /me/privacy-acknowledgment': { status: 204 },
    });
    const a = gate.request();
    const b = gate.request();
    await flush();
    expect(document.querySelectorAll('app-modal[data-privacy-ack]')).toHaveLength(1);
    /** @type {HTMLButtonElement} */ (dialog().querySelector('[data-ack]')).click();
    expect(await a).toBe(true);
    expect(await b).toBe(true);
  });

  it('resolves true without a modal when no notice is published', async () => {
    const { gate } = setup({
      'GET /privacy/notice': {
        status: 404,
        body: { status: 404, code: 'PRIVACY_NOTICE_NOT_PUBLISHED', title: 'No notice.' },
      },
    });
    expect(await gate.request()).toBe(true);
    expect(modal()).toBeNull();
  });

  it('shows an error with Try again when the notice cannot be loaded', async () => {
    let fail = true;
    const { gate } = setup({
      'GET /privacy/notice': () =>
        fail ? { status: 500, body: { status: 500, code: 'SERVER_ERROR', title: 'Broken.' } } : notice(1, 'Text'),
    });
    void gate.request();
    await flush();
    expect(dialog().querySelector('[role="alert"]')?.textContent).toContain("couldn't load");
    expect(/** @type {HTMLButtonElement} */ (dialog().querySelector('[data-ack]')).disabled).toBe(true);
    fail = false;
    /** @type {HTMLButtonElement} */ (dialog().querySelector('[data-retry]')).click();
    await flush();
    expect(dialog().querySelector('[data-notice-body] h3')?.textContent).toBe('Notice v1');
    expect(/** @type {HTMLButtonElement} */ (dialog().querySelector('[data-ack]')).disabled).toBe(false);
  });
});
