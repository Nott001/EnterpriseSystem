import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import {
  buttonNamed,
  fakeBackend,
  fakeSession,
  flush,
  problem,
  setChecked,
  submit,
  typeInto,
} from '../account/test-support.js';
import { createApiClient } from '../../core/api-client.js';
import { rawRequestFrom } from './deps.js';
import { createSettingsPage } from './settings-page.js';
import { groupResponse, settingsHandlers } from './test-fixtures.js';

/** @typedef {import('../account/test-support.js').Handler} Handler */

/**
 * @param {{ group?: string, permissions?: string[], handlers?: Record<string, Handler>, rawFetch?: any, renderHtml?: any }} [options]
 */
async function renderSettings({
  group = 'security',
  permissions = ['settings.read', 'settings.manage'],
  handlers = {},
  rawFetch,
  renderHtml,
} = {}) {
  const backend = fakeBackend({ ...settingsHandlers(), ...handlers });
  const session = fakeSession({ permissions });
  const raw = rawRequestFrom(createApiClient({ fetch: rawFetch ?? vi.fn() }));
  const container = document.createElement('div');
  document.body.append(container);
  const page = createSettingsPage(() => ({ api: backend.api, session, raw, renderHtml }));
  await page.render(container, { group });
  await flush();
  return { container, calls: backend.calls, page };
}

/** @param {HTMLElement} container @param {string} group */
const panel = (container, group) =>
  /** @type {HTMLElement} */ (container.querySelector(`[data-settings-group="${group}"]`));

/** @param {HTMLElement} root @param {string} name */
const field = (root, name) => /** @type {any} */ (root.querySelector(`[name="${name}"]`));

describe('settings page', () => {
  beforeEach(() => {
    document.body.replaceChildren();
    history.replaceState(null, '', '/admin/settings/security');
  });
  afterEach(() => {
    document.body.replaceChildren();
  });

  it('opens the tab named in the URL and offers every group', async () => {
    const { container } = await renderSettings({ group: 'security' });
    const tabs = Array.from(container.querySelectorAll('[role="tab"]')).map((t) => t.textContent?.trim());
    expect(tabs).toEqual(['Company', 'Regional', 'Security', 'Privacy', 'POS', 'Payroll']);
    expect(container.querySelector('[role="tab"][aria-selected="true"]')?.textContent?.trim()).toBe('Security');
    expect(panel(container, 'security').closest('[role="tabpanel"]')?.hidden).toBe(false);
  });

  it('builds fields with schema bounds', async () => {
    const { container } = await renderSettings({ group: 'security' });
    const idle = field(panel(container, 'security'), 'idle_minutes');
    expect(idle.type).toBe('number');
    expect(idle.min).toBe('5');
    expect(idle.max).toBe('30');
    expect(idle.value).toBe('15');
    expect(idle.closest('app-form-field').getAttribute('label')).toBe('Idle timeout (minutes)');
    expect(idle.closest('app-form-field').getAttribute('hint')).toContain('5 to 30');

    // A long string becomes a textarea; a short one an input with maxlength; an enum a select.
    const tab = /** @type {HTMLButtonElement} */ (container.querySelector('[role="tab"]'));
    tab.click();
    await flush();
    const company = panel(container, 'company');
    expect(field(company, 'address').tagName).toBe('TEXTAREA');
    expect(field(company, 'address').maxLength).toBe(500);
    expect(field(company, 'legal_name').tagName).toBe('INPUT');
    expect(field(company, 'legal_name').maxLength).toBe(200);
    expect(field(company, 'legal_name').required).toBe(true);
    expect(field(company, 'logo_key')).toBeNull();
    // An email address is one line however long it may be, typed as email for the right keyboard.
    expect(field(company, 'contact_email').tagName).toBe('INPUT');
    expect(field(company, 'contact_email').type).toBe('email');
    expect(field(company, 'contact_email').maxLength).toBe(254);
    expect(field(company, 'contact_email').autocomplete).toBe('email');
    expect(field(company, 'contact_email').closest('.span-2')).toBeNull();
    expect(location.pathname).toBe('/admin/settings/company');

    /** @type {HTMLButtonElement} */ (container.querySelectorAll('[role="tab"]')[1]).click();
    await flush();
    const format = field(panel(container, 'regional'), 'date_format');
    expect(format.tagName).toBe('SELECT');
    expect(Array.from(format.options).map((o) => /** @type {HTMLOptionElement} */ (o).value)).toEqual([
      'YYYY-MM-DD',
      'MM/DD/YYYY',
      'DD/MM/YYYY',
      'MMM D, YYYY',
    ]);
    expect(format.value).toBe('MMM D, YYYY');
  });

  it('locked MFA roles are disabled', async () => {
    const { container } = await renderSettings({ group: 'security' });
    const group = panel(container, 'security');
    const box = (/** @type {string} */ code) =>
      /** @type {HTMLInputElement} */ (group.querySelector(`input[type="checkbox"][value="${code}"]`));
    expect(box('ADMIN').checked).toBe(true);
    expect(box('ADMIN').disabled).toBe(true);
    expect(box('ADMIN').closest('label')?.textContent).toContain('Always required');
    expect(box('ADMIN').name).toBe('');
    expect(box('CASHIER').checked).toBe(true);
    expect(box('CASHIER').disabled).toBe(false);
    expect(box('SUPERVISOR').checked).toBe(false);
    expect(box('SUPERVISOR').disabled).toBe(false);
    expect(box('SUPERVISOR').name).toBe('mfa_extra_roles');
  });

  it('edits the POS variance limit in pesos and saves it in centavos (spec 09)', async () => {
    const { container, calls } = await renderSettings({
      group: 'pos',
      handlers: {
        'PATCH /settings/pos': (call) =>
          groupResponse('pos', '"v2"', {
            ...settingsHandlers()['GET /settings/pos'].body.data.values,
            ...call.body.values,
          }),
      },
    });
    const group = panel(container, 'pos');
    expect(group.textContent).toContain('Cash variance limit');
    expect(group.textContent).toContain('From ₱0.00 to ₱10,000.00.');
    const money = /** @type {HTMLInputElement} */ (group.querySelector('app-money-input input'));
    expect(money.value).toBe('100.00');
    typeInto(money, '250');
    money.dispatchEvent(new Event('blur'));
    typeInto(field(group, 'refund_window_days'), '0');
    submit(/** @type {HTMLFormElement} */ (group.querySelector('form')));
    await flush();
    expect(calls.find((c) => c.method === 'PATCH')?.body).toEqual({
      values: { variance_threshold_centavos: 25_000, refund_window_days: 0 },
    });
  });

  it('shows the POS settings read-only to an auditor', async () => {
    const { container } = await renderSettings({ group: 'pos', permissions: ['settings.read'] });
    const group = panel(container, 'pos');
    expect(/** @type {HTMLInputElement} */ (group.querySelector('app-money-input input')).readOnly).toBe(true);
    expect(buttonNamed(group, 'Save')).toBeNull();
  });

  it('sends If-Match and only changed keys', async () => {
    const { container, calls } = await renderSettings({
      group: 'security',
      handlers: {
        'PATCH /settings/security': (call) =>
          groupResponse('security', '"v2"', {
            ...settingsHandlers()['GET /settings/security'].body.data.values,
            ...call.body.values,
          }),
      },
    });
    const group = panel(container, 'security');
    typeInto(field(group, 'idle_minutes'), '10');
    setChecked(/** @type {HTMLInputElement} */ (group.querySelector('input[value="SUPERVISOR"]')), true);
    submit(/** @type {HTMLFormElement} */ (group.querySelector('form')));
    await flush();
    const patch = calls.find((c) => c.method === 'PATCH');
    expect(patch?.path).toBe('/settings/security');
    expect(patch?.headers['If-Match']).toBe('"v1"');
    expect(patch?.body).toEqual({ values: { idle_minutes: 10, mfa_extra_roles: ['SUPERVISOR', 'CASHIER'] } });
    expect(document.body.textContent).toContain('Security settings saved.');

    // The next save uses the new ETag and sends nothing that did not change since.
    typeInto(field(group, 'lockout_threshold'), '6');
    submit(/** @type {HTMLFormElement} */ (group.querySelector('form')));
    await flush();
    const second = calls.filter((c) => c.method === 'PATCH').at(-1);
    expect(second?.headers['If-Match']).toBe('"v2"');
    expect(second?.body).toEqual({ values: { lockout_threshold: 6 } });
  });

  it('does not send a request when nothing changed', async () => {
    const { container, calls } = await renderSettings({ group: 'security' });
    submit(/** @type {HTMLFormElement} */ (panel(container, 'security').querySelector('form')));
    await flush();
    expect(calls.some((c) => c.method === 'PATCH')).toBe(false);
    expect(document.body.textContent).toContain('There are no changes to save.');
  });

  it('maps 422 errors.idle_minutes to the field', async () => {
    const { container } = await renderSettings({
      group: 'security',
      handlers: {
        'PATCH /settings/security': problem('VALIDATION_FAILED', 'Check the highlighted fields.', 422, {
          idle_minutes: ['Enter a number from 5 to 30.'],
        }),
      },
    });
    const group = panel(container, 'security');
    const idle = field(group, 'idle_minutes');
    typeInto(idle, '45');
    submit(/** @type {HTMLFormElement} */ (group.querySelector('form')));
    await flush();
    expect(idle.getAttribute('aria-invalid')).toBe('true');
    expect(idle.closest('.field').querySelector('.field__error').textContent).toContain('Enter a number from 5 to 30.');
    expect(document.activeElement).toBe(idle);
  });

  it('shows the 412 message and reloads the group', async () => {
    let gets = 0;
    const { container, calls } = await renderSettings({
      group: 'security',
      handlers: {
        'GET /settings/security': () => {
          gets++;
          return gets === 1
            ? groupResponse('security')
            : groupResponse('security', '"v9"', {
                ...settingsHandlers()['GET /settings/security'].body.data.values,
                idle_minutes: 20,
              });
        },
        'PATCH /settings/security': problem('PRECONDITION_FAILED', 'Stale', 412),
      },
    });
    const group = panel(container, 'security');
    typeInto(field(group, 'idle_minutes'), '10');
    submit(/** @type {HTMLFormElement} */ (group.querySelector('form')));
    await flush();
    const alert = /** @type {HTMLElement} */ (group.querySelector('[data-stale]'));
    expect(alert.hidden).toBe(false);
    expect(alert.textContent).toContain('Someone else changed these settings. Reload to see them.');

    buttonNamed(alert, 'Reload')?.click();
    await flush();
    expect(alert.hidden).toBe(true);
    expect(field(group, 'idle_minutes').value).toBe('20');
    typeInto(field(group, 'idle_minutes'), '25');
    submit(/** @type {HTMLFormElement} */ (group.querySelector('form')));
    await flush();
    expect(calls.filter((c) => c.method === 'PATCH').at(-1)?.headers['If-Match']).toBe('"v9"');
  });

  it('read-only mode has no Save', async () => {
    const { container } = await renderSettings({ group: 'security', permissions: ['settings.read'] });
    const group = panel(container, 'security');
    expect(container.textContent).toContain('You can view these settings but not change them.');
    expect(buttonNamed(container, 'Save')).toBeNull();
    // Text and number fields are readonly, not disabled: full-contrast values that Tab still reaches.
    const fieldset = /** @type {HTMLFieldSetElement} */ (group.querySelector('fieldset[data-fields]'));
    expect(fieldset.disabled).toBe(false);
    expect(field(group, 'idle_minutes').value).toBe('15');
    expect(field(group, 'idle_minutes').readOnly).toBe(true);
    expect(field(group, 'idle_minutes').disabled).toBe(false);
    // Checkboxes and selects have no readonly state, so they stay disabled.
    for (const box of group.querySelectorAll('input[type="checkbox"]')) {
      expect(/** @type {HTMLInputElement} */ (box).disabled).toBe(true);
    }
  });

  it('read-only mode hides the logo upload and the notice editor', async () => {
    const { container } = await renderSettings({ group: 'privacy', permissions: ['settings.read'] });
    expect(container.querySelector('input[type="file"]')).toBeNull();
    const privacy = panel(container, 'privacy');
    expect(privacy.querySelector('textarea[name="body_md"]')).toBeNull();
    expect(buttonNamed(container, 'Publish new version')).toBeNull();
    expect(privacy.textContent).toContain('Version 2');
  });
});

describe('logo field', () => {
  beforeEach(() => {
    document.body.replaceChildren();
    history.replaceState(null, '', '/admin/settings/company');
  });

  /** @param {HTMLElement} container @param {File} file */
  function choose(container, file) {
    const input = /** @type {HTMLInputElement} */ (container.querySelector('input[type="file"]'));
    Object.defineProperty(input, 'files', { configurable: true, value: [file] });
    input.dispatchEvent(new Event('change', { bubbles: true }));
    return input;
  }

  it('uploads the chosen file as multipart field "logo" and shows the new logo', async () => {
    const rawFetch = vi.fn(async () =>
      Response.json(
        { data: { group: 'company', values: { legal_name: 'Sample Trading Corp', logo_key: 'logos/abc' } } },
        { status: 200, headers: { ETag: '"v3"' } },
      ),
    );
    const { container } = await renderSettings({ group: 'company', rawFetch });
    expect(container.textContent).toContain('No logo yet');
    choose(container, new File(['png'], 'logo.png', { type: 'image/png' }));
    buttonNamed(container, 'Upload logo')?.click();
    await flush();
    const [url, init] = rawFetch.mock.calls[0];
    expect(url).toBe('/api/v1/settings/company/logo');
    expect(init.method).toBe('POST');
    expect(init.body).toBeInstanceOf(FormData);
    expect(/** @type {FormData} */ (init.body).get('logo')).toBeInstanceOf(File);
    const img = /** @type {HTMLImageElement} */ (container.querySelector('img[data-logo-preview]'));
    expect(img.getAttribute('src')).toBe('/api/v1/company/logo?v=logos%2Fabc');
    expect(img.alt).toBe('Company logo');
    expect(document.body.textContent).toContain('Logo updated.');
  });

  it('refuses a file over 5 MB without uploading it', async () => {
    const rawFetch = vi.fn();
    const { container } = await renderSettings({ group: 'company', rawFetch });
    const big = new File(['x'], 'big.png', { type: 'image/png' });
    Object.defineProperty(big, 'size', { value: 5 * 1024 * 1024 + 1 });
    choose(container, big);
    buttonNamed(container, 'Upload logo')?.click();
    await flush();
    expect(rawFetch).not.toHaveBeenCalled();
    expect(container.textContent).toContain('Choose an image of 5 MB or less.');
  });

  it('shows the server message for 422 UPLOAD_INVALID_IMAGE', async () => {
    const rawFetch = vi.fn(async () =>
      Response.json(
        {
          code: 'UPLOAD_INVALID_IMAGE',
          title: 'Upload a JPEG, PNG or WebP image.',
          detail: 'This file is not an image.',
        },
        { status: 422, headers: { 'Content-Type': 'application/problem+json' } },
      ),
    );
    const { container } = await renderSettings({ group: 'company', rawFetch });
    const input = choose(container, new File(['gif'], 'x.png', { type: 'image/png' }));
    buttonNamed(container, 'Upload logo')?.click();
    await flush();
    expect(input.getAttribute('aria-invalid')).toBe('true');
    expect(container.textContent).toContain('This file is not an image.');
  });
});

describe('privacy notice editor', () => {
  beforeEach(() => {
    document.body.replaceChildren();
    history.replaceState(null, '', '/admin/settings/privacy');
  });

  it('shows the current notice and publishes a new version after confirming', async () => {
    const { container, calls } = await renderSettings({
      group: 'privacy',
      handlers: {
        'POST /privacy/notices': (call) => ({
          status: 201,
          body: {
            data: {
              version: 3,
              published_at: '2026-11-30T02:00:00Z',
              body_md: call.body.body_md,
              body_html: '<p>x</p>',
            },
          },
        }),
      },
    });
    const privacy = panel(container, 'privacy');
    expect(field(privacy, 'dpo_name').value).toBe('Data Officer');
    expect(privacy.textContent).toContain('Version 2');
    const textarea = /** @type {HTMLTextAreaElement} */ (privacy.querySelector('textarea[name="body_md"]'));
    expect(textarea.value).toBe('# Notice\n\nWe keep your data safe.');
    typeInto(textarea, '# Notice\n\n<b>New</b> text');
    const preview = /** @type {HTMLElement} */ (privacy.querySelector('[data-notice-preview]'));
    expect(preview.textContent).toBe('# Notice\n\n<b>New</b> text');
    expect(preview.querySelector('b')).toBeNull();

    buttonNamed(privacy, 'Publish new version')?.click();
    await flush();
    const dialog = /** @type {HTMLElement} */ (document.querySelector('app-modal'));
    expect(dialog.textContent).toContain('Everyone will be asked to acknowledge the new notice at their next request.');
    buttonNamed(dialog, 'Publish')?.click();
    await flush();
    const post = calls.find((c) => c.method === 'POST' && c.path === '/privacy/notices');
    expect(post?.body).toEqual({ body_md: '# Notice\n\n<b>New</b> text' });
    expect(privacy.textContent).toContain('Version 3');
    expect(document.body.textContent).toContain('Version 3 of the privacy notice is published.');
  });

  it('does not publish when the confirmation is cancelled', async () => {
    const { container, calls } = await renderSettings({ group: 'privacy' });
    const privacy = panel(container, 'privacy');
    buttonNamed(privacy, 'Publish new version')?.click();
    await flush();
    buttonNamed(/** @type {HTMLElement} */ (document.querySelector('app-modal')), 'Cancel')?.click();
    await flush();
    expect(calls.some((c) => c.path === '/privacy/notices')).toBe(false);
  });

  it('says when no notice is published yet', async () => {
    const { container } = await renderSettings({
      group: 'privacy',
      handlers: { 'GET /privacy/notice': problem('PRIVACY_NOTICE_NOT_PUBLISHED', 'Not published', 404) },
    });
    expect(panel(container, 'privacy').textContent).toContain('No privacy notice has been published yet.');
  });

  it('renders the published notice through renderHtml when one is given', async () => {
    const renderHtml = vi.fn((/** @type {string} */ markup) => {
      const fragment = document.createDocumentFragment();
      const p = document.createElement('p');
      p.className = 'rendered';
      p.textContent = markup.length.toString();
      fragment.append(p);
      return fragment;
    });
    const { container } = await renderSettings({ group: 'privacy', renderHtml });
    expect(renderHtml).toHaveBeenCalledWith('<h1>Notice</h1><p>We keep your data safe.</p>');
    expect(panel(container, 'privacy').querySelector('.rendered')).not.toBeNull();
  });

  it('shows the payroll tab with named other-deduction labels and the weekend rule', async () => {
    const { container } = await renderSettings({ group: 'payroll' });
    const label = field(panel(container, 'payroll'), 'other_deduction_label_1');
    expect(label.value).toBe('Canteen');
    expect(label.closest('app-form-field').getAttribute('label')).toBe('Other deduction 1 name');
    const weekend = field(panel(container, 'payroll'), 'weekend_pay_date');
    expect(Array.from(weekend.options).map((o) => o.textContent)).toEqual([
      'Move to the Friday before',
      'Keep the date',
    ]);
  });
});
