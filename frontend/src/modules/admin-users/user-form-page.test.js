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
import { createUserFormPage } from './user-form-page.js';

const wait = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

/**
 * @param {{ permissions?: string[], create?: any }} [options]
 */
async function renderForm({ permissions = ['users.read', 'users.manage'], create, extra = {} } = {}) {
  const backend = fakeBackend({
    'GET /roles': { body: { data: SAMPLE_ROLES } },
    'POST /users': create ?? { status: 201, body: { data: sampleUser({ id: '01JDNEWUSER000000000000001' }) } },
    ...extra,
  });
  const session = fakeSession({ permissions });
  const navigate = vi.fn();
  const container = document.createElement('div');
  document.body.append(container);
  const page = createUserFormPage(() => ({ api: backend.api, session, navigate }));
  await page.render(container, {});
  await flush();
  return { container, calls: backend.calls, navigate, page };
}

/** @param {HTMLElement} root @param {string} code */
const roleBox = (root, code) =>
  /** @type {HTMLInputElement} */ (root.querySelector(`input[name="roles"][value="${code}"]`));
/** @param {HTMLElement} root */
const form = (root) => /** @type {HTMLFormElement} */ (root.querySelector('form'));
/** @param {HTMLElement} root @param {string} value */
const radio = (root, value) =>
  /** @type {HTMLInputElement} */ (root.querySelector(`input[name="initial_password"][value="${value}"]`));

/** @param {HTMLElement} root */
function fillBasics(root) {
  typeInto(byLabel(root, 'Username'), '  Ben.Reyes ');
  typeInto(byLabel(root, 'Display name'), 'Ben Reyes');
  typeInto(byLabel(root, 'Email'), 'ben@example.test');
  setChecked(roleBox(root, 'HR'), true);
}

describe('create user form', () => {
  beforeEach(() => {
    document.body.replaceChildren();
  });

  it('groups the role checkboxes in a fieldset with a legend', async () => {
    const { container } = await renderForm();
    const fieldset = roleBox(container, 'HR').closest('fieldset');
    expect(fieldset?.querySelector('legend')?.textContent).toContain('Roles');
    expect(container.querySelectorAll('input[name="roles"]')).toHaveLength(SAMPLE_ROLES.length);
  });

  it('reveals a required Reason when PAYROLL_APPROVER is ticked', async () => {
    const { container } = await renderForm({ permissions: ['users.read', 'users.manage', 'users.grant_privileged'] });
    const reason = /** @type {HTMLTextAreaElement} */ (container.querySelector('textarea[name="reason"]'));
    const wrapper = /** @type {HTMLElement} */ (reason.closest('[data-reason]'));
    expect(wrapper.hidden).toBe(true);
    expect(reason.required).toBe(false);

    setChecked(roleBox(container, 'PAYROLL_APPROVER'), true);
    expect(wrapper.hidden).toBe(false);
    expect(reason.required).toBe(true);

    setChecked(roleBox(container, 'PAYROLL_APPROVER'), false);
    expect(wrapper.hidden).toBe(true);
    expect(reason.required).toBe(false);
  });

  it('does not reveal Reason for a non-privileged role', async () => {
    const { container } = await renderForm();
    setChecked(roleBox(container, 'HR'), true);
    const wrapper = /** @type {HTMLElement} */ (container.querySelector('[data-reason]'));
    expect(wrapper.hidden).toBe(true);
  });

  it('disables privileged roles without users.grant_privileged and explains why', async () => {
    const { container } = await renderForm({ permissions: ['users.read', 'users.manage'] });
    for (const role of SAMPLE_ROLES) {
      expect(roleBox(container, role.code).disabled).toBe(role.is_privileged);
    }
    const box = roleBox(container, 'PAYROLL_APPROVER');
    const hintId = (box.getAttribute('aria-describedby') ?? '').split(' ')[0];
    expect(document.getElementById(hintId)?.textContent).toMatch(/privileged/i);
  });

  it('enables privileged roles with users.grant_privileged', async () => {
    const { container } = await renderForm({ permissions: ['users.read', 'users.manage', 'users.grant_privileged'] });
    expect(roleBox(container, 'SUPER_ADMIN').disabled).toBe(false);
  });

  it('defaults to "Send a reset link" and forces "Show a one-time password" when email is empty', async () => {
    const { container } = await renderForm();
    typeInto(byLabel(container, 'Email'), 'ben@example.test');
    expect(radio(container, 'reset_link').checked).toBe(true);
    expect(radio(container, 'reset_link').disabled).toBe(false);

    typeInto(byLabel(container, 'Email'), '   ');
    expect(radio(container, 'generated').checked).toBe(true);
    expect(radio(container, 'reset_link').disabled).toBe(true);

    typeInto(byLabel(container, 'Email'), 'ben@example.test');
    expect(radio(container, 'reset_link').disabled).toBe(false);
  });

  it('starts with an empty email, so only the one-time password is available', async () => {
    const { container } = await renderForm();
    expect(radio(container, 'generated').checked).toBe(true);
    expect(radio(container, 'reset_link').disabled).toBe(true);
  });

  it('posts the account with a lowercased username and goes to the new user', async () => {
    const { container, calls, navigate } = await renderForm();
    fillBasics(container);
    submit(form(container));
    await flush();
    const post = calls.find((c) => c.method === 'POST' && c.path === '/users');
    expect(post?.body).toEqual({
      username: 'ben.reyes',
      display_name: 'Ben Reyes',
      email: 'ben@example.test',
      roles: ['HR'],
      status: 'active',
      must_change_password: true,
      initial_password: 'reset_link',
    });
    expect(navigate).toHaveBeenCalledWith('/admin/users/01JDNEWUSER000000000000001');
  });

  it('sends the reason with a privileged role', async () => {
    const { container, calls } = await renderForm({
      permissions: ['users.read', 'users.manage', 'users.grant_privileged'],
    });
    fillBasics(container);
    setChecked(roleBox(container, 'AUDITOR'), true);
    typeInto(
      /** @type {HTMLTextAreaElement} */ (container.querySelector('textarea[name="reason"]')),
      'Quarterly audit',
    );
    submit(form(container));
    await flush();
    const post = calls.find((c) => c.method === 'POST' && c.path === '/users');
    expect(post?.body.roles).toEqual(['HR', 'AUDITOR']);
    expect(post?.body.reason).toBe('Quarterly audit');
  });

  it('maps a 422 USERNAME_TAKEN to the username field', async () => {
    const { container, navigate } = await renderForm({
      create: problem('USERNAME_TAKEN', 'That username is already taken.'),
    });
    fillBasics(container);
    submit(form(container));
    await flush();
    const username = byLabel(container, 'Username');
    expect(username.getAttribute('aria-invalid')).toBe('true');
    expect(username.closest('.field')?.querySelector('.field__error')?.textContent).toContain(
      'That username is already taken.',
    );
    expect(document.activeElement).toBe(username);
    expect(navigate).not.toHaveBeenCalled();
  });

  it('maps EMAIL_TAKEN to email and ROLE_GRANT_FORBIDDEN to the roles group', async () => {
    const { container } = await renderForm({ create: problem('EMAIL_TAKEN', 'That email is already used.') });
    fillBasics(container);
    submit(form(container));
    await flush();
    expect(byLabel(container, 'Email').getAttribute('aria-invalid')).toBe('true');

    const second = await renderForm({ create: problem('ROLE_GRANT_FORBIDDEN', 'You cannot grant that role.') });
    fillBasics(second.container);
    submit(form(second.container));
    await flush();
    expect(roleBox(second.container, 'HR').getAttribute('aria-invalid')).toBe('true');
    expect(second.container.textContent).toContain('You cannot grant that role.');
  });

  it('maps server field errors from errors{}', async () => {
    const { container } = await renderForm({
      create: problem('VALIDATION', 'Your request has invalid fields.', 422, { display_name: ['Enter a name.'] }),
    });
    fillBasics(container);
    submit(form(container));
    await flush();
    expect(byLabel(container, 'Display name').getAttribute('aria-invalid')).toBe('true');
  });

  it('shows other errors in an alert', async () => {
    const { container } = await renderForm({ create: problem('SERVER_ERROR', 'Something broke.', 500) });
    fillBasics(container);
    submit(form(container));
    await flush();
    const alert = /** @type {HTMLElement} */ (container.querySelector('[data-form-alert]'));
    expect(alert.hidden).toBe(false);
    expect(alert.textContent).toContain('Something broke.');
    expect(document.activeElement).toBe(alert);
  });

  it('shows a generated password once in a modal with Copy, then opens the user', async () => {
    const writeText = vi.fn().mockResolvedValue(undefined);
    Object.defineProperty(navigator, 'clipboard', { value: { writeText }, configurable: true });
    const { container, calls, navigate } = await renderForm({
      create: {
        status: 201,
        body: {
          data: sampleUser({ id: '01JDNEWUSER000000000000002' }),
          meta: { one_time_password: 'tidy-otter-91-lamp' },
        },
      },
    });
    typeInto(byLabel(container, 'Username'), 'ben');
    typeInto(byLabel(container, 'Display name'), 'Ben Reyes');
    submit(form(container));
    await flush();
    expect(calls.find((c) => c.method === 'POST')?.body.initial_password).toBe('generated');
    expect(calls.find((c) => c.method === 'POST')?.body).not.toHaveProperty('email');

    const modal = /** @type {HTMLElement} */ (document.querySelector('app-modal'));
    expect(modal.textContent).toContain('tidy-otter-91-lamp');
    expect(modal.textContent).toMatch(/only time/i);
    buttonNamed(modal, 'Copy')?.click();
    await flush();
    expect(writeText).toHaveBeenCalledWith('tidy-otter-91-lamp');
    expect(navigate).not.toHaveBeenCalled();

    buttonNamed(modal, 'Done')?.click();
    await flush();
    expect(document.querySelector('app-modal')).toBeNull();
    expect(navigate).toHaveBeenCalledWith('/admin/users/01JDNEWUSER000000000000002');
  });
});

describe('employee picker on the create user form', () => {
  const EMP = '01KB0EMP000000000000000001';
  const LIST = {
    'GET /employees': {
      body: {
        data: [{ id: EMP, employee_no: 'EMP-2026-0001', display_name: 'Dela Cruz, Maria S.' }],
        meta: { page: { number: 1, size: 10, total: 1, total_pages: 1 } },
      },
    },
  };

  beforeEach(() => {
    document.body.replaceChildren();
    history.replaceState(null, '', '/admin/users/new');
  });

  it('is hidden without employees.read_directory', async () => {
    const { container } = await renderForm();
    expect(container.querySelector('[data-employee-picker]')).toBeNull();
  });

  it('searches active employees by name or number and sends the chosen employee_id', async () => {
    const { container, calls } = await renderForm({
      permissions: ['users.read', 'users.manage', 'employees.read_directory'],
      extra: LIST,
    });
    const picker = /** @type {HTMLElement} */ (container.querySelector('[data-employee-picker]'));
    typeInto(/** @type {HTMLInputElement} */ (picker.querySelector('input[type="search"]')), 'd');
    await wait(300);
    await flush();
    const search = calls.find((c) => c.path === '/employees');
    expect(search?.query.get('filter[q]')).toBe('d');
    expect(search?.query.get('filter[status]')).toBe('active');
    const select = /** @type {HTMLSelectElement} */ (picker.querySelector('select[name="employee_id"]'));
    expect(Array.from(select.options).map((o) => o.textContent?.trim())).toEqual([
      'No employee',
      'EMP-2026-0001 · Dela Cruz, Maria S.',
    ]);
    const results = /** @type {HTMLElement} */ (picker.querySelector('[data-picker-results]'));
    expect(results.hidden).toBe(false);
    expect(results.textContent).toContain('Dela Cruz, Maria S.');
    expect(results.textContent).toContain('EMP-2026-0001');
    /** @type {HTMLButtonElement} */ (results.querySelector('[data-employee-id]')).click();
    await flush();
    expect(select.value).toBe(EMP);
    const reasonBox = /** @type {HTMLElement} */ (picker.querySelector('[data-link-reason]'));
    expect(reasonBox.hidden).toBe(false);
    fillBasics(container);
    submit(form(container));
    await flush();
    expect(calls.find((c) => c.method === 'POST')).toBeUndefined();
    expect(picker.querySelector('input[name="link_reason"]')?.getAttribute('aria-invalid')).toBe('true');

    typeInto(/** @type {HTMLInputElement} */ (picker.querySelector('input[name="link_reason"]')), 'New cashier');
    submit(form(container));
    await flush();
    expect(calls.find((c) => c.method === 'POST')?.body).toMatchObject({ employee_id: EMP, reason: 'New cashier' });
  });

  it('hides the link reason until an employee is chosen', async () => {
    const { container } = await renderForm({
      permissions: ['users.read', 'users.manage', 'employees.read_directory'],
    });
    expect(/** @type {HTMLElement} */ (container.querySelector('[data-link-reason]')).hidden).toBe(true);
  });

  it('leaves employee_id out when no employee is chosen', async () => {
    const { container, calls } = await renderForm({
      permissions: ['users.read', 'users.manage', 'employees.read_directory'],
    });
    fillBasics(container);
    submit(form(container));
    await flush();
    expect(calls.find((c) => c.method === 'POST')?.body).not.toHaveProperty('employee_id');
  });

  it('is prefilled from ?employee= when coming from a profile', async () => {
    history.replaceState(null, '', `/admin/users/new?employee=${EMP}`);
    const { container } = await renderForm({
      permissions: ['users.read', 'users.manage', 'employees.read_directory', 'employees.read'],
      extra: {
        [`GET /employees/${EMP}`]: {
          body: { data: { id: EMP, employee_no: 'EMP-2026-0001', display_name: 'Dela Cruz, Maria S.' } },
        },
      },
    });
    const select = /** @type {HTMLSelectElement} */ (container.querySelector('select[name="employee_id"]'));
    expect(select.value).toBe(EMP);
    expect(select.selectedOptions[0].textContent).toContain('EMP-2026-0001');
    expect(/** @type {HTMLElement} */ (container.querySelector('[data-link-reason]')).hidden).toBe(false);
  });

  it('shows EMPLOYEE_ALREADY_LINKED next to the picker', async () => {
    const { container } = await renderForm({
      permissions: ['users.read', 'users.manage', 'employees.read_directory'],
      create: problem('EMPLOYEE_ALREADY_LINKED', 'This employee already has a user account.', 409, {
        employee_id: ['This employee already has a user account.'],
      }),
    });
    fillBasics(container);
    submit(form(container));
    await flush();
    expect(container.querySelector('select[name="employee_id"]')?.getAttribute('aria-invalid')).toBe('true');
  });
});
