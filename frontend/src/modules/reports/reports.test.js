import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createNavRegistry } from '../../core/nav-registry.js';
import { createWidgetRegistry } from '../../core/widget-registry.js';
import { daysIn, presetRange } from './date-presets.js';
import { openExportDialog } from './export-dialog.js';
import { createExportWatch } from './export-watch.js';
import { registerReports } from './register.js';
import { renderReport } from './report-scaffold.js';
import { barChart, lineChart } from './svg-chart.js';
import {
  buttonNamed,
  depsFor,
  fakeBackend,
  flush,
  mount,
  page,
  problem,
  setChecked,
  typeInto,
} from './test-support.js';

describe('date presets (mirroring DateRange)', () => {
  it('gives the cut-off, month and last month around a date', () => {
    expect(presetRange('this_cutoff', '2026-11-20')).toEqual({ from: '2026-11-16', to: '2026-11-30' });
    expect(presetRange('this_cutoff', '2026-11-15')).toEqual({ from: '2026-11-01', to: '2026-11-15' });
    expect(presetRange('this_cutoff', '2028-02-20')).toEqual({ from: '2028-02-16', to: '2028-02-29' });
    expect(presetRange('this_month', '2026-02-03')).toEqual({ from: '2026-02-01', to: '2026-02-28' });
    expect(presetRange('last_month', '2026-01-10')).toEqual({ from: '2025-12-01', to: '2025-12-31' });
    expect(presetRange('today', '2026-11-20')).toEqual({ from: '2026-11-20', to: '2026-11-20' });
    expect(daysIn('2026-01-01', '2026-12-31')).toBe(365);
  });
});

describe('svg charts', () => {
  it('draw one bar per point and summarise the data in the accessible name', () => {
    const svg = barChart(
      [
        { label: 'Mon', value: 10 },
        { label: 'Tue', value: 30 },
      ],
      { label: 'Net sales', format: (v) => `₱${v}` },
    );
    expect(svg.getAttribute('role')).toBe('img');
    expect(svg.querySelectorAll('rect')).toHaveLength(2);
    expect(svg.getAttribute('aria-label')).toBe(
      'Net sales: 2 values from Mon to Tue; highest ₱30 on Tue, lowest ₱10 on Mon.',
    );
    expect(lineChart([], { label: 'Headcount' }).getAttribute('aria-label')).toBe('Headcount: no data.');
  });
});

describe('report scaffold', () => {
  it('shows meta.totals in the footer, sends the range, and re-queries on sort and filter', async () => {
    const backend = fakeBackend({
      'GET /reports/sales/daily': page([{ date: '2026-11-20', net_centavos: 11500 }], { net_centavos: 11500 }),
    });
    const { deps } = depsFor(backend.api);
    const container = mount();
    await renderReport(container, deps, {
      title: 'Daily',
      endpoint: '/reports/sales/daily',
      columns: [
        { key: 'date', label: 'Date', sortable: true },
        { key: 'net_centavos', label: 'Net', sortable: true, format: (v) => `₱${v / 100}` },
      ],
      filters: [{ name: 'terminal', label: 'Terminal', options: [['01KB0TRM000000000000000001', 'T01']] }],
      exportKey: 'sales.daily',
    });
    await flush();
    const first = backend.calls.at(-1);
    expect(first?.query.get('filter[preset]')).toBe('today');
    expect(first?.query.get('page[number]')).toBe('1');
    const foot = container.querySelector('tfoot');
    expect(foot?.textContent).toContain('Total');
    expect(foot?.textContent).toContain('₱115');

    /** @type {HTMLButtonElement} */ (container.querySelector('[data-sort="net_centavos"]')).click();
    await flush();
    expect(backend.calls.at(-1)?.query.get('sort')).toBe('net_centavos');

    const terminal = /** @type {HTMLSelectElement} */ (container.querySelector('[name="filter:terminal"]'));
    terminal.value = '01KB0TRM000000000000000001';
    terminal.dispatchEvent(new Event('change'));
    await flush();
    expect(backend.calls.at(-1)?.query.get('filter[terminal]')).toBe('01KB0TRM000000000000000001');

    const preset = /** @type {HTMLSelectElement} */ (container.querySelector('[name="preset"]'));
    preset.value = 'custom';
    preset.dispatchEvent(new Event('change'));
    await flush();
    expect(backend.calls.at(-1)?.query.get('filter[from]')).toBe('2026-11-20');
    expect(backend.calls.at(-1)?.query.has('filter[preset]')).toBe(false);
  });

  it('refuses a custom range over 366 days without calling the server', async () => {
    const backend = fakeBackend({ 'GET /reports/sales/daily': page([]) });
    const { deps } = depsFor(backend.api);
    const container = mount();
    await renderReport(container, deps, {
      title: 'Daily',
      endpoint: '/reports/sales/daily',
      columns: [{ key: 'date', label: 'Date' }],
    });
    const before = backend.calls.length;
    const preset = /** @type {HTMLSelectElement} */ (container.querySelector('[name="preset"]'));
    preset.value = 'custom';
    /** @type {HTMLInputElement} */ (container.querySelector('[name="from"]')).value = '2025-01-01';
    preset.dispatchEvent(new Event('change'));
    await flush();
    expect(backend.calls.length).toBe(before);
    expect(container.querySelector('[data-form-alert]')?.textContent).toContain('at most 366 days');
  });
});

describe('export dialog', () => {
  afterEach(() => document.body.replaceChildren());

  it('needs a reason, sends columns only when a sensitive column is ticked, and watches the CSV', async () => {
    const backend = fakeBackend({
      'POST /reports/exports': { status: 202, body: { data: { id: '01KB0EXP000000000000000001', status: 'queued' } } },
    });
    const { deps } = depsFor(backend.api, ['reports.payroll', 'employees.read_sensitive']);
    const watch = vi.fn();
    const sensitive = /** @type {Array<[string, string, string]>} */ ([
      ['tin', 'TIN in full', 'employees.read_sensitive|employees.read_pay_ids'],
    ]);
    const open = () =>
      openExportDialog({
        deps,
        report: 'payroll.remittances',
        title: 'Remittances',
        format: 'csv',
        params: { month: '2026-11' },
        defaultColumns: ['employee_no', 'tin_masked'],
        sensitive,
        watcher: { watch },
      });

    let done = open();
    await flush();
    let dialog = /** @type {HTMLElement} */ (document.querySelector('app-modal[data-export-dialog]'));
    buttonNamed(dialog, 'Start export')?.click();
    await flush();
    expect(backend.calls).toHaveLength(0);
    expect(dialog.textContent).toContain('Enter a reason.');
    typeInto(/** @type {HTMLTextAreaElement} */ (dialog.querySelector('textarea[name="reason"]')), 'BIR filing');
    buttonNamed(dialog, 'Start export')?.click();
    await done;
    expect(backend.calls[0].body).toEqual({
      report: 'payroll.remittances',
      format: 'csv',
      reason: 'BIR filing',
      params: { month: '2026-11' },
    });
    expect(watch).toHaveBeenCalledWith('01KB0EXP000000000000000001');

    done = open();
    await flush();
    dialog = /** @type {HTMLElement} */ (document.querySelector('app-modal[data-export-dialog]'));
    setChecked(/** @type {HTMLInputElement} */ (dialog.querySelector('input[value="tin"]')), true);
    typeInto(/** @type {HTMLTextAreaElement} */ (dialog.querySelector('textarea[name="reason"]')), 'BIR filing');
    buttonNamed(dialog, 'Start export')?.click();
    await done;
    expect(backend.calls[1].body.columns).toEqual(['employee_no', 'tin_masked', 'tin']);
  });

  it('hides sensitive columns without the permission and opens the print view for a print export', async () => {
    const backend = fakeBackend({
      'POST /reports/exports': { status: 201, body: { data: { id: '01KB0EXP000000000000000002', status: 'ready' } } },
    });
    const { deps } = depsFor(backend.api, ['reports.payroll']);
    const openPrint = vi.fn();
    const done = openExportDialog({
      deps,
      report: 'payroll.remittances',
      title: 'Remittances',
      format: 'pdf',
      params: {},
      sensitive: [['tin', 'TIN in full', 'employees.read_sensitive']],
      openPrint,
    });
    await flush();
    const dialog = /** @type {HTMLElement} */ (document.querySelector('app-modal[data-export-dialog]'));
    expect(dialog.querySelector('input[value="tin"]')).toBeNull();
    typeInto(/** @type {HTMLTextAreaElement} */ (dialog.querySelector('textarea[name="reason"]')), 'Board pack');
    buttonNamed(dialog, 'Open print view')?.click();
    await done;
    expect(openPrint).toHaveBeenCalledWith('/reports/exports/01KB0EXP000000000000000002/print');
  });

  it('shows the server refusal in the dialog', async () => {
    const backend = fakeBackend({ 'POST /reports/exports': problem('EXPORT_TOO_LARGE', 'Too many rows.') });
    const { deps } = depsFor(backend.api);
    void openExportDialog({
      deps,
      report: 'sales.daily',
      title: 'Daily',
      format: 'csv',
      params: {},
      watcher: { watch: vi.fn() },
    });
    await flush();
    const dialog = /** @type {HTMLElement} */ (document.querySelector('app-modal[data-export-dialog]'));
    typeInto(/** @type {HTMLTextAreaElement} */ (dialog.querySelector('textarea[name="reason"]')), 'Check');
    buttonNamed(dialog, 'Start export')?.click();
    await flush();
    expect(dialog.querySelector('[data-export-error]')?.textContent).toContain('Too many rows.');
  });
});

describe('export watch', () => {
  beforeEach(() => vi.useFakeTimers());
  afterEach(() => vi.useRealTimers());

  it('polls every 5 s while pending, tells the user when ready, then stops polling', async () => {
    let status = 'queued';
    const backend = fakeBackend({
      'GET /reports/exports/01KB0EXP000000000000000001': () => ({ body: { data: { status } } }),
    });
    const notify = vi.fn();
    const watch = createExportWatch({ api: backend.api, notify });
    watch.watch('01KB0EXP000000000000000001');
    expect(watch.polling).toBe(true);
    await vi.advanceTimersByTimeAsync(5000);
    expect(backend.calls).toHaveLength(1);
    expect(notify).not.toHaveBeenCalled();
    status = 'ready';
    await vi.advanceTimersByTimeAsync(5000);
    expect(notify).toHaveBeenCalledWith('Your export is ready. Download it from My exports.', 'success');
    expect(watch.pending).toBe(0);
    expect(watch.polling).toBe(false);
    await vi.advanceTimersByTimeAsync(20_000);
    expect(backend.calls).toHaveLength(2);
  });
});

describe('dashboard widgets', () => {
  const session = {
    can: (/** @type {string} */ c) => ['reports.sales', 'reports.payroll', 'reports.employees'].includes(c),
    me: () => ({ regional: { timezone: 'Asia/Manila', date_format: 'YYYY-MM-DD', currency_display: 'code' } }),
  };
  const setup = () => {
    const widgets = createWidgetRegistry();
    const nav = createNavRegistry();
    registerReports({ nav, widgets, session });
    return { widgets, nav };
  };
  /** @param {any} widgets @param {string} key @param {any} data */
  const draw = (widgets, key, data) => {
    const host = document.createElement('div');
    host.append(widgets.get(key).render(data));
    return host;
  };

  it('render money with the regional formatMoney', () => {
    const { widgets } = setup();
    const today = draw(widgets, 'today_sales', {
      date: '2026-11-20',
      net_centavos: 21500,
      sale_count: 2,
      avg_ticket_centavos: 10750,
      last_week_net_centavos: 20000,
      open_shifts: 1,
    });
    expect(today.querySelector('[data-net]')?.textContent).toBe('PHP 215.00');
    expect(today.textContent).toContain('up PHP 15.00');
    const top = draw(widgets, 'top_products', { items: [{ name: 'Fries', qty: 3, net_centavos: 15000 }] });
    expect(top.textContent).toContain('PHP 150.00');
    const pay = draw(widgets, 'payroll_status', {
      runs: [
        {
          payroll_group: 'SEMI_MONTHLY',
          period_code: '2026-11-B',
          status: 'submitted',
          headcount: 30,
          net_centavos: 100,
        },
      ],
      awaiting_my_approval: null,
    });
    expect(pay.textContent).toContain('PHP 1.00');
    expect(pay.textContent).not.toContain('Waiting for your approval');
    expect(
      draw(widgets, 'headcount', { active: 30, hires: 1, separations: 0, as_of: '2026-11-19' }).querySelector(
        '[data-headcount]',
      )?.textContent,
    ).toBe('30');
  });

  it('lists pending actions as links, or says nothing is waiting', () => {
    const { widgets } = setup();
    const host = draw(widgets, 'pending_actions', {
      items: [{ kind: 'access_review_due', count: 1, href: '/reports/access-reviews' }],
    });
    const link = /** @type {HTMLAnchorElement} */ (host.querySelector('a'));
    expect(link.getAttribute('href')).toBe('/reports/access-reviews');
    expect(link.textContent).toBe('An access review is due');
    expect(draw(widgets, 'pending_actions', { items: [] }).textContent).toContain('Nothing is waiting for you.');
  });

  it('registers the Reports nav entries by permission', () => {
    const { nav } = setup();
    const groups = nav.groups({ hasPermission: (/** @type {string} */ c) => c.split('|').includes('reports.sales') });
    const reports = groups.find((g) => g.group === 'Reports');
    expect(reports?.items.map((i) => i.label)).toEqual(['All reports', 'Sales', 'My exports']);
  });
});
