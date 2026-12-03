import { beforeEach, describe, expect, it, vi } from 'vitest';
import { createEmployeeListPage } from './employee-list-page.js';
import {
  buttonNamed,
  fakeBackend,
  flush,
  peopleSession,
  problem,
  sampleListItem,
  setChecked,
  typeInto,
} from './test-support.js';

function listBody(rows) {
  return {
    data: rows,
    meta: { page: { number: 1, size: 25, total: rows.length, total_pages: 1 } },
    links: { next: null, prev: null },
  };
}

const DEPARTMENTS = {
  body: { data: [{ id: '01KB0DEP000000000000000001', code: 'OPS', name: 'Operations', active: true }] },
};

async function renderList(permissions, rows = [sampleListItem()], extra = {}) {
  const backend = fakeBackend({
    'GET /employees': { body: listBody(rows) },
    'GET /departments': DEPARTMENTS,
    'GET /positions': {
      body: {
        data: [{ id: '01KB0POS000000000000000001', code: 'CLERK', title: 'Clerk', active: true, department: null }],
      },
    },
    ...extra,
  });
  const raw = vi.fn(
    async () =>
      new Response('employee_no\r\nEMP-2026-0001\r\n', {
        headers: { 'Content-Disposition': 'attachment; filename="employees-20260302T010000Z.csv"' },
      }),
  );
  const container = document.createElement('div');
  document.body.append(container);
  const reloadTo = vi.fn();
  const page = createEmployeeListPage(() => ({ api: backend.api, session: peopleSession(permissions), raw, reloadTo }));
  await page.render(container, {});
  await flush();
  return { container, calls: backend.calls, raw, reloadTo };
}

const lastList = (calls) => calls.filter((c) => c.path === '/employees').at(-1);

describe('employee list page', () => {
  beforeEach(() => {
    document.body.replaceChildren();
    globalThis.URL.createObjectURL = vi.fn(() => 'blob:x');
    globalThis.URL.revokeObjectURL = vi.fn();
  });

  it('lists employees sorted by surname with department, position, status and account columns', async () => {
    const { container, calls } = await renderList(['employees.read'], [sampleListItem({ has_account: true })]);
    expect(lastList(calls)?.query.get('sort')).toBe('surname');
    const headers = Array.from(container.querySelectorAll('th')).map((th) => th.textContent?.trim());
    expect(headers).toEqual(
      expect.arrayContaining(['Employee no.', 'Name', 'Department', 'Position', 'Status', 'Date hired', 'Account']),
    );
    expect(container.textContent).toContain('Dela Cruz, Maria S.');
    expect(container.textContent).toContain('Operations');
  });

  it('offers "view as" for employees with an active account, only to holders of users.view_as', async () => {
    const rows = [sampleListItem({ has_account: true, account_user_id: '01KB0USR000000000000000001' })];
    const plain = await renderList(['employees.read'], rows);
    expect(plain.container.querySelector('[data-view-as]')).toBeNull();

    document.body.replaceChildren();
    const { container, calls, reloadTo } = await renderList(['employees.read', 'users.view_as'], rows, {
      'POST /users/01KB0USR000000000000000001/view-as': { body: { data: {} } },
    });
    const button = /** @type {HTMLButtonElement} */ (container.querySelector('[data-view-as]'));
    expect(button.getAttribute('aria-label')).toBe('View as Dela Cruz, Maria S.');
    button.click();
    await flush();
    expect(calls.some((c) => c.method === 'POST' && c.path === '/users/01KB0USR000000000000000001/view-as')).toBe(true);
    expect(reloadTo).toHaveBeenCalledWith('/');
  });

  it('shows directory-only users the number and name only, without filters or export', async () => {
    const { container } = await renderList(
      ['employees.read_directory'],
      [{ id: '01KB0EMP000000000000000001', employee_no: 'EMP-2026-0001', display_name: 'Dela Cruz, Maria S.' }],
    );
    const headers = Array.from(container.querySelectorAll('th')).map((th) => th.textContent?.trim());
    expect(headers).toEqual(['Employee no.', 'Name']);
    expect(container.querySelector('select[name="department"]')).toBeNull();
    expect(container.querySelector('[data-export]')).toBeNull();
    expect(container.querySelector('app-data-table')?.getAttribute('row-href')).toBeNull();
  });

  it('builds filter[q], filter[status], filter[department] and filter[employment_status] from the controls', async () => {
    const { container, calls } = await renderList(['employees.read']);
    const search = /** @type {HTMLInputElement} */ (container.querySelector('input[type="search"]'));
    typeInto(search, 'dela');
    /** @type {HTMLFormElement} */ (search.form).requestSubmit();
    await flush();
    typeInto(/** @type {HTMLSelectElement} */ (container.querySelector('select[name="status"]')), 'separated');
    await flush();
    typeInto(
      /** @type {HTMLSelectElement} */ (container.querySelector('select[name="department"]')),
      '01KB0DEP000000000000000001',
    );
    await flush();
    typeInto(
      /** @type {HTMLSelectElement} */ (container.querySelector('select[name="employment_status"]')),
      'probationary',
    );
    await flush();
    const q = lastList(calls)?.query;
    expect(q?.get('filter[q]')).toBe('dela');
    expect(q?.get('filter[status]')).toBe('separated');
    expect(q?.get('filter[department]')).toBe('01KB0DEP000000000000000001');
    expect(q?.get('filter[employment_status]')).toBe('probationary');
    expect(q?.get('page[number]')).toBe('1');
  });

  it('offers "Add employee" only with employees.manage', async () => {
    const { container } = await renderList(['employees.read', 'employees.manage']);
    expect(container.querySelector('a[href="/people/employees/new"]')?.textContent).toContain('Add employee');
    document.body.replaceChildren();
    const other = await renderList(['employees.read']);
    expect(other.container.querySelector('a[href="/people/employees/new"]')).toBeNull();
  });

  it('exports the ticked columns with the reason through the export pipeline, hiding sensitive ticks without permission', async () => {
    const { container, calls } = await renderList(['employees.read', 'reports.employees'], [sampleListItem()], {
      'POST /reports/exports': { status: 202, body: { data: { id: '01KB0EXP000000000000000001', status: 'queued' } } },
    });
    buttonNamed(container, 'Export CSV').click();
    await flush();
    const dialog = /** @type {HTMLElement} */ (document.querySelector('app-modal[data-export-dialog]'));
    expect(dialog).not.toBeNull();
    expect(dialog.querySelector('input[value="tin"]')).toBeNull();
    setChecked(/** @type {HTMLInputElement} */ (dialog.querySelector('input[value="city"]')), true);
    buttonNamed(dialog, 'Start export').click();
    await flush();
    expect(calls.some((c) => c.path === '/reports/exports')).toBe(false);
    expect(dialog.textContent).toContain('Enter a reason.');
    typeInto(/** @type {HTMLTextAreaElement} */ (dialog.querySelector('textarea[name="reason"]')), 'Headcount');
    buttonNamed(dialog, 'Start export').click();
    await flush();
    const post = calls.find((c) => c.method === 'POST' && c.path === '/reports/exports');
    expect(post?.body.report).toBe('employees.directory');
    expect(post?.body.format).toBe('csv');
    expect(post?.body.reason).toBe('Headcount');
    expect(post?.body.columns).toContain('city');
    expect(post?.body.columns).toContain('employee_no');
  });

  it('offers sensitive export ticks to a caller who may reveal them', async () => {
    const { container } = await renderList(['employees.read', 'reports.employees', 'employees.read_sensitive']);
    buttonNamed(container, 'Export CSV').click();
    await flush();
    expect(document.querySelector('app-modal[data-export-dialog] input[value="tin"]')).not.toBeNull();
    expect(document.querySelector('app-modal[data-export-dialog] input[value="birthdate"]')).not.toBeNull();
  });

  it('shows the API problem when the list fails', async () => {
    const { container } = await renderList(['employees.read'], [], {
      'GET /employees': problem('INTERNAL', 'Something went wrong', 500),
    });
    expect(container.querySelector('[data-form-alert]')?.hasAttribute('hidden')).toBe(false);
  });

  it('filters by position, city and province from the "More filters" panel', async () => {
    const { container, calls } = await renderList(['employees.read']);
    typeInto(container.querySelector('select[name="position"]'), '01KB0POS000000000000000001');
    await flush();
    typeInto(container.querySelector('input[name="city"]'), 'Pasig');
    typeInto(container.querySelector('input[name="province"]'), 'Metro Manila');
    /** @type {HTMLFormElement} */ (container.querySelector('form[data-more-filters]')).requestSubmit();
    await flush();
    const query = lastList(calls)?.query;
    expect(query?.get('filter[position]')).toBe('01KB0POS000000000000000001');
    expect(query?.get('filter[city]')).toBe('Pasig');
    expect(query?.get('filter[province]')).toBe('Metro Manila');
  });

  it('offers the exact government ID search only to users who may reveal SSS or TIN', async () => {
    const plain = await renderList(['employees.read']);
    expect(plain.container.querySelector('input[name="gov_id"]')).toBeNull();
    document.body.replaceChildren();
    const { container, calls } = await renderList(['employees.read', 'employees.read_pay_ids']);
    typeInto(container.querySelector('input[name="gov_id"]'), '123-456-789');
    /** @type {HTMLFormElement} */ (container.querySelector('form[data-more-filters]')).requestSubmit();
    await flush();
    expect(lastList(calls)?.query.get('filter[gov_id]')).toBe('123-456-789');
  });
});
