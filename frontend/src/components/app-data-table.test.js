import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import './app-data-table.js';

const LONG_NAME = 'Maximilianoalexandersantiagodelacruzbuenaventuramagsaysayjrx';

/** @returns {any[]} */
function columns() {
  return [
    { key: 'name', label: 'Name', sortable: true, card: 'title' },
    { key: 'position', label: 'Position', card: 'meta' },
    { key: 'status', label: 'Status', card: 'tag' },
    { key: 'rate', label: 'Basic rate', align: 'end', format: (/** @type {number} */ v) => `₱${v}` },
    { key: 'internal', label: 'Internal code', card: 'hidden' },
  ];
}

function rows() {
  return [
    {
      id: '01JD0000000000000000000001',
      name: 'Ana Reyes',
      position: 'Cashier',
      status: 'Active',
      rate: 100,
      internal: 'X-1',
    },
    {
      id: '01JD0000000000000000000002',
      name: LONG_NAME,
      position: 'Supervisor',
      status: 'On leave',
      rate: 200,
      internal: 'X-2',
    },
  ];
}

/**
 * @param {Record<string, string>} [attrs]
 * @returns {any}
 */
function mount(attrs = { caption: 'Employees' }) {
  const table = document.createElement('app-data-table');
  for (const [name, value] of Object.entries(attrs)) table.setAttribute(name, value);
  table.columns = columns();
  table.rows = rows();
  table.total = 2;
  document.body.append(table);
  return table;
}

describe('<app-data-table>', () => {
  beforeEach(() => {
    document.body.replaceChildren();
  });
  afterEach(() => {
    document.body.replaceChildren();
  });

  it('renders a captioned table inside a labelled, focusable scroll region', () => {
    const table = mount();
    const region = table.querySelector('[role="region"]');
    expect(region.getAttribute('aria-label')).toBe('Employees');
    expect(region.getAttribute('tabindex')).toBe('0');
    expect(region.classList.contains('table-wrap')).toBe(true);
    expect(table.querySelector('caption').textContent).toBe('Employees');
    expect(table.querySelectorAll('thead th')).toHaveLength(5);
    expect(table.querySelectorAll('tbody tr')).toHaveLength(2);
    expect(table.querySelector('tbody tr td').textContent).toContain('Ana Reyes');
  });

  it('keeps properties set before the element was upgraded', () => {
    // Browsers do not upgrade custom elements inside template content (how html`` fragments
    // arrive), so assignments made before insertion become own data properties on the
    // instance. happy-dom upgrades eagerly, so simulate that state directly.
    const early = /** @type {any} */ (document.createElement('app-data-table'));
    early.setAttribute('caption', 'Employees');
    for (const [name, value] of Object.entries({ columns: columns(), rows: rows(), total: 2 })) {
      Object.defineProperty(early, name, { value, writable: true, configurable: true, enumerable: true });
    }
    document.body.append(early);
    expect(early.querySelectorAll('tbody tr')).toHaveLength(2);
    expect(Object.prototype.hasOwnProperty.call(early, 'rows')).toBe(false);
    early.rows = [];
    expect(early.querySelector('.empty')).not.toBeNull();
  });

  it('hides the caption visually with caption-hidden', () => {
    const table = mount({ caption: 'Employees', 'caption-hidden': '' });
    expect(table.querySelector('caption').classList.contains('visually-hidden')).toBe(true);
  });

  it('logs an error and falls back to "Table" when the caption is missing', () => {
    const error = vi.spyOn(console, 'error').mockImplementation(() => {});
    const table = mount({});
    expect(error).toHaveBeenCalled();
    expect(table.querySelector('caption').textContent).toBe('Table');
    expect(table.querySelector('[role="region"]').getAttribute('aria-label')).toBe('Table');
  });

  it('applies end alignment and the column format', () => {
    const table = mount();
    const cells = table.querySelectorAll('tbody tr:first-child td');
    expect(cells[3].textContent.trim()).toBe('₱100');
    expect(cells[3].classList.contains('align-end')).toBe(true);
    expect(table.querySelectorAll('thead th')[3].classList.contains('align-end')).toBe(true);
  });

  it('accepts a Node from format', () => {
    const table = document.createElement('app-data-table');
    table.setAttribute('caption', 'Employees');
    /** @type {any} */ (table).columns = [
      {
        key: 'status',
        label: 'Status',
        format: (/** @type {string} */ v) => {
          const tag = document.createElement('span');
          tag.className = 'tag tag--green';
          tag.textContent = v;
          return tag;
        },
      },
    ];
    /** @type {any} */ (table).rows = [{ id: '1', status: 'Active' }];
    document.body.append(table);
    expect(table.querySelector('tbody .tag')?.textContent).toBe('Active');
  });

  it('sort click emits name, then -name, and sets aria-sort', () => {
    const table = mount();
    /** @type {any[]} */
    const queries = [];
    table.addEventListener('app-table-query', (/** @type {CustomEvent} */ e) => queries.push(e.detail));
    const th = () => table.querySelector('thead th');
    expect(th().querySelector('button.table__sort')).not.toBeNull();
    expect(th().hasAttribute('aria-sort')).toBe(false);

    th().querySelector('button').click();
    expect(queries[0]).toEqual({ page: 1, size: 25, sort: 'name' });
    expect(th().getAttribute('aria-sort')).toBe('ascending');

    th().querySelector('button').click();
    expect(queries[1]).toEqual({ page: 1, size: 25, sort: '-name' });
    expect(th().getAttribute('aria-sort')).toBe('descending');
  });

  it('keeps focus in the pager when the owner loads the next page', () => {
    const table = mount();
    table.total = 60;
    table.addEventListener('app-table-query', (/** @type {CustomEvent} */ e) => {
      table.page = e.detail.page;
      table.rows = rows();
    });
    const next = table.querySelector('app-pagination [data-action="next"]');
    next.focus();
    next.click();
    expect(table.querySelector('app-pagination').contains(document.activeElement)).toBe(true);
  });

  it('keeps focus on the sort button after re-rendering', () => {
    const table = mount();
    const button = table.querySelector('thead th button');
    button.focus();
    button.click();
    expect(document.activeElement?.matches('thead th button.table__sort')).toBe(true);
  });

  it('does not render sort buttons for columns that are not sortable', () => {
    const table = mount();
    expect(table.querySelectorAll('thead th')[1].querySelector('button')).toBeNull();
  });

  it('reflects the sort property set by the owner', () => {
    const table = mount();
    table.sort = '-name';
    expect(table.querySelector('thead th').getAttribute('aria-sort')).toBe('descending');
  });

  it('re-emits pagination changes as app-table-query with the current sort', () => {
    const table = mount();
    table.total = 60;
    table.sort = 'name';
    /** @type {any[]} */
    const queries = [];
    table.addEventListener('app-table-query', (/** @type {CustomEvent} */ e) => queries.push(e.detail));
    const outer = vi.fn();
    document.body.addEventListener('app-page-change', outer);
    const pager = table.querySelector('app-pagination');
    expect(pager.getAttribute('total')).toBe('60');
    pager.querySelector('[data-page="2"]').click();
    expect(queries).toEqual([{ page: 2, size: 25, sort: 'name' }]);
    expect(outer).not.toHaveBeenCalled();
  });

  it('marks itself busy and shows skeleton rows while loading', () => {
    const table = mount();
    table.loading = true;
    expect(table.getAttribute('aria-busy')).toBe('true');
    expect(table.querySelectorAll('tbody .skeleton').length).toBeGreaterThan(0);
    expect(table.querySelector('tbody').textContent).not.toContain('Ana Reyes');
    table.loading = false;
    expect(table.hasAttribute('aria-busy')).toBe(false);
    expect(table.querySelector('tbody').textContent).toContain('Ana Reyes');
  });

  it('shows the default empty state when there are no rows', () => {
    const table = mount();
    table.rows = [];
    table.total = 0;
    const empty = table.querySelector('.empty');
    expect(empty).not.toBeNull();
    expect(empty.textContent).toContain('No records yet');
    expect(table.querySelector('[role="region"]')).toBeNull();
    expect(table.querySelector('app-pagination')).toBeNull();
  });

  it('uses a slot="empty" child as the empty state', () => {
    const table = document.createElement('app-data-table');
    table.setAttribute('caption', 'Employees');
    const custom = document.createElement('div');
    custom.setAttribute('slot', 'empty');
    custom.textContent = 'No employees match your filters.';
    table.append(custom);
    /** @type {any} */ (table).columns = columns();
    /** @type {any} */ (table).rows = [];
    document.body.append(table);
    expect(table.textContent).toContain('No employees match your filters.');
    expect(table.textContent).not.toContain('No records yet');
  });

  describe('cards layout (default) at a 375px container', () => {
    it('renders a card per row with the title, tag and meta fields, and no hidden columns', () => {
      const table = mount();
      table.style.width = '375px';
      expect(table.getAttribute('layout') ?? 'cards').toBe('cards');
      const list = table.querySelector('ul.record-list');
      expect(list).not.toBeNull();
      expect(list.classList.contains('hide-from-md')).toBe(true);
      expect(table.querySelector('[role="region"]').classList.contains('hide-below-md')).toBe(true);
      const cards = list.querySelectorAll('.record-card');
      expect(cards).toHaveLength(2);
      const second = cards[1];
      expect(second.querySelector('.record-card__title').textContent).toBe(LONG_NAME);
      expect(second.querySelector('.record-card__head').textContent).toContain('On leave');
      const terms = Array.from(second.querySelectorAll('.record-card__meta dt')).map((dt) => dt.textContent);
      expect(terms).toEqual(['Position', 'Basic rate']);
      expect(second.querySelector('.record-card__meta').textContent).toContain('₱200');
      expect(second.textContent).not.toContain('Internal code');
      expect(second.textContent).not.toContain('X-2');
    });

    it('makes the whole card one link when row-href is set', () => {
      const table = mount({ caption: 'Employees', 'row-href': '/employees/{id}' });
      const card = table.querySelector('.record-card');
      expect(card.tagName).toBe('A');
      expect(card.getAttribute('href')).toBe('/employees/01JD0000000000000000000001');
      expect(card.querySelectorAll('a')).toHaveLength(0);
      const link = table.querySelector('tbody tr td a');
      expect(link.getAttribute('href')).toBe('/employees/01JD0000000000000000000001');
      expect(link.textContent).toBe('Ana Reyes');
    });

    it('encodes row values placed in row-href', () => {
      const table = mount({ caption: 'Employees', 'row-href': '/x/{name}' });
      table.rows = [{ id: '1', name: 'a/b c', position: '', status: '', rate: 0, internal: '' }];
      expect(table.querySelector('.record-card').getAttribute('href')).toBe('/x/a%2Fb%20c');
    });
  });

  describe('scroll layout', () => {
    it('keeps the table at every width with a sticky first column and totals row', () => {
      const table = mount({ caption: 'Payroll', layout: 'scroll' });
      table.footer = { name: 'Total', rate: 300 };
      expect(table.querySelector('.record-list')).toBeNull();
      const region = table.querySelector('[role="region"]');
      expect(region.classList.contains('hide-below-md')).toBe(false);
      const el = table.querySelector('table');
      expect(el.classList.contains('table--sticky-first')).toBe(true);
      expect(el.classList.contains('table--sticky-foot')).toBe(true);
      const foot = table.querySelectorAll('tfoot td');
      expect(foot[0].textContent).toBe('Total');
      expect(foot[3].textContent.trim()).toBe('₱300');
    });
  });
});
