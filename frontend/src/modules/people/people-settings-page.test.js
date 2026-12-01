import { beforeEach, describe, expect, it } from 'vitest';
import { createPeopleSettingsPage } from './people-settings-page.js';
import { buttonNamed, fakeBackend, flush, peopleSession, problem, typeInto } from './test-support.js';

const DEP = {
  id: '01KB0DEP000000000000000001',
  code: 'OPS',
  name: 'Operations',
  active: true,
  employee_count: 3,
  etag: '"d1"',
};
const POS = {
  id: '01KB0POS000000000000000001',
  code: 'CLERK',
  title: 'Clerk',
  active: true,
  employee_count: 0,
  department: { id: DEP.id, code: 'OPS', name: 'Operations' },
  etag: '"p1"',
};

async function renderSettings(handlers = {}) {
  const backend = fakeBackend({
    'GET /departments': { body: { data: [DEP] } },
    'GET /positions': { body: { data: [POS] } },
    ...handlers,
  });
  const container = document.createElement('div');
  document.body.append(container);
  const page = createPeopleSettingsPage(() => ({
    api: backend.api,
    session: peopleSession(['employees.read', 'employees.manage']),
  }));
  await page.render(container, {});
  await flush();
  return { container, calls: backend.calls };
}

/** @param {HTMLElement} root @param {string} name */
const section = (root, name) => /** @type {HTMLElement} */ (root.querySelector(`[data-section="${name}"]`));
const dialog = () => /** @type {HTMLElement} */ (document.querySelector('app-modal[data-unit-dialog]'));

describe('departments and positions page', () => {
  beforeEach(() => document.body.replaceChildren());

  it('lists departments and positions with their employee counts and status', async () => {
    const { container } = await renderSettings();
    expect(section(container, 'departments').textContent).toContain('Operations');
    expect(section(container, 'departments').textContent).toContain('3');
    expect(section(container, 'positions').textContent).toContain('Clerk');
    expect(section(container, 'positions').textContent).toContain('Operations');
  });

  it('adds a department with an upper-case code', async () => {
    const created = { ...DEP, id: '01KB0DEP000000000000000002', code: 'FIN', name: 'Finance', employee_count: 0 };
    const { container, calls } = await renderSettings({
      'POST /departments': { status: 201, body: { data: created } },
    });
    buttonNamed(section(container, 'departments'), 'Add department')?.click();
    await flush();
    typeInto(/** @type {HTMLInputElement} */ (dialog().querySelector('input[name="code"]')), 'fin');
    typeInto(/** @type {HTMLInputElement} */ (dialog().querySelector('input[name="name"]')), 'Finance');
    buttonNamed(dialog(), 'Save')?.click();
    await flush();
    expect(calls.find((c) => c.method === 'POST')?.body).toEqual({ code: 'FIN', name: 'Finance' });
    expect(section(container, 'departments').textContent).toContain('Finance');
  });

  it('shows a duplicate code next to the code field', async () => {
    const { container } = await renderSettings({
      'POST /departments': problem('VALIDATION_FAILED', '1 field needs attention.', 422, {
        code: ['This code is already used.'],
      }),
    });
    buttonNamed(section(container, 'departments'), 'Add department')?.click();
    await flush();
    typeInto(/** @type {HTMLInputElement} */ (dialog().querySelector('input[name="code"]')), 'OPS');
    typeInto(/** @type {HTMLInputElement} */ (dialog().querySelector('input[name="name"]')), 'Ops again');
    buttonNamed(dialog(), 'Save')?.click();
    await flush();
    expect(dialog().textContent).toContain('This code is already used.');
  });

  it('renames a department with If-Match and no code', async () => {
    const { container, calls } = await renderSettings({
      [`PATCH /departments/${DEP.id}`]: { body: { data: { ...DEP, name: 'Store operations', etag: '"d2"' } } },
    });
    /** @type {HTMLButtonElement} */ (section(container, 'departments').querySelector('button[data-edit]')).click();
    await flush();
    expect(/** @type {HTMLInputElement} */ (dialog().querySelector('input[name="code"]')).disabled).toBe(true);
    typeInto(/** @type {HTMLInputElement} */ (dialog().querySelector('input[name="name"]')), 'Store operations');
    buttonNamed(dialog(), 'Save')?.click();
    await flush();
    const patch = calls.find((c) => c.method === 'PATCH');
    expect(patch?.headers['If-Match']).toBe('"d1"');
    expect(patch?.body).toEqual({ name: 'Store operations' });
  });

  it('deactivates a position after confirming, then offers Activate', async () => {
    const { container, calls } = await renderSettings({
      [`PATCH /positions/${POS.id}`]: { body: { data: { ...POS, active: false, etag: '"p2"' } } },
    });
    /** @type {HTMLButtonElement} */ (section(container, 'positions').querySelector('button[data-toggle]')).click();
    await flush();
    buttonNamed(/** @type {HTMLElement} */ (document.querySelector('app-modal')), 'Deactivate')?.click();
    await flush();
    expect(calls.find((c) => c.method === 'PATCH')?.body).toEqual({ active: false });
    expect(section(container, 'positions').querySelector('button[data-toggle]')?.textContent).toContain('Activate');
  });

  it('sets a position department from the active departments, or none', async () => {
    const { container, calls } = await renderSettings({
      'POST /positions': {
        status: 201,
        body: { data: { ...POS, id: '01KB0POS000000000000000002', code: 'CASH', title: 'Cashier', department: null } },
      },
    });
    buttonNamed(section(container, 'positions'), 'Add position')?.click();
    await flush();
    const select = /** @type {HTMLSelectElement} */ (dialog().querySelector('select[name="department_id"]'));
    expect(Array.from(select.options).map((o) => o.textContent)).toEqual(['Any department', 'Operations']);
    typeInto(/** @type {HTMLInputElement} */ (dialog().querySelector('input[name="code"]')), 'CASH');
    typeInto(/** @type {HTMLInputElement} */ (dialog().querySelector('input[name="title"]')), 'Cashier');
    buttonNamed(dialog(), 'Save')?.click();
    await flush();
    expect(calls.find((c) => c.method === 'POST')?.body).toEqual({
      code: 'CASH',
      title: 'Cashier',
      department_id: null,
    });
  });
});
