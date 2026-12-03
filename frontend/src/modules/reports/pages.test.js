import { afterEach, describe, expect, it, vi } from 'vitest';
import { createAccessReviewPage } from './access-review-page.js';
import { createAccessReviewsPage } from './access-reviews-page.js';
import { createExportsPage } from './exports-page.js';
import { createPayrollReportsPage } from './payroll-reports-page.js';
import { createPrintView } from './print-view.js';
import { createReportsHub } from './reports-hub-page.js';
import { TABS, createSalesReportsPage } from './sales-reports-page.js';
import { USER_ID, buttonNamed, depsFor, fakeBackend, flush, mount, page, problem, typeInto } from './test-support.js';

afterEach(() => document.body.replaceChildren());

const REVIEW = '01KB0ARV000000000000000001';
const OTHER = '01KB0SRR000000000000000002';
const THIRD = '01KB0SRR000000000000000003';

/** @param {Record<string, any>} [overrides] */
function review(overrides = {}) {
  /** @param {string} id @param {string} name @param {string[]} flags */
  const item = (id, name, flags = []) => ({
    user_id: id,
    snapshot: {
      username: name,
      display_name: name,
      status: 'active',
      roles: ['CASHIER'],
      last_login_at: null,
      employee_ulid: null,
    },
    flags,
    decision: 'pending',
    comment: null,
    decided_by: null,
    decided_at: null,
  });
  return {
    id: REVIEW,
    status: 'in_progress',
    version: 1,
    started_by: USER_ID,
    started_at: '2026-11-20T01:00:00.000Z',
    signed_off_by: null,
    signed_off_at: null,
    item_count: 3,
    pending_count: 3,
    flagged_count: 1,
    items: [item(USER_ID, 'me.reviewer'), item(OTHER, 'cash.one', ['separated_employee']), item(THIRD, 'cash.two')],
    ...overrides,
  };
}

describe('sales reports page', () => {
  it("calls each tab's endpoint when the tab is first opened", async () => {
    const backend = fakeBackend(
      Object.fromEntries(
        [
          ...new Set(
            TABS.map((t) => t.name.replace('discount-lines', 'discounts').replace('payment-references', 'payments')),
          ),
        ].map((n) => [`GET /reports/sales/${n}`, page([])]),
      ),
    );
    const { deps } = depsFor(backend.api);
    const container = mount();
    await createSalesReportsPage(() => deps).render(container, {});
    await flush();
    const tabs = /** @type {HTMLButtonElement[]} */ (Array.from(container.querySelectorAll('[role="tab"]')));
    expect(tabs).toHaveLength(TABS.length);
    for (const tab of tabs) {
      tab.click();
      await flush();
    }
    const asked = backend.calls.filter((c) => !c.query.has('filter[from]') || c.query.get('page[size]') === '25');
    for (const name of [
      'daily',
      'by-product',
      'by-page',
      'by-profile',
      'by-cashier',
      'by-terminal',
      'transactions',
      'voids-refunds',
      'readings',
      'heatmap',
    ]) {
      expect(asked.some((c) => c.path === `/reports/sales/${name}`)).toBe(true);
    }
    expect(asked.some((c) => c.path === '/reports/sales/discounts' && c.query.get('filter[view]') === 'lines')).toBe(
      true,
    );
    expect(
      asked.some((c) => c.path === '/reports/sales/payments' && c.query.get('filter[view]') === 'references'),
    ).toBe(true);
  });

  it('draws the heatmap as 7 × 24 text cells under day and hour headers', async () => {
    const rows = Array.from({ length: 7 }, (_, i) => ({
      weekday: i + 1,
      sale_count: i,
      net_centavos: 0,
      ...Object.fromEntries(Array.from({ length: 24 }, (_, h) => [`h${String(h).padStart(2, '0')}`, h === 12 ? i : 0])),
    }));
    const backend = fakeBackend({ 'GET /reports/sales/heatmap': page(rows, { sale_count: 21, net_centavos: 0 }) });
    const { deps } = depsFor(backend.api);
    const container = mount();
    await createSalesReportsPage(() => deps).render(container, {});
    /** @type {HTMLButtonElement[]} */ (Array.from(container.querySelectorAll('[role="tab"]'))).at(-1)?.click();
    await flush();
    const table = /** @type {HTMLTableElement} */ (container.querySelector('table[data-heatmap]'));
    expect(table.querySelectorAll('tbody tr')).toHaveLength(7);
    expect(table.querySelectorAll('tbody td')).toHaveLength(7 * 24);
    expect(table.querySelectorAll('thead th[scope="col"]')).toHaveLength(25);
    expect(table.querySelector('tbody tr:nth-child(7) th')?.textContent).toBe('Sunday');
    const noon = table.querySelector('tbody tr:nth-child(7) td:nth-of-type(13)');
    expect(noon?.textContent).toBe('6');
    expect(noon?.getAttribute('data-level')).toBe('4');
  });
});

describe('payroll reports page', () => {
  it('chooses the register from the released runs', async () => {
    const run = { run_id: '01KB0RNN000000000000000001', period_code: '2026-11-A', pay_date: '2026-11-15' };
    const backend = fakeBackend({
      'GET /reports/payroll/runs': (call) => (call.query.get('year') === '2026' ? page([run]) : page([])),
      'GET /reports/payroll/register': page([{ employee_no: 'E-1', employee_name: 'Ana', net_centavos: 100 }], {
        net_centavos: 100,
      }),
    });
    const { deps } = depsFor(backend.api, ['reports.payroll']);
    const container = mount();
    await createPayrollReportsPage(() => deps).render(container, {});
    /** @type {HTMLButtonElement} */ (container.querySelectorAll('[role="tab"]')[1]).click();
    await flush();
    const register = backend.calls.find((c) => c.path === '/reports/payroll/register');
    expect(register?.query.get('run_id')).toBe(run.run_id);
    expect(container.querySelector('section[data-index="1"] tfoot')?.textContent).toContain('Total');
  });
});

describe('access reviews', () => {
  it('lists reviews, flags a due review and starts one', async () => {
    const backend = fakeBackend({
      'GET /reports/access-reviews': {
        body: { data: [], meta: { page: { number: 1, size: 25, total: 0, total_pages: 0 }, due: true } },
      },
      'POST /reports/access-reviews': { status: 201, body: { data: review() } },
    });
    const { deps, visited } = depsFor(backend.api, ['audit.read']);
    const container = mount();
    await createAccessReviewsPage(() => deps).render(container, {});
    expect(/** @type {HTMLElement} */ (container.querySelector('[data-due]')).hidden).toBe(false);
    buttonNamed(container, 'Start review')?.click();
    await flush();
    expect(visited).toEqual([`/reports/access-reviews/${REVIEW}`]);
  });

  it('locks my own row, needs a comment for change and disable, links to User Accounts, and signs off', async () => {
    /** @type {any[]} */
    const patches = [];
    const backend = fakeBackend({
      [`GET /reports/access-reviews/${REVIEW}`]: { body: { data: review() }, headers: { ETag: '"v1"' } },
      [`PATCH /reports/access-reviews/${REVIEW}`]: (call) => {
        patches.push(call);
        return { body: { data: review({ version: 2 }) }, headers: { ETag: '"v2"' } };
      },
      [`POST /reports/access-reviews/${REVIEW}/sign-off`]: () =>
        problem('ACCESS_REVIEW_INCOMPLETE', 'Decide every account first.'),
    });
    const { deps } = depsFor(backend.api, ['audit.read']);
    const container = mount();
    await createAccessReviewPage(() => deps).render(container, { id: REVIEW });

    const mine = /** @type {HTMLElement} */ (container.querySelector(`[data-item="${USER_ID}"]`));
    expect(/** @type {HTMLSelectElement} */ (mine.querySelector('select')).disabled).toBe(true);
    expect(mine.textContent).toContain("You can't decide on your own account");

    const other = /** @type {HTMLElement} */ (container.querySelector(`[data-item="${OTHER}"]`));
    const select = /** @type {HTMLSelectElement} */ (other.querySelector('select'));
    select.value = 'disable';
    select.dispatchEvent(new Event('change'));
    const link = /** @type {HTMLElement} */ (other.querySelector('[data-admin-link]'));
    expect(link.hidden).toBe(false);
    expect(link.querySelector('a')?.getAttribute('href')).toBe(`/admin/users/${OTHER}`);

    buttonNamed(container, 'Save decisions')?.click();
    await flush();
    expect(patches).toHaveLength(0);
    expect(other.querySelector('[data-comment-field]')?.getAttribute('error')).toBe('Say what should change and why.');

    typeInto(/** @type {HTMLTextAreaElement} */ (other.querySelector('textarea')), 'Separated on 2026-11-18.');
    buttonNamed(container, 'Save decisions')?.click();
    await flush();
    expect(patches).toHaveLength(1);
    expect(patches[0].body).toEqual({
      items: [{ user_id: OTHER, decision: 'disable', comment: 'Separated on 2026-11-18.' }],
    });
    expect(patches[0].headers['If-Match']).toBe('"v1"');

    buttonNamed(container, 'Sign off review')?.click();
    await flush();
    const signOff = backend.calls.find((c) => c.path.endsWith('/sign-off'));
    expect(signOff?.headers['If-Match']).toBe('"v2"');
    expect(container.querySelector('[data-form-alert]')?.textContent).toContain('Decide every account first.');
  });

  it('saves many decisions in calls of at most 100, the server limit', async () => {
    const base = review();
    const many = Array.from({ length: 150 }, (_, i) => ({
      ...base.items[2],
      user_id: `01KB0TTT${String(i).padStart(18, '0')}`,
      snapshot: { ...base.items[2].snapshot, username: `cash.${i}`, display_name: `Cash ${i}` },
    }));
    /** @type {any[]} */
    const patches = [];
    const backend = fakeBackend({
      [`GET /reports/access-reviews/${REVIEW}`]: { body: { data: review({ items: many }) }, headers: { ETag: '"v1"' } },
      [`PATCH /reports/access-reviews/${REVIEW}`]: (call) => {
        patches.push(call);
        return { body: { data: review({ items: many }) }, headers: { ETag: `"v${patches.length + 1}"` } };
      },
    });
    const { deps } = depsFor(backend.api, ['audit.read']);
    const container = mount();
    await createAccessReviewPage(() => deps).render(container, { id: REVIEW });
    for (const select of /** @type {HTMLSelectElement[]} */ (
      Array.from(container.querySelectorAll('[data-item] select'))
    )) {
      select.value = 'keep';
      select.dispatchEvent(new Event('change'));
    }
    buttonNamed(container, 'Save decisions')?.click();
    await flush();
    expect(patches.map((p) => p.body.items.length)).toEqual([100, 50]);
    expect(patches[1].headers['If-Match']).toBe('"v2"');
  });

  it('shows a signed-off review read-only', async () => {
    const backend = fakeBackend({
      [`GET /reports/access-reviews/${REVIEW}`]: {
        body: { data: review({ status: 'signed_off', signed_off_at: '2026-11-21T01:00:00.000Z' }) },
        headers: { ETag: '"v3"' },
      },
    });
    const { deps } = depsFor(backend.api, ['audit.read']);
    const container = mount();
    await createAccessReviewPage(() => deps).render(container, { id: REVIEW });
    expect(container.textContent).toContain("This record can't change.");
    expect(buttonNamed(container, 'Sign off review')).toBeFalsy();
    expect(
      Array.from(container.querySelectorAll('select')).every((s) => /** @type {HTMLSelectElement} */ (s).disabled),
    ).toBe(true);
  });
});

describe('exports and print view', () => {
  it('lists my exports, downloads a ready CSV and links a print export', async () => {
    const rows = [
      {
        id: '01KB0EXP000000000000000001',
        report: 'sales.daily',
        format: 'csv',
        status: 'ready',
        row_count: 3,
        reason: 'x',
        created_at: '2026-11-20T01:00:00.000Z',
        expires_at: '2026-11-21T01:00:00.000Z',
      },
      {
        id: '01KB0EXP000000000000000002',
        report: 'payroll.ytd',
        format: 'pdf',
        status: 'ready',
        row_count: 3,
        reason: 'y',
        created_at: '2026-11-20T01:00:00.000Z',
        expires_at: '2026-11-21T01:00:00.000Z',
      },
    ];
    const backend = fakeBackend({
      'GET /reports/exports': page(rows),
      'GET /reports/exports/01KB0EXP000000000000000001/download': { body: 'date\r\n' },
    });
    Object.assign(URL, { createObjectURL: vi.fn(() => 'blob:x'), revokeObjectURL: vi.fn() });
    const click = vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(() => {});
    const { deps } = depsFor(backend.api, ['reports.sales']);
    const container = mount();
    await createExportsPage(() => deps).render(container, {});
    expect(container.querySelector('a[href="/reports/exports/01KB0EXP000000000000000002/print"]')).not.toBeNull();
    /** @type {HTMLButtonElement} */ (container.querySelector('[data-download]')).click();
    await flush();
    expect(backend.calls.some((c) => c.path.endsWith('/download'))).toBe(true);
    expect(click).toHaveBeenCalledTimes(1);
    click.mockRestore();
  });

  it('prints the rows with the watermark', async () => {
    const backend = fakeBackend({
      'GET /reports/exports/01KB0EXP000000000000000002/rows': {
        body: {
          data: {
            report: 'payroll.ytd',
            columns: ['employee_no', 'gross_centavos'],
            rows: [['E-1', '100']],
            exported_by: 'Ana Auditor',
            exported_at: '2026-11-20T01:00:00.000Z',
          },
        },
      },
    });
    const print = vi.fn();
    const { deps } = depsFor(backend.api);
    const container = mount();
    await createPrintView(() => deps, { print }).render(container, { id: '01KB0EXP000000000000000002' });
    expect(container.querySelector('[data-watermark]')?.textContent).toBe(
      'Confidential. Exported by Ana Auditor on 2026-11-20 09:00 (Manila).',
    );
    expect(container.querySelectorAll('tbody td')).toHaveLength(2);
    buttonNamed(container, 'Print')?.click();
    expect(print).toHaveBeenCalledTimes(1);
  });
});

describe('reports hub', () => {
  it('shows only the areas I may open', async () => {
    const { deps } = depsFor(fakeBackend({}).api, ['reports.payroll']);
    const container = mount();
    await createReportsHub(() => deps).render(container, {});
    expect(Array.from(container.querySelectorAll('.report-hub__link')).map((a) => a.textContent?.trim())).toEqual([
      'Payroll',
      'My exports',
    ]);
  });
});
