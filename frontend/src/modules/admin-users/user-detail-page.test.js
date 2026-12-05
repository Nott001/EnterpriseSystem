import { beforeEach, describe, expect, it, vi } from 'vitest';
import {
  SAMPLE_ROLES,
  buttonNamed,
  byLabel,
  fakeBackend,
  fakeSession,
  flush,
  problem,
  sampleUser,
  setChecked,
  submit,
  typeInto,
} from '../account/test-support.js';
import { createUserDetailPage } from './user-detail-page.js';

const wait = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

const ID = '01JDTARGET0000000000000001';
const ETAG = `"${ID}:3"`;
const ME = '01JDADMIN00000000000000001';

/**
 * @param {{ permissions?: string[], user?: Record<string, any>, handlers?: Record<string, any>, reloadTo?: (path: string) => void }} [options]
 */
async function renderDetail({
  permissions = ['users.read', 'users.manage'],
  user = {},
  handlers = {},
  reloadTo = vi.fn(),
} = {}) {
  const target = sampleUser({ id: ID, username: 'ben.reyes', display_name: 'Ben Reyes', ...user });
  const backend = fakeBackend({
    [`GET /users/${ID}`]: { body: { data: { ...target, extensions: {} } }, headers: { ETag: ETAG } },
    'GET /roles': { body: { data: SAMPLE_ROLES } },
    ...handlers,
  });
  const session = fakeSession({ permissions, user: { id: ME } });
  const container = document.createElement('div');
  document.body.append(container);
  const page = createUserDetailPage(() => ({ api: backend.api, session, navigate: vi.fn(), reloadTo }));
  await page.render(container, { id: ID });
  await flush();
  return { container, calls: backend.calls, page, reloadTo };
}

/** @param {HTMLElement} root @param {string} name */
const formNamed = (root, name) => /** @type {HTMLFormElement} */ (root.querySelector(`form[data-form="${name}"]`));
const modal = () => /** @type {HTMLElement} */ (document.querySelector('app-modal'));

describe('user detail page', () => {
  beforeEach(() => {
    document.body.replaceChildren();
  });

  it('shows the details card', async () => {
    const { container } = await renderDetail({
      user: { mfa_enrolled: true, locked_until: '2026-11-30T03:00:00Z', roles: [{ code: 'HR', name: 'HR Officer' }] },
    });
    expect(container.querySelector('h1')?.textContent).toContain('Ben Reyes');
    const details = /** @type {HTMLElement} */ (container.querySelector('[data-details]'));
    expect(details.textContent).toContain('Active');
    expect(details.textContent).toContain('HR Officer');
    expect(details.textContent).toContain('On');
    expect(details.textContent).toMatch(/Locked until/);
    expect(details.textContent).toMatch(/Last sign-in/);
  });

  it('saves name and email with If-Match from the ETag', async () => {
    const { container, calls } = await renderDetail({
      handlers: {
        [`PATCH /users/${ID}`]: {
          body: { data: sampleUser({ id: ID, display_name: 'Benjamin Reyes' }) },
          headers: { ETag: `"${ID}:4"` },
        },
      },
    });
    const edit = formNamed(container, 'profile');
    typeInto(byLabel(edit, 'Display name'), 'Benjamin Reyes');
    submit(edit);
    await flush();
    const patch = calls.find((c) => c.method === 'PATCH');
    expect(patch?.headers['If-Match']).toBe(ETAG);
    expect(patch?.body).toEqual({ display_name: 'Benjamin Reyes', email: 'ana@example.test' });
    expect(container.querySelector('h1')?.textContent).toContain('Benjamin Reyes');
  });

  it('shows the reload message on a 412', async () => {
    const { container } = await renderDetail({
      handlers: { [`PATCH /users/${ID}`]: problem('PRECONDITION_FAILED', 'Precondition failed', 412) },
    });
    const edit = formNamed(container, 'profile');
    typeInto(byLabel(edit, 'Display name'), 'Benjamin Reyes');
    submit(edit);
    await flush();
    const alert = /** @type {HTMLElement} */ (edit.querySelector('[data-form-alert]'));
    expect(alert.hidden).toBe(false);
    expect(alert.textContent).toContain('This user was changed by someone else. Reload to see the latest.');
    expect(document.activeElement).toBe(alert);
  });

  it('requires a reason before confirming Disable', async () => {
    const { container, calls } = await renderDetail({
      handlers: {
        [`POST /users/${ID}/disable`]: {
          body: { data: sampleUser({ id: ID, display_name: 'Ben Reyes', status: 'disabled' }) },
        },
      },
    });
    buttonNamed(container, 'Disable')?.click();
    await flush();
    const dialog = modal();
    const reason = /** @type {HTMLTextAreaElement} */ (dialog.querySelector('textarea'));
    buttonNamed(dialog, 'Disable account')?.click();
    await flush();
    expect(calls.some((c) => c.path.endsWith('/disable'))).toBe(false);
    expect(reason.getAttribute('aria-invalid')).toBe('true');
    expect(document.activeElement).toBe(reason);
    expect(dialog.textContent).toContain('Enter a reason.');

    typeInto(reason, 'Left the company');
    buttonNamed(dialog, 'Disable account')?.click();
    await flush();
    const call = calls.find((c) => c.path.endsWith('/disable'));
    expect(call?.body).toEqual({ reason: 'Left the company' });
    expect(document.querySelector('app-modal')).toBeNull();
    expect(container.querySelector('[data-details]')?.textContent).toContain('Disabled');
    expect(buttonNamed(container, 'Enable')).not.toBeNull();
  });

  it('confirms actions without a reason through a confirmation dialog', async () => {
    const { container, calls } = await renderDetail({
      handlers: { [`POST /users/${ID}/revoke-sessions`]: { body: { data: sampleUser({ id: ID }) } } },
    });
    buttonNamed(container, 'Sign out everywhere')?.click();
    await flush();
    buttonNamed(modal(), 'Cancel')?.click();
    await flush();
    expect(calls.some((c) => c.path.endsWith('/revoke-sessions'))).toBe(false);

    buttonNamed(container, 'Sign out everywhere')?.click();
    await flush();
    buttonNamed(modal(), 'Sign out everywhere')?.click();
    await flush();
    expect(calls.find((c) => c.path.endsWith('/revoke-sessions'))?.method).toBe('POST');
  });

  it('shows Unlock only for a locked user and Reset MFA only when enrolled', async () => {
    const plain = await renderDetail();
    expect(buttonNamed(plain.container, 'Unlock')).toBeNull();
    expect(buttonNamed(plain.container, 'Reset MFA')).toBeNull();
    document.body.replaceChildren();
    const locked = await renderDetail({ user: { locked_until: '2026-11-30T03:00:00Z', mfa_enrolled: true } });
    expect(buttonNamed(locked.container, 'Unlock')).not.toBeNull();
    expect(buttonNamed(locked.container, 'Reset MFA')).not.toBeNull();
  });

  it('hides every action and editor for users.read only', async () => {
    const { container } = await renderDetail({ permissions: ['users.read'] });
    expect(formNamed(container, 'profile')).toBeNull();
    expect(formNamed(container, 'roles')).toBeNull();
    for (const label of ['Disable', 'Enable', 'Unlock', 'Reset MFA', 'Force password reset', 'Sign out everywhere']) {
      expect(buttonNamed(container, label)).toBeNull();
    }
    expect(container.querySelector('[data-details]')).not.toBeNull();
  });

  it('saves roles with a reason when a privileged role is added', async () => {
    const { container, calls } = await renderDetail({
      permissions: ['users.read', 'users.manage', 'users.grant_privileged'],
      handlers: {
        [`PUT /users/${ID}/roles`]: {
          body: { data: sampleUser({ id: ID, roles: [{ code: 'AUDITOR', name: 'Auditor' }] }) },
        },
      },
    });
    const roles = formNamed(container, 'roles');
    const box = /** @type {HTMLInputElement} */ (roles.querySelector('input[value="AUDITOR"]'));
    setChecked(box, true);
    const reason = /** @type {HTMLTextAreaElement} */ (roles.querySelector('textarea[name="reason"]'));
    expect(reason.required).toBe(true);
    typeInto(reason, 'Audit season');
    submit(roles);
    await flush();
    const put = calls.find((c) => c.method === 'PUT');
    expect(put?.body).toEqual({ roles: ['AUDITOR', 'EMPLOYEE'], reason: 'Audit season' });
  });

  it('keeps a held privileged role when the editor lacks users.grant_privileged', async () => {
    const { container, calls } = await renderDetail({
      user: { roles: [{ code: 'AUDITOR', name: 'Auditor' }] },
      handlers: { [`PUT /users/${ID}/roles`]: { body: { data: sampleUser({ id: ID }) } } },
    });
    const roles = formNamed(container, 'roles');
    const auditor = /** @type {HTMLInputElement} */ (roles.querySelector('input[value="AUDITOR"]'));
    expect(auditor.checked).toBe(true);
    expect(auditor.disabled).toBe(true);
    setChecked(/** @type {HTMLInputElement} */ (roles.querySelector('input[value="CASHIER"]')), true);
    submit(roles);
    await flush();
    expect(calls.find((c) => c.method === 'PUT')?.body.roles).toEqual(['CASHIER', 'AUDITOR']);
  });

  it('does not offer role or status changes on your own account', async () => {
    const backend = fakeBackend({
      [`GET /users/${ME}`]: {
        body: { data: { ...sampleUser({ id: ME }), extensions: {} } },
        headers: { ETag: '"x:1"' },
      },
      'GET /roles': { body: { data: SAMPLE_ROLES } },
    });
    const container = document.createElement('div');
    document.body.append(container);
    const session = fakeSession({ permissions: ['users.read', 'users.manage'], user: { id: ME } });
    await createUserDetailPage(() => ({ api: backend.api, session, navigate: vi.fn() })).render(container, { id: ME });
    await flush();
    expect(formNamed(container, 'roles')).toBeNull();
    expect(buttonNamed(container, 'Disable')).toBeNull();
    expect(container.textContent).toContain("You can't change your own roles or status.");
  });

  it('renders extensions generically as a title and key/value list', async () => {
    const backend = fakeBackend({
      [`GET /users/${ID}`]: {
        body: {
          data: {
            ...sampleUser({ id: ID }),
            extensions: {
              terminals: { title: 'Terminal assignment', data: { Terminal: 'Front counter', Profile: 'Day' } },
            },
          },
        },
        headers: { ETag: ETAG },
      },
      'GET /roles': { body: { data: SAMPLE_ROLES } },
    });
    const container = document.createElement('div');
    document.body.append(container);
    await createUserDetailPage(() => ({
      api: backend.api,
      session: fakeSession({ permissions: ['users.read'] }),
      navigate: vi.fn(),
    })).render(container, { id: ID });
    await flush();
    const section = /** @type {HTMLElement} */ (container.querySelector('[data-extension="terminals"]'));
    expect(section.querySelector('h2')?.textContent).toBe('Terminal assignment');
    expect(Array.from(section.querySelectorAll('dt')).map((d) => d.textContent)).toEqual(['Terminal', 'Profile']);
    expect(Array.from(section.querySelectorAll('dd')).map((d) => d.textContent)).toEqual(['Front counter', 'Day']);
  });

  it('resets the password to a one-time password and shows it once (ADR 041)', async () => {
    const { container, calls } = await renderDetail({
      handlers: {
        [`POST /users/${ID}/one-time-password`]: {
          body: {
            data: sampleUser({ id: ID, must_change_password: true }),
            meta: { one_time_password: 'tidy-otter-91-lamp' },
          },
        },
      },
    });
    buttonNamed(container, 'Reset with a one-time password')?.click();
    await flush();
    buttonNamed(modal(), 'Reset password')?.click();
    await flush();
    expect(calls.find((c) => c.path.endsWith('/one-time-password'))?.method).toBe('POST');
    const secret = modal();
    expect(secret.getAttribute('heading')).toBe('One-time password');
    expect(secret.textContent).toContain('tidy-otter-91-lamp');
    buttonNamed(secret, 'Done')?.click();
    await flush();
    expect(document.body.textContent).not.toContain('tidy-otter-91-lamp');
    expect(container.querySelector('[data-details]')?.textContent).toMatch(/Must change password\s*Yes/);
  });

  it('links an existing account to an employee with a reason and If-Match (ADR 041)', async () => {
    const { container, calls } = await renderDetail({
      permissions: ['users.read', 'users.manage', 'employees.read_directory'],
      handlers: {
        'GET /employees': {
          body: { data: [{ id: '01JDQ7ZK3N4M6P7R8S9T0V1W2X', employee_no: 'E-0007', display_name: 'Reyes, Ben' }] },
        },
        [`PATCH /users/${ID}`]: {
          body: { data: sampleUser({ id: ID, employee_id: '01JDQ7ZK3N4M6P7R8S9T0V1W2X' }) },
          headers: { ETag: `"${ID}:4"` },
        },
      },
    });
    const form = formNamed(container, 'employee');
    typeInto(/** @type {HTMLInputElement} */ (form.querySelector('input[type="search"]')), 'Reyes');
    await wait(300);
    await flush();
    const select = /** @type {HTMLSelectElement} */ (form.querySelector('select[name="employee_id"]'));
    const results = /** @type {HTMLElement} */ (form.querySelector('[data-picker-results]'));
    expect(results.hidden).toBe(false);
    /** @type {HTMLButtonElement} */ (results.querySelector('[data-employee-id]')).click();
    await flush();
    expect(select.value).toBe('01JDQ7ZK3N4M6P7R8S9T0V1W2X');
    submit(form);
    await flush();
    expect(calls.some((c) => c.method === 'PATCH')).toBe(false);

    typeInto(/** @type {HTMLInputElement} */ (form.querySelector('input[name="link_reason"]')), 'Cashier at T01');
    submit(form);
    await flush();
    const patch = calls.find((c) => c.method === 'PATCH');
    expect(patch?.headers['If-Match']).toBe(ETAG);
    expect(patch?.body).toEqual({ employee_id: '01JDQ7ZK3N4M6P7R8S9T0V1W2X', reason: 'Cashier at T01' });
  });

  it('removes an employee link with a reason', async () => {
    const { container, calls } = await renderDetail({
      permissions: ['users.read', 'users.manage', 'employees.read_directory', 'employees.read'],
      user: { employee_id: '01JDQ7ZK3N4M6P7R8S9T0V1W2X' },
      handlers: {
        'GET /employees/01JDQ7ZK3N4M6P7R8S9T0V1W2X': {
          body: { data: { id: '01JDQ7ZK3N4M6P7R8S9T0V1W2X', employee_no: 'E-0007', display_name: 'Reyes, Ben' } },
        },
        [`PATCH /users/${ID}`]: { body: { data: sampleUser({ id: ID, employee_id: null }) } },
      },
    });
    const form = formNamed(container, 'employee');
    const select = /** @type {HTMLSelectElement} */ (form.querySelector('select[name="employee_id"]'));
    expect(select.selectedOptions[0]?.textContent).toBe('E-0007 · Reyes, Ben');
    select.value = '';
    select.dispatchEvent(new Event('change', { bubbles: true }));
    typeInto(/** @type {HTMLInputElement} */ (form.querySelector('input[name="link_reason"]')), 'Moved to head office');
    submit(form);
    await flush();
    expect(calls.find((c) => c.method === 'PATCH')?.body).toEqual({
      employee_id: null,
      reason: 'Moved to head office',
    });
  });

  it('offers no employee link editor on your own account', async () => {
    const backend = fakeBackend({
      [`GET /users/${ME}`]: {
        body: { data: { ...sampleUser({ id: ME }), extensions: {} } },
        headers: { ETag: '"x:1"' },
      },
      'GET /roles': { body: { data: SAMPLE_ROLES } },
    });
    const container = document.createElement('div');
    document.body.append(container);
    const session = fakeSession({
      permissions: ['users.read', 'users.manage', 'employees.read_directory'],
      user: { id: ME },
    });
    await createUserDetailPage(() => ({ api: backend.api, session, navigate: vi.fn() })).render(container, { id: ME });
    await flush();
    expect(formNamed(container, 'employee')).toBeNull();
  });

  it('starts "view as" from the user page with users.view_as (ADR 041)', async () => {
    const { container, calls, reloadTo } = await renderDetail({
      permissions: ['users.read', 'users.view_as'],
      handlers: { [`POST /users/${ID}/view-as`]: { body: { data: { expires_at: '2026-12-04T10:00:00Z' } } } },
    });
    const button = /** @type {HTMLButtonElement} */ (container.querySelector('[data-view-as]'));
    expect(button.getAttribute('aria-label')).toBe('View as Ben Reyes');
    button.click();
    await flush();
    expect(calls.find((c) => c.path.endsWith('/view-as'))?.method).toBe('POST');
    expect(reloadTo).toHaveBeenCalledWith('/');
  });

  it('shows no "view as" without the permission, for a disabled account or on your own account', async () => {
    const without = await renderDetail();
    expect(without.container.querySelector('[data-view-as]')).toBeNull();
    document.body.replaceChildren();
    const disabled = await renderDetail({ permissions: ['users.read', 'users.view_as'], user: { status: 'disabled' } });
    expect(disabled.container.querySelector('[data-view-as]')).toBeNull();
  });

  it('shows not found when the user does not exist', async () => {
    const backend = fakeBackend({ 'GET /roles': { body: { data: SAMPLE_ROLES } } });
    const container = document.createElement('div');
    document.body.append(container);
    await createUserDetailPage(() => ({
      api: backend.api,
      session: fakeSession({ permissions: ['users.read'] }),
      navigate: vi.fn(),
    })).render(container, { id: 'nope' });
    await flush();
    expect(container.querySelector('h1')?.textContent).toBe('User not found');
  });
});
