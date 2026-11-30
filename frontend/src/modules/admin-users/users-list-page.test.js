import { beforeEach, describe, expect, it } from 'vitest';
import { SAMPLE_ROLES, fakeBackend, fakeSession, flush, sampleUser, typeInto } from '../account/test-support.js';
import { createUsersListPage } from './users-list-page.js';

function listResponse(rows = [sampleUser()]) {
  return {
    body: {
      data: rows,
      meta: { page: { number: 1, size: 25, total: rows.length, total_pages: 1 } },
      links: { next: null, prev: null },
    },
  };
}

async function renderList(permissions = ['users.read']) {
  const backend = fakeBackend({
    'GET /users': listResponse(),
    'GET /roles': { body: { data: SAMPLE_ROLES } },
  });
  const session = fakeSession({ permissions });
  const container = document.createElement('div');
  document.body.append(container);
  const page = createUsersListPage(() => ({ api: backend.api, session }));
  await page.render(container, {});
  await flush();
  return { container, calls: backend.calls, page };
}

/** @param {HTMLElement} container @param {string} name */
const select = (container, name) =>
  /** @type {HTMLSelectElement} */ (container.querySelector(`select[name="${name}"]`));

describe('users list page', () => {
  beforeEach(() => {
    document.body.replaceChildren();
  });

  it('loads the first page sorted by username and lists the users', async () => {
    const { container, calls } = await renderList();
    const first = calls.find((c) => c.path === '/users');
    expect(first?.query.get('page[number]')).toBe('1');
    expect(first?.query.get('sort')).toBe('username');
    expect(container.querySelector('h1')?.textContent).toBe('Users');
    expect(container.querySelector('app-data-table')?.textContent).toContain('ana.cruz');
  });

  it('builds filter[status] and filter[role] from the filters', async () => {
    const { container, calls } = await renderList();
    typeInto(select(container, 'status'), 'disabled');
    await flush();
    typeInto(select(container, 'role'), 'HR');
    await flush();
    const last = calls.filter((c) => c.path === '/users').at(-1);
    expect(last?.url).toContain('filter%5Bstatus%5D=disabled&filter%5Brole%5D=HR');
    expect(last?.query.get('filter[status]')).toBe('disabled');
    expect(last?.query.get('filter[role]')).toBe('HR');
    expect(last?.query.get('page[number]')).toBe('1');
  });

  it('offers every role from GET /roles as a role filter', async () => {
    const { container } = await renderList();
    const options = Array.from(select(container, 'role').options).map((o) => o.value);
    expect(options).toEqual(['', ...SAMPLE_ROLES.map((r) => r.code)]);
  });

  it('sends the search text as q', async () => {
    const { container, calls } = await renderList();
    const search = /** @type {HTMLInputElement} */ (container.querySelector('input[type="search"]'));
    typeInto(search, 'cruz');
    /** @type {HTMLFormElement} */ (search.form).requestSubmit();
    await flush();
    expect(
      calls
        .filter((c) => c.path === '/users')
        .at(-1)
        ?.query.get('q'),
    ).toBe('cruz');
  });

  it('hides the "Create user" link without users.manage', async () => {
    const { container } = await renderList(['users.read']);
    const link = Array.from(container.querySelectorAll('a')).find((a) => a.textContent?.includes('Create user'));
    expect(link).toBeUndefined();
  });

  it('shows the "Create user" link with users.manage', async () => {
    const { container } = await renderList(['users.read', 'users.manage']);
    const link = Array.from(container.querySelectorAll('a')).find((a) => a.textContent?.includes('Create user'));
    expect(link?.getAttribute('href')).toBe('/admin/users/new');
  });

  it('shows roles and status as tags and links rows to the detail page', async () => {
    const { container } = await renderList();
    const table = /** @type {HTMLElement} */ (container.querySelector('app-data-table'));
    expect(table.getAttribute('row-href')).toBe('/admin/users/{id}');
    expect(table.querySelector('.tag')?.textContent).toContain('Employee');
    expect(table.textContent).toContain('Active');
  });

  it('shows an error alert when the list cannot load', async () => {
    const backend = fakeBackend({ 'GET /roles': { body: { data: [] } } });
    const container = document.createElement('div');
    document.body.append(container);
    const page = createUsersListPage(() => ({
      api: backend.api,
      session: fakeSession({ permissions: ['users.read'] }),
    }));
    await page.render(container, {});
    await flush();
    const alert = container.querySelector('[role="alert"]');
    expect(alert?.hidden).toBe(false);
    expect(alert?.textContent).toContain('Not found');
  });
});
