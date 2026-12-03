import { beforeEach, describe, expect, it, vi } from 'vitest';
import { fakeBackend } from '../account/test-support.js';
import { createPrivacyGate } from './register.js';

const flush = async () => {
  for (let i = 0; i < 4; i++) await new Promise((resolve) => setTimeout(resolve, 0));
};

/** @param {Record<string, any>} handlers @param {{ authenticated?: boolean, pending?: boolean, viewingAs?: boolean }} [state] */
function gateFor(handlers, { authenticated = true, pending = false, viewingAs = false } = {}) {
  const { api, calls } = fakeBackend(handlers);
  const session = {
    isAuthenticated: () => authenticated,
    mfaPending: () => pending,
    logout: vi.fn(async () => {}),
    me: () => (viewingAs ? { viewing_as: { admin: { id: 'A', display_name: 'Admin' }, expires_at: '' } } : null),
  };
  return { gate: createPrivacyGate({ api, session, navigate: vi.fn() }), calls };
}

const notice = {
  body: { data: { version: 2, published_at: '2026-11-30T00:00:00Z', body_md: '', body_html: '<p>N</p>' } },
};

describe('createPrivacyGate', () => {
  beforeEach(() => document.body.replaceChildren());

  it('does nothing for a signed-out visitor or a restricted sign-in step', async () => {
    for (const state of [{ authenticated: false }, { pending: true }]) {
      const { gate, calls } = gateFor({}, state);
      expect(await gate.check()).toBe(true);
      expect(calls).toHaveLength(0);
    }
  });

  it("never asks a viewing admin: the acknowledgment is the viewed user's own (ADR 040 item 6)", async () => {
    const { gate, calls } = gateFor(
      { 'GET /me/privacy-acknowledgment': { body: { data: { current_version: 2, acknowledged: false } } } },
      { viewingAs: true },
    );
    expect(await gate.check()).toBe(true);
    expect(await gate.onRequired()).toBe(true);
    expect(calls).toHaveLength(0);
    expect(document.querySelector('app-modal')).toBeNull();
  });

  it('does not open the modal when the user already acknowledged', async () => {
    const { gate } = gateFor({
      'GET /me/privacy-acknowledgment': { body: { data: { current_version: 2, acknowledged: true } } },
    });
    expect(await gate.check()).toBe(true);
    expect(document.querySelector('app-modal')).toBeNull();
  });

  it('opens the modal when not acknowledged and resolves after acknowledging', async () => {
    const { gate, calls } = gateFor({
      'GET /me/privacy-acknowledgment': { body: { data: { current_version: 2, acknowledged: false } } },
      'GET /privacy/notice': notice,
      'POST /me/privacy-acknowledgment': { status: 204 },
    });
    const result = gate.check();
    await flush();
    const ack = /** @type {HTMLButtonElement} */ (document.querySelector('app-modal [data-ack]'));
    ack.click();
    expect(await result).toBe(true);
    expect(calls.find((c) => c.method === 'POST')?.body).toEqual({ version: 2 });
  });

  it('onRequired opens the same modal', async () => {
    const { gate } = gateFor({ 'GET /privacy/notice': notice, 'POST /me/privacy-acknowledgment': { status: 204 } });
    const result = gate.onRequired();
    await flush();
    /** @type {HTMLButtonElement} */ (document.querySelector('app-modal [data-ack]')).click();
    expect(await result).toBe(true);
  });
});
