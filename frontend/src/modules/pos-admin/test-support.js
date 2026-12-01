// Test helpers for the POS admin pages. Imported by *.test.js files only; never by production code.
export {
  buttonNamed,
  byLabel,
  fakeBackend,
  flush,
  problem,
  setChecked,
  submit,
  typeInto,
} from '../account/test-support.js';

/** @param {string[]} permissions */
export function posSession(permissions) {
  return { can: (/** @type {string} */ code) => code.split('|').some((c) => permissions.includes(c)) };
}

export const ADMIN = posSession(['catalog.read', 'catalog.manage']);
export const AUDITOR = posSession(['catalog.read']);

/** @param {Record<string, any>} [overrides] */
export function sampleProfile(overrides = {}) {
  return {
    id: '01KB0PR0000000000000000001',
    slug: 'food',
    name: 'Food',
    status: 'active',
    theme_color: '#B3261E',
    has_logo: false,
    published_version: 1,
    published_at: '2026-12-01T01:00:00.000Z',
    has_unpublished_changes: false,
    page_count: 2,
    terminals: [{ id: '01KB0TE0000000000000000001', code: 'T01', is_default: true }],
    tax_mode: 'none',
    vat_ppm: 120000,
    payment_methods: ['CASH'],
    receipt_header: null,
    receipt_footer: null,
    attribute_schema: [
      {
        key: 'author',
        label: 'Author',
        type: 'text',
        required: false,
        options: [],
        format: 'none',
        max_length: null,
        show_on_tile: true,
        show_on_receipt: false,
      },
    ],
    discount_type_ids: [],
    pages: [
      {
        id: '01KB0PG0000000000000000001',
        name: 'Meals',
        icon: null,
        sort: 0,
        layout: { columns: 3, tile_size: 'M', show_images: true, show_prices: true },
        etag: '"page1"',
        items: [
          {
            position: 0,
            product: {
              id: '01KB0PD0000000000000000001',
              type: 'item',
              sku: 'MEAL-A',
              name: 'Breakfast Meal A',
              base_price_centavos: 9130,
              active: true,
              has_image: false,
            },
            price_override_centavos: null,
            tile_color: null,
            attributes: {},
          },
          {
            position: 1,
            product: {
              id: '01KB0PD0000000000000000002',
              type: 'item',
              sku: 'PASTA',
              name: 'Pasta Meal',
              base_price_centavos: 9800,
              active: true,
              has_image: false,
            },
            price_override_centavos: 9500,
            tile_color: '#1F4E79',
            attributes: { author: 'Chef Ana' },
          },
        ],
      },
      {
        id: '01KB0PG0000000000000000002',
        name: 'Drinks',
        icon: null,
        sort: 1,
        layout: { columns: 4, tile_size: 'S', show_images: true, show_prices: true },
        etag: '"page2"',
        items: [],
      },
    ],
    etag: '"profile1"',
    ...overrides,
  };
}
