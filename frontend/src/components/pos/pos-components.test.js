import { beforeEach, describe, expect, it, vi } from 'vitest';
import { tileInitials } from './pos-tile.js';
import './pos-tile-grid.js';
import './pos-page-tabs.js';

const tiles = [
  { id: 'A', name: 'Breakfast Meal A', priceCentavos: 9130 },
  { id: 'B', name: 'Iced tea', priceCentavos: 4500, color: '#1F4E79', captions: ['José Rizal'], badge: 'Bundle' },
  {
    id: 'C',
    name: 'Old item',
    priceCentavos: 100,
    disabled: true,
    note: 'inactive',
    imageUrl: '/api/v1/catalog/products/C/image?size=160',
  },
];

function grid(layout) {
  const el = /** @type {any} */ (document.createElement('pos-tile-grid'));
  document.body.append(el);
  el.layout = layout;
  el.tiles = tiles;
  return el;
}

describe('pos-tile-grid and pos-tile', () => {
  beforeEach(() => document.body.replaceChildren());

  it('renders one button per tile with name, formatted price, captions and badge', () => {
    const el = grid({ columns: 3 });
    const buttons = el.querySelectorAll('button.pos-tile');
    expect(buttons).toHaveLength(3);
    expect(el.getAttribute('role')).toBe('group');
    expect(el.style.getPropertyValue('--pos-columns')).toBe('3');
    expect(buttons[0].textContent).toContain('Breakfast Meal A');
    expect(buttons[0].querySelector('.pos-tile__price').textContent).toBe('₱91.30');
    expect(buttons[1].querySelector('.pos-tile__caption').textContent).toBe('José Rizal');
    expect(buttons[1].querySelector('.pos-tile__badge').textContent).toBe('Bundle');
    expect(buttons[1].style.getPropertyValue('--pos-tile-color')).toBe('#1F4E79');
    expect(buttons[1].classList.contains('pos-tile--colored')).toBe(true);
    expect(buttons[2].querySelector('img').getAttribute('alt')).toBe('');
  });

  it('honours tile size, hidden images and hidden prices', () => {
    const el = grid({ columns: 9, tile_size: 'L', show_images: false, show_prices: false });
    expect(el.style.getPropertyValue('--pos-columns')).toBe('8');
    const button = el.querySelector('button.pos-tile');
    expect(button.classList.contains('pos-tile--l')).toBe(true);
    expect(button.querySelector('.pos-tile__media')).toBeNull();
    expect(button.querySelector('.pos-tile__price')).toBeNull();
  });

  it('emits pos-tile-select for active tiles only, and announces why a tile is disabled', () => {
    const el = grid({});
    const selected = vi.fn();
    el.addEventListener('pos-tile-select', (e) => selected(e.detail.id));
    const buttons = el.querySelectorAll('button.pos-tile');
    buttons[0].click();
    buttons[2].click();
    expect(selected.mock.calls).toEqual([['A']]);
    expect(buttons[2].getAttribute('aria-disabled')).toBe('true');
    expect(buttons[2].textContent).toContain('inactive');
  });

  it('moves focus with the arrow keys, Home and End', () => {
    const el = grid({});
    const buttons = el.querySelectorAll('button.pos-tile');
    buttons[0].focus();
    el.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowRight', bubbles: true }));
    expect(document.activeElement).toBe(buttons[1]);
    el.dispatchEvent(new KeyboardEvent('keydown', { key: 'End', bubbles: true }));
    expect(document.activeElement).toBe(buttons[2]);
    el.dispatchEvent(new KeyboardEvent('keydown', { key: 'Home', bubbles: true }));
    expect(document.activeElement).toBe(buttons[0]);
  });

  it('shows the empty text when there are no tiles', () => {
    const el = /** @type {any} */ (document.createElement('pos-tile-grid'));
    el.setAttribute('empty', 'Add products to this page.');
    document.body.append(el);
    el.tiles = [];
    expect(el.textContent).toContain('Add products to this page.');
  });

  it('makes initials from the first two words', () => {
    expect(tileInitials('Breakfast Meal A')).toBe('BM');
    expect(tileInitials('cola')).toBe('CO');
  });
});

describe('pos-page-tabs', () => {
  beforeEach(() => document.body.replaceChildren());

  function tabs() {
    const el = /** @type {any} */ (document.createElement('pos-page-tabs'));
    el.setAttribute('label', 'Food pages');
    document.body.append(el);
    el.pages = [
      { id: 'p1', name: 'Meals' },
      { id: 'p2', name: 'Drinks' },
      { id: 'p3', name: 'Bundles' },
    ];
    return el;
  }

  it('selects the first page and marks it pressed in a labelled group', () => {
    const el = tabs();
    expect(el.selected).toBe('p1');
    expect(el.querySelector('[role="group"]').getAttribute('aria-label')).toBe('Food pages');
    expect(Array.from(el.querySelectorAll('button')).map((b) => b.getAttribute('aria-pressed'))).toEqual([
      'true',
      'false',
      'false',
    ]);
  });

  it('emits pos-page-select on click and moves focus with arrows (wrapping)', () => {
    const el = tabs();
    const events = [];
    el.addEventListener('pos-page-select', (e) => events.push(e.detail));
    const buttons = el.querySelectorAll('button');
    buttons[2].click();
    expect(events).toEqual([{ id: 'p3', index: 2 }]);
    expect(buttons[2].getAttribute('aria-pressed')).toBe('true');
    buttons[2].focus();
    buttons[2].dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowRight', bubbles: true }));
    expect(document.activeElement).toBe(buttons[0]);
    buttons[0].dispatchEvent(new KeyboardEvent('keydown', { key: 'End', bubbles: true }));
    expect(document.activeElement).toBe(buttons[2]);
  });
});
