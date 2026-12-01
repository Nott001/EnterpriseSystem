import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { buttonNamed, fakeBackend, fakeSession, flush, problem, typeInto } from '../account/test-support.js';
import { createApiClient } from '../../core/api-client.js';
import { rawRequestFrom } from '../settings/deps.js';
import { createAuditLogPage } from './audit-log-page.js';

/** @typedef {import('../account/test-support.js').Handler} Handler */

const ROW = {
  id: '01JDAUDIT00000000000000001',
  occurred_at: '2026-11-30T01:15:00Z',
  actor: { id: '01JDUSER0000000000000000A1', name: 'Ana Cruz', roles: ['ADMIN'] },
  action: 'settings.updated',
  module: 'settings',
  subject_type: 'settings.security',
  subject_id: null,
  outcome: 'success',
  ip: '203.0.113.5',
  trace_id: 'trace-123',
  reason: null,
};

const DETAIL = {
  ...ROW,
  user_agent: 'Mozilla/5.0 (Windows NT 10.0) Chrome/130.0',
  terminal_id: null,
  changes: {
    before: { idle_minutes: 15, smtp_password: '[REDACTED]' },
    after: { idle_minutes: 10, smtp_password: '[REDACTED]' },
  },
  prev_hash: 'aaa111',
  hash: 'bbb222',
};

function listResponse(rows = [ROW]) {
  return {
    body: {
      data: rows,
      meta: { page: { number: 1, size: 25, total: rows.length, total_pages: 1 } },
      links: { next: null, prev: null },
    },
  };
}

/**
 * @param {{ handlers?: Record<string, Handler>, rawFetch?: any, onReauthRequired?: any }} [options]
 */
async function renderAudit({ handlers = {}, rawFetch, onReauthRequired } = {}) {
  const backend = fakeBackend({
    'GET /audit-logs': listResponse(),
    [`GET /audit-logs/${ROW.id}`]: { body: { data: DETAIL } },
    ...handlers,
  });
  const session = fakeSession({ permissions: ['audit.read'] });
  const raw = rawRequestFrom(createApiClient({ fetch: rawFetch ?? vi.fn(), onReauthRequired }));
  const container = document.createElement('div');
  document.body.append(container);
  const page = createAuditLogPage(() => ({ api: backend.api, session, raw }));
  await page.render(container, {});
  await flush();
  return { container, calls: backend.calls, page };
}

/** @param {HTMLElement} root @param {string} name */
const control = (root, name) => /** @type {any} */ (root.querySelector(`[name="${name}"]`));

describe('audit log page', () => {
  beforeEach(() => {
    document.body.replaceChildren();
  });
  afterEach(() => {
    document.body.replaceChildren();
  });

  it('loads the newest entries first and shows "—" for a missing subject id', async () => {
    const { container, calls } = await renderAudit();
    const first = calls.find((c) => c.path === '/audit-logs');
    expect(first?.query.get('sort')).toBe('-occurred_at');
    expect(first?.query.get('page[number]')).toBe('1');
    const table = /** @type {HTMLElement} */ (container.querySelector('app-data-table'));
    expect(table.getAttribute('layout')).toBe('cards');
    expect(table.textContent).toContain('settings.updated');
    expect(table.textContent).toContain('Ana Cruz');
    expect(table.textContent).toContain('settings.security');
    expect(table.textContent).toContain('—');
  });

  it('audit filters build filter[...] query params', async () => {
    const { container, calls } = await renderAudit();
    const form = /** @type {HTMLFormElement} */ (container.querySelector('form[data-audit-filters]'));
    typeInto(control(form, 'from'), '2026-11-01');
    typeInto(control(form, 'to'), '2026-11-30');
    typeInto(control(form, 'actor'), 'ana.cruz');
    typeInto(control(form, 'module'), 'settings');
    typeInto(control(form, 'action'), 'settings.updated');
    typeInto(control(form, 'subject_type'), 'settings.security');
    typeInto(control(form, 'outcome'), 'failed');
    typeInto(control(form, 'ip'), '203.0.113.5');
    form.requestSubmit();
    await flush();
    const last = calls.filter((c) => c.path === '/audit-logs').at(-1);
    expect(last?.query.get('filter[from]')).toBe('2026-10-31T16:00:00Z');
    expect(last?.query.get('filter[to]')).toBe('2026-11-30T16:00:00Z');
    expect(last?.query.get('filter[actor]')).toBe('ana.cruz');
    expect(last?.query.get('filter[module]')).toBe('settings');
    expect(last?.query.get('filter[action]')).toBe('settings.updated');
    expect(last?.query.get('filter[subject_type]')).toBe('settings.security');
    expect(last?.query.has('filter[subject_id]')).toBe(false);
    expect(last?.query.get('filter[outcome]')).toBe('failed');
    expect(last?.query.get('filter[ip]')).toBe('203.0.113.5');
    expect(last?.query.get('page[number]')).toBe('1');
  });

  it('limits the action list to the chosen module', async () => {
    const { container } = await renderAudit();
    const form = /** @type {HTMLFormElement} */ (container.querySelector('form[data-audit-filters]'));
    typeInto(control(form, 'module'), 'mfa');
    const actions = Array.from(/** @type {HTMLSelectElement} */ (control(form, 'action')).options).map((o) => o.value);
    expect(actions).toEqual(['', 'mfa.enrolled', 'mfa.disabled', 'mfa.recovery_codes_regenerated']);
  });

  it('refuses an end date before the start date without asking the server', async () => {
    const { container, calls } = await renderAudit();
    const form = /** @type {HTMLFormElement} */ (container.querySelector('form[data-audit-filters]'));
    typeInto(control(form, 'from'), '2026-11-10');
    typeInto(control(form, 'to'), '2026-11-01');
    const before = calls.length;
    form.requestSubmit();
    await flush();
    expect(calls.length).toBe(before);
    expect(control(form, 'to').getAttribute('aria-invalid')).toBe('true');
    expect(form.textContent).toContain('The end date must be on or after the start date.');
  });

  it('shows server filter errors next to the field', async () => {
    const { container } = await renderAudit({
      handlers: {
        'GET /audit-logs': (call) =>
          call.query.has('filter[ip]')
            ? problem('VALIDATION_FAILED', 'Check the filters.', 422, { 'filter.ip': ['Enter a valid IP address.'] })
            : listResponse(),
      },
    });
    const form = /** @type {HTMLFormElement} */ (container.querySelector('form[data-audit-filters]'));
    typeInto(control(form, 'ip'), 'nope');
    form.requestSubmit();
    await flush();
    expect(control(form, 'ip').getAttribute('aria-invalid')).toBe('true');
    expect(form.textContent).toContain('Enter a valid IP address.');
  });

  it('has no edit or delete controls', async () => {
    const { container } = await renderAudit();
    const labels = Array.from(container.querySelectorAll('button, a')).map((el) => el.textContent ?? '');
    expect(labels.some((t) => /edit|delete|remove/i.test(t))).toBe(false);
  });

  it('the drawer shows Redacted for [REDACTED]', async () => {
    const { container } = await renderAudit();
    const open = /** @type {HTMLButtonElement} */ (container.querySelector('button[data-audit-id]'));
    open.focus();
    open.click();
    await flush();
    const drawer = /** @type {any} */ (document.querySelector('app-drawer'));
    expect(drawer.isOpen).toBe(true);
    expect(drawer.contains(document.activeElement)).toBe(true);
    const diff = /** @type {HTMLTableElement} */ (drawer.querySelector('table[data-diff]'));
    const rows = Array.from(diff.querySelectorAll('tbody tr')).map((r) =>
      Array.from(r.children).map((c) => c.textContent?.trim()),
    );
    expect(rows).toContainEqual(['idle_minutes', '15', '10']);
    expect(rows).toContainEqual(['smtp_password', 'Redacted', 'Redacted']);
    expect(diff.textContent).not.toContain('[REDACTED]');
    expect(diff.querySelector('.tag.tag--gray')?.textContent).toBe('Redacted');
    expect(drawer.textContent).toContain('trace-123');
    expect(drawer.textContent).toContain('bbb222');
    expect(drawer.textContent).toContain('aaa111');

    drawer.close();
    expect(document.activeElement).toBe(open);
  });

  it('verify shows the invalid row', async () => {
    const { container, calls } = await renderAudit({
      handlers: {
        'POST /audit-logs/verify': {
          body: { data: { valid: false, checked: 1204, first_invalid_id: '01JDAUDIT0000000000000BAD1' } },
        },
      },
    });
    buttonNamed(container, 'Verify chain')?.click();
    await flush();
    const modal = /** @type {HTMLElement} */ (document.querySelector('app-modal'));
    typeInto(control(modal, 'verify_from'), '2026-11-01');
    typeInto(control(modal, 'verify_to'), '2026-11-30');
    buttonNamed(modal, 'Verify')?.click();
    await flush();
    const post = calls.find((c) => c.method === 'POST' && c.path === '/audit-logs/verify');
    expect(post?.body).toEqual({ from: '2026-10-31T16:00:00Z', to: '2026-11-30T16:00:00Z' });
    const status = /** @type {HTMLElement} */ (modal.querySelector('[role="status"]'));
    expect(status.textContent).toContain('The chain is broken');
    expect(status.textContent).toContain('01JDAUDIT0000000000000BAD1');
    expect(status.textContent).toContain('1,204');
  });

  it('verify reports an intact chain', async () => {
    const { container } = await renderAudit({
      handlers: {
        'POST /audit-logs/verify': { body: { data: { valid: true, checked: 12, first_invalid_id: null } } },
      },
    });
    buttonNamed(container, 'Verify chain')?.click();
    await flush();
    const modal = /** @type {HTMLElement} */ (document.querySelector('app-modal'));
    buttonNamed(modal, 'Verify')?.click();
    await flush();
    expect(modal.querySelector('[role="status"]')?.textContent).toContain('The chain is intact. 12 entries checked.');
  });

  it('verify refuses a range longer than 366 days', async () => {
    const { container, calls } = await renderAudit();
    buttonNamed(container, 'Verify chain')?.click();
    await flush();
    const modal = /** @type {HTMLElement} */ (document.querySelector('app-modal'));
    typeInto(control(modal, 'verify_from'), '2025-01-01');
    typeInto(control(modal, 'verify_to'), '2026-06-30');
    buttonNamed(modal, 'Verify')?.click();
    await flush();
    expect(calls.some((c) => c.path === '/audit-logs/verify')).toBe(false);
    expect(modal.textContent).toContain('Choose a range of 366 days or less.');
  });

  describe('export', () => {
    /** @type {any} */
    let createObjectURL;
    /** @type {any} */
    let revokeObjectURL;
    /** @type {any} */
    let click;

    beforeEach(() => {
      createObjectURL = vi.fn(() => 'blob:test');
      revokeObjectURL = vi.fn();
      Object.assign(URL, { createObjectURL, revokeObjectURL });
      click = vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(() => {});
    });

    it('export downloads, and 422 shows its detail', async () => {
      const rawFetch = vi
        .fn()
        .mockResolvedValueOnce(
          new Response('occurred_at,action\n', {
            status: 200,
            headers: {
              'Content-Type': 'text/csv',
              'Content-Disposition': 'attachment; filename="audit-log-2026-11-30.csv"',
            },
          }),
        )
        .mockResolvedValueOnce(
          Response.json(
            {
              code: 'EXPORT_TOO_LARGE',
              title: 'Too many rows.',
              detail: 'This filter matches 12,000 rows; the limit is 10,000.',
            },
            { status: 422, headers: { 'Content-Type': 'application/problem+json' } },
          ),
        );
      const { container } = await renderAudit({ rawFetch });
      const form = /** @type {HTMLFormElement} */ (container.querySelector('form[data-audit-filters]'));
      typeInto(control(form, 'actor'), 'ana.cruz');
      typeInto(control(form, 'from'), '2026-11-01');
      form.requestSubmit();
      await flush();

      buttonNamed(container, 'Export CSV')?.click();
      await flush();
      const [url, init] = rawFetch.mock.calls[0];
      expect(url).toBe('/api/v1/audit-logs/export');
      expect(init.method).toBe('POST');
      expect(JSON.parse(init.body)).toEqual({ actor: 'ana.cruz', from: '2026-10-31T16:00:00Z' });
      expect(createObjectURL).toHaveBeenCalledTimes(1);
      expect(createObjectURL.mock.calls[0][0]).toBeInstanceOf(Blob);
      expect(click).toHaveBeenCalledTimes(1);
      const anchor = /** @type {HTMLAnchorElement} */ (click.mock.contexts[0]);
      expect(anchor.download).toBe('audit-log-2026-11-30.csv');
      expect(revokeObjectURL).toHaveBeenCalledWith('blob:test');

      buttonNamed(container, 'Export CSV')?.click();
      await flush();
      const message = /** @type {HTMLElement} */ (container.querySelector('[data-export-error]'));
      expect(message.hidden).toBe(false);
      expect(message.textContent).toContain('This filter matches 12,000 rows; the limit is 10,000.');
      expect(click).toHaveBeenCalledTimes(1);
    });
  });
});
