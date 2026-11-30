import { beforeEach, describe, expect, it } from 'vitest';
import { createNavRegistry } from '../../core/nav-registry.js';
import { createWidgetRegistry } from '../../core/widget-registry.js';
import { fakeBackend, problem } from '../account/test-support.js';
import { createDashboardPage } from './dashboard-page.js';
import { registerDashboard } from './register.js';

const flush = async () => {
  for (let i = 0; i < 4; i++) await new Promise((resolve) => setTimeout(resolve, 0));
};

const REGIONAL = { timezone: 'Asia/Manila', date_format: 'YYYY-MM-DD', currency_display: 'symbol' };

/** @param {string[]} permissions */
const sessionWith = (permissions) => ({
  me: () => ({ regional: REGIONAL }),
  can: (/** @type {string} */ code) => permissions.includes(code),
  hasPermission: (/** @type {string} */ code) => permissions.includes(code),
});

const security = (overrides = {}) => ({
  key: 'security',
  data: {
    mfa_enrolled: true,
    mfa_required: true,
    previous_login_at: '2026-11-29T23:30:00Z',
    previous_login_ip: '203.0.113.7',
    active_sessions: 2,
    ...overrides,
  },
});
const system = (overrides = {}) => ({
  key: 'system',
  data: {
    app_version: '0.6.0',
    audit_last_verified: { at: '2026-11-30T01:00:00Z', valid: true, checked: 1234 },
    failed_jobs: 0,
    ...overrides,
  },
});

/**
 * @param {any} response
 * @param {string[]} [permissions]
 */
async function renderDashboard(response, permissions = ['dashboard.view', 'self.profile']) {
  const session = sessionWith(permissions);
  const widgets = createWidgetRegistry();
  const nav = createNavRegistry();
  registerDashboard({ nav, widgets, session });
  const backend = fakeBackend({ 'GET /dashboard': response });
  const page = createDashboardPage(() => ({ api: backend.api, widgets }));
  const container = document.createElement('main');
  document.body.replaceChildren(container);
  await page.render(container, {});
  await flush();
  return { container, backend, nav, session };
}

describe('dashboard registration', () => {
  it('registers the Dashboard nav entry at / with dashboard.view', () => {
    const nav = createNavRegistry();
    registerDashboard({ nav, widgets: createWidgetRegistry(), session: sessionWith([]) });
    expect(nav.groups(sessionWith(['dashboard.view']))).toEqual([
      {
        group: 'Dashboard',
        items: [
          expect.objectContaining({
            label: 'Dashboard',
            route: '/',
            icon: 'i-dashboard',
            permission: 'dashboard.view',
          }),
        ],
      },
    ]);
    expect(nav.groups(sessionWith([]))).toEqual([]);
  });
});

describe('dashboard page', () => {
  beforeEach(() => document.body.replaceChildren());

  it('the dashboard renders only the widgets it receives, and an unknown key renders nothing', async () => {
    const { container } = await renderDashboard({ body: { data: [security(), { key: 'mystery', data: { x: 1 } }] } });
    expect(container.querySelector('h1')?.textContent).toBe('Dashboard');
    const cards = container.querySelectorAll('[data-widget]');
    expect(Array.from(cards).map((c) => c.getAttribute('data-widget'))).toEqual(['security']);
    expect(cards[0].querySelector('h2')?.textContent).toBe('Security');
    expect(container.textContent).not.toContain('mystery');
  });

  it('security widget: MFA on, previous sign-in in the regional format, active sessions', async () => {
    const { container } = await renderDashboard({ body: { data: [security()] } });
    const card = /** @type {HTMLElement} */ (container.querySelector('[data-widget="security"]'));
    expect(card.textContent).toContain('On');
    // 23:30 UTC on 29 Nov is 07:30 on 30 Nov in Manila.
    expect(card.textContent).toContain('2026-11-30 07:30');
    expect(card.textContent).toContain('203.0.113.7');
    expect(card.querySelector('[data-active-sessions]')?.textContent).toBe('2');
    expect(card.querySelector('a[href="/account"]')).not.toBeNull();
    expect(card.querySelector('a[data-mfa-setup]')).toBeNull();
  });

  it('security widget: links to /account when MFA is required but not set up; first sign-in', async () => {
    const { container } = await renderDashboard({
      body: { data: [security({ mfa_enrolled: false, previous_login_at: null, previous_login_ip: null })] },
    });
    const card = /** @type {HTMLElement} */ (container.querySelector('[data-widget="security"]'));
    expect(card.textContent).toContain('Required, not set up');
    expect(card.querySelector('a[data-mfa-setup]')?.getAttribute('href')).toBe('/account');
    expect(card.textContent).toContain('This is your first sign-in');
  });

  it('system widget: version, verified chain, failed jobs, and no write actions for an Auditor', async () => {
    const { container } = await renderDashboard({ body: { data: [system({ failed_jobs: 3 })] } }, [
      'dashboard.view',
      'audit.read',
      'settings.read',
    ]);
    const card = /** @type {HTMLElement} */ (container.querySelector('[data-widget="system"]'));
    expect(card.textContent).toContain('0.6.0');
    expect(card.textContent).toContain('Valid');
    expect(card.textContent).toContain('1,234');
    expect(card.textContent).toContain('2026-11-30 09:00');
    expect(card.querySelector('[data-failed-jobs]')?.textContent).toBe('3');
    expect(card.querySelector('a[href="/admin/audit"]')?.textContent).toContain('Open audit log');
    expect(container.querySelectorAll('button, form, input')).toHaveLength(0);
  });

  it('system widget: Never verified, Invalid, and no audit link without audit.read', async () => {
    const never = await renderDashboard({ body: { data: [system({ audit_last_verified: null })] } });
    expect(never.container.textContent).toContain('Never verified');
    expect(never.container.querySelector('a[href="/admin/audit"]')).toBeNull();
    const invalid = await renderDashboard({
      body: { data: [system({ audit_last_verified: { at: '2026-11-30T01:00:00Z', valid: false, checked: 9 } })] },
    });
    expect(invalid.container.textContent).toContain('Invalid');
  });

  it('shows an empty state when there are no widgets', async () => {
    const { container } = await renderDashboard({ body: { data: [] } });
    expect(container.textContent).toContain('Nothing to show yet');
  });

  it('shows an error with Try again, which reloads', async () => {
    let fail = true;
    const { container, backend } = await renderDashboard(() =>
      fail ? problem('SERVER_ERROR', 'Broken', 500) : { body: { data: [security()] } },
    );
    expect(container.querySelector('[role="alert"]')?.textContent).toContain("couldn't load the dashboard");
    fail = false;
    /** @type {HTMLButtonElement} */ (container.querySelector('[data-retry]')).click();
    await flush();
    expect(backend.calls.filter((c) => c.path === '/dashboard')).toHaveLength(2);
    expect(container.querySelector('[data-widget="security"]')).not.toBeNull();
  });

  it('marks the grid busy while loading', async () => {
    const session = sessionWith(['dashboard.view']);
    const widgets = createWidgetRegistry();
    registerDashboard({ nav: createNavRegistry(), widgets, session });
    /** @type {(v: any) => void} */
    let release = () => {};
    const api = /** @type {any} */ ({ get: () => new Promise((resolve) => (release = resolve)) });
    const page = createDashboardPage(() => ({ api, widgets }));
    const container = document.createElement('main');
    document.body.replaceChildren(container);
    const done = page.render(container, {});
    await flush();
    expect(container.querySelector('[aria-busy="true"]')?.textContent).toContain('Loading');
    release({ data: [] });
    await done;
    expect(container.querySelector('[aria-busy="true"]')).toBeNull();
  });
});
