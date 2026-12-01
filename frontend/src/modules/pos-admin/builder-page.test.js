import { beforeEach, describe, expect, it } from 'vitest';
import { contrastWithWhite, createBuilderPage, describePath } from './builder-page.js';
import {
  ADMIN,
  AUDITOR,
  buttonNamed,
  fakeBackend,
  flush,
  problem,
  sampleProfile,
  submit,
  typeInto,
} from './test-support.js';

const PROFILE = sampleProfile();

async function renderBuilder(session = ADMIN, extra = {}) {
  const backend = fakeBackend({
    [`GET /catalog/profiles/${PROFILE.id}`]: { body: { data: structuredClone(PROFILE) } },
    'GET /catalog/discount-types': {
      body: {
        data: [
          { id: '01KB0DT0000000000000000001', code: 'SENIOR', name: 'Senior citizen', rate_ppm: 300000, active: true },
        ],
      },
    },
    [`GET /catalog/profiles/${PROFILE.id}/versions`]: {
      body: {
        data: [
          {
            version: 1,
            published_at: '2026-12-01T01:00:00.000Z',
            published_by: { id: 'x', display_name: 'Ana Cruz' },
            note: 'Opening',
            snapshot_hash: 'h',
          },
        ],
      },
    },
    ...extra,
  });
  const container = document.createElement('div');
  document.body.append(container);
  const page = createBuilderPage(() => ({ api: backend.api, session }));
  await page.render(container, { id: PROFILE.id });
  await flush();
  return { container, calls: backend.calls };
}

describe('builder page', () => {
  beforeEach(() => document.body.replaceChildren());

  it('shows subpages, placements and a preview built with the shared tile grid', async () => {
    const { container } = await renderBuilder();

    expect(container.querySelector('h1').textContent).toBe('Food');
    expect(Array.from(container.querySelectorAll('[data-select-page]')).map((b) => b.textContent.trim())).toEqual([
      'Meals',
      'Drinks',
    ]);
    expect(container.querySelector('[data-items]').textContent).toContain('₱95.00 (library ₱98.00)');
    const grid = container.querySelector('pos-tile-grid');
    expect(grid.querySelectorAll('button.pos-tile')).toHaveLength(2);
    expect(grid.querySelector('.pos-tile__caption').textContent).toBe('Chef Ana');
    expect(container.querySelector('[data-preview]').style.getPropertyValue('--pos-theme')).toBe('#B3261E');
    expect(container.querySelector('[data-versions]').textContent).toContain('Version 1');
  });

  it('reorders placements from the keyboard and saves them with the page ETag', async () => {
    const saved = { ...structuredClone(PROFILE.pages[0]), etag: '"page1b"' };
    saved.items.reverse();
    const { container, calls } = await renderBuilder(ADMIN, {
      [`PUT /catalog/pages/${PROFILE.pages[0].id}/items`]: {
        body: { data: saved, meta: { profile_etag: '"profile2"' } },
      },
    });
    const handle = container.querySelector('[data-items] [data-handle]');
    handle.focus();
    handle.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowDown', bubbles: true }));
    await flush();

    const put = calls.find((c) => c.method === 'PUT');
    expect(put.headers['If-Match']).toBe('"page1"');
    expect(put.body.items.map((i) => i.product_id)).toEqual([
      PROFILE.pages[0].items[1].product.id,
      PROFILE.pages[0].items[0].product.id,
    ]);
    expect(put.body.items[0]).toMatchObject({
      price_override_centavos: 9500,
      tile_color: '#1F4E79',
      attributes: { author: 'Chef Ana' },
    });
  });

  it('lists publish problems with readable paths and focuses them', async () => {
    const { container } = await renderBuilder(ADMIN, {
      [`POST /catalog/profiles/${PROFILE.id}/validate`]: {
        body: {
          data: {
            valid: false,
            problems: [{ path: 'pages.0.items.1.attributes.author', message: 'Author is required.' }],
          },
        },
      },
    });
    buttonNamed(container, 'Validate').click();
    await flush();

    const card = container.querySelector('[data-problems]');
    expect(card.hidden).toBe(false);
    expect(card.textContent).toContain('Subpage Meals, item 2 (Pasta Meal), Author');
    expect(document.activeElement).toBe(card);
  });

  it('publishes with a note and the draft ETag', async () => {
    const { container, calls } = await renderBuilder(ADMIN, {
      [`POST /catalog/profiles/${PROFILE.id}/validate`]: { body: { data: { valid: true, problems: [] } } },
      [`POST /catalog/profiles/${PROFILE.id}/publish`]: { status: 201, body: { data: { version: 2, note: 'Lunch' } } },
    });
    buttonNamed(container, 'Publish').click();
    await flush();
    const dialog = document.querySelector('app-modal');
    expect(dialog.getAttribute('heading')).toBe('Publish version 2');
    typeInto(dialog.querySelector('[name="note"]'), 'Lunch');
    buttonNamed(dialog, 'Publish').click();
    await flush();

    const post = calls.find((c) => c.path.endsWith('/publish'));
    expect(post.body).toEqual({ note: 'Lunch' });
    expect(post.headers['If-Match']).toBe('"profile1"');
  });

  it('refuses a theme colour white text cannot read before calling the server', async () => {
    const { container, calls } = await renderBuilder();
    const form = container.querySelector('[data-settings-form]');
    typeInto(form.querySelector('[name="theme_color"]'), '#FFD700');
    submit(form);
    await flush();

    expect(form.querySelector('[name="theme_color"]').closest('app-form-field').getAttribute('error')).toContain(
      '4.5:1',
    );
    expect(calls.some((c) => c.method === 'PATCH')).toBe(false);
  });

  it('shows server field errors from the settings form', async () => {
    const { container } = await renderBuilder(ADMIN, {
      [`PATCH /catalog/profiles/${PROFILE.id}`]: problem('VALIDATION_FAILED', 'Invalid', 422, {
        'attribute_schema.0.key': ['Use lowercase letters.'],
      }),
    });
    const form = container.querySelector('[data-settings-form]');
    submit(form);
    await flush();
    expect(form.querySelector('[name="attribute_schema.0.key"]').closest('app-form-field').getAttribute('error')).toBe(
      'Use lowercase letters.',
    );
  });

  it('opens read-only for an auditor', async () => {
    const { container } = await renderBuilder(AUDITOR);
    expect(buttonNamed(container, 'Publish')).toBeNull();
    expect(container.querySelector('[data-items] [data-handle]')).toBeNull();
    expect(container.querySelector('[data-add-page]').hidden).toBe(true);
    expect(container.querySelector('[data-settings-form] [name="name"]').disabled).toBe(true);
    expect(container.textContent).toContain('Read only');
    expect(container.querySelector('[data-restore]')).toBeNull();
  });
});

describe('builder helpers', () => {
  it('computes contrast against white like the server', () => {
    expect(contrastWithWhite('#1F4E79')).toBeCloseTo(8.66, 1);
    expect(contrastWithWhite('#2261FA')).toBeGreaterThan(4.5);
    expect(contrastWithWhite('#FFD700')).toBeLessThan(4.5);
    expect(contrastWithWhite('red')).toBe(0);
  });

  it('describes problem paths in words', () => {
    expect(describePath('pages', PROFILE)).toBe('Subpages');
    expect(describePath('pages.0.items.0.modifier_groups.0', PROFILE)).toBe(
      'Subpage Meals, item 1 (Breakfast Meal A), modifier group 1',
    );
    expect(describePath('discount_types.0', PROFILE)).toBe('discount type 1');
  });
});
