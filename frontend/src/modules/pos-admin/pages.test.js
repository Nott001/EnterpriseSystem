import { beforeEach, describe, expect, it, vi } from 'vitest';
import { createDiscountsPage } from './discounts-page.js';
import { createProductsPage } from './products-page.js';
import { createProfilesPage } from './profiles-page.js';
import { registerPosAdmin, terminalsSection } from './register.js';
import { createTerminalsPage } from './terminals-page.js';
import { parsePercent, percentText, tileFromPlacement } from './shared.js';
import { navRegistry } from '../../core/nav-registry.js';
import {
  ADMIN,
  AUDITOR,
  buttonNamed,
  fakeBackend,
  flush,
  posSession,
  sampleProfile,
  typeInto,
} from './test-support.js';

async function render(factory, handlers, session = ADMIN, params = {}) {
  const backend = fakeBackend(handlers);
  const reloadTo = vi.fn();
  const container = document.createElement('div');
  document.body.append(container);
  await factory(() => ({ api: backend.api, session, reloadTo })).render(container, params);
  await flush();
  return { container, calls: backend.calls, reloadTo };
}

describe('profiles page', () => {
  beforeEach(() => document.body.replaceChildren());

  it('lists layouts with their status and links to the builder; New layout needs catalog.manage', async () => {
    const { container, calls } = await render(createProfilesPage, {
      'GET /catalog/profiles': { body: { data: [sampleProfile({ has_unpublished_changes: true })] } },
    });
    expect(calls[0].query.get('filter[status]')).toBe('active');
    expect(container.textContent).toContain('Version 1');
    expect(container.textContent).toContain('Unpublished changes');
    expect(container.querySelector('a[href="/pos-admin/profiles/01KB0PR0000000000000000001"]')).not.toBeNull();
    expect(buttonNamed(container, 'New layout')).not.toBeNull();

    const read = await render(createProfilesPage, { 'GET /catalog/profiles': { body: { data: [] } } }, AUDITOR);
    expect(buttonNamed(read.container, 'New layout')).toBeNull();
  });
});

describe('discounts page', () => {
  beforeEach(() => document.body.replaceChildren());

  it('edits a rate with If-Match and sends only what changed', async () => {
    const row = {
      id: '01KB0DT0000000000000000001',
      code: 'SENIOR',
      name: 'Senior citizen',
      kind: 'percent_line',
      rate_ppm: 300000,
      requires_reference: false,
      active: true,
      profile_count: 2,
      etag: '"d1"',
    };
    const { container, calls } = await render(createDiscountsPage, {
      'GET /catalog/discount-types': { body: { data: [row] } },
      [`PATCH /catalog/discount-types/${row.id}`]: { body: { data: { ...row, rate_ppm: 250000 } } },
    });
    expect(container.textContent).toContain('30%');
    container.querySelector('[data-edit]').click();
    await flush();
    const dialog = document.querySelector('app-modal');
    expect(dialog.textContent).toContain('published again');
    typeInto(dialog.querySelector('[name="rate_ppm"]'), '25');
    buttonNamed(dialog, 'Save').click();
    await flush();

    const patch = calls.find((c) => c.method === 'PATCH');
    expect(patch.body).toEqual({ rate_ppm: 250000 });
    expect(patch.headers['If-Match']).toBe('"d1"');
  });
});

describe('terminals page', () => {
  beforeEach(() => document.body.replaceChildren());

  it('opens the register as an assigned cashier in a read-only view', async () => {
    const terminal = {
      id: '01KB0TE0000000000000000001',
      code: 'T01',
      name: 'Front',
      location: null,
      active: true,
      profiles: [],
      users: [{ id: '01KB0US0000000000000000001', display_name: 'Cara Cashier' }],
      etag: '"t1"',
    };
    const { container, calls, reloadTo } = await render(
      createTerminalsPage,
      {
        'GET /catalog/terminals': { body: { data: [terminal] } },
        'POST /users/01KB0US0000000000000000001/view-as': { body: { data: {} } },
      },
      posSession(['catalog.read', 'catalog.manage', 'users.view_as']),
    );

    container.querySelector('[data-action="view-as"]').click();
    await flush();
    const dialog = document.querySelector('app-modal');
    expect(dialog.textContent).toContain('Cara Cashier');
    /** @type {HTMLInputElement} */ (dialog.querySelector('input[name="user"]')).checked = true;
    buttonNamed(dialog, 'Open cashier view').click();
    await flush();

    expect(calls.find((c) => c.method === 'POST')?.path).toBe('/users/01KB0US0000000000000000001/view-as');
    expect(reloadTo).toHaveBeenCalledWith(`/pos?terminal=${terminal.id}`);
  });

  it('assigns profiles with exactly one default', async () => {
    const terminal = {
      id: '01KB0TE0000000000000000001',
      code: 'T01',
      name: 'Front',
      location: null,
      active: true,
      profiles: [],
      users: [],
      etag: '"t1"',
    };
    const { container, calls } = await render(createTerminalsPage, {
      'GET /catalog/terminals': { body: { data: [terminal] } },
      'GET /catalog/profiles': {
        body: { data: [sampleProfile(), sampleProfile({ id: '01KB0PR0000000000000000002', name: 'Books' })] },
      },
      [`PUT /catalog/terminals/${terminal.id}/profiles`]: { body: { data: terminal } },
    });
    container.querySelector('[data-action="profiles"]').click();
    await flush();
    const dialog = document.querySelector('app-modal');
    const boxes = dialog.querySelectorAll('input[name="profile"]');
    boxes[0].checked = true;
    boxes[1].checked = true;
    buttonNamed(dialog, 'Save').click();
    await flush();
    expect(dialog.querySelector('[data-dialog-alert]').textContent).toContain('default');

    dialog.querySelectorAll('input[name="default"]')[1].checked = true;
    buttonNamed(dialog, 'Save').click();
    await flush();
    expect(calls.find((c) => c.method === 'PUT').body).toEqual({
      profiles: [
        { profile_id: '01KB0PR0000000000000000001', is_default: false },
        { profile_id: '01KB0PR0000000000000000002', is_default: true },
      ],
    });
  });
});

describe('products page', () => {
  beforeEach(() => document.body.replaceChildren());

  it('searches by name or SKU and filters by type', async () => {
    const { container, calls } = await render(createProductsPage, {
      'GET /catalog/products': {
        body: {
          data: [
            {
              id: 'P1',
              name: 'Pasta Meal',
              sku: 'PASTA',
              type: 'item',
              base_price_centavos: 9800,
              active: true,
              has_image: false,
            },
          ],
          meta: { page: { total: 1 } },
        },
      },
      'GET /catalog/profiles': { body: { data: [] } },
    });
    expect(container.textContent).toContain('₱98.00');
    typeInto(container.querySelector('#products-search'), 'pas');
    container.querySelector('[data-search]').dispatchEvent(new Event('submit', { cancelable: true }));
    typeInto(container.querySelector('#products-type'), 'bundle');
    await flush();
    const last = calls.filter((c) => c.path === '/catalog/products').at(-1);
    expect(last.query.get('q')).toBe('pas');
    expect(last.query.get('filter[type]')).toBe('bundle');
  });
});

describe('POS admin wiring', () => {
  it('registers the POS admin nav group for catalog.read and renders the terminals account section', () => {
    registerPosAdmin();
    const groups = navRegistry.groups({ hasPermission: (c) => c === 'catalog.read' });
    expect(groups.find((g) => g.group === 'POS admin').items.map((i) => i.label)).toEqual([
      'Layouts',
      'Products',
      'Discounts',
      'Terminals',
    ]);

    const host = document.createElement('div');
    host.append(
      terminalsSection({ terminals: [{ id: 'T', code: 'T01', name: 'Front', active: true, profiles: ['Food'] }] }),
    );
    expect(host.textContent).toContain('T01');
    expect(host.textContent).toContain('Food');
    expect(host.querySelector('a').getAttribute('href')).toBe('/pos-admin/terminals');
    host.replaceChildren(terminalsSection({ terminals: [] }));
    expect(host.textContent).toContain('not assigned');
  });

  it('formats and parses rates and maps placements to tiles', () => {
    expect(percentText(300000)).toBe('30%');
    expect(percentText(125000)).toBe('12.5%');
    expect(parsePercent('12.5')).toBe(125000);
    expect(parsePercent('101')).toBeNull();
    const tile = tileFromPlacement(sampleProfile().pages[0].items[1], sampleProfile().attribute_schema);
    expect(tile).toMatchObject({
      name: 'Pasta Meal',
      priceCentavos: 9500,
      color: '#1F4E79',
      captions: ['Chef Ana'],
      disabled: false,
    });
  });
});
