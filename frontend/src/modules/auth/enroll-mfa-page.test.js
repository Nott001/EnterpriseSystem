import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createEnrollMfaPage } from './enroll-mfa-page.js';
import { groupKey, mountMfaEnrollment, qrSvg, MFA_CODE_INVALID } from './enroll-mfa.js';
import { ApiError } from '../../core/errors.js';

const SVG_NS = 'http://www.w3.org/2000/svg';
const CODES = Array.from({ length: 10 }, (_, i) => `code-${String(i).padStart(4, '0')}-abcd`);
const MATRIX = [
  [true, true, false],
  [false, true, false],
  [true, false, true],
];

/** @param {number} [ms] */
const flush = (ms = 0) => new Promise((resolve) => setTimeout(resolve, ms));

function fakeApi() {
  return /** @type {any} */ ({
    get: vi.fn(),
    post: vi.fn(async (/** @type {string} */ path) => {
      if (path === '/me/mfa/setup') {
        return {
          status: 200,
          data: {
            secret: 'JBSWY3DPEHPK3PXPJBSW',
            otpauth_uri: 'otpauth://totp/OmniProduct:ana.cruz?secret=JBSWY3DPEHPK3PXPJBSW',
          },
        };
      }
      if (path === '/me/mfa/confirm') return { status: 200, data: { recovery_codes: CODES } };
      throw new Error(`unexpected ${path}`);
    }),
  });
}

const encode = vi.fn(() => ({ size: 3, data: MATRIX }));
const loadQr = async () => ({ encode: /** @type {any} */ (encode) });

/** @type {Array<ReturnType<typeof vi.spyOn>>} */
let innerHtmlSpies = [];
const innerHtmlCalls = () => innerHtmlSpies.flatMap((spy) => spy.mock.calls);

beforeEach(() => {
  history.replaceState(null, '', '/login/enroll-mfa');
  document.body.replaceChildren();
  encode.mockClear();
  // happy-dom defines innerHTML on Element and again on HTMLTemplateElement.
  innerHtmlSpies = [Element, HTMLTemplateElement]
    .filter((C) => Object.getOwnPropertyDescriptor(C.prototype, 'innerHTML')?.set)
    .map((C) => vi.spyOn(/** @type {any} */ (C.prototype), 'innerHTML', 'set'));
});

afterEach(() => {
  innerHtmlSpies = [];
});

/** @param {any} api */
async function renderPage(api) {
  const session = /** @type {any} */ ({
    load: vi.fn(async () => ({})),
    logout: vi.fn(async () => {}),
    stage: vi.fn(() => 'complete'),
    isAuthenticated: () => true,
    user: () => null,
  });
  const navigate = vi.fn();
  const container = document.createElement('main');
  document.body.append(container);
  const page = createEnrollMfaPage({ api, session, navigate, loadQr });
  page.render(container, {});
  await flush();
  await flush();
  return { container, session, navigate, page };
}

/** @param {HTMLElement} container */
async function confirmCode(container, code = '123456') {
  const input = /** @type {HTMLInputElement} */ (container.querySelector('[name="code"]'));
  input.value = code;
  /** @type {HTMLFormElement} */ (container.querySelector('.mfa-enroll form')).requestSubmit();
  await flush();
}

describe('enroll-mfa page', () => {
  it('renders the QR as an svg with rect children built with DOM APIs, never innerHTML', async () => {
    const { container } = await renderPage(fakeApi());
    expect(container.querySelector('h1')?.textContent).toBe('Set up two-step verification');
    const svg = container.querySelector('.mfa-qr svg');
    expect(svg).not.toBeNull();
    expect(svg?.namespaceURI).toBe(SVG_NS);
    expect(svg?.getAttribute('role')).toBe('img');
    expect(svg?.getAttribute('aria-label')).toMatch(/QR code/);
    const rects = svg?.querySelectorAll('rect') ?? [];
    expect(rects.length).toBeGreaterThan(1);
    for (const rect of rects) expect(rect.namespaceURI).toBe(SVG_NS);
    expect(encode).toHaveBeenCalledWith(expect.stringMatching(/^otpauth:\/\//), expect.any(Object));
    // The spy works: the html`` template's own parsing shows up in it.
    expect(innerHtmlCalls().length).toBeGreaterThan(0);
    const markup = innerHtmlCalls()
      .map((call) => String(call[0]))
      .join('\n');
    expect(markup).not.toMatch(/<rect|<svg[^>]*viewBox/);
  });

  it('shows the setup key grouped in fours', async () => {
    const { container } = await renderPage(fakeApi());
    expect(container.querySelector('.mfa-key__value')?.textContent).toBe('JBSW Y3DP EHPK 3PXP JBSW');
    // ARIA 1.2 prohibits naming a paragraph; Firefox's accessibility engine crashed on it (spec 05 e2e).
    expect(container.querySelector('.mfa-key__value')?.hasAttribute('aria-labelledby')).toBe(false);
    const code = container.querySelector('[name="code"]');
    expect(code?.getAttribute('inputmode')).toBe('numeric');
    expect(code?.getAttribute('autocomplete')).toBe('one-time-code');
  });

  it('shows the recovery codes once; Continue is disabled until the checkbox is ticked', async () => {
    const api = fakeApi();
    const { container, navigate, session } = await renderPage(api);
    await confirmCode(container);
    expect(api.post).toHaveBeenCalledWith('/me/mfa/confirm', { code: '123456' });
    const items = [...container.querySelectorAll('.recovery-codes__item')].map((li) => li.textContent);
    expect(items).toEqual(CODES);
    expect(container.textContent).toContain('only time they are shown');
    const next = /** @type {HTMLButtonElement} */ (container.querySelector('[data-codes-continue]'));
    const saved = /** @type {HTMLInputElement} */ (container.querySelector('[data-codes-saved]'));
    expect(next.disabled).toBe(true);
    next.click();
    await flush();
    expect(navigate).not.toHaveBeenCalled();
    saved.checked = true;
    saved.dispatchEvent(new Event('change'));
    expect(next.disabled).toBe(false);
    next.click();
    await flush();
    expect(container.querySelector('.recovery-codes__item')?.textContent ?? '').toBe('');
    expect(session.load).toHaveBeenCalled();
    expect(navigate).toHaveBeenCalledWith('/', { replace: true });
    // The setup endpoint was called exactly once: the codes are not fetched again.
    expect(api.post.mock.calls.filter((/** @type {any[]} */ c) => c[0] === '/me/mfa/confirm')).toHaveLength(1);
  });

  it('a wrong code shows the error and focuses the field', async () => {
    const api = fakeApi();
    const { container } = await renderPage(api);
    api.post.mockRejectedValueOnce(new ApiError({ status: 422, code: 'AUTH_MFA_INVALID', title: 'Invalid code.' }));
    await confirmCode(container, '000000');
    expect(container.querySelector('.mfa-enroll [role="alert"]')?.textContent?.trim()).toBe(MFA_CODE_INVALID);
    expect(document.activeElement).toBe(container.querySelector('[name="code"]'));
  });

  it('checks the code format before calling the server', async () => {
    const api = fakeApi();
    const { container } = await renderPage(api);
    await confirmCode(container, '12a');
    expect(api.post).toHaveBeenCalledTimes(1);
  });

  it('"Download as text" saves a text file of the codes', async () => {
    const created = vi.fn(() => 'blob:codes');
    const revoked = vi.fn();
    const original = { create: URL.createObjectURL, revoke: URL.revokeObjectURL };
    URL.createObjectURL = created;
    URL.revokeObjectURL = revoked;
    const clicks = vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(() => {});
    try {
      const { container } = await renderPage(fakeApi());
      await confirmCode(container);
      /** @type {HTMLButtonElement} */ (container.querySelector('[data-codes-download]')).click();
      expect(created).toHaveBeenCalledTimes(1);
      const blob = /** @type {Blob} */ (/** @type {any[]} */ (created.mock.calls[0])[0]);
      expect(blob.type).toBe('text/plain');
      expect(await blob.text()).toContain(CODES[9]);
      expect(clicks).toHaveBeenCalled();
      await flush();
      expect(revoked).toHaveBeenCalledWith('blob:codes');
    } finally {
      URL.createObjectURL = original.create;
      URL.revokeObjectURL = original.revoke;
    }
  });

  it('"Copy" writes the codes to the clipboard', async () => {
    const writeText = vi.fn(async () => {});
    Object.defineProperty(navigator, 'clipboard', { value: { writeText }, configurable: true });
    const { container } = await renderPage(fakeApi());
    await confirmCode(container);
    /** @type {HTMLButtonElement} */ (container.querySelector('[data-codes-copy]')).click();
    await flush();
    expect(writeText).toHaveBeenCalledWith(expect.stringContaining(CODES[0]));
  });

  it('a failed setup offers "Try again"', async () => {
    const api = fakeApi();
    api.post.mockRejectedValueOnce(new ApiError({ status: 500, code: 'HTTP_500', title: 'Something went wrong.' }));
    const { container } = await renderPage(api);
    expect(container.querySelector('[role="alert"]')?.textContent).toContain('Something went wrong.');
    /** @type {HTMLButtonElement} */ (container.querySelector('[data-mfa-retry]')).click();
    await flush();
    await flush();
    expect(container.querySelector('.mfa-qr svg')).not.toBeNull();
  });

  it('destroy wipes the codes', async () => {
    const { container, page } = await renderPage(fakeApi());
    await confirmCode(container);
    page.destroy?.();
    expect(container.textContent).not.toContain(CODES[0]);
  });
});

describe('enroll-mfa helpers', () => {
  it('groupKey groups in fours and uppercases', () => {
    expect(groupKey('jbswy3dpehpk3pxp')).toBe('JBSW Y3DP EHPK 3PXP');
    expect(groupKey('ABC DE')).toBe('ABCD E');
  });

  it('qrSvg draws one rect per run of dark modules plus the background', () => {
    const svg = qrSvg(MATRIX, 'QR');
    expect(svg.getAttribute('viewBox')).toBe('0 0 3 3');
    expect(svg.querySelectorAll('rect.mfa-qr__dark')).toHaveLength(4);
    expect(svg.querySelector('title')?.textContent).toBe('QR');
  });

  it('mountMfaEnrollment shows Cancel only with onCancel', async () => {
    const container = document.createElement('div');
    document.body.append(container);
    const onCancel = vi.fn();
    mountMfaEnrollment(container, { api: fakeApi(), onDone: vi.fn(), onCancel, loadQr });
    await flush();
    await flush();
    const cancel = [...container.querySelectorAll('button')].find((b) => b.textContent?.trim() === 'Cancel');
    cancel?.click();
    expect(onCancel).toHaveBeenCalled();
  });
});
