import { beforeEach, describe, expect, it, vi } from 'vitest';
import { createDiscountsPage } from './discounts-page.js';
import { createProductsPage } from './products-page.js';
import { createProfilesPage } from './profiles-page.js';
import { registerPosAdmin, terminalsSection } from './register.js';
import { createTerminalsPage } from './terminals-page.js';
import { createTerminalPreviewPage } from './terminal-preview-page.js';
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
  const navigate = vi.fn();
  const container = document.createElement('div');
  document.body.append(container);
  await factory(() => ({ api: backend.api, session, navigate })).render(container, params);
  await flush();
  return { container, calls: backend.calls, navigate };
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

  it('opens a read-only terminal preview without starting a cashier view', async () => {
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
    const { container, calls, navigate } = await render(
      createTerminalsPage,
      { 'GET /catalog/terminals': { body: { data: [terminal] } } },
      posSession(['catalog.read', 'users.view_as']),
    );

    container.querySelector('[data-action="preview"]').click();
    await flush();

    expect(navigate).toHaveBeenCalledWith(`/pos-admin/terminals/${terminal.id}/preview`);
    expect(calls.some((c) => c.path.includes('/view-as'))).toBe(false);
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

describe('terminal preview page', () => {
  beforeEach(() => document.body.replaceChildren());

  const terminal = {
    id: '01KB0TE0000000000000000001',
    code: 'T01',
    name: 'Front',
    location: 'Main entrance',
    active: true,
    profiles: [
      {
        id: '01KB0PR0000000000000000001',
        name: 'Food',
        status: 'active',
        is_default: true,
        published_version: 2,
      },
      {
        id: '01KB0PR0000000000000000002',
        name: 'Books',
        status: 'active',
        is_default: false,
        published_version: 1,
      },
    ],
  };

  /** @param {string} name @param {number} price @param {string} color */
  function version(name, price, color) {
    return {
      data: {
        published_at: '2026-12-01T00:00:00Z',
        snapshot: {
          profile: { theme_color: color, has_logo: false, attribute_schema: [] },
          pages: [
            {
              id: `01KB0PG000000000000000000${name === 'Food' ? '1' : '2'}`,
              name: 'Main',
              layout: { columns: 2 },
              items: [
                {
                  product_id: `01KB0PD000000000000000000${name === 'Food' ? '1' : '2'}`,
                  name,
                  type: 'item',
                  price_centavos: price,
                  has_image: false,
                  active: true,
                  tile_color: null,
                  attributes: null,
                },
              ],
            },
          ],
        },
      },
    };
  }

  it('shows published layouts read-only with catalog.read, without POS context or view-as', async () => {
    const { container, calls } = await render(
      createTerminalPreviewPage,
      {
        'GET /catalog/terminals/01KB0TE0000000000000000001': { body: { data: terminal } },
        'GET /catalog/profiles/01KB0PR0000000000000000001/versions/2': { body: version('Burger', 11_200, '#1F4E79') },
        'GET /catalog/profiles/01KB0PR0000000000000000002/versions/1': { body: version('Notebook', 4_500, '#7A1F2B') },
      },
      AUDITOR,
      { id: terminal.id },
    );

    expect(calls.map((c) => c.path)).toEqual([
      '/catalog/terminals/01KB0TE0000000000000000001',
      '/catalog/profiles/01KB0PR0000000000000000001/versions/2',
      '/catalog/profiles/01KB0PR0000000000000000002/versions/1',
    ]);
    expect(container.textContent).toContain('Preview T01');
    expect(container.textContent).toContain('Main entrance');
    expect(container.textContent).toContain('Food');
    expect(container.textContent).toContain('Burger');
    expect(container.textContent).toContain('Version 2');
    expect(container.textContent).not.toContain('Cashier view');
    expect(calls.some((c) => c.path.startsWith('/pos/'))).toBe(false);
    const preview = /** @type {HTMLElement} */ (container.querySelector('[data-preview]'));
    expect(preview.style.getPropertyValue('--pos-theme')).toBe('#1F4E79');

    typeInto(
      /** @type {HTMLSelectElement} */ (container.querySelector('[data-profile]')),
      '01KB0PR0000000000000000002',
    );
    await flush();
    expect(container.textContent).toContain('Notebook');
    expect(preview.style.getPropertyValue('--pos-theme')).toBe('#7A1F2B');
  });

  it('explains when a terminal has no published layout', async () => {
    const { container } = await render(
      createTerminalPreviewPage,
      {
        'GET /catalog/terminals/01KB0TE0000000000000000001': {
          body: { data: { ...terminal, profiles: [{ ...terminal.profiles[0], published_version: null }] } },
        },
      },
      AUDITOR,
      { id: terminal.id },
    );
    expect(container.textContent).toContain('no published layout yet');
    expect(container.querySelector('[data-preview]')).toBeNull();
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
